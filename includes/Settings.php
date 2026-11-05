<?php
/**
 * Admin settings page and option registration.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Settings
{
	private const OPTION = 'skshco_settings';

	private static ?Settings $instance = null;

	public static function instance(): Settings
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function register(): void
	{
		add_action('admin_menu', [$this, 'add_menu']);
		add_action('admin_init', [$this, 'register_settings']);
		add_action('admin_enqueue_scripts', [$this, 'enqueue_admin']);
	}

	public function add_menu(): void
	{
		add_options_page(
			__('Sk Share Counter', 'sk-share-counter'),
			__('Sk Share Counter', 'sk-share-counter'),
			'manage_options',
			'skshco',
			[$this, 'render_page']
		);
	}

	public function register_settings(): void
	{
		register_setting(
			'skshco_settings_group',
			self::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [$this, 'sanitize'],
				'default'           => self::defaults(),
			]
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults(): array
	{
		$order = Networks::default_order();

		return [
			'placement'          => 'vertical_left',
			'desktop_placement'  => 'vertical_left',
			'mobile_placement'   => 'horizontal_sticky_mobile',
			'button_size'        => 'medium',
			'button_shape'       => 'rounded',
			'color_theme'        => 'official',
			'custom_color'       => '#1877F2',
			'global_multiplier'  => 1.0,
			'display_on'         => ['post'],
			'network_order'      => $order,
			'enabled_networks'   => array_slice($order, 0, 4),
			'facebook_app_id'     => '',
			'legacy_auto_recover' => false,
			'legacy_sharethis_api' => false,
			'legacy_sharethis_wd'  => false,
			'legacy_sharethis_base_url' => '',
			'legacy_meta_keys'    => '',
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get(): array
	{
		$stored = get_option(self::OPTION, []);
		$out    = wp_parse_args(is_array($stored) ? $stored : [], self::defaults());

		if (is_array($stored) && array_key_exists('placement', $stored)) {
			if (! array_key_exists('desktop_placement', $stored)) {
				$out['desktop_placement'] = $out['placement'];
			}
			if (! array_key_exists('mobile_placement', $stored)) {
				$out['mobile_placement'] = $out['placement'];
			}
		}

		// Backward compatibility: cleanly map legacy dual placements to single placements
		if ($out['desktop_placement'] === 'dual_left') {
			$out['desktop_placement'] = 'vertical_left';
		} elseif ($out['desktop_placement'] === 'dual_right') {
			$out['desktop_placement'] = 'vertical_right';
		}
		if ($out['mobile_placement'] === 'dual_left' || $out['mobile_placement'] === 'dual_right') {
			$out['mobile_placement'] = 'horizontal_sticky_mobile';
		}

		if (! is_numeric($out['global_multiplier'])) {
			$out['global_multiplier'] = self::defaults()['global_multiplier'];
		}
		$out['global_multiplier'] = max(0.0, (float) $out['global_multiplier']);

		return $out;
	}

	/**
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>
	 */
	public function sanitize($input): array
	{
		$defaults = self::defaults();
		$input    = is_array($input) ? $input : [];

		$placements = ['vertical_left', 'vertical_right', 'horizontal_post', 'horizontal_sticky_mobile'];

		$placement = isset($input['placement']) ? sanitize_key((string) $input['placement']) : $defaults['placement'];
		if ($placement === 'dual_left') {
			$placement = 'vertical_left';
		} elseif ($placement === 'dual_right') {
			$placement = 'vertical_right';
		}
		if (! in_array($placement, $placements, true)) {
			$placement = $defaults['placement'];
		}

		$desktop_placement = isset($input['desktop_placement']) ? sanitize_key((string) $input['desktop_placement']) : $placement;
		if ($desktop_placement === 'dual_left') {
			$desktop_placement = 'vertical_left';
		} elseif ($desktop_placement === 'dual_right') {
			$desktop_placement = 'vertical_right';
		}
		if (! in_array($desktop_placement, $placements, true)) {
			$desktop_placement = $placement;
		}

		$mobile_placement = isset($input['mobile_placement']) ? sanitize_key((string) $input['mobile_placement']) : $placement;
		if ($mobile_placement === 'dual_left' || $mobile_placement === 'dual_right') {
			$mobile_placement = 'horizontal_sticky_mobile';
		}
		if (! in_array($mobile_placement, $placements, true)) {
			$mobile_placement = $placement;
		}

		$button_size = isset($input['button_size']) ? sanitize_key((string) $input['button_size']) : $defaults['button_size'];
		if (! in_array($button_size, ['small', 'medium', 'large'], true)) {
			$button_size = $defaults['button_size'];
		}

		$button_shape = isset($input['button_shape']) ? sanitize_key((string) $input['button_shape']) : $defaults['button_shape'];
		if (! in_array($button_shape, ['square', 'rounded', 'circle', 'rectangle'], true)) {
			$button_shape = $defaults['button_shape'];
		}

		$global_multiplier = isset($input['global_multiplier']) ? (float) $input['global_multiplier'] : $defaults['global_multiplier'];
		if ($global_multiplier < 0) {
			$global_multiplier = 0.0;
		}

		$display_contexts = ['home', 'post', 'page', 'archive', 'author'];
		$display_on_input = isset($input['display_on']) ? $input['display_on'] : [];
		$display_on = [];
		if (is_array($display_on_input)) {
			foreach ($display_on_input as $context) {
				$context = sanitize_key((string) $context);
				if (in_array($context, $display_contexts, true) && ! in_array($context, $display_on, true)) {
					$display_on[] = $context;
				}
			}
		}
		if ($display_on === []) {
			$display_on = (array) $defaults['display_on'];
		}

		$color_theme = isset($input['color_theme']) ? sanitize_key((string) $input['color_theme']) : $defaults['color_theme'];
		if (! in_array($color_theme, ['official', 'custom'], true)) {
			$color_theme = $defaults['color_theme'];
		}

		$custom_color = isset($input['custom_color']) ? sanitize_hex_color((string) $input['custom_color']) : '';
		if (! $custom_color) {
			$custom_color = (string) $defaults['custom_color'];
		}

		$defs       = Networks::definitions();
		$order_raw  = isset($input['network_order']) ? $input['network_order'] : [];
		$order_list = [];

		if (is_array($order_raw)) {
			foreach ($order_raw as $slug) {
				$slug = sanitize_key((string) $slug);
				if (isset($defs[ $slug ]) && ! in_array($slug, $order_list, true)) {
					$order_list[] = $slug;
				}
			}
		}

		foreach (array_keys($defs) as $slug) {
			if (! in_array($slug, $order_list, true)) {
				$order_list[] = $slug;
			}
		}

		$enabled_raw   = isset($input['enabled_networks']) ? $input['enabled_networks'] : [];
		$enabled_order = [];

		if (is_array($enabled_raw)) {
			foreach ($enabled_raw as $slug) {
				$slug = sanitize_key((string) $slug);
				if (isset($defs[ $slug ]) && ! in_array($slug, $enabled_order, true)) {
					$enabled_order[] = $slug;
				}
			}
		}

		$facebook_app_id = isset($input['facebook_app_id']) ? sanitize_text_field((string) $input['facebook_app_id']) : '';

		$legacy_auto_recover = ! empty($input['legacy_auto_recover']);
		$legacy_sharethis_api = ! empty($input['legacy_sharethis_api']);
		$legacy_sharethis_wd  = ! empty($input['legacy_sharethis_wd']);
		$legacy_sharethis_base_url = isset($input['legacy_sharethis_base_url']) ? esc_url_raw((string) $input['legacy_sharethis_base_url']) : '';
		$legacy_meta_keys    = isset($input['legacy_meta_keys']) ? sanitize_textarea_field((string) $input['legacy_meta_keys']) : '';

		return [
			'placement'           => $desktop_placement,
			'desktop_placement'   => $desktop_placement,
			'mobile_placement'    => $mobile_placement,
			'button_size'         => $button_size,
			'button_shape'        => $button_shape,
			'color_theme'         => $color_theme,
			'custom_color'        => $custom_color,
			'global_multiplier'   => $global_multiplier,
			'display_on'          => $display_on,
			'network_order'       => $order_list,
			'enabled_networks'    => $enabled_order,
			'facebook_app_id'     => $facebook_app_id,
			'legacy_auto_recover' => $legacy_auto_recover,
			'legacy_sharethis_api' => $legacy_sharethis_api,
			'legacy_sharethis_wd'  => $legacy_sharethis_wd,
			'legacy_sharethis_base_url' => $legacy_sharethis_base_url,
			'legacy_meta_keys'    => $legacy_meta_keys,
		];
	}

	public function enqueue_admin(string $hook_suffix): void
	{
		if ($hook_suffix !== 'settings_page_skshco') {
			return;
		}

		wp_enqueue_style('wp-color-picker');
		wp_enqueue_script('wp-color-picker');

		wp_enqueue_style(
			'skshco-admin',
			SKSHCO_PLUGIN_URL . 'assets/css/admin.css',
			['wp-color-picker'],
			SKSHCO_VERSION
		);

		wp_enqueue_script('jquery-ui-sortable');

		wp_enqueue_style(
			'skshco-frontend',
			SKSHCO_PLUGIN_URL . 'assets/css/frontend.css',
			[],
			SKSHCO_VERSION
		);

		wp_enqueue_script(
			'skshco-admin-settings',
			SKSHCO_PLUGIN_URL . 'assets/js/admin-settings.js',
			['jquery', 'jquery-ui-sortable', 'wp-color-picker'],
			SKSHCO_VERSION,
			true
		);

		wp_localize_script(
			'skshco-admin-settings',
			'skshcoAdminPreview',
			[
				'hintHorizontal' => __('Scroll preview: sticky bar floats at the bottom of the screen.', 'sk-share-counter'),
				'hintVertical'   => __('Floating sidebar: fixed to the side of the screen on the live site.', 'sk-share-counter'),
				'hintDual'       => __('Dual layout: floating sidebar on the side + sticky bar along the bottom.', 'sk-share-counter'),
			]
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function preview_bar_inner_markup(array $settings): string
	{
		$preview_slugs = ['facebook', 'x', 'linkedin', 'whatsapp'];
		$defs_preview  = Networks::definitions();

		ob_start();
		?>
		<div class="skshco-share-bar__inner">
			<div class="skshco-share-count" aria-hidden="true">
				<span class="skshco-share-count__label"><?php esc_html_e('Shares', 'sk-share-counter'); ?></span>
				<span class="skshco-share-count__value">1.4K</span>
			</div>
			<ul class="skshco-share-buttons" role="presentation">
				<?php
				foreach ($preview_slugs as $slug) {
					if (! isset($defs_preview[ $slug ])) {
						continue;
					}
					$official = $defs_preview[ $slug ]['official_color'];
					$style    = $settings['color_theme'] === 'official'
						? sprintf('style="--skshco-btn-official:%s"', esc_attr($official))
						: '';
					?>
					<li class="skshco-share-buttons__item">
						<span
							class="skshco-share-btn skshco-share-btn--<?php echo esc_attr($slug); ?> skshco-preview-faux-btn"
							data-official-color="<?php echo esc_attr($official); ?>"
							<?php echo $settings['color_theme'] === 'official' ? $style : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						>
							<span class="skshco-share-btn__icon" aria-hidden="true"><?php echo Frontend::icon_svg_static($slug); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						</span>
					</li>
					<?php
				}
				?>
			</ul>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	private static function placement_diagram_svg(string $type): string
	{
		switch ($type) {
			case 'vertical_left':
				return '<svg viewBox="0 0 100 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="skshco-card-diagram">
					<rect width="100" height="64" rx="6" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="1.5"/>
					<rect x="2" y="2" width="96" height="10" rx="4" fill="#EDF2F7"/>
					<circle cx="8" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="14" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="20" cy="7" r="2" fill="#CBD5E1"/>
					<rect x="6" y="18" width="10" height="36" rx="3" fill="#2563EB"/>
					<rect x="22" y="20" width="55" height="4" rx="2" fill="#94A3B8"/>
					<rect x="22" y="28" width="68" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="22" y="34" width="60" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="22" y="40" width="45" height="3" rx="1.5" fill="#E2E8F0"/>
				</svg>';
			case 'vertical_right':
				return '<svg viewBox="0 0 100 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="skshco-card-diagram">
					<rect width="100" height="64" rx="6" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="1.5"/>
					<rect x="2" y="2" width="96" height="10" rx="4" fill="#EDF2F7"/>
					<circle cx="8" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="14" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="20" cy="7" r="2" fill="#CBD5E1"/>
					<rect x="84" y="18" width="10" height="36" rx="3" fill="#2563EB"/>
					<rect x="10" y="20" width="55" height="4" rx="2" fill="#94A3B8"/>
					<rect x="10" y="28" width="68" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="10" y="34" width="60" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="10" y="40" width="45" height="3" rx="1.5" fill="#E2E8F0"/>
				</svg>';
			case 'horizontal_post':
				return '<svg viewBox="0 0 100 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="skshco-card-diagram">
					<rect width="100" height="64" rx="6" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="1.5"/>
					<rect x="2" y="2" width="96" height="10" rx="4" fill="#EDF2F7"/>
					<circle cx="8" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="14" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="20" cy="7" r="2" fill="#CBD5E1"/>
					<rect x="10" y="18" width="60" height="4" rx="2" fill="#94A3B8"/>
					<rect x="10" y="26" width="80" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="10" y="32" width="70" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="10" y="38" width="50" height="3" rx="1.5" fill="#E2E8F0"/>
					<rect x="2" y="49" width="96" height="13" rx="2" fill="#2563EB"/>
				</svg>';
			case 'horizontal_sticky_mobile':
				return '<svg viewBox="0 0 100 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="skshco-card-diagram">
					<rect x="28" y="2" width="44" height="60" rx="5" fill="#F8FAFC" stroke="#94A3B8" stroke-width="1.5"/>
					<rect x="42" y="5" width="16" height="2" rx="1" fill="#CBD5E1"/>
					<rect x="33" y="14" width="25" height="3" rx="1.5" fill="#94A3B8"/>
					<rect x="33" y="21" width="34" height="2.5" rx="1" fill="#CBD5E1"/>
					<rect x="33" y="26" width="30" height="2.5" rx="1" fill="#CBD5E1"/>
					<rect x="33" y="31" width="20" height="2.5" rx="1" fill="#E2E8F0"/>
					<rect x="29" y="47" width="42" height="14" rx="2" fill="#2563EB"/>
				</svg>';
			case 'dual_left':
				return '<svg viewBox="0 0 100 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="skshco-card-diagram">
					<rect width="100" height="64" rx="6" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="1.5"/>
					<rect x="2" y="2" width="96" height="10" rx="4" fill="#EDF2F7"/>
					<circle cx="8" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="14" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="20" cy="7" r="2" fill="#CBD5E1"/>
					<rect x="6" y="16" width="9" height="28" rx="2" fill="#2563EB"/>
					<rect x="20" y="18" width="55" height="4" rx="2" fill="#94A3B8"/>
					<rect x="20" y="25" width="70" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="20" y="31" width="60" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="2" y="49" width="96" height="13" rx="2" fill="#2563EB"/>
				</svg>';
			case 'dual_right':
				return '<svg viewBox="0 0 100 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="skshco-card-diagram">
					<rect width="100" height="64" rx="6" fill="#F8FAFC" stroke="#E2E8F0" stroke-width="1.5"/>
					<rect x="2" y="2" width="96" height="10" rx="4" fill="#EDF2F7"/>
					<circle cx="8" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="14" cy="7" r="2" fill="#CBD5E1"/>
					<circle cx="20" cy="7" r="2" fill="#CBD5E1"/>
					<rect x="85" y="16" width="9" height="28" rx="2" fill="#2563EB"/>
					<rect x="10" y="18" width="55" height="4" rx="2" fill="#94A3B8"/>
					<rect x="10" y="25" width="70" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="10" y="31" width="60" height="3" rx="1.5" fill="#CBD5E1"/>
					<rect x="2" y="49" width="96" height="13" rx="2" fill="#2563EB"/>
				</svg>';
			default:
				return '';
		}
	}

	public function render_page(): void
	{
		if (! current_user_can('manage_options')) {
			return;
		}

		$settings          = self::get();
		$defs              = Networks::definitions();
		$placement         = $settings['desktop_placement'];
		$vertical_fixed    = in_array($placement, ['vertical_right', 'dual_right'], true) ? 'skshco-is-fixed-right' : 'skshco-is-fixed-left';
		$horizontal_sticky = ($placement === 'horizontal_sticky_mobile') ? ' skshco-sticky-mobile' : '';

		$placements_meta = [
			'vertical_left' => [
				'title' => __('Vertical Left Sidebar', 'sk-share-counter'),
				'desc'  => __('Dedicated outer column beside content. Auto-hides when scrolling near footer.', 'sk-share-counter'),
				'badge' => __('Recommended Desktop', 'sk-share-counter'),
			],
			'vertical_right' => [
				'title' => __('Vertical Right Sidebar', 'sk-share-counter'),
				'desc'  => __('Dedicated outer column on the right. Auto-hides when scrolling near footer.', 'sk-share-counter'),
			],
			'horizontal_post' => [
				'title' => __('Floating Bottom Bar', 'sk-share-counter'),
				'desc'  => __('Clean single-row strip pinned at bottom. Smoothly docks away near footer.', 'sk-share-counter'),
			],
			'horizontal_sticky_mobile' => [
				'title' => __('Sticky Bottom Bar (Mobile)', 'sk-share-counter'),
				'desc'  => __('Optimized for smartphones with safe-area padding and zero content obstruction.', 'sk-share-counter'),
				'badge' => __('Mobile Optimized', 'sk-share-counter'),
			],
		];
		?>
		<div class="wrap skshco-settings-wrap">
			<!-- Header Banner -->
			<div class="skshco-header">
				<div class="skshco-header-brand">
					<div class="skshco-header-icon" aria-hidden="true">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
							<circle cx="18" cy="5" r="3"></circle>
							<circle cx="6" cy="12" r="3"></circle>
							<circle cx="18" cy="19" r="3"></circle>
							<line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
							<line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
						</svg>
					</div>
					<div>
						<div class="skshco-header-title-row">
							<h1 class="skshco-header-title"><?php esc_html_e('Sk Share Counter', 'sk-share-counter'); ?></h1>
							<span class="skshco-version-badge">v<?php echo esc_html(SKSHCO_VERSION); ?></span>
						</div>
						<p class="skshco-header-subtitle"><?php esc_html_e('Lightweight floating social share counter with live multipliers, async tracking & cache friendliness.', 'sk-share-counter'); ?></p>
					</div>
				</div>
				<div class="skshco-header-actions">
					<button type="button" class="button button-primary skshco-top-save-btn">
						<span class="dashicons dashicons-saved"></span> <?php esc_html_e('Save Changes', 'sk-share-counter'); ?>
					</button>
				</div>
			</div>

			<?php
			$legacy_import_notice_nonce = isset($_GET['skshco_legacy_import_notice'])
				? sanitize_text_field(wp_unslash((string) $_GET['skshco_legacy_import_notice']))
				: '';
			if (wp_verify_nonce($legacy_import_notice_nonce, 'skshco_legacy_import_notice') && isset($_GET['skshco_legacy_import'])) {
				$legacy_import_count = sanitize_text_field(wp_unslash((string) $_GET['skshco_legacy_import']));
				$n = is_numeric($legacy_import_count) ? absint($legacy_import_count) : 0;
				echo '<div class="notice notice-success is-dismissible"><p>';
				if ($n === 0) {
					esc_html_e('Bulk import finished. No published posts had a positive legacy total in the enabled recovery sources.', 'sk-share-counter');
				} else {
					printf(
						/* translators: %s: number of posts */
						esc_html(_n(
							'Legacy totals written for %s post.',
							'Legacy totals written for %s posts.',
							$n,
							'sk-share-counter'
						)),
						esc_html(number_format_i18n($n))
					);
				}
				echo '</p></div>';
			}

			$legacy_migrate_notice_nonce = isset($_GET['skshco_legacy_migrate_notice'])
				? sanitize_text_field(wp_unslash((string) $_GET['skshco_legacy_migrate_notice']))
				: '';
			if (wp_verify_nonce($legacy_migrate_notice_nonce, 'skshco_legacy_migrate_notice') && isset($_GET['skshco_legacy_migrate'])) {
				$migrate_count = sanitize_text_field(wp_unslash((string) $_GET['skshco_legacy_migrate']));
				$m = is_numeric($migrate_count) ? absint($migrate_count) : 0;
				echo '<div class="notice notice-success is-dismissible"><p>';
				printf(
					/* translators: %s: number of posts */
					esc_html(_n(
						'Old prefix data migrated for %s post.',
						'Old prefix data migrated for %s posts.',
						$m,
						'sk-share-counter'
					)),
					esc_html(number_format_i18n($m))
				);
				echo '</p></div>';
			}
			?>

			<form method="post" action="options.php" class="skshco-settings-form" id="skshco-settings-form">
				<?php settings_fields('skshco_settings_group'); ?>

				<!-- Modern Nav Tabs -->
				<nav class="skshco-nav-tabs" role="tablist">
					<button type="button" class="skshco-nav-tab is-active" data-tab="tab-placement" role="tab" aria-selected="true">
						<span class="dashicons dashicons-layout"></span>
						<span><?php esc_html_e('Placements', 'sk-share-counter'); ?></span>
					</button>
					<button type="button" class="skshco-nav-tab" data-tab="tab-display" role="tab" aria-selected="false">
						<span class="dashicons dashicons-admin-generic"></span>
						<span><?php esc_html_e('Display Rules', 'sk-share-counter'); ?></span>
					</button>
					<button type="button" class="skshco-nav-tab" data-tab="tab-styling" role="tab" aria-selected="false">
						<span class="dashicons dashicons-admin-appearance"></span>
						<span><?php esc_html_e('Design & Style', 'sk-share-counter'); ?></span>
					</button>
					<button type="button" class="skshco-nav-tab" data-tab="tab-networks" role="tab" aria-selected="false">
						<span class="dashicons dashicons-share"></span>
						<span><?php esc_html_e('Social Networks', 'sk-share-counter'); ?></span>
					</button>
					<button type="button" class="skshco-nav-tab" data-tab="tab-recovery" role="tab" aria-selected="false">
						<span class="dashicons dashicons-database-import"></span>
						<span><?php esc_html_e('Legacy Recovery', 'sk-share-counter'); ?></span>
					</button>
					<button type="button" class="skshco-nav-tab" data-tab="tab-help" role="tab" aria-selected="false">
						<span class="dashicons dashicons-editor-help"></span>
						<span><?php esc_html_e('Shortcode & Help', 'sk-share-counter'); ?></span>
					</button>
				</nav>

				<!-- 2-Column Responsive Dashboard Layout -->
				<div class="skshco-dashboard-grid">
					<!-- Main Settings Column -->
					<div class="skshco-main-col">

						<!-- TAB 1: PLACEMENTS -->
						<div id="tab-placement" class="skshco-tab-pane is-active" role="tabpanel">
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-desktop"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Desktop Placement', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Choose where the floating share bar appears on computers, laptops, and large screens.', 'sk-share-counter'); ?></p>
									</div>
								</div>
								<div class="skshco-visual-grid">
									<?php foreach ($placements_meta as $key => $meta) :
										$selected = ($settings['desktop_placement'] === $key);
										?>
										<label class="skshco-visual-card skshco-card-radio <?php echo $selected ? 'is-selected' : ''; ?>">
											<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="<?php echo esc_attr($key); ?>" <?php checked($selected); ?> class="skshco-hidden-radio" />
											<div class="skshco-card-preview-area">
												<?php echo self::placement_diagram_svg($key); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php if (! empty($meta['badge'])) : ?>
													<span class="skshco-card-badge"><?php echo esc_html($meta['badge']); ?></span>
												<?php endif; ?>
												<span class="skshco-check-indicator" aria-hidden="true">✓</span>
											</div>
											<div class="skshco-card-body">
												<strong class="skshco-card-label"><?php echo esc_html($meta['title']); ?></strong>
												<p class="skshco-card-note"><?php echo esc_html($meta['desc']); ?></p>
											</div>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-smartphone"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Mobile Placement', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Choose a tailored layout for phones and tablets. Bottom sticky bars are ideal for thumbs.', 'sk-share-counter'); ?></p>
									</div>
								</div>
								<div class="skshco-visual-grid">
									<?php foreach ($placements_meta as $key => $meta) :
										$selected = ($settings['mobile_placement'] === $key);
										?>
										<label class="skshco-visual-card skshco-card-radio <?php echo $selected ? 'is-selected' : ''; ?>">
											<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="<?php echo esc_attr($key); ?>" <?php checked($selected); ?> class="skshco-hidden-radio" />
											<div class="skshco-card-preview-area">
												<?php echo self::placement_diagram_svg($key); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php if (! empty($meta['badge'])) : ?>
													<span class="skshco-card-badge"><?php echo esc_html($meta['badge']); ?></span>
												<?php endif; ?>
												<span class="skshco-check-indicator" aria-hidden="true">✓</span>
											</div>
											<div class="skshco-card-body">
												<strong class="skshco-card-label"><?php echo esc_html($meta['title']); ?></strong>
												<p class="skshco-card-note"><?php echo esc_html($meta['desc']); ?></p>
											</div>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="skshco-tab-footer">
								<?php submit_button(__('Save Changes', 'sk-share-counter'), 'primary', 'submit', false); ?>
							</div>
						</div>

						<!-- TAB 2: DISPLAY RULES -->
						<div id="tab-display" class="skshco-tab-pane" role="tabpanel">
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-visibility"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Display Rules & Locations', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Select which pages and views should show the floating share counter.', 'sk-share-counter'); ?></p>
									</div>
								</div>

								<?php
								$display_on = isset($settings['display_on']) && is_array($settings['display_on']) ? $settings['display_on'] : ['post'];
								$display_items = [
									'post' => [
										'title' => __('Single Posts', 'sk-share-counter'),
										'desc'  => __('Display automatically on blog posts, news articles, and standard post entries.', 'sk-share-counter'),
										'icon'  => 'dashicons-admin-post',
										'badge' => __('Recommended', 'sk-share-counter'),
									],
									'page' => [
										'title' => __('Static Pages', 'sk-share-counter'),
										'desc'  => __('Display on standard WordPress pages like About Us, Services, or Contact.', 'sk-share-counter'),
										'icon'  => 'dashicons-admin-page',
										'badge' => '',
									],
									'home' => [
										'title' => __('Homepage / Blog Feed', 'sk-share-counter'),
										'desc'  => __('Display on the front page and main blog index feed.', 'sk-share-counter'),
										'icon'  => 'dashicons-admin-home',
										'badge' => '',
									],
									'archive' => [
										'title' => __('Archive Pages', 'sk-share-counter'),
										'desc'  => __('Display on categories, tags, taxonomy listings, and date archive lists.', 'sk-share-counter'),
										'icon'  => 'dashicons-category',
										'badge' => '',
									],
									'author' => [
										'title' => __('Author Archives', 'sk-share-counter'),
										'desc'  => __('Display on author biography and post portfolio archive pages.', 'sk-share-counter'),
										'icon'  => 'dashicons-admin-users',
										'badge' => '',
									],
								];
								?>

								<div class="skshco-display-grid">
									<?php foreach ($display_items as $ctx => $item) :
										$checked = in_array($ctx, $display_on, true);
										?>
										<label class="skshco-display-card skshco-card-checkbox <?php echo $checked ? 'is-selected' : ''; ?>">
											<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[display_on][]" value="<?php echo esc_attr($ctx); ?>" <?php checked($checked); ?> class="skshco-hidden-cb" />
											<div class="skshco-display-card-left">
												<span class="dashicons <?php echo esc_attr($item['icon']); ?> skshco-display-icon"></span>
												<div>
													<div class="skshco-display-title-row">
														<strong class="skshco-display-title"><?php echo esc_html($item['title']); ?></strong>
														<?php if (! empty($item['badge'])) : ?>
															<span class="skshco-pill-badge"><?php echo esc_html($item['badge']); ?></span>
														<?php endif; ?>
													</div>
													<p class="skshco-display-desc"><?php echo esc_html($item['desc']); ?></p>
												</div>
											</div>
											<div class="skshco-display-card-right">
												<span class="skshco-custom-checkbox" aria-hidden="true"></span>
											</div>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<div class="skshco-tab-footer">
								<?php submit_button(__('Save Changes', 'sk-share-counter'), 'primary', 'submit', false); ?>
							</div>
						</div>

						<!-- TAB 3: DESIGN & STYLING -->
						<div id="tab-styling" class="skshco-tab-pane" role="tabpanel">
							<!-- Button Shape -->
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-art"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Button Shape', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Select the button outline curvature and corner styling.', 'sk-share-counter'); ?></p>
									</div>
								</div>
								<div class="skshco-visual-grid skshco-shapes-grid">
									<?php
									$shapes = [
										'rounded' => [
											'label' => __('Rounded Corners', 'sk-share-counter'),
											'desc'  => __('Modern 8px rounded corners for a balanced aesthetic.', 'sk-share-counter'),
											'class' => 'skshco-shape-preview--rounded',
											'badge' => __('Popular', 'sk-share-counter'),
										],
										'circle' => [
											'label' => __('Circular', 'sk-share-counter'),
											'desc'  => __('Full circular buttons with curved icons.', 'sk-share-counter'),
											'class' => 'skshco-shape-preview--circle',
											'badge' => '',
										],
										'square' => [
											'label' => __('Square', 'sk-share-counter'),
											'desc'  => __('Sharp 0px square edges for solid geometric themes.', 'sk-share-counter'),
											'class' => 'skshco-shape-preview--square',
											'badge' => '',
										],
										'rectangle' => [
											'label' => __('Rectangle', 'sk-share-counter'),
											'desc'  => __('Elongated pill rectangles for larger clickable targets.', 'sk-share-counter'),
											'class' => 'skshco-shape-preview--rectangle',
											'badge' => '',
										],
									];
									foreach ($shapes as $shape_key => $shape_meta) :
										$selected = ($settings['button_shape'] === $shape_key);
										?>
										<label class="skshco-visual-card skshco-card-radio <?php echo $selected ? 'is-selected' : ''; ?>">
											<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[button_shape]" value="<?php echo esc_attr($shape_key); ?>" <?php checked($selected); ?> class="skshco-hidden-radio" />
											<div class="skshco-shape-preview-wrap">
												<div class="skshco-shape-demo <?php echo esc_attr($shape_meta['class']); ?>">
													<span class="skshco-shape-demo-icon">f</span>
												</div>
												<?php if (! empty($shape_meta['badge'])) : ?>
													<span class="skshco-card-badge"><?php echo esc_html($shape_meta['badge']); ?></span>
												<?php endif; ?>
												<span class="skshco-check-indicator" aria-hidden="true">✓</span>
											</div>
											<div class="skshco-card-body">
												<strong class="skshco-card-label"><?php echo esc_html($shape_meta['label']); ?></strong>
												<p class="skshco-card-note"><?php echo esc_html($shape_meta['desc']); ?></p>
											</div>
										</label>
									<?php endforeach; ?>
								</div>
							</div>

							<!-- Button Size -->
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-image-rotate-right"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Button Size', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Choose button dimensions and icon scale.', 'sk-share-counter'); ?></p>
									</div>
								</div>
								<div class="skshco-visual-grid skshco-sizes-grid">
									<?php
									$sizes = [
										'small' => [
											'label' => __('Small', 'sk-share-counter'),
											'meta'  => '32px',
											'desc'  => __('Compact & subtle, fits minimalist or dense pages.', 'sk-share-counter'),
											'badge' => '',
										],
										'medium' => [
											'label' => __('Medium', 'sk-share-counter'),
											'meta'  => '48px',
											'desc'  => __('Standard recommended size with comfortable tap targets.', 'sk-share-counter'),
											'badge' => __('Recommended', 'sk-share-counter'),
										],
										'large' => [
											'label' => __('Large', 'sk-share-counter'),
											'meta'  => '64px',
											'desc'  => __('High-impact, eye-catching buttons for maximal sharing.', 'sk-share-counter'),
											'badge' => '',
										],
									];
									foreach ($sizes as $size_key => $size_meta) :
										$selected = ($settings['button_size'] === $size_key);
										?>
										<label class="skshco-visual-card skshco-card-radio <?php echo $selected ? 'is-selected' : ''; ?>">
											<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[button_size]" value="<?php echo esc_attr($size_key); ?>" <?php checked($selected); ?> class="skshco-hidden-radio skshco-size-radio" />
											<div class="skshco-size-preview-wrap">
												<span class="skshco-size-chip skshco-size-chip--<?php echo esc_attr($size_key); ?>">
													<?php echo esc_html($size_meta['meta']); ?>
												</span>
												<?php if (! empty($size_meta['badge'])) : ?>
													<span class="skshco-card-badge"><?php echo esc_html($size_meta['badge']); ?></span>
												<?php endif; ?>
												<span class="skshco-check-indicator" aria-hidden="true">✓</span>
											</div>
											<div class="skshco-card-body">
												<strong class="skshco-card-label"><?php echo esc_html($size_meta['label']); ?></strong>
												<p class="skshco-card-note"><?php echo esc_html($size_meta['desc']); ?></p>
											</div>
										</label>
									<?php endforeach; ?>
								</div>
								<!-- Hidden select for JS compatibility -->
								<select name="<?php echo esc_attr(self::OPTION); ?>[button_size]" id="skshco-button-size" style="display:none;">
									<option value="small" <?php selected($settings['button_size'], 'small'); ?>>small</option>
									<option value="medium" <?php selected($settings['button_size'], 'medium'); ?>>medium</option>
									<option value="large" <?php selected($settings['button_size'], 'large'); ?>>large</option>
								</select>
							</div>

							<!-- Color Theme -->
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-color-picker"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Color Theme', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Use recognizable official social network brand colors, or choose a custom brand accent.', 'sk-share-counter'); ?></p>
									</div>
								</div>

								<div class="skshco-visual-grid skshco-themes-grid">
									<!-- Official Colors Card -->
									<label class="skshco-visual-card skshco-card-radio <?php echo ($settings['color_theme'] === 'official') ? 'is-selected' : ''; ?>">
										<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[color_theme]" value="official" class="skshco-hidden-radio skshco-color-theme" <?php checked($settings['color_theme'], 'official'); ?> />
										<div class="skshco-theme-preview-wrap">
											<div class="skshco-color-dots">
												<span class="skshco-dot" style="background:#1877F2;"></span>
												<span class="skshco-dot" style="background:#000000;"></span>
												<span class="skshco-dot" style="background:#0A66C2;"></span>
												<span class="skshco-dot" style="background:#25D366;"></span>
												<span class="skshco-dot" style="background:#E60023;"></span>
											</div>
											<span class="skshco-check-indicator" aria-hidden="true">✓</span>
										</div>
										<div class="skshco-card-body">
											<strong class="skshco-card-label"><?php esc_html_e('Official Brand Colors', 'sk-share-counter'); ?></strong>
											<p class="skshco-card-note"><?php esc_html_e('Each button uses its verified social network brand color (Facebook Blue, WhatsApp Green, X Black, etc.).', 'sk-share-counter'); ?></p>
										</div>
									</label>

									<!-- Custom Color Card -->
									<label class="skshco-visual-card skshco-card-radio <?php echo ($settings['color_theme'] === 'custom') ? 'is-selected' : ''; ?>">
										<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[color_theme]" value="custom" class="skshco-hidden-radio skshco-color-theme" <?php checked($settings['color_theme'], 'custom'); ?> />
										<div class="skshco-theme-preview-wrap">
											<div class="skshco-custom-color-chip" style="background:<?php echo esc_attr($settings['custom_color']); ?>;"></div>
											<span class="skshco-check-indicator" aria-hidden="true">✓</span>
										</div>
										<div class="skshco-card-body">
											<strong class="skshco-card-label"><?php esc_html_e('Custom Solid Color', 'sk-share-counter'); ?></strong>
											<p class="skshco-card-note"><?php esc_html_e('Unify all buttons with your site’s primary accent brand color.', 'sk-share-counter'); ?></p>
										</div>
									</label>
								</div>

								<!-- Custom Color Input Details -->
								<div id="skshco-custom-color-panel" class="skshco-custom-color-panel" <?php echo ($settings['color_theme'] !== 'custom') ? 'style="display:none;"' : ''; ?>>
									<div class="skshco-color-picker-box">
										<div class="skshco-color-input-field">
											<label for="skshco-custom-color" class="skshco-field-label"><?php esc_html_e('Pick Accent Color:', 'sk-share-counter'); ?></label>
											<input type="text" name="<?php echo esc_attr(self::OPTION); ?>[custom_color]" id="skshco-custom-color" value="<?php echo esc_attr($settings['custom_color']); ?>" class="skshco-color-input" data-default-color="#1877F2" />
										</div>
										<div class="skshco-palette-presets">
											<span class="skshco-palette-label"><?php esc_html_e('Presets:', 'sk-share-counter'); ?></span>
											<?php
											$palette = ['#1877F2', '#E11D48', '#10B981', '#8B5CF6', '#F59E0B', '#0F172A', '#D97706'];
											foreach ($palette as $hex) : ?>
												<button type="button" class="skshco-palette-chip" data-color="<?php echo esc_attr($hex); ?>" style="background:<?php echo esc_attr($hex); ?>;" title="<?php echo esc_attr($hex); ?>"></button>
											<?php endforeach; ?>
										</div>
									</div>
								</div>
							</div>

							<!-- Multiplier & Advanced Settings -->
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-calculator"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Multiplication & Advanced Options', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Global scaling factor and platform integration tokens.', 'sk-share-counter'); ?></p>
									</div>
								</div>
								<div class="skshco-form-row">
									<div class="skshco-form-col">
										<label for="skshco-global-multiplier" class="skshco-field-label">
											<?php esc_html_e('Global Multiplication Factor', 'sk-share-counter'); ?>
										</label>
										<div class="skshco-input-with-badge">
											<input type="number" name="<?php echo esc_attr(self::OPTION); ?>[global_multiplier]" id="skshco-global-multiplier" value="<?php echo esc_attr((string) $settings['global_multiplier']); ?>" min="0" step="0.01" class="skshco-input-text" />
											<span class="skshco-input-badge">×</span>
										</div>
										<p class="skshco-field-hint">
											<?php esc_html_e('Formula: round((base + views + clicks + legacy) × post multiplier × global multiplier). Set to 1.0 for real numbers.', 'sk-share-counter'); ?>
										</p>
									</div>

									<div class="skshco-form-col">
										<label for="skshco-fb-app-id" class="skshco-field-label">
											<?php esc_html_e('Facebook App ID (Messenger Dialog)', 'sk-share-counter'); ?>
										</label>
										<input type="text" name="<?php echo esc_attr(self::OPTION); ?>[facebook_app_id]" id="skshco-fb-app-id" value="<?php echo esc_attr($settings['facebook_app_id']); ?>" class="skshco-input-text" placeholder="e.g. 123456789012345" />
										<p class="skshco-field-hint">
											<?php esc_html_e('Optional. Required for Facebook Messenger “Send” dialog. Without it, Messenger falls back to standard Facebook share.', 'sk-share-counter'); ?>
										</p>
									</div>
								</div>
							</div>

							<div class="skshco-tab-footer">
								<?php submit_button(__('Save Changes', 'sk-share-counter'), 'primary', 'submit', false); ?>
							</div>
						</div>

						<!-- TAB 4: SOCIAL NETWORKS -->
						<div id="tab-networks" class="skshco-tab-pane" role="tabpanel">
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-networking"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Social Networks & Order', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Drag and drop the rows to change the display sequence. Toggle switches to enable or disable networks. The top 4 active networks are displayed to keep floating bars sleek, responsive, and completely collision-free.', 'sk-share-counter'); ?></p>
									</div>
								</div>

								<ul id="skshco-network-list" class="skshco-modern-network-list">
									<?php
									$order = isset($settings['network_order']) && is_array($settings['network_order'])
										? $settings['network_order']
										: Networks::default_order();
									foreach (array_keys($defs) as $slug) {
										if (! in_array($slug, $order, true)) {
											$order[] = $slug;
										}
									}
									$enabled_set = array_flip($settings['enabled_networks']);
									foreach ($order as $slug) {
										if (! isset($defs[ $slug ])) {
											continue;
										}
										$label   = $defs[ $slug ]['label'];
										$color   = $defs[ $slug ]['official_color'];
										$checked = isset($enabled_set[ $slug ]);
										?>
										<li class="skshco-modern-network-item <?php echo ! $checked ? 'is-disabled' : ''; ?>" data-network="<?php echo esc_attr($slug); ?>">
											<input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[network_order][]" value="<?php echo esc_attr($slug); ?>" />
											<div class="skshco-network-left">
												<span class="skshco-drag-handle" title="<?php esc_attr_e('Drag to reorder', 'sk-share-counter'); ?>" aria-hidden="true">
													<span class="dashicons dashicons-menu"></span>
												</span>
												<div class="skshco-network-icon-box" style="background:<?php echo esc_attr($color); ?>;">
													<?php echo Frontend::icon_svg_static($slug); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												</div>
												<div class="skshco-network-text">
													<strong class="skshco-network-name"><?php echo esc_html($label); ?></strong>
													<span class="skshco-network-badge" style="color:<?php echo esc_attr($color); ?>;"><?php echo esc_html($color); ?></span>
												</div>
											</div>
											<div class="skshco-network-right">
												<label class="skshco-switch">
													<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled_networks][]" value="<?php echo esc_attr($slug); ?>" <?php checked($checked); ?> class="skshco-network-toggle" />
													<span class="skshco-slider"></span>
												</label>
											</div>
										</li>
										<?php
									}
									?>
								</ul>
							</div>

							<div class="skshco-tab-footer">
								<?php submit_button(__('Save Changes', 'sk-share-counter'), 'primary', 'submit', false); ?>
							</div>
						</div>

						<!-- TAB 5: LEGACY COUNT RECOVERY -->
						<div id="tab-recovery" class="skshco-tab-pane" role="tabpanel">
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-database"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Recover Counts from Previous Plugins', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Seamlessly preserve historical share totals from other social plugins or external count servers.', 'sk-share-counter'); ?></p>
									</div>
								</div>

								<div class="skshco-info-callout">
									<span class="dashicons dashicons-info"></span>
									<div>
										<strong><?php esc_html_e('Built-in Supported Keys:', 'sk-share-counter'); ?></strong>
										<code>shared_counts_total</code>, <code>shared_counts</code> (sum), <code>mashsb_shares</code>, <code>mashsharer_total_shares</code>.
									</div>
								</div>

								<div class="skshco-form-group">
									<label class="skshco-toggle-card">
										<div class="skshco-toggle-card-body">
											<strong><?php esc_html_e('Auto-Import on First Page Visit', 'sk-share-counter'); ?></strong>
											<p><?php esc_html_e('Automatically check and transfer legacy numbers into SK Share Counter when an article is opened.', 'sk-share-counter'); ?></p>
										</div>
										<label class="skshco-switch">
											<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[legacy_auto_recover]" value="1" <?php checked(! empty($settings['legacy_auto_recover'])); ?> />
											<span class="skshco-slider"></span>
										</label>
									</label>
								</div>

								<div class="skshco-form-group">
									<label class="skshco-toggle-card">
										<div class="skshco-toggle-card-body">
											<strong><?php esc_html_e('ShareThis Count API Integration', 'sk-share-counter'); ?></strong>
											<p><?php esc_html_e('Fetch historical ShareThis metrics from count-server.sharethis.com for each permalink.', 'sk-share-counter'); ?></p>
										</div>
										<label class="skshco-switch">
											<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[legacy_sharethis_api]" value="1" <?php checked(! empty($settings['legacy_sharethis_api'])); ?> />
											<span class="skshco-slider"></span>
										</label>
									</label>
								</div>

								<div class="skshco-form-group">
									<label class="skshco-toggle-card">
										<div class="skshco-toggle-card-body">
											<strong><?php esc_html_e('Legacy ShareThis Widget Endpoint (wd=true)', 'sk-share-counter'); ?></strong>
											<p><?php esc_html_e('Enable only if your old site used wd.sharethis.com widgets.', 'sk-share-counter'); ?></p>
										</div>
										<label class="skshco-switch">
											<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[legacy_sharethis_wd]" value="1" <?php checked(! empty($settings['legacy_sharethis_wd'])); ?> />
											<span class="skshco-slider"></span>
										</label>
									</label>
								</div>

								<div class="skshco-form-group">
									<label for="skshco-legacy-sharethis-base-url" class="skshco-field-label"><?php esc_html_e('Old Site Base URL (if domain changed)', 'sk-share-counter'); ?></label>
									<input type="url" name="<?php echo esc_attr(self::OPTION); ?>[legacy_sharethis_base_url]" id="skshco-legacy-sharethis-base-url" value="<?php echo esc_attr((string) $settings['legacy_sharethis_base_url']); ?>" class="skshco-input-text" placeholder="https://oldsite.com/" />
									<p class="skshco-field-hint"><?php esc_html_e('If your site moved to a new domain, enter the old address so legacy URLs match correctly.', 'sk-share-counter'); ?></p>
								</div>

								<div class="skshco-form-group">
									<label for="skshco-legacy-meta-keys" class="skshco-field-label"><?php esc_html_e('Additional Custom Post Meta Keys', 'sk-share-counter'); ?></label>
									<textarea name="<?php echo esc_attr(self::OPTION); ?>[legacy_meta_keys]" id="skshco-legacy-meta-keys" class="skshco-textarea" rows="3" placeholder="my_custom_share_count"><?php echo esc_textarea($settings['legacy_meta_keys']); ?></textarea>
									<p class="skshco-field-hint"><?php esc_html_e('Enter one meta key per line if your previous theme or custom plugin stored counts under a unique key.', 'sk-share-counter'); ?></p>
								</div>

								<!-- Action Migration Buttons -->
								<div class="skshco-action-buttons-box">
									<?php
									$import_url = wp_nonce_url(admin_url('admin-post.php?action=skshco_import_legacy_counts'), 'skshco_import_legacy');
									$migrate_url = wp_nonce_url(admin_url('admin-post.php?action=skshco_migrate_old_prefix'), 'skshco_migrate_old_prefix');
									?>
									<a href="<?php echo esc_url($import_url); ?>" class="button button-secondary">
										<span class="dashicons dashicons-update"></span> <?php esc_html_e('Run Bulk Import for All Published Posts', 'sk-share-counter'); ?>
									</a>
									<a href="<?php echo esc_url($migrate_url); ?>" class="button button-secondary">
										<span class="dashicons dashicons-admin-tools"></span> <?php esc_html_e('Migrate Old Prefix (_scs_ → _skshco_)', 'sk-share-counter'); ?>
									</a>
								</div>
							</div>

							<div class="skshco-tab-footer">
								<?php submit_button(__('Save Changes', 'sk-share-counter'), 'primary', 'submit', false); ?>
							</div>
						</div>

						<!-- TAB 6: SHORTCODE & HELP -->
						<div id="tab-help" class="skshco-tab-pane" role="tabpanel">
							<div class="skshco-panel-card">
								<div class="skshco-card-header">
									<div class="skshco-card-header-icon"><span class="dashicons dashicons-shortcode"></span></div>
									<div>
										<h2 class="skshco-card-title"><?php esc_html_e('Shortcode & Manual Embed', 'sk-share-counter'); ?></h2>
										<p class="skshco-card-desc"><?php esc_html_e('Display an inline social share counter anywhere inside content, page builders, or theme templates.', 'sk-share-counter'); ?></p>
									</div>
								</div>

								<div class="skshco-code-box">
									<div class="skshco-code-header">
										<span><?php esc_html_e('Gutenberg / Classic Editor Shortcode', 'sk-share-counter'); ?></span>
										<button type="button" class="skshco-copy-code" data-code="[skshco_share_bar]">
											<span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Copy', 'sk-share-counter'); ?>
										</button>
									</div>
									<pre class="skshco-code-snippet"><code>[skshco_share_bar]</code></pre>
								</div>

								<div class="skshco-code-box">
									<div class="skshco-code-header">
										<span><?php esc_html_e('PHP Template Tag', 'sk-share-counter'); ?></span>
										<button type="button" class="skshco-copy-code" data-code="&lt;?php echo do_shortcode('[skshco_share_bar]'); ?&gt;">
											<span class="dashicons dashicons-admin-page"></span> <?php esc_html_e('Copy', 'sk-share-counter'); ?>
										</button>
									</div>
									<pre class="skshco-code-snippet"><code>&lt;?php echo do_shortcode('[skshco_share_bar]'); ?&gt;</code></pre>
								</div>

								<div class="skshco-info-callout" style="margin-top: 1.5rem;">
									<span class="dashicons dashicons-lightbulb"></span>
									<div>
										<strong><?php esc_html_e('Individual Post Multipliers:', 'sk-share-counter'); ?></strong>
										<?php esc_html_e('When editing any post or page, look at the sidebar meta box "Share counter" to set a custom base count or multiplier for that specific article.', 'sk-share-counter'); ?>
									</div>
								</div>
							</div>
						</div>

					</div><!-- /skshco-main-col -->

					<!-- Right Sidebar: Live Preview & Quick Actions -->
					<div class="skshco-side-col">
						<div class="skshco-preview-sticky-card">
							<div class="skshco-preview-card-header">
								<div class="skshco-preview-card-title">
									<span class="dashicons dashicons-visibility"></span>
									<strong><?php esc_html_e('Interactive Live Preview', 'sk-share-counter'); ?></strong>
								</div>
								<!-- Device Toggle -->
								<div class="skshco-device-pills">
									<label class="skshco-device-pill">
										<input type="radio" name="skshco_preview_device" value="desktop" checked class="skshco-hidden-radio" />
										<span class="dashicons dashicons-desktop" title="<?php esc_attr_e('Desktop Preview', 'sk-share-counter'); ?>"></span>
									</label>
									<label class="skshco-device-pill">
										<input type="radio" name="skshco_preview_device" value="mobile" class="skshco-hidden-radio" />
										<span class="dashicons dashicons-smartphone" title="<?php esc_attr_e('Mobile Preview', 'sk-share-counter'); ?>"></span>
									</label>
								</div>
							</div>

							<!-- Preview Viewport -->
							<div id="skshco-style-preview" class="skshco-style-preview">
								<div
									id="skshco-preview-viewport"
									class="skshco-preview-viewport"
									data-initial-desktop-placement="<?php echo esc_attr($settings['desktop_placement']); ?>"
									data-initial-mobile-placement="<?php echo esc_attr($settings['mobile_placement']); ?>"
								>
									<div class="skshco-preview-chrome">
										<div class="skshco-browser-bar">
											<span class="skshco-browser-dot dot-red"></span>
											<span class="skshco-browser-dot dot-yellow"></span>
											<span class="skshco-browser-dot dot-green"></span>
											<div class="skshco-browser-url">yourwebsite.com/trending-news</div>
										</div>
										<div class="skshco-preview-scroll" id="skshco-preview-scroll">
											<div class="skshco-preview-fake-content">
												<p class="skshco-preview-fake-title"><?php esc_html_e('Trending Article Title', 'sk-share-counter'); ?></p>
												<?php
												for ($i = 0; $i < 6; $i++) {
													echo '<p class="skshco-preview-fake-line"></p>';
												}
												?>
												<p class="skshco-preview-scroll-hint"><?php esc_html_e('Scroll to view sticky bottom bar ↓', 'sk-share-counter'); ?></p>
												<?php
												for ($i = 0; $i < 5; $i++) {
													echo '<p class="skshco-preview-fake-line"></p>';
												}
												?>
											</div>
											<div id="skshco-preview-horizontal-anchor" class="skshco-preview-horizontal-anchor">
												<aside
													id="skshco-preview-host-horizontal"
													class="skshco-preview-host skshco-share-bar skshco-share-bar--horizontal skshco-is-horizontal skshco-placement--horizontal_post skshco-admin-preview-bar skshco-admin-preview-sticky skshco-size--<?php echo esc_attr($settings['button_size']); ?> skshco-shape--<?php echo esc_attr($settings['button_shape']); ?> skshco-theme--<?php echo esc_attr($settings['color_theme']); ?><?php echo esc_attr($horizontal_sticky); ?>"
													<?php echo $settings['color_theme'] === 'custom' ? 'style="--skshco-custom-color:' . esc_attr($settings['custom_color']) . '"' : ''; ?>
												>
													<?php echo self::preview_bar_inner_markup($settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												</aside>
											</div>
										</div>
										<aside
											id="skshco-preview-host-vertical"
											class="skshco-preview-host skshco-share-bar skshco-share-bar--vertical skshco-is-vertical <?php echo esc_attr($vertical_fixed); ?> skshco-admin-preview-bar skshco-admin-preview-floating-side skshco-size--<?php echo esc_attr($settings['button_size']); ?> skshco-shape--<?php echo esc_attr($settings['button_shape']); ?> skshco-theme--<?php echo esc_attr($settings['color_theme']); ?>"
											<?php echo $settings['color_theme'] === 'custom' ? 'style="--skshco-custom-color:' . esc_attr($settings['custom_color']) . '"' : ''; ?>
										>
											<?php echo self::preview_bar_inner_markup($settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</aside>
									</div>
								</div>
								<p id="skshco-preview-dynamic-hint" class="skshco-preview-dynamic-hint"></p>
							</div>

							<!-- Quick Save Card -->
							<div class="skshco-side-quick-save">
								<button type="button" class="button button-primary button-hero skshco-sidebar-save-btn">
									<span class="dashicons dashicons-saved"></span> <?php esc_html_e('Save Changes', 'sk-share-counter'); ?>
								</button>
								<p class="skshco-quick-save-note"><?php esc_html_e('All changes update instantly upon saving.', 'sk-share-counter'); ?></p>
							</div>
						</div>
					</div><!-- /skshco-side-col -->
				</div><!-- /skshco-dashboard-grid -->
			</form>
		</div>
		<?php
	}
}
