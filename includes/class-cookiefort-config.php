<?php
/**
 * Settings storage, config cache, and normalization.
 *
 * @package CookieFort
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CookieFort_Config {

	const OPTION_KEY              = 'cookiefort_settings';
	const ACTIVATION_REDIRECT_KEY = 'cookiefort_do_activation_redirect';
	const CRON_HOOK               = 'cookiefort_refresh_config';
	const CRON_HOOK_SOON          = 'cookiefort_refresh_config_soon';

	/**
	 * Default plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings() {
		return array(
			'property_id'   => '',
			'enabled'       => true,
			'last_fetch'    => 0,
			'last_error'    => '',
			'property_name' => '',
			'tracking_mode' => '',
			'tracking_id'   => '',
		);
	}

	/**
	 * Get merged plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$settings = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, self::default_settings() );
	}

	/**
	 * Update plugin settings.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @return bool
	 */
	public static function update_settings( array $settings ) {
		return update_option( self::OPTION_KEY, wp_parse_args( $settings, self::default_settings() ) );
	}

	/**
	 * Sanitize a Property ID.
	 *
	 * @param string $property_id Raw property ID.
	 * @return string
	 */
	public static function sanitize_property_id( $property_id ) {
		$property_id = sanitize_text_field( (string) $property_id );
		$property_id = preg_replace( '/[^a-zA-Z0-9_-]/', '', $property_id );

		return substr( (string) $property_id, 0, 64 );
	}

	/**
	 * Build transient key for cached config.
	 *
	 * @param string $property_id Property ID.
	 * @return string
	 */
	public static function config_transient_key( $property_id ) {
		return 'cookiefort_config_' . md5( self::sanitize_property_id( $property_id ) );
	}

	/**
	 * Build transient key for stored ETag.
	 *
	 * @param string $property_id Property ID.
	 * @return string
	 */
	public static function etag_transient_key( $property_id ) {
		return 'cookiefort_etag_' . md5( self::sanitize_property_id( $property_id ) );
	}

	/**
	 * Clear cached config and ETag for a property.
	 *
	 * @param string $property_id Property ID.
	 */
	public static function clear_cache( $property_id ) {
		delete_transient( self::config_transient_key( $property_id ) );
		delete_transient( self::etag_transient_key( $property_id ) );
	}

	/**
	 * Normalize raw API config for injection and admin display.
	 *
	 * @param array<string, mixed> $config Raw API response.
	 * @return array<string, mixed>
	 */
	public static function normalize_config( array $config ) {
		$tracking_mode = ( $config['settings']['trackingMode'] ?? 'gtm' ) === 'ga4' ? 'ga4' : 'gtm';
		$tracking_id   = isset( $config['gtmId'] ) ? sanitize_text_field( (string) $config['gtmId'] ) : '';
		$inject_gtag   = (
			'ga4' === $tracking_mode
			&& '' !== $tracking_id
			&& (bool) preg_match( '/^G-[A-Z0-9]+$/i', $tracking_id )
		);

		return array(
			'property_id'    => self::sanitize_property_id( $config['id'] ?? '' ),
			'property_name'  => isset( $config['name'] ) ? sanitize_text_field( (string) $config['name'] ) : '',
			'tracking_mode'  => $tracking_mode,
			'tracking_id'    => $tracking_id,
			'inject_gtag'    => $inject_gtag,
			'ga4_missing_id' => 'ga4' === $tracking_mode && ! $inject_gtag,
		);
	}

	/**
	 * Store normalized config in transient.
	 *
	 * @param string               $property_id Property ID.
	 * @param array<string, mixed> $normalized  Normalized config.
	 * @param string|null          $etag        Response ETag.
	 */
	public static function store_cache( $property_id, array $normalized, $etag = null ) {
		set_transient( self::config_transient_key( $property_id ), $normalized, COOKIEFORT_CACHE_TTL );

		if ( ! empty( $etag ) ) {
			set_transient( self::etag_transient_key( $property_id ), $etag, COOKIEFORT_CACHE_TTL );
		}
	}

	/**
	 * Get cached normalized config.
	 *
	 * @param string $property_id Property ID.
	 * @return array<string, mixed>|null
	 */
	public static function get_cached_config( $property_id ) {
		$cached = get_transient( self::config_transient_key( $property_id ) );

		return is_array( $cached ) ? $cached : null;
	}

	/**
	 * Get stored ETag for a property.
	 *
	 * @param string $property_id Property ID.
	 * @return string|null
	 */
	public static function get_cached_etag( $property_id ) {
		$etag = get_transient( self::etag_transient_key( $property_id ) );

		return is_string( $etag ) && '' !== $etag ? $etag : null;
	}

	/**
	 * Refresh config from API and update settings metadata.
	 *
	 * @param string $property_id Property ID.
	 * @param bool   $force       Skip cache read and always hit API.
	 * @return array<string, mixed>|WP_Error Normalized config.
	 */
	public static function refresh_config( $property_id, $force = false ) {
		$property_id = self::sanitize_property_id( $property_id );

		if ( '' === $property_id ) {
			return new WP_Error(
				'cookiefort_missing_id',
				__( 'Missing property id.', 'cookiefort-consent-manager' )
			);
		}

		if ( ! $force ) {
			$cached = self::get_cached_config( $property_id );

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$etag     = self::get_cached_etag( $property_id );
		$response = CookieFort_Api::fetch_config( $property_id, $etag );

		if ( is_wp_error( $response ) ) {
			self::update_settings(
				array_merge(
					self::get_settings(),
					array(
						'last_fetch' => time(),
						'last_error' => $response->get_error_message(),
					)
				)
			);

			return $response;
		}

		if ( ! empty( $response['not_modified'] ) ) {
			$cached = self::get_cached_config( $property_id );

			if ( is_array( $cached ) ) {
				self::update_settings(
					array_merge(
						self::get_settings(),
						array(
							'last_fetch'    => time(),
							'last_error'    => '',
							'property_name' => $cached['property_name'] ?? '',
							'tracking_mode' => $cached['tracking_mode'] ?? '',
							'tracking_id'   => $cached['tracking_id'] ?? '',
						)
					)
				);

				if ( ! empty( $response['etag'] ) ) {
					set_transient( self::etag_transient_key( $property_id ), $response['etag'], COOKIEFORT_CACHE_TTL );
				}

				return $cached;
			}
		}

		if ( empty( $response['config'] ) || ! is_array( $response['config'] ) ) {
			return new WP_Error(
				'cookiefort_empty_config',
				__( 'Empty configuration received from CookieFort API.', 'cookiefort-consent-manager' )
			);
		}

		$normalized = self::normalize_config( $response['config'] );
		self::store_cache( $property_id, $normalized, $response['etag'] ?? null );

		self::update_settings(
			array_merge(
				self::get_settings(),
				array(
					'last_fetch'    => time(),
					'last_error'    => '',
					'property_name' => $normalized['property_name'],
					'tracking_mode' => $normalized['tracking_mode'],
					'tracking_id'   => $normalized['tracking_id'],
				)
			)
		);

		return $normalized;
	}

	/**
	 * Get config for front-end injection (cache only — never blocks on HTTP).
	 *
	 * API refresh is handled by WP-Cron ({@see cron_refresh_config()}).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_runtime_config() {
		$settings = self::get_settings();

		if ( empty( $settings['enabled'] ) || empty( $settings['property_id'] ) ) {
			return null;
		}

		$property_id = self::sanitize_property_id( $settings['property_id'] );
		$cached      = self::get_cached_config( $property_id );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		// Cache miss: schedule a background refresh, do not call the API inline.
		self::schedule_soon_refresh();

		if ( ! empty( $settings['last_error'] ) ) {
			return null;
		}

		return self::build_runtime_config_from_settings( $settings );
	}

	/**
	 * Build a stale runtime config from persisted settings (front-end fallback).
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 * @return array<string, mixed>|null
	 */
	public static function build_runtime_config_from_settings( array $settings ) {
		$property_id = self::sanitize_property_id( $settings['property_id'] ?? '' );

		if ( '' === $property_id ) {
			return null;
		}

		$tracking_mode = ( $settings['tracking_mode'] ?? '' ) === 'ga4' ? 'ga4' : 'gtm';
		$tracking_id   = isset( $settings['tracking_id'] ) ? sanitize_text_field( (string) $settings['tracking_id'] ) : '';
		$inject_gtag   = (
			'ga4' === $tracking_mode
			&& '' !== $tracking_id
			&& (bool) preg_match( '/^G-[A-Z0-9]+$/i', $tracking_id )
		);

		return array(
			'property_id'    => $property_id,
			'property_name'  => isset( $settings['property_name'] ) ? sanitize_text_field( (string) $settings['property_name'] ) : '',
			'tracking_mode'  => $tracking_mode,
			'tracking_id'    => $tracking_id,
			'inject_gtag'    => $inject_gtag,
			'ga4_missing_id' => 'ga4' === $tracking_mode && ! $inject_gtag,
		);
	}

	/**
	 * WP-Cron callback: refresh config from the CookieFort API.
	 */
	public static function cron_refresh_config() {
		$settings = self::get_settings();

		if ( empty( $settings['enabled'] ) || empty( $settings['property_id'] ) ) {
			self::unschedule_cron();
			return;
		}

		self::refresh_config( $settings['property_id'], true );
		delete_transient( 'cookiefort_refresh_lock' );
	}

	/**
	 * Ensure the hourly refresh cron is scheduled when the widget is active.
	 */
	public static function ensure_cron_scheduled() {
		$settings = self::get_settings();

		if ( empty( $settings['enabled'] ) || empty( $settings['property_id'] ) ) {
			self::unschedule_cron();
			return;
		}

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Schedule a near-term refresh after a front-end cache miss (deduped).
	 */
	public static function schedule_soon_refresh() {
		if ( get_transient( 'cookiefort_refresh_lock' ) ) {
			return;
		}

		set_transient( 'cookiefort_refresh_lock', 1, 2 * MINUTE_IN_SECONDS );

		if ( ! wp_next_scheduled( self::CRON_HOOK_SOON ) ) {
			wp_schedule_single_event( time() + 1, self::CRON_HOOK_SOON );
		}
	}

	/**
	 * Clear all scheduled CookieFort refresh events.
	 */
	public static function unschedule_cron() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::CRON_HOOK_SOON );
		delete_transient( 'cookiefort_refresh_lock' );
	}
}
