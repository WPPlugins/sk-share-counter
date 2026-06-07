<?php
/**
 * Main plugin bootstrap.
 *
 * @package Skshco
 */

declare(strict_types=1);

namespace Skshco;

if (! defined('ABSPATH')) {
	exit;
}

final class Plugin
{
	private static ?Plugin $instance = null;

	public static function instance(): Plugin
	{
		if (self::$instance === null) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct()
	{
		add_action('plugins_loaded', [$this, 'init']);
	}

	public function init(): void
	{
		require_once SKSHCO_PLUGIN_DIR . 'includes/Networks.php';
		require_once SKSHCO_PLUGIN_DIR . 'includes/Settings.php';
		require_once SKSHCO_PLUGIN_DIR . 'includes/Share_Count.php';
		require_once SKSHCO_PLUGIN_DIR . 'includes/Post_Meta.php';
		require_once SKSHCO_PLUGIN_DIR . 'includes/Legacy_Share_Count.php';
		require_once SKSHCO_PLUGIN_DIR . 'includes/Tracking.php';
		require_once SKSHCO_PLUGIN_DIR . 'includes/Frontend.php';

		Settings::instance()->register();
		Post_Meta::instance()->register();
		Legacy_Share_Count::register();
		Tracking::instance()->register();
		Frontend::instance()->register();
	}
}
