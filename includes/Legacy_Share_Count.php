<?php
/**
 * Recover share totals from other plugins' post meta (e.g. Shared Counts, MashShare)
 * and URL-based ShareThis totals.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Legacy_Share_Count
{
	/**
	 * Built-in keys checked in addition to settings “extra keys”.
	 *
	 * @return string[]
	 */
	public static function default_meta_keys(): array
	{
		return [
			'shared_counts_total', // Shared Counts
			'mashsb_shares',       // MashShare
			'mashsharer_total_shares',
		];
	}

	/**
	 * Old-to-new meta key mapping for same-plugin upgrades.
	 *
	 * @return array<string, string> Old meta_key => new meta_key
	 */
	public static function old_prefix_map(): array
	{
		return [
			'_scs_share_base'             => Post_Meta::META_BASE,
			'_scs_share_multiplier'       => Post_Meta::META_MULTIPLIER,
			'_scs_tracked_views'          => Post_Meta::META_VIEWS,
			'_scs_share_clicks'           => Post_Meta::META_SHARE_CLICKS,
			'_scs_recovered_legacy_total' => Post_Meta::META_RECOVERED_LEGACY,
			'_scs_legacy_sharethis_url'   => Post_Meta::META_LEGACY_URL,
		];
	}

	public static function register(): void
	{
		add_action('template_redirect', [self::class, 'template_auto_recover'], 25);
		add_action('admin_post_skshco_import_legacy_counts', [self::class, 'handle_bulk_import']);
		add_action('admin_post_skshco_migrate_old_prefix', [self::class, 'handle_migrate_old_prefix']);
	}

	/**
	 * @param mixed $value
	 */
	public static function coerce_positive_int($value): int
	{
		if (is_numeric($value)) {
			return max(0, (int) $value);
		}

		if (is_string($value) && is_numeric(trim($value))) {
			return max(0, (int) trim($value));
		}

		return 0;
	}

	/**
	 * Sum numeric values in a nested array (e.g. Shared Counts `shared_counts`).
	 *
	 * @param mixed $data
	 */
	private static function sum_array_values($data): int
	{
		if (! is_array($data)) {
			return 0;
		}

		$sum = 0;
		foreach ($data as $v) {
			if (is_array($v)) {
				$sum += self::sum_array_values($v);
			} else {
				$sum += self::coerce_positive_int($v);
			}
		}

		return $sum;
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private static function count_from_sharethis_response(array $data): int
	{
		$candidates = [];

		foreach (['total', 'all'] as $key) {
			if (isset($data[ $key ])) {
				$candidates[] = self::coerce_positive_int($data[ $key ]);
			}
		}

		foreach (['clicks', 'shares'] as $bucket) {
			if (! isset($data[ $bucket ]) || ! is_array($data[ $bucket ])) {
				continue;
			}
			if (isset($data[ $bucket ]['all'])) {
				$candidates[] = self::coerce_positive_int($data[ $bucket ]['all']);
			}
		}

		return max($candidates ?: [0]);
	}

	private static function sharethis_count_for_url(string $url, bool $legacy_widget): int
	{
		$url = esc_url_raw($url);
		if ($url === '') {
			return 0;
		}

		$endpoint = add_query_arg(
			array_filter(
				[
					'wd'  => $legacy_widget ? 'true' : null,
					'url' => $url,
				],
				static function ($value): bool {
					return $value !== null;
				}
			),
			'https://count-server.sharethis.com/v2.0/get_counts'
		);

		$response = wp_remote_get(
			$endpoint,
			[
				'timeout'     => 8,
				'redirection' => 2,
				'user-agent'  => 'Sk Share Counter/' . SKSHCO_VERSION . '; ' . home_url('/'),
			]
		);

		if (is_wp_error($response)) {
			return 0;
		}

		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code < 200 || $code >= 300) {
			return 0;
		}

		$data = json_decode((string) wp_remote_retrieve_body($response), true);
		if (! is_array($data)) {
			return 0;
		}

		return self::count_from_sharethis_response($data);
	}

	/**
	 * @return string[]
	 */
	private static function sharethis_url_candidates(string $permalink, int $post_id, array $settings): array
	{
		$urls = [$permalink];

		$saved_url = get_post_meta($post_id, Post_Meta::META_LEGACY_URL, true);
		if (is_string($saved_url) && $saved_url !== '') {
			$urls[] = $saved_url;
		}

		$old_base = isset($settings['legacy_sharethis_base_url']) ? esc_url_raw((string) $settings['legacy_sharethis_base_url']) : '';
		if ($old_base !== '') {
			$path = wp_parse_url($permalink, PHP_URL_PATH);
			$query = wp_parse_url($permalink, PHP_URL_QUERY);
			if (is_string($path) && $path !== '') {
				$rebuilt = untrailingslashit($old_base) . '/' . ltrim($path, '/');
				if (is_string($query) && $query !== '') {
					$rebuilt .= '?' . $query;
				}
				$urls[] = $rebuilt;
			}
		}

		$expanded = [];
		foreach ($urls as $url) {
			if (! is_string($url) || $url === '') {
				continue;
			}
			$expanded[] = $url;
			$expanded[] = trailingslashit($url);
			$expanded[] = untrailingslashit($url);
		}

		$filtered = apply_filters('skshco_legacy_sharethis_urls', $expanded, $post_id);
		$filtered = is_array($filtered) ? $filtered : $expanded;

		$clean = [];
		foreach ($filtered as $url) {
			if (! is_string($url)) {
				continue;
			}
			$url = esc_url_raw($url);
			if ($url !== '' && ! in_array($url, $clean, true)) {
				$clean[] = $url;
			}
		}

		return $clean;
	}

	private static function detect_sharethis(int $post_id): int
	{
		$settings = Settings::get();
		if (empty($settings['legacy_sharethis_api'])) {
			return 0;
		}

		$permalink = get_permalink($post_id);
		if (! is_string($permalink) || $permalink === '') {
			return 0;
		}

		$urls = self::sharethis_url_candidates($permalink, $post_id, $settings);

		$best = 0;
		foreach ($urls as $url) {
			$best = max($best, self::sharethis_count_for_url($url, ! empty($settings['legacy_sharethis_wd'])));
		}

		return $best;
	}

	/**
	 * Best legacy total for a post (max of known meta keys + Shared Counts array + custom keys).
	 */
	public static function detect(int $post_id): int
	{
		if ($post_id <= 0) {
			return 0;
		}

		$settings = Settings::get();
		$extra    = isset($settings['legacy_meta_keys']) ? (string) $settings['legacy_meta_keys'] : '';
		$lines    = array_filter(array_map('trim', explode("\n", $extra)));

		$keys = array_unique(array_merge($lines, self::default_meta_keys()));
		$keys = apply_filters('skshco_legacy_share_meta_keys', $keys, $post_id);

		$best = 0;
		foreach ($keys as $key) {
			$key = sanitize_key($key);
			if ($key === '') {
				continue;
			}
			$val = get_post_meta($post_id, $key, true);
			if (is_string($val)) {
				$un = maybe_unserialize($val);
				if (is_array($un)) {
					$val = $un;
				}
			}
			if (is_array($val)) {
				$best = max($best, self::sum_array_values($val));
			} else {
				$best = max($best, self::coerce_positive_int($val));
			}
		}

		// Shared Counts per-service meta (often used alongside or instead of total).
		$shared = get_post_meta($post_id, 'shared_counts', true);
		if (is_array($shared)) {
			$best = max($best, self::sum_array_values($shared));
		}

		$best = max($best, self::detect_sharethis($post_id));

		return (int) apply_filters('skshco_legacy_share_count_detected', $best, $post_id);
	}

	public static function template_auto_recover(): void
	{
		if (is_admin() || wp_doing_ajax()) {
			return;
		}

		if (! is_singular()) {
			return;
		}

		$post = get_queried_object();
		if (! $post instanceof \WP_Post || $post->post_status !== 'publish') {
			return;
		}

		$post_id = (int) $post->ID;
		$types   = apply_filters('skshco_share_metabox_post_types', ['post', 'page']);
		if (! in_array($post->post_type, $types, true)) {
			return;
		}

		$settings = Settings::get();
		if (empty($settings['legacy_auto_recover'])) {
			return;
		}

		if (metadata_exists('post', $post_id, Post_Meta::META_RECOVERED_LEGACY) && (int) get_post_meta($post_id, Post_Meta::META_RECOVERED_LEGACY, true) > 0) {
			return;
		}

		$detected = self::detect($post_id);
		update_post_meta($post_id, Post_Meta::META_RECOVERED_LEGACY, $detected);
	}

	public static function handle_migrate_old_prefix(): void
	{
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to run this action.', 'sk-share-counter'));
		}

		check_admin_referer('skshco_migrate_old_prefix');

		$count = self::migrate_old_keys_all_published();

		$url = admin_url('options-general.php?page=skshco');
		wp_safe_redirect(
			add_query_arg(
				[
					'skshco_legacy_migrate'      => $count,
					'skshco_legacy_migrate_notice' => wp_create_nonce('skshco_legacy_migrate_notice'),
				],
				$url
			)
		);
		exit;
	}

	public static function handle_bulk_import(): void
	{
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('You do not have permission to run this action.', 'sk-share-counter'));
		}

		check_admin_referer('skshco_import_legacy');

		self::migrate_old_keys_all_published();
		$with_data = self::import_all_published();

		$url = admin_url('options-general.php?page=skshco');
		wp_safe_redirect(
			add_query_arg(
				[
					'skshco_legacy_import'        => $with_data,
					'skshco_legacy_import_notice' => wp_create_nonce('skshco_legacy_import_notice'),
				],
				$url
			)
		);
		exit;
	}

	/**
	 * Copy each old-prefix meta key to its new-prefix equivalent for all published posts.
	 *
	 * @return int Number of posts that had at least one old meta key.
	 */
	public static function migrate_old_keys_all_published(): int
	{
		$post_types = apply_filters(
			'skshco_legacy_import_post_types',
			apply_filters('skshco_share_metabox_post_types', ['post', 'page'])
		);

		$query = new \WP_Query(
			[
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			]
		);

		$found = 0;
		$map   = self::old_prefix_map();

		foreach ($query->posts as $post_id) {
			$post_id = (int) $post_id;
			$any     = false;

			foreach ($map as $old_key => $new_key) {
				$old_val = get_post_meta($post_id, $old_key, true);
				if ($old_val === '' || $old_val === null) {
					continue;
				}
				$new_val = get_post_meta($post_id, $new_key, true);
				if ($new_val !== '' && $new_val !== null) {
					continue;
				}
				update_post_meta($post_id, $new_key, $old_val);
				$any = true;
			}

			if ($any) {
				++$found;
			}
		}

		return $found;
	}

	/**
	 * Writes `_skshco_recovered_legacy_total` for every published post. Returns count of posts where detected &gt; 0.
	 */
	public static function import_all_published(): int
	{
		$post_types = apply_filters(
			'skshco_legacy_import_post_types',
			apply_filters('skshco_share_metabox_post_types', ['post', 'page'])
		);

		$query = new \WP_Query(
			[
				'post_type'              => $post_types,
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			]
		);

		$with_positive = 0;
		foreach ($query->posts as $post_id) {
			$post_id = (int) $post_id;
			$detected = self::detect($post_id);
			update_post_meta($post_id, Post_Meta::META_RECOVERED_LEGACY, $detected);
			if ($detected > 0) {
				++$with_positive;
			}
		}

		return $with_positive;
	}
}
