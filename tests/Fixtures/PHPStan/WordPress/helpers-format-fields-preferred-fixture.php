<?php

declare(strict_types=1);

// Expected: 4 errors (portadesign.wp.helpersFormatFieldsPreferred)

use Parisek\TimberKit\Helpers;

// === FAIL: direct get_field call in a routing branch ===
function fail_routing(): array
{
	$image = get_field('image', 123);
	return $image;
}

// === FAIL: get_field on options page ===
function fail_options(): string
{
	return get_field('google_maps_api_key', 'option');
}

// === FAIL: get_field inside a per-block content filter (block_<name>_content) ===
add_filter('block_foo_content', static function (array $content): array {
	$content['extra'] = get_field('extra', get_the_ID());
	return $content;
});

// === FAIL: get_field at module top level (page.php-style routing) ===
$bg_theme = get_field('bg_theme', get_the_ID());

// === OK: via Helpers::formatFields ===
function ok_via_helpers(int $postId): array
{
	$fields = Helpers::formatFields($postId);
	return [
		'image' => $fields['image'] ?? '',
		'perex' => $fields['perex'] ?? '',
	];
}

// === OK: inside a field_formatter_* filter callback — Layer A disable with reason ===
// (PHPStan can't reliably detect closure-parent context, so the escape is manual.)
add_filter('field_formatter_image', static function ($value, int $post_id, array $field) {
	// @phpstan-ignore portadesign.wp.helpersFormatFieldsPreferred (inside field_formatter_image callback, reading sibling field)
	$override = get_field($field['name'] . '_override', $post_id);
	return $override ?: $value;
}, 10, 3);
