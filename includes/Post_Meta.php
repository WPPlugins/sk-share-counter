<?php
/**
 * Post editor: share base count and multiplier (shared display count).
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Post_Meta
{
	public const META_BASE             = '_skshco_share_base';
	public const META_MULTIPLIER     = '_skshco_share_multiplier';
	public const META_VIEWS            = '_skshco_tracked_views';
	public const META_SHARE_CLICKS     = '_skshco_share_clicks';
	public const META_RECOVERED_LEGACY = '_skshco_recovered_legacy_total';
	public const META_LEGACY_URL       = '_skshco_legacy_sharethis_url';

	private static ?Post_Meta $instance = null;

	public static function instance(): Post_Meta
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function register(): void
	{
		add_action('add_meta_boxes', [$this, 'add_meta_box']);
		add_action('save_post', [$this, 'save_post'], 10, 2);
		add_action('init', [$this, 'register_post_meta']);
	}

	public function register_post_meta(): void
	{
		$types = apply_filters('skshco_share_metabox_post_types', ['post', 'page']);

		foreach ($types as $post_type) {
			register_post_meta(
				$post_type,
				self::META_BASE,
				[
					'type'              => 'integer',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'absint',
					'auth_callback'     => static function (bool $allowed, string $meta_key, int $object_id): bool {
						return current_user_can('edit_post', $object_id);
					},
				]
			);
			register_post_meta(
				$post_type,
				self::META_MULTIPLIER,
				[
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => static function (bool $allowed, string $meta_key, int $object_id): bool {
						return current_user_can('edit_post', $object_id);
					},
				]
			);
			register_post_meta(
				$post_type,
				self::META_LEGACY_URL,
				[
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'esc_url_raw',
					'auth_callback'     => static function (bool $allowed, string $meta_key, int $object_id): bool {
						return current_user_can('edit_post', $object_id);
					},
				]
			);
		}
	}

	public function add_meta_box(): void
	{
		$screens = apply_filters('skshco_share_metabox_post_types', ['post', 'page']);

		foreach ($screens as $screen) {
			add_meta_box(
				'skshco_share_multiplier',
				__('Share counter', 'sk-share-counter'),
				[$this, 'render_meta_box'],
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * @param \WP_Post $post
	 */
	public function render_meta_box($post): void
	{
		wp_nonce_field('skshco_save_share_meta', 'skshco_share_meta_nonce');

		$base       = get_post_meta($post->ID, self::META_BASE, true);
		$base       = $base !== '' && $base !== null ? (int) $base : 0;
		$multiplier = get_post_meta($post->ID, self::META_MULTIPLIER, true);
		$multiplier = $multiplier !== '' && $multiplier !== null ? (float) $multiplier : 1.0;

		$display = Share_Count::compute((int) $post->ID);
		$views   = get_post_meta($post->ID, self::META_VIEWS, true);
		$views   = $views !== '' && $views !== null ? (int) $views : 0;
		$clicks  = get_post_meta($post->ID, self::META_SHARE_CLICKS, true);
		$clicks  = $clicks !== '' && $clicks !== null ? (int) $clicks : 0;
		$legacy  = metadata_exists('post', $post->ID, self::META_RECOVERED_LEGACY)
			? (int) get_post_meta($post->ID, self::META_RECOVERED_LEGACY, true)
			: 0;
		$legacy_url = get_post_meta($post->ID, self::META_LEGACY_URL, true);
		$legacy_url = is_string($legacy_url) ? $legacy_url : '';
		?>
		<p class="description">
			<?php
			printf(
				/* translators: 1: view count, 2: share click count */
				esc_html__('Tracked on the front end: %1$s views (once per visitor per day), %2$s share-button clicks.', 'sk-share-counter'),
				esc_html((string) $views),
				esc_html((string) $clicks)
			);
			?>
		</p>
		<p class="description">
			<?php
			if (metadata_exists('post', $post->ID, self::META_RECOVERED_LEGACY)) {
				printf(
					/* translators: %s: recovered legacy integer */
					esc_html__('Recovered legacy total (from old plugin meta): %s', 'sk-share-counter'),
					esc_html((string) $legacy)
				);
			} else {
				esc_html_e('No legacy import yet for this post. Use Settings → Sk Share Counter → bulk import or enable auto-import on first visit.', 'sk-share-counter');
			}
			?>
		</p>
		<p>
			<label for="skshco_share_base"><strong><?php esc_html_e('Base share count', 'sk-share-counter'); ?></strong></label><br />
			<input type="number" min="0" step="1" id="skshco_share_base" name="skshco_share_base" value="<?php echo esc_attr((string) $base); ?>" class="widefat" />
		</p>
		<p>
			<label for="skshco_share_multiplier"><strong><?php esc_html_e('Multiplier', 'sk-share-counter'); ?></strong></label><br />
			<input type="number" min="0" step="0.01" id="skshco_share_multiplier" name="skshco_share_multiplier" value="<?php echo esc_attr((string) $multiplier); ?>" class="widefat" />
		</p>
		<p>
			<label for="skshco_legacy_sharethis_url"><strong><?php esc_html_e('Old Post URL', 'sk-share-counter'); ?></strong></label><br />
			<input type="url" id="skshco_legacy_sharethis_url" name="skshco_legacy_sharethis_url" value="<?php echo esc_attr($legacy_url); ?>" class="widefat" placeholder="https://oldsite.example.com/old-post-url/" />
		</p>
		<p class="description">
			<?php esc_html_e('Optional. Paste the exact old URL if ShareThis counts were stored under a different domain or permalink.', 'sk-share-counter'); ?>
		</p>
		<p class="description">
			<?php
			printf(
				/* translators: %s: computed integer */
				esc_html__('Displayed total: %s — larger of (base + views + clicks + recovered legacy) × post multiplier × global factor, and this post\'s built-in floor of 6-17.', 'sk-share-counter'),
				esc_html(Share_Count::format($display))
			);
			?>
		</p>
		<?php
	}

	/**
	 * @param int      $post_id
	 * @param \WP_Post $post
	 */
	public function save_post($post_id, $post): void
	{
		if (! isset($_POST['skshco_share_meta_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash((string) $_POST['skshco_share_meta_nonce'])), 'skshco_save_share_meta')) {
			return;
		}

		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
			return;
		}

		if (! isset($post->post_type) || ! is_string($post->post_type)) {
			return;
		}

		if (! current_user_can('edit_post', $post_id)) {
			return;
		}

		$base = isset($_POST['skshco_share_base']) ? absint(sanitize_text_field(wp_unslash((string) $_POST['skshco_share_base']))) : 0;

		$multiplier = isset($_POST['skshco_share_multiplier'])
			? sanitize_text_field(wp_unslash((string) $_POST['skshco_share_multiplier']))
			: '';
		$multiplier = ($multiplier === '' || ! is_numeric($multiplier)) ? 1.0 : (float) $multiplier;
		if ($multiplier < 0) {
			$multiplier = 0.0;
		}

		update_post_meta($post_id, self::META_BASE, $base);
		update_post_meta($post_id, self::META_MULTIPLIER, $multiplier);

		$legacy_url = isset($_POST['skshco_legacy_sharethis_url']) ? esc_url_raw((string) wp_unslash($_POST['skshco_legacy_sharethis_url'])) : '';
		if ($legacy_url === '') {
			delete_post_meta($post_id, self::META_LEGACY_URL);
		} else {
			update_post_meta($post_id, self::META_LEGACY_URL, $legacy_url);
		}
	}
}
