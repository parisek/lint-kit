<?php

declare(strict_types=1);

// Expected: 3 errors (portadesign.wp.helpersFormatLinkThreeArg)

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
