(function ($) {
	'use strict';

	var hBase =
		'skshco-preview-host skshco-share-bar skshco-share-bar--horizontal skshco-is-horizontal skshco-admin-preview-bar skshco-admin-preview-sticky';
	var vBase =
		'skshco-preview-host skshco-share-bar skshco-share-bar--vertical skshco-is-vertical skshco-admin-preview-bar skshco-admin-preview-floating-side';

	function applyThemeColors($hosts) {
		var theme = $('input.skshco-color-theme:checked').val() || 'official';
		var custom = $('#skshco-custom-color').val() || '#1877F2';

		$hosts.each(function () {
			var $host = $(this);
			if (theme === 'custom') {
				$host.css('--skshco-custom-color', custom);
				$host.find('.skshco-preview-faux-btn').removeAttr('style');
			} else {
				$host.css('--skshco-custom-color', '');
				$host.find('.skshco-preview-faux-btn').each(function () {
					var c = $(this).data('official-color');
					if (c) {
						$(this).attr('style', '--skshco-btn-official:' + c);
					}
				});
			}
		});
	}

	function syncPlacementHint(placement) {
		var $hint = $('#skshco-preview-dynamic-hint');
		if (!$hint.length || typeof skshcoAdminPreview === 'undefined') {
			return;
		}
		var t = '';
		if (placement === 'vertical_left' || placement === 'vertical_right') {
			t = skshcoAdminPreview.hintVertical;
		} else if (placement === 'dual_left' || placement === 'dual_right') {
			t = skshcoAdminPreview.hintDual;
		} else {
			t = skshcoAdminPreview.hintHorizontal;
		}
		$hint.text(t);
	}

	function syncStylePreview() {
		var $h = $('#skshco-preview-host-horizontal');
		var $v = $('#skshco-preview-host-vertical');
		var $anchor = $('#skshco-preview-horizontal-anchor');
		if (!$h.length || !$v.length) {
			return;
		}

		var previewDevice = $('input[name="skshco_preview_device"]:checked').val() || 'desktop';
		var placementName =
			previewDevice === 'mobile' ? 'skshco_settings[mobile_placement]' : 'skshco_settings[desktop_placement]';
		var initialKey = previewDevice === 'mobile' ? 'initial-mobile-placement' : 'initial-desktop-placement';
		var placement =
			$('input[name="' + placementName + '"]:checked').val() ||
			$('#skshco-preview-viewport').data(initialKey) ||
			'vertical_left';
		var size = $('#skshco-button-size').val() || 'medium';
		var shape = $('input[name="skshco_settings[button_shape]"]:checked').val() || 'rounded';
		var theme = $('input.skshco-color-theme:checked').val() || 'official';

		var sizeShapeTheme = ' skshco-size--' + size + ' skshco-shape--' + shape + ' skshco-theme--' + theme;

		var showH =
			placement === 'horizontal_post' ||
			placement === 'horizontal_sticky_mobile' ||
			placement === 'dual_left' ||
			placement === 'dual_right';
		var showV =
			placement === 'vertical_left' ||
			placement === 'vertical_right' ||
			placement === 'dual_left' ||
			placement === 'dual_right';

		$anchor.toggle(showH);
		$v.toggle(showV);

		var hPlacementClass = 'skshco-placement--horizontal_post';
		var hExtra = '';
		if (placement === 'horizontal_sticky_mobile') {
			hPlacementClass = 'skshco-placement--horizontal_sticky_mobile';
			hExtra = ' skshco-sticky-mobile';
		}

		$h.attr('class', hBase + sizeShapeTheme + ' ' + hPlacementClass + hExtra);

		var vSide =
			placement === 'vertical_right' || placement === 'dual_right' ? 'skshco-is-fixed-right' : 'skshco-is-fixed-left';
		var vPlacement =
			placement === 'vertical_right' || placement === 'dual_right'
				? 'skshco-placement--vertical_right'
				: 'skshco-placement--vertical_left';

		$v.attr('class', vBase + ' ' + vSide + ' ' + vPlacement + sizeShapeTheme);

		applyThemeColors($h.add($v));
		syncPlacementHint(placement);
	}

	$(function () {
		// ---------------------------------------------------------------------
		// Tab Switching Logic
		// ---------------------------------------------------------------------
		function switchTab(tabId) {
			if (!tabId) {
				return;
			}
			$('.skshco-nav-tab').removeClass('is-active').attr('aria-selected', 'false');
			$('.skshco-tab-pane').removeClass('is-active');

			var $targetTab = $('.skshco-nav-tab[data-tab="' + tabId + '"]');
			var $targetPane = $('#' + tabId);

			if ($targetTab.length && $targetPane.length) {
				$targetTab.addClass('is-active').attr('aria-selected', 'true');
				$targetPane.addClass('is-active');
				try {
					localStorage.setItem('skshco_active_tab', tabId);
				} catch (e) {}
			}
		}

		$('.skshco-nav-tab').on('click', function (e) {
			e.preventDefault();
			var tabId = $(this).data('tab');
			switchTab(tabId);
		});

		// Restore tab on page load
		var savedTab = 'tab-placement';
		try {
			savedTab = localStorage.getItem('skshco_active_tab') || 'tab-placement';
		} catch (e) {
			savedTab = 'tab-placement';
		}
		if (window.location.hash) {
			var hash = window.location.hash.replace('#', '');
			if ($('#' + hash).length) {
				savedTab = hash;
			}
		}
		switchTab(savedTab);

		// ---------------------------------------------------------------------
		// Visual Radio Card Selection
		// ---------------------------------------------------------------------
		$(document).on('click', '.skshco-card-radio', function (e) {
			// Don't double trigger if clicked directly on input
			if ($(e.target).is('input[type="radio"]')) {
				return;
			}
			var $card = $(this);
			var $radio = $card.find('input[type="radio"]');
			if ($radio.length) {
				var name = $radio.attr('name');
				$('input[name="' + name + '"]')
					.closest('.skshco-card-radio')
					.removeClass('is-selected');
				$radio.prop('checked', true).trigger('change');
				$card.addClass('is-selected');

				// Sync hidden select if it's the size radio
				if ($radio.hasClass('skshco-size-radio')) {
					$('#skshco-button-size').val($radio.val()).trigger('change');
				}
			}
		});

		// ---------------------------------------------------------------------
		// Display Rules Checkbox Card Toggle
		// ---------------------------------------------------------------------
		$(document).on('click', '.skshco-card-checkbox', function (e) {
			if ($(e.target).is('input[type="checkbox"]')) {
				return;
			}
			var $card = $(this);
			var $cb = $card.find('input[type="checkbox"]');
			if ($cb.length) {
				var isChecked = !$cb.prop('checked');
				$cb.prop('checked', isChecked).trigger('change');
				$card.toggleClass('is-selected', isChecked);
			}
		});

		// Sync initial states
		$('input[type="radio"]:checked').each(function () {
			$(this).closest('.skshco-card-radio').addClass('is-selected');
		});
		$('input[type="checkbox"]:checked').each(function () {
			$(this).closest('.skshco-card-checkbox').addClass('is-selected');
		});

		// ---------------------------------------------------------------------
		// Social Networks Sortable & Toggle
		// ---------------------------------------------------------------------
		var $list = $('#skshco-network-list');
		if ($list.length && typeof $list.sortable === 'function') {
			$list.sortable({
				handle: '.skshco-drag-handle',
				axis: 'y',
				placeholder: 'skshco-network-placeholder',
				update: function () {}
			});
		}

		$('.skshco-network-toggle').on('change', function () {
			var $row = $(this).closest('.skshco-modern-network-item');
			$row.toggleClass('is-disabled', !this.checked);
		});

		// ---------------------------------------------------------------------
		// Color Picker & Color Theme Handling
		// ---------------------------------------------------------------------
		function toggleCustomColorPanel() {
			var isCustom = $('input.skshco-color-theme[value="custom"]').is(':checked');
			if (isCustom) {
				$('#skshco-custom-color-panel').slideDown(150);
			} else {
				$('#skshco-custom-color-panel').slideUp(150);
			}
		}

		$('input.skshco-color-theme').on('change', function () {
			toggleCustomColorPanel();
			syncStylePreview();
		});

		// Initialize WordPress Color Picker if available
		var $customColor = $('#skshco-custom-color');
		if ($customColor.length && typeof $.fn.wpColorPicker === 'function') {
			$customColor.wpColorPicker({
				change: function (event, ui) {
					var hex = ui.color.toString();
					$('.skshco-custom-color-chip').css('background', hex);
					syncStylePreview();
				},
				clear: function () {
					syncStylePreview();
				}
			});
		}

		// Quick Palette Preset Chips
		$('.skshco-palette-chip').on('click', function (e) {
			e.preventDefault();
			var hex = $(this).data('color');
			if (!hex) {
				return;
			}
			$customColor.val(hex);
			if (typeof $.fn.wpColorPicker === 'function' && $customColor.data('wpWpColorPicker')) {
				$customColor.wpColorPicker('color', hex);
			} else {
				$customColor.trigger('input').trigger('change');
			}
			$('.skshco-custom-color-chip').css('background', hex);
			syncStylePreview();
		});

		// ---------------------------------------------------------------------
		// 1-Click Shortcode Copy
		// ---------------------------------------------------------------------
		$('.skshco-copy-code').on('click', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var text = $btn.data('code') || $btn.closest('.skshco-code-box').find('code').text();
			if (!text) {
				return;
			}

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(function () {
					var orig = $btn.html();
					$btn.html('✓ Copied!');
					window.setTimeout(function () {
						$btn.html(orig);
					}, 2000);
				});
			} else {
				// Fallback
				var $temp = $('<textarea>');
				$('body').append($temp);
				$temp.val(text).select();
				document.execCommand('copy');
				$temp.remove();
				var orig = $btn.html();
				$btn.html('✓ Copied!');
				window.setTimeout(function () {
					$btn.html(orig);
				}, 2000);
			}
		});

		// ---------------------------------------------------------------------
		// Top & Sidebar Save Buttons
		// ---------------------------------------------------------------------
		$('.skshco-top-save-btn, .skshco-sidebar-save-btn').on('click', function (e) {
			e.preventDefault();
			$('#skshco-settings-form').submit();
		});

		// ---------------------------------------------------------------------
		// Live Preview Triggers
		// ---------------------------------------------------------------------
		$(
			'#skshco-button-size, input[name="skshco_settings[button_shape]"], input.skshco-color-theme, #skshco-custom-color, input[name="skshco_settings[desktop_placement]"], input[name="skshco_settings[mobile_placement]"], input[name="skshco_preview_device"]'
		).on('change input', syncStylePreview);

		syncStylePreview();
	});
})(jQuery);
