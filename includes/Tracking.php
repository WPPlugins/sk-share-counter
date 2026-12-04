<?php
/**
 * Records page views, share-button clicks, and provides live cache-safe count sync.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Tracking
{
	private static ?Tracking $instance = null;

	public static function instance(): Tracking
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function register(): void
	{
		add_action('wp_ajax_skshco_record_view', [$this, 'ajax_record_view']);
		add_action('wp_ajax_nopriv_skshco_record_view', [$this, 'ajax_record_view']);

		add_action('wp_ajax_skshco_record_share', [$this, 'ajax_record_share']);
		add_action('wp_ajax_nopriv_skshco_record_share', [$this, 'ajax_record_share']);

		add_action('wp_ajax_skshco_get_count', [$this, 'ajax_get_count']);
		add_action('wp_ajax_nopriv_skshco_get_count', [$this, 'ajax_get_count']);
	}

	/**
	 * @return string[]
	 */
	private function tracked_post_types(): array
	{
		return apply_filters('skshco_share_metabox_post_types', ['post', 'page']);
	}

	private function is_probable_bot(): bool
	{
		$user_agent = isset($_SERVER['HTTP_USER_AGENT'])
			? sanitize_text_field(wp_unslash((string) $_SERVER['HTTP_USER_AGENT']))
			: '';

		if ($user_agent === '') {
			return true;
		}

		$ua = strtolower($user_agent);
		$needles = [
			'bot', 'crawl', 'spider', 'slurp', 'facebookexternalhit',
			'mediapartners-google', 'google-read-aloud', 'bingpreview',
			'yandex', 'baiduspider', 'duckduck', 'ahrefs', 'semrush',
		];

		foreach ($needles as $n) {
			if (strpos($ua, $n) !== false) {
				return true;
			}
		}

		return false;
	}

	private function send_nocache_headers(): void
	{
		if (function_exists('nocache_headers')) {
			nocache_headers();
		}
		if (! headers_sent()) {
			header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			header('X-LiteSpeed-Cache-Control: no-cache');
		}
	}

	private function validate_published_post(int $post_id): ?\WP_Post
	{
		if ($post_id <= 0) {
			return null;
		}

		$post = get_post($post_id);
		if (! $post instanceof \WP_Post || $post->post_status !== 'publish') {
			return null;
		}

		if (! in_array($post->post_type, $this->tracked_post_types(), true)) {
			return null;
		}

		return $post;
	}

	/**
	 * Atomically increment a numeric post meta key without race conditions or duplicate rows,
	 * and invalidate WordPress object cache for post_meta so immediate reads are consistent.
	 */
	private function atomic_increment_meta(int $post_id, string $meta_key): void
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = CAST(COALESCE(NULLIF(meta_value, ''), '0') AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
				$post_id,
				$meta_key
			)
		);

		if ((int) $updated === 0) {
			$lock_name = 'skshco_' . md5($post_id . '|' . $meta_key);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$got_lock = (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock_name));

			if ($got_lock !== 1) {
				// Could not take the advisory lock within 2s. Retry the plain
				// UPDATE instead of inserting: a concurrent worker may be
				// creating the row right now, and a blind INSERT would leave
				// duplicate meta rows behind (double count on one view).
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->postmeta} SET meta_value = CAST(COALESCE(NULLIF(meta_value, ''), '0') AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
						$post_id,
						$meta_key
					)
				);
				wp_cache_delete($post_id, 'post_meta');

				return;
			}

			try {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1",
						$post_id,
						$meta_key
					)
				);

				if ($exists === null) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query(
						$wpdb->prepare(
							"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES (%d, %s, %s)",
							$post_id,
							$meta_key,
							'1'
						)
					);
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$wpdb->postmeta} SET meta_value = CAST(COALESCE(NULLIF(meta_value, ''), '0') AS UNSIGNED) + 1 WHERE post_id = %d AND meta_key = %s",
							$post_id,
							$meta_key
						)
					);
				}
			} finally {
				if ($got_lock === 1) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock_name));
				}
			}
		} elseif ((int) $updated > 1) {
			// Heal any pre-existing duplicate meta_key rows from earlier non-atomic writes.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, CAST(COALESCE(NULLIF(meta_value, ''), '0') AS UNSIGNED) AS val FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC",
					$post_id,
					$meta_key
				)
			);

			if (is_array($rows) && count($rows) > 1) {
				$keep_id = (int) $rows[0]->meta_id;
				$max_val = 0;
				foreach ($rows as $row) {
					$max_val = max($max_val, (int) $row->val);
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_id = %d",
						(string) $max_val,
						$keep_id
					)
				);

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND meta_id <> %d",
						$post_id,
						$meta_key,
						$keep_id
					)
				);
			}
		}

		wp_cache_delete($post_id, 'post_meta');
	}

	/**
	 * Deprecated in 1.5.2. View recording is handled asynchronously via AJAX.
	 *
	 * @deprecated 1.5.2
	 */
	public function maybe_record_page_view(): void
	{
		// No-op to prevent synchronous DB writes and cache bypass.
	}

	public function ajax_record_view(): void
	{
		$this->send_nocache_headers();

		$post_id = isset($_POST['post_id']) ? absint((string) wp_unslash($_POST['post_id'])) : 0;
		if ($post_id <= 0) {
			wp_send_json_error(['message' => 'bad_post'], 400);
		}

		check_ajax_referer('skshco_tracking_' . $post_id, 'nonce');

		if ($this->is_probable_bot()) {
			wp_send_json_error(['message' => 'bot'], 403);
		}

		if ($this->validate_published_post($post_id) === null) {
			wp_send_json_error(['message' => 'not_found'], 404);
		}

		if (is_user_logged_in() && current_user_can('edit_post', $post_id)) {
			wp_send_json_error(['message' => 'author_skip'], 200);
		}

		$this->atomic_increment_meta($post_id, Post_Meta::META_VIEWS);

		$count = Share_Count::compute($post_id);

		wp_send_json_success([
			'count'          => $count,
			'formattedCount' => Share_Count::format($count),
			'nonce'          => wp_create_nonce('skshco_tracking_' . $post_id),
		]);
	}

	public function ajax_record_share(): void
	{
		$this->send_nocache_headers();

		$post_id = isset($_POST['post_id']) ? absint((string) wp_unslash($_POST['post_id'])) : 0;

		if ($post_id <= 0) {
			wp_send_json_error(['message' => 'bad_post'], 400);
		}

		check_ajax_referer('skshco_tracking_' . $post_id, 'nonce');

		if ($this->validate_published_post($post_id) === null) {
			wp_send_json_error(['message' => 'not_found'], 404);
		}

		$network = isset($_POST['network']) ? sanitize_key((string) wp_unslash($_POST['network'])) : '';
		if ($network === '' || ! isset(Networks::definitions()[ $network ])) {
			wp_send_json_error(['message' => 'network'], 400);
		}

		$this->atomic_increment_meta($post_id, Post_Meta::META_SHARE_CLICKS);

		$count = Share_Count::compute($post_id);

		wp_send_json_success(
			[
				'count'          => $count,
				'formattedCount' => Share_Count::format($count),
				'nonce'          => wp_create_nonce('skshco_tracking_' . $post_id),
			]
		);
	}

	/**
	 * Read-only endpoint that syncs cached HTML pages with the live database share count
	 * and provides a fresh tracking nonce when full-page cache outlives WordPress nonce TTL.
	 */
	public function ajax_get_count(): void
	{
		$this->send_nocache_headers();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only endpoint for full-page cached posts; performs no state mutations.
		$post_id = isset($_GET['post_id']) ? absint((string) wp_unslash($_GET['post_id'])) : 0;
		if ($this->validate_published_post($post_id) === null) {
			wp_send_json_error(['message' => 'not_found'], 404);
		}

		$count = Share_Count::compute($post_id);

		wp_send_json_success(
			[
				'count'          => $count,
				'formattedCount' => Share_Count::format($count),
				'nonce'          => wp_create_nonce('skshco_tracking_' . $post_id),
			]
		);
	}
}
