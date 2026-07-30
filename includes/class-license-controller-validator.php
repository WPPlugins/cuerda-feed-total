<?php
/**
 * Validates version 2 license controller responses.
 *
 * @package Cuerda_Feed_Total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and normalizes license controller data without side effects.
 */
class Cuerda_License_Controller_Validator {

	/** Controller schema supported by this validator. */
	const SCHEMA_VERSION = 'cuerda-license-controller/v2';

	/**
	 * Validate a controller payload.
	 *
	 * @param mixed  $payload       Decoded controller response.
	 * @param string $expected_host Host that requested authentication.
	 * @return array|WP_Error Normalized data, or an error on failure.
	 */
	public static function validate( $payload, $expected_host ) {
		if ( ! is_array( $payload ) ) {
			return self::error( 'cuerda_license_invalid_payload', 'The license controller payload is invalid.' );
		}

		$required = array( 'schema_version', 'decision', 'subject_host', 'issued_at', 'license_not_after', 'response_id', 'display', 'license' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $payload ) ) {
				return self::error( 'cuerda_license_invalid_payload', 'The license controller payload is incomplete.' );
			}
		}

		if ( ! is_string( $payload['schema_version'] ) || self::SCHEMA_VERSION !== $payload['schema_version'] ) {
			return self::error( 'cuerda_license_invalid_schema', 'The license controller schema is invalid.' );
		}

		if ( ! is_string( $payload['decision'] ) || ! in_array( $payload['decision'], array( 'allow', 'deny' ), true ) ) {
			return self::error( 'cuerda_license_invalid_decision', 'The license controller decision is invalid.' );
		}

		if ( ! is_string( $payload['subject_host'] ) ) {
			return self::error( 'cuerda_license_invalid_host', 'The license controller host is invalid.' );
		}

		$subject_host = self::normalize_host( $payload['subject_host'] );
		$expected     = self::normalize_host( $expected_host );
		if ( '' === $subject_host || $subject_host !== $payload['subject_host'] || '' === $expected ) {
			return self::error( 'cuerda_license_invalid_host', 'The license controller host is invalid.' );
		}

		if ( $subject_host !== $expected ) {
			return self::error( 'cuerda_license_host_mismatch', 'The license controller host does not match the requested host.' );
		}

		$issued_at = self::parse_utc_datetime( $payload['issued_at'] );
		if ( false === $issued_at ) {
			return self::error( 'cuerda_license_invalid_issued_at', 'The license controller issue time is invalid.' );
		}

		$not_after = null;
		if ( null !== $payload['license_not_after'] ) {
			$not_after = self::parse_utc_datetime( $payload['license_not_after'] );
			if ( false === $not_after || $not_after < $issued_at ) {
				return self::error( 'cuerda_license_invalid_not_after', 'The license controller end time is invalid.' );
			}
		}

		if ( ! is_string( $payload['response_id'] ) || 1 !== preg_match( '/^RESP-[0-9a-f]{24}$/D', $payload['response_id'] ) ) {
			return self::error( 'cuerda_license_invalid_response_id', 'The license controller response identifier is invalid.' );
		}

		$display_isps = self::normalize_isp_entries( $payload['display'], 'display' );
		if ( is_wp_error( $display_isps ) ) {
			return $display_isps;
		}

		$licensed_isps = self::normalize_isp_entries( $payload['license'], 'license' );
		if ( is_wp_error( $licensed_isps ) ) {
			return $licensed_isps;
		}

		if ( 'deny' === $payload['decision'] && ! empty( $licensed_isps ) ) {
			return self::error( 'cuerda_license_invalid_license', 'The denied license controller response contains an accepted license.' );
		}

		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'decision'          => $payload['decision'],
			'subject_host'      => $subject_host,
			'issued_at'         => $issued_at,
			'license_not_after' => $not_after,
			'response_id'       => $payload['response_id'],
			'display_isps'      => $display_isps,
			'licensed_isps'     => $licensed_isps,
		);
	}

	/**
	 * Normalize a host name for comparison.
	 *
	 * @param mixed $host Host name.
	 * @return string Normalized host, or an empty string when invalid.
	 */
	public static function normalize_host( $host ) {
		if ( ! is_string( $host ) ) {
			return '';
		}

		$host = strtolower( trim( $host ) );
		$host = rtrim( $host, '.' );
		if ( '' === $host || false !== strpos( $host, '/' ) || false !== strpos( $host, ':' ) || false !== strpos( $host, '@' ) ) {
			return '';
		}

		if ( false === filter_var( $host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ) {
			return '';
		}

		return $host;
	}

	/**
	 * Convert a strict UTC ISO 8601 value to a Unix timestamp.
	 *
	 * @param mixed $value Date value.
	 * @return int|false
	 */
	private static function parse_utc_datetime( $value ) {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $value ) ) {
			return false;
		}

		$format = false !== strpos( $value, '.' ) ? '!Y-m-d\TH:i:s.u\Z' : '!Y-m-d\TH:i:s\Z';
		$date   = DateTimeImmutable::createFromFormat( $format, $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		if ( false === $date || ( is_array( $errors ) && ( 0 < $errors['warning_count'] || 0 < $errors['error_count'] ) ) ) {
			return false;
		}

		return $date->getTimestamp();
	}

	/**
	 * Validate an ISP response array and return accepted ISP codes.
	 *
	 * @param mixed  $entries Controller ISP entries.
	 * @param string $field   Field being validated.
	 * @return array|WP_Error
	 */
	private static function normalize_isp_entries( $entries, $field ) {
		$error_code = 'display' === $field ? 'cuerda_license_invalid_display' : 'cuerda_license_invalid_license';
		if ( ! is_array( $entries ) ) {
			return self::error( $error_code, 'The license controller ISP list is invalid.' );
		}

		$known    = array_keys( cuerda_get_distribution_options() );
		$seen     = array();
		$accepted = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || ! array_key_exists( 'isp', $entry ) || ! array_key_exists( 'accept', $entry ) || ! is_string( $entry['isp'] ) || ! is_string( $entry['accept'] ) || ! in_array( $entry['accept'], array( '0', '1' ), true ) ) {
				return self::error( $error_code, 'The license controller ISP list is invalid.' );
			}

			if ( ! in_array( $entry['isp'], $known, true ) ) {
				return self::error( 'cuerda_license_unknown_isp', 'The license controller response contains an unknown ISP.' );
			}

			if ( isset( $seen[ $entry['isp'] ] ) ) {
				return self::error( $error_code, 'The license controller ISP list contains a duplicate ISP.' );
			}

			$seen[ $entry['isp'] ] = true;
			if ( '1' === $entry['accept'] ) {
				$accepted[] = $entry['isp'];
			}
		}

		return $accepted;
	}

	/**
	 * Create a validation error without including response data.
	 *
	 * @param string $code    Error code.
	 * @param string $message Safe error message.
	 * @return WP_Error
	 */
	private static function error( $code, $message ) {
		return new WP_Error( $code, $message );
	}
}
