<?php
/**
 * Admin settings page and AJAX verification.
 *
 * @package CookieFort
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CookieFort_Admin {

	const PAGE_SLUG = 'cookiefort';

	/**
	 * Register admin hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'maybe_activation_redirect' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_cookiefort_verify_config', array( $this, 'ajax_verify_config' ) );
		add_filter(
			'plugin_action_links_' . plugin_basename( COOKIEFORT_PLUGIN_FILE ),
			array( $this, 'add_plugin_action_links' )
		);
	}

	/**
	 * Add a Settings link on the Plugins list table.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public function add_plugin_action_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) ),
			esc_html__( 'Settings', 'cookiefort-consent-manager' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Redirect the activating admin to the CookieFort settings page once.
	 *
	 * WordPress.org: redirect only to this plugin's own admin screen (not an
	 * external URL). Skip bulk / network activation and non-activating users.
	 */
	public function maybe_activation_redirect() {
		if ( wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( is_network_admin() ) {
			return;
		}

		if ( isset( $_GET['activate-multi'] ) ) {
			delete_option( CookieFort_Config::ACTIVATION_REDIRECT_KEY );
			return;
		}

		$redirect_user_id = (int) get_option( CookieFort_Config::ACTIVATION_REDIRECT_KEY, 0 );

		if ( $redirect_user_id <= 0 ) {
			return;
		}

		if ( get_current_user_id() !== $redirect_user_id ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			delete_option( CookieFort_Config::ACTIVATION_REDIRECT_KEY );
			return;
		}

		delete_option( CookieFort_Config::ACTIVATION_REDIRECT_KEY );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Add top-level CookieFort admin menu.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'CookieFort', 'cookiefort-consent-manager' ),
			__( 'CookieFort', 'cookiefort-consent-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' ),
			$this->get_menu_icon(),
			58
		);
	}

	/**
	 * URL of the CookieFort menu pictogram.
	 *
	 * Served as a file URL so WordPress renders an img tag (data-URI SVGs
	 * get CSS filters that hide multi-color artwork).
	 *
	 * @return string
	 */
	private function get_menu_icon() {
		$icon_path = COOKIEFORT_PLUGIN_DIR . 'assets/images/picto.svg';

		if ( ! is_readable( $icon_path ) ) {
			return 'dashicons-shield';
		}

		return COOKIEFORT_PLUGIN_URL . 'assets/images/picto.svg';
	}

	/**
	 * CSS that constrains the sidebar menu icon to dashicon size.
	 *
	 * @return string
	 */
	private function get_menu_icon_css() {
		return '#adminmenu #toplevel_page_cookiefort .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;object-fit:contain;opacity:1;}#adminmenu #toplevel_page_cookiefort:hover .wp-menu-image img,#adminmenu #toplevel_page_cookiefort.wp-has-current-submenu .wp-menu-image img,#adminmenu #toplevel_page_cookiefort.current .wp-menu-image img{opacity:1;}';
	}

	/**
	 * Register settings via Settings API.
	 */
	public function register_settings() {
		register_setting(
			'cookiefort_settings_group',
			CookieFort_Config::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => CookieFort_Config::default_settings(),
			)
		);
	}

	/**
	 * Sanitize and persist settings, then refresh remote config.
	 *
	 * @param array<string, mixed>|mixed $input Raw settings input.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ) {
		$current     = CookieFort_Config::get_settings();
		$input       = is_array( $input ) ? $input : array();
		$new_id      = CookieFort_Config::sanitize_property_id( $input['property_id'] ?? '' );
		$old_id      = CookieFort_Config::sanitize_property_id( $current['property_id'] ?? '' );
		$enabled     = ! empty( $input['enabled'] );

		if ( $old_id !== $new_id && '' !== $old_id ) {
			CookieFort_Config::clear_cache( $old_id );
		}

		$sanitized = array_merge(
			$current,
			array(
				'property_id' => $new_id,
				'enabled'     => $enabled,
				'last_error'  => '',
			)
		);

		if ( '' !== $new_id && $enabled ) {
			$result = CookieFort_Config::refresh_config( $new_id, true );

			if ( is_wp_error( $result ) ) {
				$sanitized['last_error'] = $result->get_error_message();
			} else {
				$sanitized['property_name'] = $result['property_name'] ?? '';
				$sanitized['tracking_mode'] = $result['tracking_mode'] ?? '';
				$sanitized['tracking_id']   = $result['tracking_id'] ?? '';
				$sanitized['last_fetch']    = time();
			}
		} elseif ( '' === $new_id ) {
			$sanitized['property_name'] = '';
			$sanitized['tracking_mode'] = '';
			$sanitized['tracking_id']   = '';
			$sanitized['last_error']    = '';
		}

		return $sanitized;
	}

	/**
	 * Enqueue admin scripts on the settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		wp_register_style( 'cookiefort-admin-menu', false, array(), COOKIEFORT_VERSION );
		wp_enqueue_style( 'cookiefort-admin-menu' );
		wp_add_inline_style( 'cookiefort-admin-menu', $this->get_menu_icon_css() );

		if ( 'toplevel_page_' . self::PAGE_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'cookiefort-geist',
			COOKIEFORT_PLUGIN_URL . 'assets/fonts/geist-sans/latin.css',
			array(),
			COOKIEFORT_VERSION
		);

		wp_enqueue_style(
			'cookiefort-admin',
			COOKIEFORT_PLUGIN_URL . 'assets/css/admin.css',
			array( 'cookiefort-geist' ),
			COOKIEFORT_VERSION
		);

		wp_enqueue_script(
			'cookiefort-admin',
			COOKIEFORT_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			COOKIEFORT_VERSION,
			true
		);

		wp_localize_script(
			'cookiefort-admin',
			'cookiefortAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cookiefort_verify_config' ),
				'i18n'    => array(
					'verifying' => __( 'Verifying…', 'cookiefort-consent-manager' ),
					'verify'    => __( 'Verify configuration', 'cookiefort-consent-manager' ),
					'verified'  => __( 'Configuration verified successfully.', 'cookiefort-consent-manager' ),
					'error'     => __( 'Verification failed.', 'cookiefort-consent-manager' ),
				),
			)
		);
	}

	/**
	 * AJAX handler: force-refresh config from API.
	 */
	public function ajax_verify_config() {
		check_ajax_referer( 'cookiefort_verify_config', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Insufficient permissions.', 'cookiefort-consent-manager' ) ),
				403
			);
		}

		$settings    = CookieFort_Config::get_settings();
		$property_id = CookieFort_Config::sanitize_property_id( $settings['property_id'] ?? '' );

		if ( '' === $property_id ) {
			wp_send_json_error(
				array( 'message' => __( 'Please enter a Property ID first.', 'cookiefort-consent-manager' ) )
			);
		}

		$result = CookieFort_Config::refresh_config( $property_id, true );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array( 'message' => $result->get_error_message() )
			);
		}

		wp_send_json_success(
			array(
				'message'       => __( 'Configuration verified successfully.', 'cookiefort-consent-manager' ),
				'property_name' => $result['property_name'] ?? '',
				'tracking_mode' => $result['tracking_mode'] ?? '',
				'tracking_id'   => $result['tracking_id'] ?? '',
				'inject_gtag'   => ! empty( $result['inject_gtag'] ),
				'ga4_missing_id' => ! empty( $result['ga4_missing_id'] ),
				'last_fetch'    => time(),
			)
		);
	}

	/**
	 * Render the welcome or settings page template.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings    = CookieFort_Config::get_settings();
		$property_id = CookieFort_Config::sanitize_property_id( $settings['property_id'] ?? '' );

		if ( '' === $property_id ) {
			include COOKIEFORT_PLUGIN_DIR . 'admin/views/welcome-page.php';
			return;
		}

		include COOKIEFORT_PLUGIN_DIR . 'admin/views/settings-page.php';
	}
}
