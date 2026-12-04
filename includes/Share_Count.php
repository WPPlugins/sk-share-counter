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

	/**
	 * Read an integer meta safely even if legacy race conditions left duplicate rows.
	 */
	private static function read_int_meta(int $post_id, string $meta_key): int
	{
		$values = get_post_meta($post_id, $meta_key, false);
		if (! is_array($values) || $values === []) {
			return 0;
		}

		if (count($values) === 1) {
			$val = $values[0];
			return ($val !== '' && $val !== null) ? max(0, (int) $val) : 0;
		}

		$max = 0;
		foreach ($values as $val) {
			if (is_numeric($val)) {
				$max = max($max, (int) $val);
			}
		}

		return max(0, $max);
	}

	public static function compute(int $post_id): int
	{
		if ($post_id <= 0) {
			return 6;
		}

		$base      = self::read_int_meta($post_id, Post_Meta::META_BASE);
		$views     = self::read_int_meta($post_id, Post_Meta::META_VIEWS);
		$clicks    = self::read_int_meta($post_id, Post_Meta::META_SHARE_CLICKS);
		$recovered = self::read_int_meta($post_id, Post_Meta::META_RECOVERED_LEGACY);

		$raw = $base + $views + $clicks + $recovered;

		$mult = get_post_meta($post_id, Post_Meta::META_MULTIPLIER, true);
		$mult = ($mult !== '' && $mult !== null && is_numeric($mult)) ? max(0.0, (float) $mult) : 1.0;

		$global = Settings::get()['global_multiplier'] ?? 1.0;
		$global = is_numeric($global) ? max(0.0, (float) $global) : 1.0;

		$total = (int) round($raw * $mult * $global);

		// The deterministic 6..17 value is a display FLOOR, not an additive bonus.
		// Using max() keeps the documented formula exact for every real value:
		//   (base + views + clicks + recovered) x post multiplier x global factor
		// It also stays monotonic as traffic grows and removes the 15 -> 1
		// backward drop that happened when an editor set a small base count.
		return max($total, self::fallback_count($post_id));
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
