<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Enforces the array_merge order for routing-branch hydration:
 * ACF fields first, explicit content last — `array_merge( $fields, $context['content'] )`.
 *
 * In array_merge the LATER array's string keys win. The historical template
 * `array_merge( $context['content'], $fields )` therefore let a stray ACF
 * field named `id` / `title` / `date` silently overwrite the explicit values
 * (post ID, formatted title, formatted date) — the opposite of the documented
 * intent. A 2026-07 audit found the buggy order in 16 routing
 * branches across 12 projects (one benign live collision).
 *
 * Fires when `$context['content']` appears as an array_merge argument in any
 * position but the last. Genuine "append keys on top of content" merges keep
 * `$context['content']` first on purpose — express those as direct key
 * assignment (`$context['content']['extra'] = …`) per wp-routing.md, or
 * Layer-A disable with a reason.
 *
 * Doctrine: .claude/rules/wordpress/wp-routing.md § Adding a CPT branch
 *           .claude/docs/wordpress/timber-kit-helpers.md § CPT branch in index.php
 *
 * @implements Rule<FuncCall>
 */
final class ContentFieldsMergeOrderRule implements Rule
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
		if ('array_merge' !== $node->name->toLowerString()) {
			return [];
		}

		$args = $node->getArgs();
		if (count($args) < 2) {
			return [];
		}

		$lastIndex = count($args) - 1;
		foreach ($args as $i => $arg) {
			if ($i === $lastIndex) {
				continue;
			}
			if ($this->isContextContent($arg->value)) {
				return [
					RuleErrorBuilder::message(
						"array_merge(): \$context['content'] must be the LAST argument "
						. "(array_merge(\$fields, \$context['content'])) — later keys win, "
						. 'so this order is what makes explicit fields (id, title, date) '
						. 'override ACF fields of the same name. '
						. 'See wp-routing.md § Adding a CPT branch.',
					)
						->identifier('portadesign.wp.contentFieldsMergeOrder')
						->build(),
				];
			}
		}

		return [];
	}

	private function isContextContent(Node\Expr $expr): bool
	{
		if (!$expr instanceof ArrayDimFetch) {
			return false;
		}
		if (!$expr->var instanceof Variable || 'context' !== $expr->var->name) {
			return false;
		}

		return $expr->dim instanceof String_ && 'content' === $expr->dim->value;
	}
}
