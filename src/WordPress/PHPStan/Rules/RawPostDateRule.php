<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Bans raw reads of the naive `post_date` / `post_modified` columns.
 *
 * Timber 2 sets the Twig environment timezone to the WordPress timezone. A
 * naive datetime string (`"2025-09-15 23:33:17"`, no offset) handed to the
 * Twig `|date` filter is then parsed as UTC and converted forward, rolling
 * any late-evening timestamp onto the next calendar day — a silent +1-day
 * bug (Timber 1 happened to render it right, so the convention looks safe
 * until a real evening post renders). See twig.md § Dates.
 *
 * Pass a timezone-aware value instead:
 *  - `$post->date('U')` — Unix timestamp (the house convention; `|date` is
 *    built around it), or
 *  - `$post->date('c')` — offset-aware ISO-8601.
 * NEVER `strtotime($post->post_date)`: WordPress forces PHP's default tz to
 * UTC, so it misreads the local column and reproduces the same shift.
 *
 * Severity: ERROR. **Broad by design** — every `->post_date` / `->post_modified`
 * property read is flagged, because the dangerous data-flow (PHP value →
 * Twig `|date`) crosses into a separate template engine and can't be traced
 * statically. Genuine raw-column needs (sort/compare, feeding
 * `get_post_time()` / `mysql2date()`, persistence) escape with a Layer-A
 * ignore: a `phpstan-ignore` comment carrying the identifier
 * `portadesign.wp.rawPostDate` and a `--` reason.
 *
 * Permitted contexts (no annotation needed):
 *  - Inside `vendor/` / `node_modules/` (excluded globally via phpstan.neon paths).
 *
 * Doctrine: .claude/rules/theme/twig.md § Dates
 *           .claude/rules/wordpress/wp-routing.md § "Pass dates raw, format in Twig"
 *
 * @implements Rule<PropertyFetch>
 */
final class RawPostDateRule implements Rule
{
	private const FLAGGED = ['post_date', 'post_modified'];

	public function getNodeType(): string
	{
		return PropertyFetch::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		// Dynamic property access (`$post->{$prop}`) can't be resolved statically — skip.
		if (!$node->name instanceof Node\Identifier) {
			return [];
		}
		$property = $node->name->toString();
		if (!in_array($property, self::FLAGGED, true)) {
			return [];
		}

		return [
			RuleErrorBuilder::message(
				'Raw ->' . $property . ' is a naive datetime string; under Timber 2 the Twig '
				. '|date filter (env timezone = WP timezone) parses it as UTC and shifts it +1 day '
				. 'for late-evening posts. Pass a tz-aware value: $post->date(\'U\') (Unix timestamp) '
				. 'or $post->date(\'c\') — never strtotime($post->' . $property . '). '
				. 'See twig.md § Dates. For a genuine raw-column need (sort/compare/persist), '
				. 'Layer-A disable with a reason.'
			)
				->identifier('portadesign.wp.rawPostDate')
				->build(),
		];
	}
}
