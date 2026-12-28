<?php

declare(strict_types=1);

// Expected: 3 errors (portadesign.wp.rawPostDate)

/** @param object $post */
function fail_date_context($post): array
{
	// === FAIL: naive post_date fed into a `date` context (the +1-day case) ===
	return array('date' => $post->post_date);
}

/** @param object $post */
function fail_post_modified($post): string
{
	// === FAIL: post_modified is just as naive ===
	return $post->post_modified;
}

/** @param array<int, object> $items */
function fail_in_loop(array $items): array
{
	$out = array();
	foreach ($items as $item) {
		// === FAIL: per-item naive date ===
		$out[] = array('date' => $item->post_date);
	}
	return $out;
}

/** @param object $post */
function ok_tz_aware_timestamp($post): array
{
	// === OK: tz-aware Unix timestamp via Timber accessor (house convention) ===
	return array('date' => $post->date('U'));
}

/** @param object $post */
function ok_tz_aware_iso($post): array
{
	// === OK: tz-aware ISO-8601 ===
	return array('date' => $post->date('c'));
}

/** @param object $post */
function ok_escaped_raw_need($post): string
{
	// === OK: genuine raw-column need, Layer-A disabled with a reason ===
	// @phpstan-ignore portadesign.wp.rawPostDate (persisted verbatim, not formatted)
	return $post->post_date;
}
