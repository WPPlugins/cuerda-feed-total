<?php
/**
 * Persists normalized license state.
 *
 * @package Cuerda_Feed_Total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores Last Known Good and runtime license state in site options.
 */
class Cuerda_License_State {

	/** Last Known Good option name. */
	const LAST_GOOD_OPTION = 'cuerda_license_last_good_v1';

	/** Runtime state option name. */
	const RUNTIME_OPTION = 'cuerda_license_runtime_v1';

	/** Last authoritative controller decision option name. */
	const LAST_AUTHORITATIVE_OPTION = 'cuerda_license_last_authoritative_v1';

	/**
	 * Get validated Last Known Good state.
	 *
	 * @return array|false
	 */
	public static function get_last_good() {
		$value = get_option( self::LAST_GOOD_OPTION, false );
		return self::validate_last_good( $value );
	}

	/**
	 * Save an allowed, validated controller result.
	 *
	 * @param array  $validated   Validated controller data.
	 * @param mixed  $received_at Time the response was received.
	 * @param string $payload_hash SHA-256 payload hash.
	 * @return bool
	 */
	public static function save_last_good( array $validated, $received_at, $payload_hash ) {
		if ( ! self::is_validated_allow( $validated ) || ! is_int( $received_at ) || 0 >= $received_at || ! is_string( $payload_hash ) || 1 !== preg_match( '/^sha256:[0-9a-f]{64}$/D', $payload_hash ) ) {
			return false;
		}

		$licensed_isps = self::normalize_known_isps( $validated['licensed_isps'] );
		$display_isps  = self::normalize_known_isps( $validated['display_isps'] );
		if ( false === $licensed_isps || false === $display_isps ) {
			return false;
		}

		$value = array(
			'schema_version'    => 1,
			'controller_schema' => Cuerda_License_Controller_Validator::SCHEMA_VERSION,
			'subject_host'      => $validated['subject_host'],
			'decision'          => 'allow',
			'licensed_isps'     => $licensed_isps,
			'display_isps'      => $display_isps,
			'issued_at'         => $validated['issued_at'],
			'license_not_after' => $validated['license_not_after'],
			'received_at'       => $received_at,
			'response_id'       => $validated['response_id'],
			'payload_hash'      => $payload_hash,
		);

		return self::save_option_no_autoload( self::LAST_GOOD_OPTION, $value );
	}

	/** Delete Last Known Good state. */
	public static function invalidate_last_good() {
		return delete_option( self::LAST_GOOD_OPTION );
	}

	/**
	 * Get the validated last authoritative controller decision.
	 *
	 * @return array|false
	 */
	public static function get_last_authoritative() {
		$value = get_option( self::LAST_AUTHORITATIVE_OPTION, false );
		return self::validate_last_authoritative( $value );
	}

	/**
	 * Save the last authoritative controller decision.
	 *
	 * @param array  $validated   Validated controller data.
	 * @param mixed  $received_at Time the response was received.
	 * @param string $payload_hash SHA-256 payload hash.
	 * @return bool
	 */
	public static function save_last_authoritative( array $validated, $received_at, $payload_hash ) {
		$required = array( 'decision', 'subject_host', 'issued_at', 'response_id' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $validated ) ) {
				return false;
			}
		}

		$value = array(
			'schema_version' => 1,
			'subject_host'   => $validated['subject_host'],
			'decision'       => $validated['decision'],
			'issued_at'      => $validated['issued_at'],
			'received_at'    => $received_at,
			'response_id'    => $validated['response_id'],
			'payload_hash'   => $payload_hash,
		);
		if ( false === self::validate_last_authoritative( $value ) ) {
			return false;
		}

		return self::save_option_no_autoload( self::LAST_AUTHORITATIVE_OPTION, $value );
	}

	/** Delete the last authoritative controller decision. */
	public static function invalidate_last_authoritative() {
		return delete_option( self::LAST_AUTHORITATIVE_OPTION );
	}

	/**
	 * Get validated runtime state.
	 *
	 * @return array|false
	 */
	public static function get_runtime() {
		$value = get_option( self::RUNTIME_OPTION, false );
		return self::validate_runtime( $value );
	}

	/**
	 * Save runtime state.
	 *
	 * @param array $runtime Complete runtime state.
	 * @return bool
	 */
	public static function update_runtime( array $runtime ) {
		if ( isset( $runtime['failure_count'] ) && is_int( $runtime['failure_count'] ) ) {
			$runtime['failure_count'] = min( 100, $runtime['failure_count'] );
		}
		$runtime = self::validate_runtime( $runtime );
		if ( false === $runtime ) {
			return false;
		}

		return self::save_option_no_autoload( self::RUNTIME_OPTION, $runtime );
	}

	/** Delete all persisted license state. */
	public static function delete_all() {
		$last_good     = delete_option( self::LAST_GOOD_OPTION );
		$runtime       = delete_option( self::RUNTIME_OPTION );
		$authoritative = delete_option( self::LAST_AUTHORITATIVE_OPTION );
		return $last_good || $runtime || $authoritative;
	}

	/**
	 * Validate data before accepting it as a controller allow result.
	 *
	 * @param array $value Candidate data.
	 * @return bool
	 */
	private static function is_validated_allow( array $value ) {
		$required = array( 'schema_version', 'decision', 'subject_host', 'issued_at', 'license_not_after', 'response_id', 'display_isps', 'licensed_isps' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				return false;
			}
		}

		return Cuerda_License_Controller_Validator::SCHEMA_VERSION === $value['schema_version']
			&& 'allow' === $value['decision']
			&& is_string( $value['subject_host'] )
			&& $value['subject_host'] === Cuerda_License_Controller_Validator::normalize_host( $value['subject_host'] )
			&& is_int( $value['issued_at'] )
			&& 0 < $value['issued_at']
			&& ( null === $value['license_not_after'] || ( is_int( $value['license_not_after'] ) && $value['issued_at'] <= $value['license_not_after'] ) )
			&& is_string( $value['response_id'] )
			&& 1 === preg_match( '/^RESP-[0-9a-f]{24}$/D', $value['response_id'] );
	}

	/**
	 * Validate stored Last Known Good state.
	 *
	 * @param mixed $value Candidate state.
	 * @return array|false
	 */
	private static function validate_last_good( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}

		$required = array( 'schema_version', 'controller_schema', 'subject_host', 'decision', 'licensed_isps', 'display_isps', 'issued_at', 'license_not_after', 'received_at', 'response_id', 'payload_hash' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				return false;
			}
		}

		$controller = array(
			'schema_version'    => $value['controller_schema'],
			'decision'          => $value['decision'],
			'subject_host'      => $value['subject_host'],
			'issued_at'         => $value['issued_at'],
			'license_not_after' => $value['license_not_after'],
			'response_id'       => $value['response_id'],
			'display_isps'      => $value['display_isps'],
			'licensed_isps'     => $value['licensed_isps'],
		);
		if ( 1 !== $value['schema_version'] || ! self::is_validated_allow( $controller ) || ! is_int( $value['received_at'] ) || 0 >= $value['received_at'] || ! is_string( $value['payload_hash'] ) || 1 !== preg_match( '/^sha256:[0-9a-f]{64}$/D', $value['payload_hash'] ) ) {
			return false;
		}

		$licensed_isps = self::normalize_known_isps( $value['licensed_isps'], true );
		$display_isps  = self::normalize_known_isps( $value['display_isps'], true );
		if ( false === $licensed_isps || false === $display_isps ) {
			return false;
		}

		return array(
			'schema_version'    => 1,
			'controller_schema' => $value['controller_schema'],
			'subject_host'      => $value['subject_host'],
			'decision'          => 'allow',
			'licensed_isps'     => $licensed_isps,
			'display_isps'      => $display_isps,
			'issued_at'         => $value['issued_at'],
			'license_not_after' => $value['license_not_after'],
			'received_at'       => $value['received_at'],
			'response_id'       => $value['response_id'],
			'payload_hash'      => $value['payload_hash'],
		);
	}

	/**
	 * Validate stored authoritative controller state.
	 *
	 * @param mixed $value Candidate state.
	 * @return array|false
	 */
	private static function validate_last_authoritative( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}

		$required = array( 'schema_version', 'subject_host', 'decision', 'issued_at', 'received_at', 'response_id', 'payload_hash' );
		foreach ( $required as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				return false;
			}
		}

		if ( 1 !== $value['schema_version']
			|| ! is_string( $value['subject_host'] )
			|| '' === $value['subject_host']
			|| $value['subject_host'] !== Cuerda_License_Controller_Validator::normalize_host( $value['subject_host'] )
			|| ! in_array( $value['decision'], array( 'allow', 'deny' ), true )
			|| ! is_int( $value['issued_at'] )
			|| 0 >= $value['issued_at']
			|| ! is_int( $value['received_at'] )
			|| 0 >= $value['received_at']
			|| ! is_string( $value['response_id'] )
			|| 1 !== preg_match( '/^RESP-[0-9a-f]{24}$/D', $value['response_id'] )
			|| ! is_string( $value['payload_hash'] )
			|| 1 !== preg_match( '/^sha256:[0-9a-f]{64}$/D', $value['payload_hash'] )
		) {
			return false;
		}

		return array(
			'schema_version' => 1,
			'subject_host'   => $value['subject_host'],
			'decision'       => $value['decision'],
			'issued_at'      => $value['issued_at'],
			'received_at'    => $value['received_at'],
			'response_id'    => $value['response_id'],
			'payload_hash'   => $value['payload_hash'],
		);
	}

	/**
	 * Validate complete runtime state.
	 *
	 * @param mixed $value Candidate state.
	 * @return array|false
	 */
	private static function validate_runtime( $value ) {
		if ( ! is_array( $value ) ) {
			return false;
		}

		$keys = array( 'schema_version', 'last_attempt_at', 'last_success_at', 'last_result', 'last_error_code', 'last_http_code', 'failure_count', 'next_check_at' );
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				return false;
			}
		}

		if ( 1 !== $value['schema_version'] || ! is_string( $value['last_result'] ) || ! is_string( $value['last_error_code'] ) ) {
			return false;
		}

		foreach ( array( 'last_attempt_at', 'last_success_at', 'last_http_code', 'failure_count', 'next_check_at' ) as $key ) {
			if ( ! is_int( $value[ $key ] ) || 0 > $value[ $key ] ) {
				return false;
			}
		}
		if ( 100 < $value['failure_count'] ) {
			return false;
		}

		return array(
			'schema_version'  => 1,
			'last_attempt_at' => $value['last_attempt_at'],
			'last_success_at' => $value['last_success_at'],
			'last_result'     => $value['last_result'],
			'last_error_code' => $value['last_error_code'],
			'last_http_code'  => $value['last_http_code'],
			'failure_count'   => $value['failure_count'],
			'next_check_at'   => $value['next_check_at'],
		);
	}

	/**
	 * Normalize and validate ISP codes.
	 *
	 * @param mixed $isps          ISP codes.
	 * @param bool  $reject_dupes  Whether duplicates invalidate the value.
	 * @return array|false
	 */
	private static function normalize_known_isps( $isps, $reject_dupes = false ) {
		if ( ! is_array( $isps ) ) {
			return false;
		}

		$known      = array_keys( cuerda_get_distribution_options() );
		$normalized = array();
		foreach ( $isps as $isp ) {
			if ( ! is_string( $isp ) || ! in_array( $isp, $known, true ) ) {
				return false;
			}
			if ( in_array( $isp, $normalized, true ) ) {
				if ( $reject_dupes ) {
					return false;
				}
				continue;
			}
			$normalized[] = $isp;
		}

		return $normalized;
	}

	/**
	 * Add or update an option with autoload disabled.
	 *
	 * @param string $name  Option name.
	 * @param array  $value Option value.
	 * @return bool
	 */
	private static function save_option_no_autoload( $name, array $value ) {
		$current = get_option( $name, false );
		if ( false === $current ) {
			if ( add_option( $name, $value, '', 'no' ) ) {
				return true;
			}

			return $value === get_option( $name, false );
		}

		if ( update_option( $name, $value, false ) ) {
			return true;
		}

		return $value === get_option( $name, false );
	}
}
