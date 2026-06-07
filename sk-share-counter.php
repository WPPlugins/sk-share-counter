<?php
/**
 * Plugin Name: Sk Share Counter
 * Description: Social share buttons with multiplier, placement options (floating sidebar / bottom bar), styling, and expandable networks.
 * Version: 1.4.0
 * Requires at least: 5.8
 * Tested up to: 7.0
 * Requires PHP: 7.4
 * Author: khanalsaroj083
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sk-share-counter
 * Domain Path: /languages
 *
 * @package Skshco
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

define('SKSHCO_VERSION', '1.4.0');
define('SKSHCO_PLUGIN_FILE', __FILE__);
define('SKSHCO_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SKSHCO_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once SKSHCO_PLUGIN_DIR . 'includes/Plugin.php';

Skshco\Plugin::instance();
