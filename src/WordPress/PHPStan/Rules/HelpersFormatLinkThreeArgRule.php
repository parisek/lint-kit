<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Enforces the 3-argument signature of `Parisek\TimberKit\Helpers::formatLink()`.
 *
 * The method signature is `formatLink($value, $post_id, $field)`. Calling
 * with 1 or 2 args silently fails on PHP 8+ (missing required parameter,
 * thrown at runtime). The audit found 3 instances in `index.php`.
 *
 * Pass `null, null` when there's no ACF context — that's the canonical idiom.
 *
 * Doctrine: .claude/docs/wordpress/timber-kit-helpers.md § Reference Table
 *           .claude/rules/wordpress/phpstan.md § 4.2
 *
 * @implements Rule<StaticCall>
 */
final class HelpersFormatLinkThreeArgRule implements Rule
{
	private const TARGET_CLASS = 'Parisek\\TimberKit\\Helpers';
	private const TARGET_METHOD = 'formatLink';

	public function getNodeType(): string
	{
		return StaticCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		// `class` must be a Name node (excludes dynamic `$class::method()` cases).
		if (!$node->class instanceof Node\Name) {
			return [];
		}
		if (!$node->name instanceof Node\Identifier) {
			return [];
		}
		// PHP method and class names are case-insensitive.
		if (strtolower(self::TARGET_METHOD) !== $node->name->toLowerString()) {
			return [];
		}

		// Resolve the class name through `use` statements.
		$resolvedClass = $scope->resolveName($node->class);
		if (0 !== strcasecmp(self::TARGET_CLASS, ltrim($resolvedClass, '\\'))) {
			return [];
		}

		// `formatLink(...)` creates a closure, and `formatLink(...$args)` hides the count. Neither is a finding.
		// An array literal shows its count: `formatLink(...[$value, null])` has two arguments.
		if ($node->isFirstClassCallable()) {
			return [];
		}
		$argCount = 0;
		foreach ($node->getArgs() as $arg) {
			if (!$arg->unpack) {
				++$argCount;
				continue;
			}
			if (!$arg->value instanceof Node\Expr\Array_) {
				return [];
			}
			foreach ($arg->value->items as $item) {
				if ($item->unpack) {
					return [];
				}
				++$argCount;
			}
		}

		if (3 !== $argCount) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Helpers::formatLink() requires exactly 3 arguments (got %d). '
					. 'Pass `null, null` when there is no ACF context: '
					. 'Helpers::formatLink($value, null, null). See timber-kit-helpers.md § Reference Table.',
					$argCount,
				))
					->identifier('portadesign.wp.helpersFormatLinkThreeArg')
					->build(),
			];
		}

		return [];
	}
}
