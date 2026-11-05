<?php
/**
 * Network definitions and share URL builders.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Networks
{
	/**
	 * @return array<string, array{label:string, official_color:string}>
	 */
	public static function definitions(): array
	{
		return [
			'facebook'  => [
				'label'           => __('Facebook', 'sk-share-counter'),
				'official_color'  => '#1877F2',
			],
			'x'         => [
				'label'           => __('X', 'sk-share-counter'),
				'official_color'  => '#000000',
			],
			'whatsapp'  => [
				'label'           => __('WhatsApp', 'sk-share-counter'),
				'official_color'  => '#25D366',
			],
			'messenger' => [
				'label'           => __('Messenger', 'sk-share-counter'),
				'official_color'  => '#0084FF',
			],
			'linkedin'  => [
				'label'           => __('LinkedIn', 'sk-share-counter'),
				'official_color'  => '#0A66C2',
			],
			'pinterest' => [
				'label'           => __('Pinterest', 'sk-share-counter'),
				'official_color'  => '#E60023',
			],
			'telegram'  => [
				'label'           => __('Telegram', 'sk-share-counter'),
				'official_color'  => '#26A5E4',
			],
			'email'     => [
				'label'           => __('Email', 'sk-share-counter'),
				'official_color'  => '#555555',
			],
		];
	}

	public static function default_order(): array
	{
		return array_keys(self::definitions());
	}

	/**
	 * @param array<string, mixed> $settings Sanitized plugin settings.
	 */
	public static function share_url(string $network, string $url, string $title, array $settings): string
	{
		$encoded_url   = rawurlencode($url);
		$encoded_title = rawurlencode($title);

		switch ($network) {
			case 'facebook':
				return 'https://www.facebook.com/sharer/sharer.php?u=' . $encoded_url;
			case 'x':
				return 'https://twitter.com/intent/tweet?url=' . $encoded_url . '&text=' . $encoded_title;
			case 'linkedin':
				return 'https://www.linkedin.com/sharing/share-offsite/?url=' . $encoded_url;
			case 'whatsapp':
				return 'https://wa.me/?text=' . $encoded_title . '%20' . $encoded_url;
			case 'pinterest':
				return 'https://pinterest.com/pin/create/button/?url=' . $encoded_url . '&description=' . $encoded_title;
			case 'messenger':
				$app_id = isset($settings['facebook_app_id']) ? trim((string) $settings['facebook_app_id']) : '';
				if ($app_id === '') {
					/**
					 * Fallback when no Facebook App ID is configured: open generic Facebook sharer.
					 * Configure App ID under Settings for the Messenger Send dialog.
					 */
					return 'https://www.facebook.com/sharer/sharer.php?u=' . $encoded_url;
				}

				return 'https://www.facebook.com/dialog/send?link=' . $encoded_url
					. '&app_id=' . rawurlencode($app_id)
					. '&redirect_uri=' . $encoded_url;
			case 'telegram':
				return 'https://t.me/share/url?url=' . $encoded_url . '&text=' . $encoded_title;
			case 'email':
				return 'mailto:?subject=' . $encoded_title . '&body=' . $encoded_title . '%20' . $encoded_url;
			default:
				return $url;
		}
	}
}
