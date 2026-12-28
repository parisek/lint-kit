<?php

declare(strict_types=1);

// Expected: 4 errors (portadesign.wp.functionPrefix)

// Fixture for FunctionPrefixRule. The config sets themeName "example-site" (prefix: example_site_)
// and a theme directory named `starter_theme` (second prefix: starter_theme_).

// === FAIL: no prefix ===
function modify_taxonomy(): void
{
	// ...
}

// === FAIL: wrong prefix (from copy-paste of canonical skeleton) ===
function tailwind_base_modify_taxonomy(): void
{
	// ...
}

function wordpress_base_helpers(): void
{
	// ...
}

// === FAIL: arbitrary name ===
function init(): void
{
	// would collide with WP core init() if WP weren't a hook system
}

// === OK: correct prefix ===
function example_site_modify_taxonomy(): void
{
	// canonical shape
}

function example_site_register_widgets(): void
{
	// ...
}

// === OK: the theme directory name is a second prefix ===
function starter_theme_setup(): void
{
	// ...
}

// === OK: canonical project-agnostic skeleton functions ===
function timber_block_render_callback(array $block): void
{
	// ...
}

function timber_init(): void
{
	// ...
}

// === OK: method on a class — methods are namespaced by the class ===
class MyService
{
	public function bar(): void {}

	public function format_link(): void {}
}

// === OK: closure / arrow function — no global namespace entry ===
$callback = function (): void {
	// ...
};

$short = fn(): bool => true;
