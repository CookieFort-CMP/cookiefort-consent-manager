<?php
/**
 * Plugin Name:       CookieFort Consent Manager
 * Plugin URI:        https://cookiefort.com
 * Description:       Easily install the CookieFort consent banner on your WordPress site using your Property ID.
 * Version:           1.0.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            CookieFort
 * Author URI:        https://cookiefort.com/about
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cookiefort-consent-manager
 * Domain Path:       /languages
 *
 * @package CookieFort
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'COOKIEFORT_VERSION', '1.0.4' );
define( 'COOKIEFORT_PLUGIN_FILE', __FILE__ );
define( 'COOKIEFORT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'COOKIEFORT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'COOKIEFORT_API_BASE', 'https://cookiefort.com/api/v1' );
define( 'COOKIEFORT_WIDGET_URL', 'https://cookiefort.com/api/v1/widget.js' );
define( 'COOKIEFORT_CACHE_TTL', HOUR_IN_SECONDS );

require_once COOKIEFORT_PLUGIN_DIR . 'includes/class-cookiefort-config.php';
require_once COOKIEFORT_PLUGIN_DIR . 'includes/class-cookiefort-api.php';
require_once COOKIEFORT_PLUGIN_DIR . 'includes/class-cookiefort.php';

/**
 * Boot the plugin.
 *
 * @return CookieFort
 */
function cookiefort() {
	static $instance = null;

	if ( null === $instance ) {
		$instance = new CookieFort();
		$instance->init();
	}

	return $instance;
}

cookiefort();

register_activation_hook(
	__FILE__,
	static function () {
		if ( ! get_option( CookieFort_Config::OPTION_KEY ) ) {
			add_option(
				CookieFort_Config::OPTION_KEY,
				CookieFort_Config::default_settings()
			);
		}

		CookieFort_Config::ensure_cron_scheduled();

		// Flag for admin_init redirect (cannot redirect reliably inside this hook).
		// Use a string fallback: WP.org 1.0.1 tagged the bootstrap with this
		// constant before class-cookiefort-config.php defined it.
		$redirect_option = defined( 'CookieFort_Config::ACTIVATION_REDIRECT_KEY' )
			? CookieFort_Config::ACTIVATION_REDIRECT_KEY
			: 'cookiefort_do_activation_redirect';

		update_option( $redirect_option, get_current_user_id(), false );
	}
);

register_deactivation_hook(
	__FILE__,
	static function () {
		$settings = CookieFort_Config::get_settings();

		if ( ! empty( $settings['property_id'] ) ) {
			CookieFort_Config::clear_cache( $settings['property_id'] );
		}

		CookieFort_Config::unschedule_cron();
	}
);
