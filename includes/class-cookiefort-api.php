<?php
/**
 * HTTP client for the CookieFort config API.
 *
 * @package CookieFort
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CookieFort_Api {

	/**
	 * Fetch property config from CookieFort API.
	 *
	 * @param string      $property_id Property ID.
	 * @param string|null $etag        Stored ETag for conditional request.
	 * @return array{config: array|null, etag: string|null, not_modified: bool}|WP_Error
	 */
	public static function fetch_config( $property_id, $etag = null ) {
		$property_id = CookieFort_Config::sanitize_property_id( $property_id );

		if ( '' === $property_id ) {
			return new WP_Error(
				'cookiefort_missing_id',
				__( 'Missing property id.', 'cookiefort-consent-manager' ),
				array( 'status' => 400 )
			);
		}

		$url = COOKIEFORT_API_BASE . '/config/' . rawurlencode( $property_id );

		$headers = array(
			'Accept' => 'application/json',
		);

		$etag = self::sanitize_etag( $etag );

		if ( ! empty( $etag ) ) {
			$headers['If-None-Match'] = $etag;
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 10,
				'sslverify' => true,
				'headers'   => $headers,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'cookiefort_network_error',
				sprintf(
					/* translators: %s: error message */
					__( 'Network error while contacting CookieFort: %s', 'cookiefort-consent-manager' ),
					$response->get_error_message()
				)
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );
		$new_etag    = self::sanitize_etag( wp_remote_retrieve_header( $response, 'etag' ) );

		if ( 304 === $status_code ) {
			return array(
				'config'       => null,
				'etag'         => null !== $new_etag ? $new_etag : $etag,
				'not_modified' => true,
			);
		}

		if ( $status_code >= 200 && $status_code < 300 ) {
			$config = json_decode( $body, true );

			if ( ! is_array( $config ) ) {
				return new WP_Error(
					'cookiefort_invalid_json',
					__( 'Invalid response from CookieFort API.', 'cookiefort-consent-manager' )
				);
			}

			return array(
				'config'       => $config,
				'etag'         => $new_etag,
				'not_modified' => false,
			);
		}

		$error_message = self::parse_error_message( $body, $status_code );

		return new WP_Error(
			'cookiefort_api_error',
			$error_message,
			array( 'status' => $status_code )
		);
	}

	/**
	 * Sanitize an ETag value for safe use in HTTP headers.
	 *
	 * @param mixed $etag Raw ETag.
	 * @return string|null
	 */
	private static function sanitize_etag( $etag ) {
		if ( ! is_string( $etag ) || '' === $etag ) {
			return null;
		}

		$etag = sanitize_text_field( $etag );
		$etag = preg_replace( '/[\r\n]+/', '', $etag );

		return is_string( $etag ) && '' !== $etag ? $etag : null;
	}

	/**
	 * Parse API error JSON or fall back to a generic message.
	 *
	 * @param string $body        Response body.
	 * @param int    $status_code HTTP status code.
	 * @return string
	 */
	private static function parse_error_message( $body, $status_code ) {
		$data = json_decode( $body, true );

		if ( is_array( $data ) && ! empty( $data['error'] ) && is_string( $data['error'] ) ) {
			return self::translate_api_error( $data['error'], $status_code );
		}

		return self::translate_status_code( $status_code );
	}

	/**
	 * Map known API error strings to translated admin messages.
	 *
	 * @param string $error       API error message.
	 * @param int    $status_code HTTP status code.
	 * @return string
	 */
	private static function translate_api_error( $error, $status_code ) {
		switch ( $error ) {
			case 'Property not found.':
				return __( 'Property not found. Please check your Property ID.', 'cookiefort-consent-manager' );
			case 'Missing property id.':
				return __( 'Missing property id.', 'cookiefort-consent-manager' );
			case 'Property archived.':
				return __( 'This property is archived.', 'cookiefort-consent-manager' );
			case 'Subscription inactive.':
				return __( 'Subscription inactive. Please renew at cookiefort.com.', 'cookiefort-consent-manager' );
			case 'Rate limit exceeded.':
				return __( 'Rate limit exceeded. Please try again later.', 'cookiefort-consent-manager' );
			default:
				return self::translate_status_code( $status_code );
		}
	}

	/**
	 * Fallback message by HTTP status.
	 *
	 * @param int $status_code HTTP status code.
	 * @return string
	 */
	private static function translate_status_code( $status_code ) {
		switch ( $status_code ) {
			case 400:
				return __( 'Bad request to CookieFort API.', 'cookiefort-consent-manager' );
			case 403:
				return __( 'Access to this property is forbidden.', 'cookiefort-consent-manager' );
			case 404:
				return __( 'Property not found. Please check your Property ID.', 'cookiefort-consent-manager' );
			case 429:
				return __( 'Rate limit exceeded. Please try again later.', 'cookiefort-consent-manager' );
			default:
				return sprintf(
					/* translators: %d: HTTP status code */
					__( 'CookieFort API returned an unexpected error (HTTP %d).', 'cookiefort-consent-manager' ),
					$status_code
				);
		}
	}
}
