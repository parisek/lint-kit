<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Stmt\Function_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Enforces that every theme-defined PHP function is prefixed with the
 * snake_case form of the project's theme name.
 *
 * Doctrine: every WP theme function lives in the global namespace; without
 * a unique prefix, collisions with WP core or plugins are silent. The
 * snake_case derivation follows the twig-cs-fixer convention — `example-site`
 * becomes `example_site_`.
 *
 * The rule reads no project file. The theme name arrives from the project
 * config (`portadesign.themeName`), as the `themeName` option of the Twig
 * preset does. An empty name turns the rule off.
 *
 * The theme directory name is accepted as a second prefix. WordPress
 * identifies a theme by its directory (`get_stylesheet()`), and in a project
 * the two names are the same. They differ in the wordpress-base template,
 * whose slug is `tailwind-base` (shared Twig text domain) and whose directory
 * is `starter_theme`: without the second prefix the template fails its own
 * `lint:php`. The scaffold rewrites both names to the project slug.
 *
 * Exempt:
 *  - Methods on classes (they're namespaced by the class)
 *  - Closures, arrow functions (no global namespace entry)
 *  - The pre-shared canonical names `timber_block_render_callback` and
 *    `timber_init` (defined by the project skeleton, not per-project)
 *
 * Doctrine: .claude/docs/wordpress/timber-kit.md § Re-purposing built-in
 *           .claude/rules/wordpress/phpstan.md § 4.3
 *
 * @implements Rule<Function_>
 */
final class FunctionPrefixRule implements Rule
{
	/** @var list<string> */
	private const EXEMPT_NAMES = [
		'timber_block_render_callback',
		'timber_init',
	];

	private string $themeName;

	private string $themeDir;

	/**
	 * @param string $themeName the translation text domain (`project.slug`)
	 * @param string $themePath the theme root; only its directory name is used
	 */
	public function __construct(string $themeName, string $themePath)
	{
		$this->themeName = $themeName;
		$dir = strtolower(basename(rtrim($themePath, '/')));
		$this->themeDir = 1 === preg_match('/^[a-z0-9_-]+$/', $dir) ? $dir : '';
	}

	public function getNodeType(): string
	{
		return Function_::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$name = $node->name->toString();
		$prefix = $this->buildPrefix($this->themeName);

		if ('' === $prefix) {
			// No theme name configured: report nothing rather than a nonsense error.
			return [];
		}

		if (in_array($name, self::EXEMPT_NAMES, true)) {
			return [];
		}

		if (str_starts_with($name, $prefix)) {
			return [];
		}

		$dirPrefix = $this->buildPrefix($this->themeDir);
		if ('' !== $dirPrefix && str_starts_with($name, $dirPrefix)) {
			return [];
		}

		return [
			RuleErrorBuilder::message(sprintf(
				'Theme function "%s" must be prefixed with "%s" (theme name "%s"). '
				. 'Global-namespace collisions with WP core / plugins are silent without the prefix. '
				. 'See timber-kit.md § Re-purposing built-in category / post URL.',
				$name,
				$prefix,
				$this->themeName,
			))
				->identifier('portadesign.wp.functionPrefix')
				->build(),
		];
	}

	private function buildPrefix(string $name): string
	{
		$slug = strtolower(trim($name));
		if ('' === $slug) {
			return '';
		}

		return str_replace('-', '_', $slug) . '_';
	}
}
