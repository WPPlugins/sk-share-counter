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
			'enabled_networks'   => $order,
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

		$placements = ['vertical_left', 'vertical_right', 'horizontal_post', 'horizontal_sticky_mobile', 'dual_left', 'dual_right'];

		$placement = isset($input['placement']) ? sanitize_key((string) $input['placement']) : $defaults['placement'];
		if (! in_array($placement, $placements, true)) {
			$placement = $defaults['placement'];
		}

		$desktop_placement = isset($input['desktop_placement']) ? sanitize_key((string) $input['desktop_placement']) : $placement;
		if (! in_array($desktop_placement, $placements, true)) {
			$desktop_placement = $placement;
		}

		$mobile_placement = isset($input['mobile_placement']) ? sanitize_key((string) $input['mobile_placement']) : $placement;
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

		wp_enqueue_style(
			'skshco-admin',
			SKSHCO_PLUGIN_URL . 'assets/css/admin.css',
			[],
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
			['jquery', 'jquery-ui-sortable'],
			SKSHCO_VERSION,
			true
		);

		wp_localize_script(
			'skshco-admin-settings',
			'skshcoAdminPreview',
			[
				'hintHorizontal' => __('Scroll the preview area: the bar stays sticky at the bottom like on the site.', 'sk-share-counter'),
				'hintVertical'   => __('Floating sidebar: fixed to the side of the screen on the live site.', 'sk-share-counter'),
				'hintDual'       => __('Scroll the preview: sticky bottom bar plus floating sidebar (dual layout).', 'sk-share-counter'),
			]
		);
	}

	/**
	 * @param array<string, mixed> $settings
	 */
	private static function preview_bar_inner_markup(array $settings): string
	{
		$preview_slugs = ['facebook', 'x', 'linkedin'];
		$defs_preview  = Networks::definitions();

		ob_start();
		?>
		<div class="skshco-share-bar__inner">
			<div class="skshco-share-count" aria-hidden="true">
				<span class="skshco-share-count__label"><?php esc_html_e('Shares', 'sk-share-counter'); ?></span>
				<span class="skshco-share-count__value">128</span>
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

	public function render_page(): void
	{
		if (! current_user_can('manage_options')) {
			return;
		}

		$settings        = self::get();
		$defs            = Networks::definitions();
		$placement       = $settings['desktop_placement'];
		$vertical_fixed  = in_array($placement, ['vertical_right', 'dual_right'], true) ? 'skshco-is-fixed-right' : 'skshco-is-fixed-left';
		$horizontal_sticky = ($placement === 'horizontal_sticky_mobile') ? ' skshco-sticky-mobile' : '';
		?>
		<div class="wrap skshco-settings-wrap">
			<h1><?php esc_html_e('Sk Share Counter', 'sk-share-counter'); ?></h1>

			<?php
			$legacy_import_notice_nonce = isset($_GET['skshco_legacy_import_notice'])
				? sanitize_text_field(wp_unslash((string) $_GET['skshco_legacy_import_notice']))
				: '';
			if (wp_verify_nonce($legacy_import_notice_nonce, 'skshco_legacy_import_notice') && isset($_GET['skshco_legacy_import'])) {
				$legacy_import_count = sanitize_text_field(wp_unslash((string) $_GET['skshco_legacy_import']));
				$n = is_numeric($legacy_import_count) ? absint($legacy_import_count) : 0;
				echo '<div class="notice notice-success is-dismissible"><p>';
				if ($n === 0) {
					esc_html_e('Bulk import finished. No published posts had a positive legacy total in the enabled recovery sources. If URL-based counts changed after a permalink/domain change, add the matching old URL manually as the base count for that post.', 'sk-share-counter');
				} else {
					printf(
						/* translators: %s: number of posts that had a legacy count greater than zero */
						esc_html(_n(
							'Legacy totals written for %s post (where data was found in the enabled recovery sources).',
							'Legacy totals written for %s posts (where data was found in the enabled recovery sources).',
							$n,
							'sk-share-counter'
						)),
						esc_html(number_format_i18n($n))
					);
					echo ' ';
					esc_html_e('All matching posts were updated; others were set to 0 for the recovered field.', 'sk-share-counter');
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
					/* translators: %s: number of posts migrated */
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

			<form method="post" action="options.php" class="skshco-settings-form">
				<?php
				settings_fields('skshco_settings_group');
				?>

				<h2><?php esc_html_e('Placement', 'sk-share-counter'); ?></h2>
				<p class="description">
					<?php esc_html_e('Choose separate floating layouts for desktop and mobile. Vertical bars sit at the side; horizontal bars sit along the bottom.', 'sk-share-counter'); ?>
				</p>
				<h3><?php esc_html_e('Desktop placement', 'sk-share-counter'); ?></h3>
				<fieldset class="skshco-fieldset">
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="vertical_left" <?php checked($settings['desktop_placement'], 'vertical_left'); ?> />
						<?php esc_html_e('Vertical floating sidebar — fixed left', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="vertical_right" <?php checked($settings['desktop_placement'], 'vertical_right'); ?> />
						<?php esc_html_e('Vertical floating sidebar — fixed right', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="horizontal_post" <?php checked($settings['desktop_placement'], 'horizontal_post'); ?> />
						<?php esc_html_e('Horizontal — floating bar at bottom (all screen sizes)', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="horizontal_sticky_mobile" <?php checked($settings['desktop_placement'], 'horizontal_sticky_mobile'); ?> />
						<?php esc_html_e('Horizontal — floating bottom bar with extra mobile padding (same position, tuned for small screens)', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="dual_left" <?php checked($settings['desktop_placement'], 'dual_left'); ?> />
						<?php esc_html_e('Both — floating left sidebar and floating bottom bar (same counts on both)', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[desktop_placement]" value="dual_right" <?php checked($settings['desktop_placement'], 'dual_right'); ?> />
						<?php esc_html_e('Both — floating right sidebar and floating bottom bar (same counts on both)', 'sk-share-counter'); ?>
					</label>
				</fieldset>
				<h3><?php esc_html_e('Mobile placement', 'sk-share-counter'); ?></h3>
				<fieldset class="skshco-fieldset">
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="vertical_left" <?php checked($settings['mobile_placement'], 'vertical_left'); ?> />
						<?php esc_html_e('Vertical floating sidebar — fixed left', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="vertical_right" <?php checked($settings['mobile_placement'], 'vertical_right'); ?> />
						<?php esc_html_e('Vertical floating sidebar — fixed right', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="horizontal_post" <?php checked($settings['mobile_placement'], 'horizontal_post'); ?> />
						<?php esc_html_e('Horizontal — floating bar at bottom', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="horizontal_sticky_mobile" <?php checked($settings['mobile_placement'], 'horizontal_sticky_mobile'); ?> />
						<?php esc_html_e('Horizontal — floating bottom bar with extra mobile padding', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="dual_left" <?php checked($settings['mobile_placement'], 'dual_left'); ?> />
						<?php esc_html_e('Both — floating left sidebar and floating bottom bar (same counts on both)', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[mobile_placement]" value="dual_right" <?php checked($settings['mobile_placement'], 'dual_right'); ?> />
						<?php esc_html_e('Both — floating right sidebar and floating bottom bar (same counts on both)', 'sk-share-counter'); ?>
					</label>
				</fieldset>

				<h2><?php esc_html_e('Display on', 'sk-share-counter'); ?></h2>
				<p class="description">
					<?php esc_html_e('Choose where the floating share bar should appear on your site.', 'sk-share-counter'); ?>
				</p>
				<fieldset class="skshco-fieldset">
					<?php $display_on = isset($settings['display_on']) && is_array($settings['display_on']) ? $settings['display_on'] : ['post']; ?>
					<label>
						<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[display_on][]" value="home" <?php checked(in_array('home', $display_on, true)); ?> />
						<?php esc_html_e('Homepage / Blog index', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[display_on][]" value="post" <?php checked(in_array('post', $display_on, true)); ?> />
						<?php esc_html_e('Single posts', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[display_on][]" value="page" <?php checked(in_array('page', $display_on, true)); ?> />
						<?php esc_html_e('Pages', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[display_on][]" value="archive" <?php checked(in_array('archive', $display_on, true)); ?> />
						<?php esc_html_e('Archive pages (category, tag, date, custom type)', 'sk-share-counter'); ?>
					</label><br />
					<label>
						<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[display_on][]" value="author" <?php checked(in_array('author', $display_on, true)); ?> />
						<?php esc_html_e('Author pages', 'sk-share-counter'); ?>
					</label>
				</fieldset>

				<h2><?php esc_html_e('Button styling', 'sk-share-counter'); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="skshco-button-size"><?php esc_html_e('Size', 'sk-share-counter'); ?></label></th>
						<td>
							<select name="<?php echo esc_attr(self::OPTION); ?>[button_size]" id="skshco-button-size">
								<option value="small" <?php selected($settings['button_size'], 'small'); ?>><?php esc_html_e('Small (32px)', 'sk-share-counter'); ?></option>
								<option value="medium" <?php selected($settings['button_size'], 'medium'); ?>><?php esc_html_e('Medium (48px)', 'sk-share-counter'); ?></option>
								<option value="large" <?php selected($settings['button_size'], 'large'); ?>><?php esc_html_e('Large (64px)', 'sk-share-counter'); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('Shape', 'sk-share-counter'); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[button_shape]" value="square" <?php checked($settings['button_shape'], 'square'); ?> /> <?php esc_html_e('Square', 'sk-share-counter'); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[button_shape]" value="rounded" <?php checked($settings['button_shape'], 'rounded'); ?> /> <?php esc_html_e('Rounded corners', 'sk-share-counter'); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[button_shape]" value="circle" <?php checked($settings['button_shape'], 'circle'); ?> /> <?php esc_html_e('Circular', 'sk-share-counter'); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[button_shape]" value="rectangle" <?php checked($settings['button_shape'], 'rectangle'); ?> /> <?php esc_html_e('Rectangle (wider buttons)', 'sk-share-counter'); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="skshco-global-multiplier"><?php esc_html_e('Global multiplication factor', 'sk-share-counter'); ?></label></th>
						<td>
							<input type="number" name="<?php echo esc_attr(self::OPTION); ?>[global_multiplier]" id="skshco-global-multiplier" value="<?php echo esc_attr((string) $settings['global_multiplier']); ?>" min="0" step="0.01" class="small-text" />
							<p class="description"><?php esc_html_e('Applied to the full raw total. Formula: round((base + views + clicks + recovered legacy) × post multiplier × this value).', 'sk-share-counter'); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('Color theme', 'sk-share-counter'); ?></th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[color_theme]" value="official" class="skshco-color-theme" <?php checked($settings['color_theme'], 'official'); ?> /> <?php esc_html_e('Official brand colors', 'sk-share-counter'); ?></label><br />
							<label><input type="radio" name="<?php echo esc_attr(self::OPTION); ?>[color_theme]" value="custom" class="skshco-color-theme" <?php checked($settings['color_theme'], 'custom'); ?> /> <?php esc_html_e('Custom solid color', 'sk-share-counter'); ?></label>
							<p>
								<label for="skshco-custom-color"><?php esc_html_e('Custom color', 'sk-share-counter'); ?></label>
								<input type="text" name="<?php echo esc_attr(self::OPTION); ?>[custom_color]" id="skshco-custom-color" value="<?php echo esc_attr($settings['custom_color']); ?>" class="skshco-color-input" />
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="skshco-fb-app-id"><?php esc_html_e('Facebook App ID (Messenger)', 'sk-share-counter'); ?></label></th>
						<td>
							<input type="text" name="<?php echo esc_attr(self::OPTION); ?>[facebook_app_id]" id="skshco-fb-app-id" value="<?php echo esc_attr($settings['facebook_app_id']); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e('Optional. Required for the Messenger “Send” dialog. Without it, the Messenger button falls back to the standard Facebook share URL.', 'sk-share-counter'); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e('Recover old share counts', 'sk-share-counter'); ?></h2>
				<p class="description">
					<?php esc_html_e('Recover totals from older share plugins. Database-based plugins are read from post meta; ShareThis totals can be pulled from the ShareThis count API for each post URL.', 'sk-share-counter'); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e('Built-in meta keys', 'sk-share-counter'); ?></th>
						<td>
							<code>shared_counts_total</code>, <code>shared_counts</code> (sum), <code>mashsb_shares</code>, <code>mashsharer_total_shares</code>
							<?php esc_html_e('plus any keys you add below. The largest sensible value wins.', 'sk-share-counter'); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('ShareThis count API', 'sk-share-counter'); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[legacy_sharethis_api]" value="1" <?php checked(! empty($settings['legacy_sharethis_api'])); ?> />
								<?php esc_html_e('Recover old ShareThis totals from count-server.sharethis.com for each post permalink.', 'sk-share-counter'); ?>
							</label>
							<p class="description">
								<?php esc_html_e('Use this for sites that previously used the ShareThis Share Buttons plugin, such as pages with sharethis-inline-share-buttons.', 'sk-share-counter'); ?>
							</p>
							<label>
								<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[legacy_sharethis_wd]" value="1" <?php checked(! empty($settings['legacy_sharethis_wd'])); ?> />
								<?php esc_html_e('Use ShareThis legacy widget endpoint (wd=true). Enable this only for older wd.sharethis.com widgets.', 'sk-share-counter'); ?>
							</label>
							<p>
								<label for="skshco-legacy-sharethis-base-url"><?php esc_html_e('Old site base URL', 'sk-share-counter'); ?></label><br />
								<input type="url" name="<?php echo esc_attr(self::OPTION); ?>[legacy_sharethis_base_url]" id="skshco-legacy-sharethis-base-url" value="<?php echo esc_attr((string) $settings['legacy_sharethis_base_url']); ?>" class="regular-text" placeholder="https://www.kanunkhabar.com/" />
							</p>
							<p class="description">
								<?php esc_html_e('Optional but important after migration or local testing. The importer keeps the current post path but queries ShareThis under this old domain, for example https://www.kanunkhabar.com/interview/26084/.', 'sk-share-counter'); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="skshco-legacy-meta-keys"><?php esc_html_e('Extra post meta keys', 'sk-share-counter'); ?></label></th>
						<td>
							<textarea name="<?php echo esc_attr(self::OPTION); ?>[legacy_meta_keys]" id="skshco-legacy-meta-keys" class="large-text" rows="4" placeholder="my_old_share_total"><?php echo esc_textarea($settings['legacy_meta_keys']); ?></textarea>
							<p class="description"><?php esc_html_e('One key per line (from your previous plugin or custom field). Saved as part of the main settings form.', 'sk-share-counter'); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e('Auto-import on first visit', 'sk-share-counter'); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[legacy_auto_recover]" value="1" <?php checked(! empty($settings['legacy_auto_recover'])); ?> />
								<?php esc_html_e('When someone views a post once, copy legacy totals from the enabled recovery sources into this plugin (only if not already imported for that post).', 'sk-share-counter'); ?>
							</label>
						</td>
					</tr>
				</table>
				<p>
					<?php
					$import_url = wp_nonce_url(
						admin_url('admin-post.php?action=skshco_import_legacy_counts'),
						'skshco_import_legacy'
					);
					$migrate_url = wp_nonce_url(
						admin_url('admin-post.php?action=skshco_migrate_old_prefix'),
						'skshco_migrate_old_prefix'
					);
					?>
					<a href="<?php echo esc_url($import_url); ?>" class="button button-secondary"><?php esc_html_e('Run bulk import for all published posts', 'sk-share-counter'); ?></a>
					<a href="<?php echo esc_url($migrate_url); ?>" class="button button-secondary"><?php esc_html_e('Migrate old prefix (_scs_ → _skshco_)', 'sk-share-counter'); ?></a>
				</p>
				<p class="description"><?php esc_html_e('Bulk import updates every published post immediately. Developers can adjust keys with the filter skshco_legacy_share_meta_keys and URLs with skshco_legacy_sharethis_urls.', 'sk-share-counter'); ?></p>

				<h2><?php esc_html_e('Live style & placement preview', 'sk-share-counter'); ?></h2>
				<p class="description"><?php esc_html_e('Updates instantly when you change placement, size, shape, or colors. Scroll the mini page to see the sticky bottom bar behavior.', 'sk-share-counter'); ?></p>
				<fieldset class="skshco-fieldset skshco-preview-device-toggle">
					<label>
						<input type="radio" name="skshco_preview_device" value="desktop" checked />
						<?php esc_html_e('Preview desktop placement', 'sk-share-counter'); ?>
					</label>
					<label>
						<input type="radio" name="skshco_preview_device" value="mobile" />
						<?php esc_html_e('Preview mobile placement', 'sk-share-counter'); ?>
					</label>
				</fieldset>
				<div id="skshco-style-preview" class="skshco-style-preview">
					<div
						id="skshco-preview-viewport"
						class="skshco-preview-viewport"
						data-initial-desktop-placement="<?php echo esc_attr($settings['desktop_placement']); ?>"
						data-initial-mobile-placement="<?php echo esc_attr($settings['mobile_placement']); ?>"
					>
						<div class="skshco-preview-chrome">
							<div class="skshco-preview-scroll" id="skshco-preview-scroll">
								<div class="skshco-preview-fake-content">
									<p class="skshco-preview-fake-title"><?php esc_html_e('Sample post', 'sk-share-counter'); ?></p>
									<?php
									for ($i = 0; $i < 8; $i++) {
										echo '<p class="skshco-preview-fake-line"></p>';
									}
									?>
									<p class="skshco-preview-scroll-hint"><?php esc_html_e('Scroll ↓', 'sk-share-counter'); ?></p>
									<?php
									for ($i = 0; $i < 6; $i++) {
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
										<?php
										// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										echo self::preview_bar_inner_markup($settings);
										?>
									</aside>
								</div>
							</div>
							<aside
								id="skshco-preview-host-vertical"
								class="skshco-preview-host skshco-share-bar skshco-share-bar--vertical skshco-is-vertical <?php echo esc_attr($vertical_fixed); ?> skshco-admin-preview-bar skshco-admin-preview-floating-side skshco-size--<?php echo esc_attr($settings['button_size']); ?> skshco-shape--<?php echo esc_attr($settings['button_shape']); ?> skshco-theme--<?php echo esc_attr($settings['color_theme']); ?>"
								<?php echo $settings['color_theme'] === 'custom' ? 'style="--skshco-custom-color:' . esc_attr($settings['custom_color']) . '"' : ''; ?>
							>
								<?php
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								echo self::preview_bar_inner_markup($settings);
								?>
							</aside>
						</div>
					</div>
					<p id="skshco-preview-dynamic-hint" class="description skshco-preview-dynamic-hint"></p>
				</div>

				<h2><?php esc_html_e('Networks', 'sk-share-counter'); ?></h2>
				<p class="description"><?php esc_html_e('Drag to reorder. Use the checkboxes to enable or disable each network.', 'sk-share-counter'); ?></p>
				<ul id="skshco-network-list" class="skshco-network-list">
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
						$checked = isset($enabled_set[ $slug ]);
						?>
						<li class="skshco-network-item" data-network="<?php echo esc_attr($slug); ?>">
							<input type="hidden" name="<?php echo esc_attr(self::OPTION); ?>[network_order][]" value="<?php echo esc_attr($slug); ?>" />
							<span class="skshco-drag-handle" aria-hidden="true">&#9776;</span>
							<label>
								<input type="checkbox" name="<?php echo esc_attr(self::OPTION); ?>[enabled_networks][]" value="<?php echo esc_attr($slug); ?>" <?php checked($checked); ?> />
								<?php echo esc_html($label); ?>
							</label>
						</li>
						<?php
					}
					?>
				</ul>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
