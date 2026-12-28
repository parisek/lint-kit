<?php

declare(strict_types=1);

// Expected: 5 errors (portadesign.wp.hookRegistration)

use Timber\Loader;

// === FAIL: apply_filters with Closure ===
apply_filters('timber/cache/mode', function () {
	return Loader::CACHE_OBJECT;
});

// === FAIL: apply_filters with Closure and extra args ===
apply_filters('timber/twig/environment/options', function ($options) {
	$options['cache'] = true;
	return $options;
}, 10);

// === FAIL: do_action with Closure ===
do_action('init', function () {
	register_post_type('foo', []);
});

// === FAIL: apply_filters with ArrowFunction (short closure) ===
apply_filters('the_title', fn($title) => strtoupper($title));

// === FAIL: PHP function names are case-insensitive ===
APPLY_FILTERS('the_title', fn($title) => trim($title));

// === OK: first-class callable syntax passes no argument ===
$filter = apply_filters(...);

// === OK: apply_filters with a scalar value (the canonical use) ===
function ok_filter_scalar(string $title): string
{
	return (string) apply_filters('the_title', $title);
}

// === OK: apply_filters with a variable (the canonical use) ===
function ok_filter_variable(array $items): array
{
	return (array) apply_filters('my_items_filter', $items, 'context');
}

// === OK: add_filter with Closure (correct registration) ===
add_filter('the_title', function ($title) {
	return strtoupper($title);
});

// === OK: add_action with Closure (correct registration) ===
add_action('init', function () {
	register_post_type('foo', []);
});

// === OK: apply_filters with array callable as value — not a closure, not flagged ===
// (rare but legitimate; e.g., filtering a list of callables)
apply_filters('my_callable_list', [['MyClass', 'method'], 'my_function']);

// === OK: unrelated function named apply_filters in a custom class ===
class MyPlugin
{
	public static function apply_filters(string $hook, $value): mixed
	{
		return $value;
	}
}

MyPlugin::apply_filters('foo', function () {
	return 'bar';
}); // not flagged — different function (FuncCall vs StaticCall, different namespace)
