<?php
/**
 * Single source of truth for displayed share totals on the frontend.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Share_Count
{
	private static function fallback_count(int $post_id): int
	{
		$seed = hexdec(substr(md5((string) $post_id), 0, 8));

		return 6 + ((int) $seed % 12);
	}

	public static function compute(int $post_id): int
	{
		if ($post_id <= 0) {
			return 6;
		}

		$base = get_post_meta($post_id, Post_Meta::META_BASE, true);
		$base = $base !== '' && $base !== null ? (int) $base : 0;

		$views = get_post_meta($post_id, Post_Meta::META_VIEWS, true);
		$views = $views !== '' && $views !== null ? (int) $views : 0;

		$clicks = get_post_meta($post_id, Post_Meta::META_SHARE_CLICKS, true);
		$clicks = $clicks !== '' && $clicks !== null ? (int) $clicks : 0;

		$recovered = get_post_meta($post_id, Post_Meta::META_RECOVERED_LEGACY, true);
		$recovered = $recovered !== '' && $recovered !== null ? (int) $recovered : 0;

		$raw = $base + $views + $clicks + $recovered;

		$mult = get_post_meta($post_id, Post_Meta::META_MULTIPLIER, true);
		$mult = $mult !== '' && $mult !== null ? (float) $mult : 1.0;

		$global = Settings::get()['global_multiplier'] ?? 1.0;
		$global = is_numeric($global) ? (float) $global : 1.0;
		if ($global < 0) {
			$global = 0.0;
		}

		$total = (int) round($raw * $mult * $global);

		if ($total <= 0) {
			return self::fallback_count($post_id);
		}

		return $total;
	}

	public static function format(int $count): string
	{
		$count = max(0, $count);

		$units = [
			1000000000 => 'B',
			1000000    => 'M',
			1000       => 'K',
		];

		foreach ($units as $value => $suffix) {
			if ($count < $value) {
				continue;
			}

			$short = $count / $value;
			$formatted = $short >= 10
				? (string) floor($short)
				: number_format($short, 1, '.', '');
			$formatted = rtrim(rtrim($formatted, '0'), '.');

			return $formatted . $suffix;
		}

		return (string) $count;
	}
}
