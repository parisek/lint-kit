<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Enforces that every CPT JSON with Gutenberg `editor` support appears in
 * `Base::$article_post_types`.
 *
 * Per `.claude/docs/wordpress/timber-kit.md` § $article_post_types: any
 * CPT whose `supports` array contains `editor` must be listed in
 * `$this->article_post_types` in `Base.php`. Without it,
 * `StarterBase::render_block()` wraps every core block in a `content.twig`
 * container — content gets double-wrapped, padding doubles, etc.
 *
 * An audit found a CPT with `editor` support that was absent from
 * `$article_post_types`: every block on its pages rendered with redundant
 * chrome.
 *
 * Detection:
 *   1. Trigger only when analysing `classes/Base.php`.
 *   2. Find the `$this->article_post_types = [...]` assignment.
 *   3. Read `templates/<cpt>/<cpt>.json` below the theme path that the
 *      project config passes in (`portadesign.themePath`);
 *      collect those whose `supports` array contains `editor`.
 *   4. Report a CPT both listed and named in the project's
 *      `portadesign.articlePostTypesExempt`, and an exempt slug that no
 *      editor CPT has (a typo or a removed CPT).
 *   5. Compare. Report every editor CPT that is neither listed nor exempt.
 *
 * Filesystem access is acceptable because the rule fires only once per
 * analysis (on the single Base.php), and reading ~10 JSON files takes
 * single-digit milliseconds.
 *
 * Doctrine: .claude/docs/wordpress/timber-kit.md § $article_post_types
 *           .claude/rules/wordpress/phpstan.md § 4.4
 *
 * @implements Rule<Assign>
 */
final class ArticlePostTypesConsistencyRule implements Rule
{
	private string $themePath;

	/** @var list<string> */
	private array $exempt;

	/**
	 * @param list<string> $exempt CPTs whose single template needs the
	 *                             content.twig wrap, so they stay out of
	 *                             $article_post_types on purpose
	 *                             (`portadesign.articlePostTypesExempt`).
	 */
	public function __construct(string $themePath, array $exempt = [])
	{
		$this->themePath = rtrim($themePath, '/');
		$this->exempt = $exempt;
	}

	public function getNodeType(): string
	{
		return Assign::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		// Only run on a file that looks like Base.php.
		$file = $scope->getFile();
		if ('Base.php' !== basename($file)) {
			return [];
		}

		// Match `$this->article_post_types = [...]` exactly.
		if (!$this->isArticlePostTypesAssign($node)) {
			return [];
		}

		// Extract the list of CPT slugs from the array literal.
		if (!$node->expr instanceof Node\Expr\Array_) {
			return [];
		}
		$declared = $this->extractStringList($node->expr);

		// Read the project's CPT JSONs from disk.
		$editorCpts = $this->discoverEditorCpts();

		// A CPT both listed and exempt is a contradiction; say so rather than
		// silently honouring one of the two declarations.
		$both = array_values(array_intersect($declared, $this->exempt));
		if ([] !== $both) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Base::$article_post_types lists %s, which portadesign.articlePostTypesExempt also exempts. '
					. 'Keep each CPT in one of the two. See phpstan.md § 4.4.',
					$this->formatList($both),
				))
					->identifier('portadesign.wp.articlePostTypesConsistency')
					->build(),
			];
		}

		// An exemption must name a CPT that exists and supports the editor;
		// a typo or a removed CPT would otherwise pass silently.
		$unknown = array_values(array_diff($this->exempt, $editorCpts));
		if ([] !== $unknown) {
			return [
				RuleErrorBuilder::message(sprintf(
					'portadesign.articlePostTypesExempt names %s, which no templates/<cpt>/<cpt>.json declares '
					. 'with `editor` support. Fix the slug or drop the entry. See phpstan.md § 4.4.',
					$this->formatList($unknown),
				))
					->identifier('portadesign.wp.articlePostTypesConsistency')
					->build(),
			];
		}

		// array_diff keeps the keys of $editorCpts; formatList() reads $list[0].
		$missing = array_values(array_diff($editorCpts, $declared, $this->exempt));
		if (empty($missing)) {
			return [];
		}

		return [
			RuleErrorBuilder::message(sprintf(
				'Base::$article_post_types is missing %s. '
				. 'CPT JSON declares Gutenberg `editor` support; without listing here, '
				. 'StarterBase::render_block() double-wraps every core block in content.twig. '
				. 'See timber-kit.md § $article_post_types. A CPT whose template needs that wrap '
				. 'goes in the portadesign.articlePostTypesExempt parameter instead (phpstan.md § 4.4).',
				$this->formatList($missing),
			))
				->identifier('portadesign.wp.articlePostTypesConsistency')
				->build(),
		];
	}

	private function isArticlePostTypesAssign(Assign $node): bool
	{
		$target = $node->var;
		return $target instanceof Node\Expr\PropertyFetch
			&& $target->var instanceof Node\Expr\Variable
			&& 'this' === $target->var->name
			&& $target->name instanceof Node\Identifier
			&& 'article_post_types' === $target->name->toString();
	}

	/**
	 * @return list<string>
	 */
	private function extractStringList(Node\Expr\Array_ $array): array
	{
		$out = [];
		foreach ($array->items as $item) {
			if (!$item->value instanceof Node\Scalar\String_) {
				continue;
			}
			$out[] = $item->value->value;
		}

		return $out;
	}

	/**
	 * @return list<string>
	 */
	private function discoverEditorCpts(): array
	{
		$templatesDir = $this->themePath . '/templates';
		if (!is_dir($templatesDir)) {
			return [];
		}

		$out = [];
		$entries = scandir($templatesDir);
		if (false === $entries) {
			return [];
		}

		foreach ($entries as $entry) {
			if ('.' === $entry || '..' === $entry) {
				continue;
			}
			$cptDir = $templatesDir . '/' . $entry;
			if (!is_dir($cptDir)) {
				continue;
			}
			$cptJson = $cptDir . '/' . $entry . '.json';
			if (!is_file($cptJson)) {
				continue;
			}
			$raw = file_get_contents($cptJson);
			if (false === $raw) {
				continue;
			}
			$json = json_decode($raw, true);
			if (!is_array($json)) {
				continue;
			}
			// Must be a CPT JSON (has post_type key) — taxonomy JSONs share
			// the templates/<cpt>/ directory but have `taxonomy` instead.
			if (!isset($json['post_type'])) {
				continue;
			}
			if (!isset($json['supports']) || !is_array($json['supports'])) {
				continue;
			}
			if (in_array('editor', $json['supports'], true)) {
				$out[] = $json['post_type'];
			}
		}

		return $out;
	}

	/**
	 * @param list<string> $list
	 */
	private function formatList(array $list): string
	{
		if (1 === count($list)) {
			return "'" . $list[0] . "'";
		}
		$last = array_pop($list);
		return "'" . implode("', '", $list) . "' and '" . $last . "'";
	}
}
