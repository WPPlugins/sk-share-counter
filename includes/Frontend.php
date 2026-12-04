<?php
/**
 * Front-end assets and button markup.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Frontend
{
	private static ?Frontend $instance = null;

	/**
	 * Guards wp_localize_script so a page that renders both the floating bar
	 * and [skshco_share_bar] localizes skshcoTracking only once.
	 */
	private bool $assets_enqueued = false;

	public static function instance(): Frontend
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function register(): void
	{
		add_action('wp_enqueue_scripts', [$this, 'enqueue']);
		add_action('wp_footer', [$this, 'render_floating_bars'], 20);
		add_filter('body_class', [$this, 'body_class']);
		add_shortcode('skshco_share_bar', [$this, 'shortcode']);
	}

	public function enqueue(): void
	{
		if (! $this->should_output()) {
			return;
		}

		$this->enqueue_frontend_assets();
	}

	public function shortcode(): string
	{
		if (! is_singular()) {
			return '';
		}

		$this->enqueue_forced();

		// Inline bar for manual embed (does not add a second floating bar).
		return $this->render_bar_html('horizontal', 'horizontal_post', true);
	}

	/**
	 * Enqueue assets when shortcode runs before wp_enqueue_scripts main check.
	 */
	private function enqueue_forced(): void
	{
		$this->enqueue_frontend_assets();
	}

	private function enqueue_frontend_assets(): void
	{
		if ($this->assets_enqueued) {
			return;
		}
		$this->assets_enqueued = true;

		wp_enqueue_style(
			'skshco-frontend',
			SKSHCO_PLUGIN_URL . 'assets/css/frontend.css',
			[],
			SKSHCO_VERSION
		);

		wp_enqueue_script(
			'skshco-frontend',
			SKSHCO_PLUGIN_URL . 'assets/js/frontend.js',
			[],
			SKSHCO_VERSION,
			true
		);

		$post_id = get_queried_object_id();
		if ($post_id > 0 && is_singular()) {
			wp_localize_script(
				'skshco-frontend',
				'skshcoTracking',
				[
					'ajaxUrl' => admin_url('admin-ajax.php'),
					'postId'  => $post_id,
					'nonce'   => wp_create_nonce('skshco_tracking_' . $post_id),
				]
			);
		} else {
			wp_localize_script(
				'skshco-frontend',
				'skshcoTracking',
				[
					'ajaxUrl' => admin_url('admin-ajax.php'),
					'postId'  => 0,
					'nonce'   => '',
				]
			);
		}
	}

	private function should_output(): bool
	{
		if (! $this->matches_display_context()) {
			return false;
		}

		$enabled = Settings::get()['enabled_networks'];

		return $enabled !== [];
	}

	private function matches_display_context(): bool
	{
		$settings   = Settings::get();
		$display_on = isset($settings['display_on']) && is_array($settings['display_on']) ? $settings['display_on'] : ['post'];

		if (is_front_page() || is_home()) {
			return in_array('home', $display_on, true);
		}
		if (is_single()) {
			return in_array('post', $display_on, true);
		}
		if (is_page()) {
			return in_array('page', $display_on, true);
		}
		if (is_author()) {
			return in_array('author', $display_on, true);
		}
		if (is_archive()) {
			return in_array('archive', $display_on, true);
		}

		return false;
	}

	/**
	 * @param string[] $classes
	 * @return string[]
	 */
	public function body_class($classes)
	{
		if (! is_array($classes) || ! $this->should_output()) {
			return $classes;
		}

		$settings = Settings::get();
		$placements = [
			'desktop' => $settings['desktop_placement'],
			'mobile'  => $settings['mobile_placement'],
		];

		foreach ($placements as $device => $p) {
			if ($p === 'horizontal_post' || $p === 'horizontal_sticky_mobile') {
				$classes[] = 'skshco-share-float-bottom-' . $device;
			} elseif ($p === 'vertical_left' || $p === 'vertical_right') {
				$classes[] = 'skshco-share-float-side-' . $device;
			} elseif ($p === 'dual_left' || $p === 'dual_right') {
				$classes[] = 'skshco-share-float-bottom-' . $device;
				$classes[] = 'skshco-share-float-side-' . $device;
			}
		}

		return array_values(array_unique($classes));
	}

	public function render_floating_bars(): void
	{
		if (! $this->should_output()) {
			return;
		}

		$settings = Settings::get();

		if ($settings['enabled_networks'] === []) {
			return;
		}

		$this->render_bars_for_placement((string) $settings['desktop_placement'], 'desktop');
		$this->render_bars_for_placement((string) $settings['mobile_placement'], 'mobile');
	}

	private function render_bars_for_placement(string $p, string $device): void
	{
		if ($p === 'vertical_left' || $p === 'vertical_right') {
			$vertical_placement = $this->vertical_placement_for($p);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_bar_html('vertical', $vertical_placement, false, $device);

			return;
		}

		if ($p === 'horizontal_post' || $p === 'horizontal_sticky_mobile') {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_bar_html('horizontal', $p, false, $device);

			return;
		}

		if ($p === 'dual_left' || $p === 'dual_right') {
			$vertical_placement = $this->vertical_placement_for($p);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_bar_html('vertical', $vertical_placement, false, $device);
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $this->render_bar_html('horizontal', 'horizontal_post', false, $device);
		}
	}

	private function vertical_placement_for(string $placement): string
	{
		if ($placement === 'dual_left') {
			return 'vertical_left';
		}
		if ($placement === 'dual_right') {
			return 'vertical_right';
		}

		return $placement;
	}

	/**
	 * @param 'horizontal'|'vertical'     $context
	 * @param null|'vertical_left'|'vertical_right'|'horizontal_post'|'horizontal_sticky_mobile' $placement_override
	 */
	private function render_bar_html(string $context, ?string $placement_override, bool $inline_layout, string $device = ''): string
	{
		$settings = Settings::get();
		if ($settings['enabled_networks'] === []) {
			return '';
		}

		$share_context = $this->current_share_context($inline_layout);
		$url           = $share_context['url'];
		$title         = $share_context['title'];
		$post_id       = $share_context['post_id'];
		$count         = $share_context['count'];
		if (! is_string($url)) {
			return '';
		}
		$formatted_count = Share_Count::format($count);
		$placement       = $placement_override ?? $settings['placement'];

		$classes = [
			'skshco-share-bar',
			'skshco-share-bar--' . $context,
			'skshco-placement--' . $placement,
			'skshco-size--' . $settings['button_size'],
			'skshco-shape--' . $settings['button_shape'],
			'skshco-theme--' . $settings['color_theme'],
		];

		if ($inline_layout) {
			$classes[] = 'skshco-share-bar--inline';
		}

		if ($device === 'desktop' || $device === 'mobile') {
			$classes[] = 'skshco-device--' . $device;
		}

		if ($placement === 'vertical_left') {
			$classes[] = 'skshco-is-vertical';
			$classes[] = 'skshco-is-fixed-left';
		} elseif ($placement === 'vertical_right') {
			$classes[] = 'skshco-is-vertical';
			$classes[] = 'skshco-is-fixed-right';
		} else {
			$classes[] = 'skshco-is-horizontal';
			if (! $inline_layout) {
				$classes[] = 'skshco-is-floating-bottom';
				if ($placement === 'horizontal_sticky_mobile') {
					$classes[] = 'skshco-sticky-mobile';
				}
			}
		}

		$classes = apply_filters('skshco_bar_classes', $classes, $placement, $device, $post_id, $inline_layout);

		$wrapper_attrs = [
			'class'            => implode(' ', $classes),
			'data-post-id'     => (string) $post_id,
			'data-share-total' => (string) $count,
		];

		$inline_styles = [];
		if ($settings['color_theme'] === 'custom') {
			$inline_styles[] = '--skshco-custom-color:' . esc_attr($settings['custom_color']);
		}

		$bottom_offset = apply_filters('skshco_bottom_offset', '', $placement, $device, $post_id);
		if (! empty($bottom_offset) && ! $inline_layout) {
			$offset_val = is_numeric($bottom_offset) ? $bottom_offset . 'px' : esc_attr((string) $bottom_offset);
			$inline_styles[] = '--skshco-bottom-offset:' . $offset_val;
		}

		if (! empty($inline_styles)) {
			$wrapper_attrs['style'] = implode('; ', $inline_styles);
		}

		$attrs_str = '';
		foreach ($wrapper_attrs as $k => $v) {
			$attrs_str .= sprintf(' %s="%s"', esc_attr($k), esc_attr($v));
		}

		$networks = [];
		$defs     = Networks::definitions();
		$order    = isset($settings['network_order']) && is_array($settings['network_order'])
			? $settings['network_order']
			: Networks::default_order();
		$enabled  = array_flip($settings['enabled_networks']);

		foreach ($order as $slug) {
			if (! isset($enabled[ $slug ], $defs[ $slug ])) {
				continue;
			}
			$networks[] = $slug;
		}

		// Strictly limit to 4 primary networks to prevent wrapping and avoid overlapping page content.
		$networks = array_slice($networks, 0, 4);

		ob_start();
		?>
		<aside<?php echo $attrs_str; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<div class="skshco-share-bar__inner">
				<div class="skshco-share-count" aria-live="polite">
					<span class="skshco-share-count__label"><?php esc_html_e('Shares', 'sk-share-counter'); ?></span>
					<span class="skshco-share-count__value"><?php echo esc_html($formatted_count); ?></span>
				</div>
				<ul class="skshco-share-buttons" role="list">
					<?php
					foreach ($networks as $slug) {
						$share_url = Networks::share_url($slug, $url, $title, $settings);
						$label     = $defs[ $slug ]['label'];
						$official  = $defs[ $slug ]['official_color'];
						$style     = $settings['color_theme'] === 'official'
							? sprintf('style="--skshco-btn-official:%s"', esc_attr($official))
							: '';
						?>
						<li class="skshco-share-buttons__item">
							<a
								class="skshco-share-btn skshco-share-btn--<?php echo esc_attr($slug); ?>"
								href="<?php echo esc_url($share_url); ?>"
								target="_blank"
								rel="nofollow noopener noreferrer"
								aria-label="<?php echo esc_attr(sprintf(/* translators: %s: network name */ __('Share on %s', 'sk-share-counter'), $label)); ?>"
								<?php echo $settings['color_theme'] === 'official' ? $style : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							>
								<span class="skshco-share-btn__icon" aria-hidden="true"><?php echo self::icon_svg_static($slug); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
								<span class="screen-reader-text"><?php echo esc_html($label); ?></span>
							</a>
						</li>
						<?php
					}
					?>
				</ul>
			</div>
		</aside>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * @return array{url:string,title:string,post_id:int,count:int}
	 */
	private function current_share_context(bool $inline_layout = false): array
	{
		if (is_singular()) {
			$post = null;
			// Floating bars run in wp_footer, after theme loops/widgets may alter global $post.
			// Always bind singular floating bars (and non-loop embeds) to the queried post.
			if (! $inline_layout || ! in_the_loop()) {
				$queried_id = get_queried_object_id();
				if ($queried_id > 0) {
					$post = get_post($queried_id);
				}
			}
			if (! $post instanceof \WP_Post) {
				$post = get_post();
			}
			if ($post instanceof \WP_Post) {
				$url = get_permalink($post);
				if (is_string($url)) {
					return [
						'url'     => $url,
						'title'   => wp_strip_all_tags((string) get_the_title($post)),
						'post_id' => (int) $post->ID,
						'count'   => Share_Count::compute((int) $post->ID),
					];
				}
			}
		}

		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '/';
		$current_url = home_url($request_uri);

		return [
			'url'     => is_string($current_url) ? $current_url : home_url('/'),
			'title'   => wp_strip_all_tags((string) wp_get_document_title()),
			'post_id' => 0,
			'count'   => 0,
		];
	}

	public static function icon_svg_static(string $network): string
	{
		// Minimal inline SVGs for accessibility / no external font.
		$svgs = [
			'facebook'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>',
			'x'         => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>',
			'linkedin'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>',
			'whatsapp'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.435 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>',
			'pinterest' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M12.017 0C5.396 0 .029 5.367.029 11.987c0 5.079 3.158 9.417 7.618 11.174-.105-.949-.199-2.403.041-3.439.219-.937 1.406-5.957 1.406-5.957s-.359-.72-.359-1.781c0-1.663.967-2.911 2.168-2.911 1.024 0 1.518.769 1.518 1.688 0 1.029-.653 2.567-.992 3.992-.285 1.193.6 2.165 1.775 2.165 2.128 0 3.768-2.245 3.768-5.487 0-2.861-2.063-4.869-5.008-4.869-3.41 0-5.409 2.562-5.409 5.199 0 1.033.394 2.143.889 2.741.099.12.112.225.085.345-.09.375-.293 1.199-.334 1.363-.053.225-.172.271-.401.165-1.495-.69-2.433-2.878-2.433-4.646 0-3.776 2.748-7.252 7.92-7.252 4.158 0 7.392 2.967 7.392 6.923 0 4.135-2.607 7.462-6.233 7.462-1.214 0-2.354-.629-2.758-1.379l-.749 2.848c-.269 1.045-1.004 2.352-1.498 3.146 1.123.345 2.306.535 3.55.535 6.607 0 11.985-5.365 11.985-11.987C23.97 5.39 18.592.026 11.985.026L12.017 0z"/></svg>',
			'messenger' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M12 0C5.373 0 0 4.975 0 11.111c0 3.497 1.745 6.616 4.472 8.652V24l4.095-2.245c1.091.301 2.245.468 3.433.468 6.627 0 12-4.975 12-11.112C24 4.975 18.627 0 12 0zm1.191 14.963l-3.056-3.259-5.963 3.259L10.733 8l3.056 3.259 5.896-3.259-3.494 6.963z"/></svg>',
			'telegram'  => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z"/></svg>',
			'email'     => '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" xmlns="http://www.w3.org/2000/svg"><path d="M20 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/></svg>',
		];

		return $svgs[ $network ] ?? '<span class="skshco-share-btn__fallback">•</span>';
	}
}
