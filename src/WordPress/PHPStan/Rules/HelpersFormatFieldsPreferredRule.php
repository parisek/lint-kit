<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Bans direct `get_field()` calls — `Parisek\TimberKit\Helpers::formatFields()`
 * is the canonical accessor. Direct `get_field()` skips the `field_formatter_*`
 * filter chain, leaking raw ACF shapes into Twig.
 *
 * Severity: ERROR (the violation is structural — direct get_field always
 * bypasses formatters; no semantic distinction by call site).
 *
 * Permitted contexts (escape via Layer A):
 *  - Inside `field_formatter_*` filter callbacks — the formatter's own
 *    implementation must read related sibling fields. The closure body is
 *    where the field-shape decisions live. Use the `phpstan-ignore-next-line`
 *    annotation (with the `@` prefix when in PHPDoc, without it in `//`
 *    comments) carrying `portadesign.wp.helpersFormatFieldsPreferred -- inside
 *    field_formatter_* callback`. PHPStan doesn't reliably expose closure-
 *    parent AST chains, so the detection is left to manual Layer A.
 *  - Inside `vendor/` / `node_modules/` (excluded globally via phpstan.neon paths).
 *
 * Doctrine: .claude/docs/wordpress/timber-kit-helpers.md § Anti-patterns
 *           .claude/rules/wordpress/phpstan.md § 4.1
 *
 * @implements Rule<FuncCall>
 */
final class HelpersFormatFieldsPreferredRule implements Rule
{
	public function getNodeType(): string
	{
		return FuncCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$node->name instanceof Node\Name) {
			return [];
		}
		$name = $node->name->toLowerString();
		if ('get_field' !== $name) {
			return [];
		}

		return [
			RuleErrorBuilder::message(
				'Direct get_field() bypasses the field_formatter_* filter chain. '
				. 'Use \Parisek\TimberKit\Helpers::formatFields($post)[\'<name>\'] instead — '
				. 'see timber-kit-helpers.md § Anti-patterns. '
				. 'Inside field_formatter_* callbacks, Layer-A disable with a reason.'
			)
				->identifier('portadesign.wp.helpersFormatFieldsPreferred')
				->build(),
		];
	}
}
