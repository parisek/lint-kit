<?php

declare(strict_types=1);

// Expected: 5 errors (portadesign.wp.helpersFormatLinkThreeArg)

use Parisek\TimberKit\Helpers;

// === FAIL: 1-arg call ===
function fail_one_arg($value): array
{
	return \Parisek\TimberKit\Helpers::formatLink($value);
}

// === FAIL: 2-arg call ===
function fail_two_arg($value, int $post_id): array
{
	return \Parisek\TimberKit\Helpers::formatLink($value, $post_id);
}

// === FAIL: 1-arg via `use` alias ===
function fail_one_arg_use($value): array
{
	return Helpers::formatLink($value);
}

// === FAIL: PHP method names are case-insensitive ===
function fail_other_case($value): array
{
	return Helpers::formatlink($value);
}

// === FAIL: an unpacked array literal with two items ===
function fail_unpacked_literal($value): array
{
	return Helpers::formatLink(...[$value, null]);
}

// === OK: an unpacked array literal with three items ===
function ok_unpacked_literal($value): array
{
	return Helpers::formatLink(...[$value, null, null]);
}

// === OK: an unpacked variable hides the count ===
function ok_unpacked_variable(array $args): array
{
	return Helpers::formatLink(...$args);
}

// === OK: first-class callable syntax passes no argument ===
function ok_first_class_callable(): \Closure
{
	return Helpers::formatLink(...);
}

// === OK: 3-arg call with nulls (no ACF context) ===
function ok_with_nulls($value): array
{
	return \Parisek\TimberKit\Helpers::formatLink($value, null, null);
}

// === OK: 3-arg call with ACF context ===
function ok_with_acf_context($value, $post_id, array $field): array
{
	return Helpers::formatLink($value, $post_id, $field);
}

// === OK: 3-arg via the use alias, get_previous_post_link as $value ===
function ok_previous_post_link(): array
{
	return Helpers::formatLink(get_previous_post_link(), null, null);
}

// === OK: unrelated formatLink method on a different class — not flagged ===
class MyOwnService
{
	public static function formatLink($value): string
	{
		return (string) $value;
	}
}

function ok_unrelated(): string
{
	return MyOwnService::formatLink('foo');
}
