<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package CookieFort
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'includes/class-cookiefort-config.php';

$cookiefort_settings = get_option( CookieFort_Config::OPTION_KEY, array() );

if ( is_array( $cookiefort_settings ) && ! empty( $cookiefort_settings['property_id'] ) ) {
	CookieFort_Config::clear_cache( $cookiefort_settings['property_id'] );
}

CookieFort_Config::unschedule_cron();
delete_option( CookieFort_Config::OPTION_KEY );
delete_option( CookieFort_Config::ACTIVATION_REDIRECT_KEY );
