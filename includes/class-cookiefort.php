<?php
/**
 * Main plugin orchestrator.
 *
 * @package CookieFort
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CookieFort {

	/**
	 * Initialize hooks and sub-components.
	 */
	public function init() {
		add_action( CookieFort_Config::CRON_HOOK, array( 'CookieFort_Config', 'cron_refresh_config' ) );
		add_action( CookieFort_Config::CRON_HOOK_SOON, array( 'CookieFort_Config', 'cron_refresh_config' ) );
		add_action( 'update_option_' . CookieFort_Config::OPTION_KEY, array( 'CookieFort_Config', 'ensure_cron_scheduled' ) );
		CookieFort_Config::ensure_cron_scheduled();

		$plugin = plugin_basename( COOKIEFORT_PLUGIN_FILE );
		add_filter( "wp_consent_api_registered_{$plugin}", '__return_true' );
		add_filter( 'wp_get_consent_type', array( $this, 'filter_wp_consent_type' ) );

		if ( is_admin() ) {
			require_once COOKIEFORT_PLUGIN_DIR . 'admin/class-cookiefort-admin.php';
			$admin = new CookieFort_Admin();
			$admin->init();
		}

		require_once COOKIEFORT_PLUGIN_DIR . 'public/class-cookiefort-public.php';
		$public = new CookieFort_Public();
		$public->init();
	}

	/**
	 * Report opt-in while the CookieFort widget is injected.
	 *
	 * Sites without a Property ID, or with injection turned off, keep whatever
	 * consent type another plugin already set.
	 *
	 * @param string $consent_type Consent type from earlier filters.
	 * @return string
	 */
	public function filter_wp_consent_type( $consent_type ) {
		if ( null !== CookieFort_Config::get_runtime_config() ) {
			return 'optin';
		}

		return $consent_type;
	}
}
