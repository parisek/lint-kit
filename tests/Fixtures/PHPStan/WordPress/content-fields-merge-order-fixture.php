<?php

declare(strict_types=1);

// Expected: 3 errors (portadesign.wp.contentFieldsMergeOrder)

/**
 * Fixture for ContentFieldsMergeOrderRule.
 *
 * Contract (wp-routing.md § Adding a CPT branch, timber-kit-helpers.md § CPT
 * branch): explicit fields must override ACF, and in array_merge the LATER
 * array wins — so `$context['content']` (the explicit array) must be the
 * LAST argument: array_merge( $fields, $context['content'] ).
 */

$context = array( 'content' => array( 'id' => 1 ), 'footer' => array() );
$fields = array( 'id' => 'stray-acf-id' );
$product_fields = array( 'title' => 'stray-acf-title' );

// === FAIL: canonical bug — explicit first, ACF fields last (ACF wins) ===
$context['content'] = array_merge( $context['content'], $fields );

// === FAIL: same bug with a suffixed fields variable ===
$context['content'] = array_merge( $context['content'], $product_fields );

// === FAIL: three args, content not last ===
$context['content'] = array_merge( $context['content'], $fields, array( 'extra' => 1 ) );

// === OK: corrected order — ACF first, explicit last (explicit wins) ===
$context['content'] = array_merge( $fields, $context['content'] );

// === OK: content is the only argument-position that matters; here it's last ===
$context['content'] = array_merge( $product_fields, array( 'x' => 1 ), $context['content'] );

// === OK: merge without $context['content'] involved at all ===
$merged = array_merge( $fields, $product_fields );

// === OK: different $context key — the rule targets the content slot only ===
$context['footer'] = array_merge( $context['footer'], $fields );
