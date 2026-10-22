<?php
/**
 * Front-end script injection.
 *
 * @package CookieFort
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CookieFort_Public {

	/**
	 * Script handles that must load with the async attribute.
	 *
	 * @var string[]
	 */
	private $async_handles = array(
		'cookiefort-gtag',
		'cookiefort-widget',
	);

	/**
	 * Register front-end hooks.
	 */
	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracking_snippets' ), 1 );
		add_action( 'wp_head', array( $this, 'print_wp_consent_api_bridge' ), 2 );
		add_filter( 'script_loader_tag', array( $this, 'add_async_attribute' ), 10, 2 );
	}

	/**
	 * Enqueue CookieFort tracking scripts in the document head.
	 */
	public function enqueue_tracking_snippets() {
		if ( is_admin() ) {
			return;
		}

		$config = CookieFort_Config::get_runtime_config();

		if ( null === $config ) {
			return;
		}

		$property_id = CookieFort_Config::sanitize_property_id( $config['property_id'] ?? '' );

		if ( '' === $property_id ) {
			$settings    = CookieFort_Config::get_settings();
			$property_id = CookieFort_Config::sanitize_property_id( $settings['property_id'] ?? '' );
		}

		if ( '' === $property_id ) {
			return;
		}

		if ( ! empty( $config['inject_gtag'] ) && ! empty( $config['tracking_id'] ) ) {
			$measurement_id = sanitize_text_field( (string) $config['tracking_id'] );

			if ( preg_match( '/^G-[A-Z0-9]+$/i', $measurement_id ) ) {
				$gtag_url = add_query_arg( 'id', $measurement_id, 'https://www.googletagmanager.com/gtag/js' );

				wp_enqueue_script(
					'cookiefort-gtag',
					$gtag_url,
					array(),
					COOKIEFORT_VERSION,
					false
				);

				wp_add_inline_script(
					'cookiefort-gtag',
					<<<'JS'
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', {
  ad_storage: 'denied',
  analytics_storage: 'denied',
  ad_user_data: 'denied',
  ad_personalization: 'denied',
  functionality_storage: 'granted',
  security_storage: 'granted',
  wait_for_update: 500
});
gtag('js', new Date());
JS,
					'before'
				);

				if ( $this->wp_consent_bridge_is_active() ) {
					wp_add_inline_script(
						'cookiefort-gtag',
						<<<'JS'
if (window.cookiefortApplyWpConsent && window.cookiefortWpConsentPrefs) {
  window.cookiefortApplyWpConsent(window.cookiefortWpConsentPrefs, true);
}
JS,
						'before'
					);
				}
			}
		}

		$widget_url = add_query_arg( 'id', $property_id, COOKIEFORT_WIDGET_URL );

		wp_enqueue_script(
			'cookiefort-widget',
			$widget_url,
			array(),
			COOKIEFORT_VERSION,
			false
		);
	}

	/**
	 * Add async to CookieFort service scripts (WP 6.0+ compatible).
	 *
	 * @param string $tag    Script HTML tag.
	 * @param string $handle Script handle.
	 * @return string
	 */
	public function add_async_attribute( $tag, $handle ) {
		if ( ! in_array( $handle, $this->async_handles, true ) ) {
			return $tag;
		}

		if ( false !== strpos( $tag, ' async' ) ) {
			return $tag;
		}

		return str_replace( ' src', ' async src', $tag );
	}

	/**
	 * Copy the visitor choice into the WP Consent API before Google tags run.
	 *
	 * Printed at priority 2 so it follows Site Kit's consent default (priority 1).
	 * Absent when the WP Consent API plugin is not active.
	 */
	public function print_wp_consent_api_bridge() {
		if ( ! $this->wp_consent_bridge_is_active() ) {
			return;
		}

		wp_print_inline_script_tag( $this->get_wp_consent_api_script() );
	}

	/**
	 * Whether the front-end bridge should run.
	 *
	 * @return bool
	 */
	private function wp_consent_bridge_is_active() {
		if ( is_admin() || ! class_exists( 'WP_Consent_API' ) ) {
			return false;
		}

		return null !== CookieFort_Config::get_runtime_config();
	}

	/**
	 * Cookie prefix used by the active WP Consent API.
	 *
	 * @return string
	 */
	private function get_consent_cookie_prefix() {
		$prefix = 'wp_consent';

		if ( isset( WP_Consent_API::$config ) && is_object( WP_Consent_API::$config ) && method_exists( WP_Consent_API::$config, 'consent_cookie_prefix' ) ) {
			$prefix = (string) WP_Consent_API::$config->consent_cookie_prefix();
		}

		$prefix = preg_replace( '/[^A-Za-z0-9_-]/', '', $prefix );

		if ( ! is_string( $prefix ) || '' === $prefix ) {
			return 'wp_consent';
		}

		return $prefix;
	}

	/**
	 * Consent cookie lifetime in days.
	 *
	 * @return int
	 */
	private function get_consent_cookie_expiration_days() {
		$days = function_exists( 'wp_consent_api_cookie_expiration' ) ? (int) wp_consent_api_cookie_expiration() : 30;

		if ( $days < 1 ) {
			return 30;
		}

		return $days;
	}

	/**
	 * Inline bridge. Prefix and lifetime are the only PHP values, both JSON-encoded.
	 *
	 * @return string
	 */
	private function get_wp_consent_api_script() {
		$script = <<<'JS'
(function (prefix, days) {
  window.wp_consent_type = 'optin';

  function readCookie(name) {
    var parts = ('; ' + document.cookie).split('; ' + name + '=');
    if (parts.length < 2) {
      return '';
    }
    try {
      return decodeURIComponent(parts.pop().split(';').shift() || '');
    } catch (err) {
      return '';
    }
  }

  function writeConsentCookie(name, value) {
    var expires = new Date();
    expires.setTime(expires.getTime() + days * 86400000);
    var secure = window.location.protocol === 'https:' ? ';secure' : '';
    document.cookie = name + '=' + value + secure + ';expires=' + expires.toUTCString() + ';path=/';
  }

  function dispatchConsentChange(category, value) {
    var detail = {};
    detail[category] = value;
    document.dispatchEvent(new CustomEvent('wp_listen_for_consent_change', { detail: detail }));
  }

  function setCategory(category, value) {
    if (typeof window.wp_set_consent === 'function') {
      window.wp_set_consent(category, value);
      return;
    }
    var cookieName = prefix + '_' + category;
    if (readCookie(cookieName) === value) {
      return;
    }
    writeConsentCookie(cookieName, value);
    dispatchConsentChange(category, value);
  }

  function readStoredPreferences() {
    var raw = readCookie('cmp_status');
    if (!raw) {
      return null;
    }
    try {
      var data = JSON.parse(raw);
      if (!data || !data.preferences || typeof data.preferences !== 'object') {
        return null;
      }
      return data.preferences;
    } catch (err) {
      return null;
    }
  }

  function pushConsentUpdate(prefs) {
    window.dataLayer = window.dataLayer || [];
    if (typeof window.gtag !== 'function') {
      window.gtag = function () {
        window.dataLayer.push(arguments);
      };
    }
    var analytics = prefs && prefs.analytics ? 'granted' : 'denied';
    var marketing = prefs && prefs.marketing ? 'granted' : 'denied';
    window.gtag('consent', 'update', {
      analytics_storage: analytics,
      ad_storage: marketing,
      ad_user_data: marketing,
      ad_personalization: marketing,
      functionality_storage: 'granted',
      security_storage: 'granted'
    });
  }

  function applyConsent(prefs, hasChoice) {
    var preferences = prefs || {};
    setCategory('functional', 'allow');
    setCategory('statistics', hasChoice && preferences.analytics ? 'allow' : 'deny');
    setCategory('marketing', hasChoice && preferences.marketing ? 'allow' : 'deny');
    setCategory('preferences', 'deny');
    setCategory('statistics-anonymous', 'deny');
    if (hasChoice) {
      pushConsentUpdate(preferences);
    }
  }

  window.cookiefortApplyWpConsent = applyConsent;

  var stored = readStoredPreferences();
  window.cookiefortWpConsentPrefs = stored;
  applyConsent(stored, !!stored);

  document.dispatchEvent(new CustomEvent('wp_consent_type_defined'));

  window.addEventListener('cookiefort:consent', function (event) {
    var detail = event && event.detail;
    var prefs = detail && detail.preferences;
    if (!prefs || typeof prefs !== 'object') {
      return;
    }
    window.cookiefortWpConsentPrefs = prefs;
    applyConsent(prefs, true);
  });
})(COOKIEFORT_CONSENT_PREFIX, COOKIEFORT_CONSENT_DAYS);
JS;

		return str_replace(
			array( 'COOKIEFORT_CONSENT_PREFIX', 'COOKIEFORT_CONSENT_DAYS' ),
			array(
				wp_json_encode( $this->get_consent_cookie_prefix() ),
				wp_json_encode( $this->get_consent_cookie_expiration_days() ),
			),
			$script
		);
	}
}
