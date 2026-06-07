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
		var $list = $('#skshco-network-list');
		if ($list.length && typeof $list.sortable === 'function') {
			$list.sortable({
				handle: '.skshco-drag-handle',
				axis: 'y',
				placeholder: 'skshco-network-placeholder',
				update: function () {}
			});
		}

		function toggleCustomColor() {
			var custom = $('input.skshco-color-theme[value="custom"]').is(':checked');
			$('#skshco-custom-color').prop('disabled', !custom);
		}

		$('input.skshco-color-theme').on('change', toggleCustomColor);
		toggleCustomColor();

		$(
			'#skshco-button-size, input[name="skshco_settings[button_shape]"], input.skshco-color-theme, #skshco-custom-color, input[name="skshco_settings[desktop_placement]"], input[name="skshco_settings[mobile_placement]"], input[name="skshco_preview_device"]'
		).on('change input', syncStylePreview);
		syncStylePreview();
	});
})(jQuery);
