<?php

declare(strict_types=1);

namespace Parisek\LintKit\WordPress\PHPStan\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Flags `apply_filters()` / `do_action()` calls whose second argument is a
 * Closure or ArrowFunction — almost always a typo for `add_filter()` /
 * `add_action()`.
 *
 * `apply_filters(string $hook, mixed $value, ...)` *invokes* a hook and
 * returns the filtered value; `$value` is the data being filtered.
 * `add_filter(string $hook, callable $callback, ...)` *registers* a callback
 * to fire when the hook is invoked.
 *
 * Confusing the two is silent: PHP accepts a Closure as `mixed $value`, the
 * filter has no upstream consumer expecting a callable, and the registered
 * callback is never fired. One production site carried this bug in its
 * cache-mode filter for more than two years —
 * `apply_filters('timber/cache/mode', function() { return Loader::CACHE_OBJECT; })`
 * silently no-op'd, the object cache stayed off, every template re-compiled
 * on every request.
 *
 * Detection: literal `Closure` or `ArrowFunction` as the 2nd positional arg.
 * Conservative — variable callbacks and array callable syntax (`[$obj, 'method']`)
 * are not flagged because they may legitimately be a value being filtered
 * through (rare, but valid). A literal closure inline at the call site has
 * essentially no legitimate use as a filter `$value`.
 *
 * Doctrine: .claude/rules/wordpress/phpstan.md § 4.7
 *
 * @implements Rule<FuncCall>
 */
final class HookRegistrationRule implements Rule
{
	private const HINT = [
		'apply_filters' => 'add_filter',
		'do_action'     => 'add_action',
	];

	public function getNodeType(): string
	{
		return FuncCall::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$node->name instanceof Node\Name) {
			return [];
		}
		// PHP function names are case-insensitive.
		$functionName = $node->name->toLowerString();
		if (!isset(self::HINT[$functionName]) || $node->isFirstClassCallable()) {
			return [];
		}

		$args = $node->getArgs();
		if (count($args) < 2) {
			return [];
		}

		$valueArg = $args[1]->value;
		if (!$valueArg instanceof Closure && !$valueArg instanceof ArrowFunction) {
			return [];
		}

		$intended = self::HINT[$functionName];

		return [
			RuleErrorBuilder::message(sprintf(
				'%s() with a literal Closure/ArrowFunction as second argument looks like an attempt to register a hook callback. '
				. '%s() *invokes* a hook (passing its 2nd arg as the value to filter), while %s() *registers* a callback to fire when the hook is invoked. '
				. 'Did you mean %s()? See phpstan.md § 4.7.',
				$functionName,
				$functionName,
				$intended,
				$intended,
			))
				->identifier('portadesign.wp.hookRegistration')
				->build(),
		];
	}
}
