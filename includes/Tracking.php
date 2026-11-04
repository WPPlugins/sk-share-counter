<?php
/**
 * Records page views and share-button clicks for the live counter.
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
		$post_id = isset($_POST['post_id']) ? absint((string) wp_unslash($_POST['post_id'])) : 0;
		if ($post_id <= 0) {
			wp_send_json_error(['message' => 'bad_post'], 400);
		}

		check_ajax_referer('skshco_tracking_' . $post_id, 'nonce');

		if ($this->is_probable_bot()) {
			wp_send_json_error(['message' => 'bot'], 403);
		}

		if (is_user_logged_in() && current_user_can('edit_post', $post_id)) {
			wp_send_json_error(['message' => 'author_skip'], 200);
		}

		$views = (int) get_post_meta($post_id, Post_Meta::META_VIEWS, true);
		update_post_meta($post_id, Post_Meta::META_VIEWS, $views + 1);

		$count = Share_Count::compute($post_id);

		wp_send_json_success([
			'count'          => $count,
			'formattedCount' => Share_Count::format($count),
		]);
	}

	public function ajax_record_share(): void
	{
		$post_id = isset($_POST['post_id']) ? absint((string) wp_unslash($_POST['post_id'])) : 0;

		if ($post_id <= 0) {
			wp_send_json_error(['message' => 'bad_post'], 400);
		}

		check_ajax_referer('skshco_tracking_' . $post_id, 'nonce');

		$post = get_post($post_id);
		if (! $post instanceof \WP_Post || $post->post_status !== 'publish') {
			wp_send_json_error(['message' => 'not_found'], 404);
		}

		if (! in_array($post->post_type, $this->tracked_post_types(), true)) {
			wp_send_json_error(['message' => 'type'], 400);
		}

		$network = isset($_POST['network']) ? sanitize_key((string) wp_unslash($_POST['network'])) : '';
		if ($network === '' || ! isset(Networks::definitions()[ $network ])) {
			wp_send_json_error(['message' => 'network'], 400);
		}

		$clicks = (int) get_post_meta($post_id, Post_Meta::META_SHARE_CLICKS, true);
		update_post_meta($post_id, Post_Meta::META_SHARE_CLICKS, $clicks + 1);

		$count = Share_Count::compute($post_id);

		wp_send_json_success(
			[
				'count'          => $count,
				'formattedCount' => Share_Count::format($count),
			]
		);
	}
}
