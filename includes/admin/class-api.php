<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles controller API requests for the admin UI.
 */
class Cuerda_Feed_API {
	/** License refresh Cron hook. */
	const REFRESH_HOOK = 'cuerda_license_refresh_event';

	/** Refresh lock transient. */
	const REFRESH_LOCK = 'cuerda_license_refresh_lock_v1';

	/**
	 * Prevent duplicate hook registration.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Whether the latest fetch in this request was skipped due to the lock.
	 *
	 * @var bool
	 */
	private static $last_fetch_locked = false;

	/**
	 * Register the license refresh hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( self::REFRESH_HOOK, array( __CLASS__, 'handle_scheduled_refresh' ) );
		add_action( 'init', array( __CLASS__, 'ensure_refresh_scheduled' ), 20 );
	}

	/**
	 * Schedule the initial refresh on plugin activation.
	 *
	 * @param bool $network_wide Whether the plugin is network activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		self::for_each_site( $network_wide, array( __CLASS__, 'activate_site' ) );
	}

	/**
	 * Clear refresh scheduling and locks on plugin deactivation.
	 *
	 * @param bool $network_wide Whether the plugin is network deactivated.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ) {
		self::for_each_site( $network_wide, array( __CLASS__, 'deactivate_site' ) );
	}

	/**
	 * Run a scheduled refresh and ensure that the chain continues.
	 *
	 * @return void
	 */
	public static function handle_scheduled_refresh() {
		self::fetch_controller_data( true );
		self::ensure_refresh_scheduled();
	}

	/**
	 * Ensure that an initial single refresh event exists.
	 *
	 * @return int|false Scheduled timestamp, or false on failure.
	 */
	public static function ensure_refresh_scheduled() {
		$next = wp_next_scheduled( self::REFRESH_HOOK );
		if ( false !== $next ) {
			return (int) $next;
		}

		return self::schedule_refresh( time() + wp_rand( 5 * MINUTE_IN_SECONDS, 30 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Fetches and caches controller data from the license endpoint.
	 *
	 * @param bool $force_refresh Whether to bypass the cached response.
	 * @return array<string, mixed>
	 */
	public static function fetch_controller_data( $force_refresh = false ) {
		self::$last_fetch_locked = false;
		$transient_key = 'cuerda_controller_data';
		$cached        = get_transient( $transient_key );
		if ( ! $force_refresh ) {
			if ( false !== $cached ) {
				return $cached;
			}
		}

		if ( false !== get_transient( self::REFRESH_LOCK ) ) {
			self::$last_fetch_locked = true;
			return false !== $cached ? $cached : self::default_result();
		}

		$lock_token = wp_generate_uuid4();
		set_transient( self::REFRESH_LOCK, $lock_token, MINUTE_IN_SECONDS );
		if ( $lock_token !== get_transient( self::REFRESH_LOCK ) ) {
			self::$last_fetch_locked = true;
			return false !== $cached ? $cached : self::default_result();
		}

		try {
			return self::perform_controller_request( $transient_key );
		} finally {
			if ( $lock_token === get_transient( self::REFRESH_LOCK ) ) {
				delete_transient( self::REFRESH_LOCK );
			}
		}
	}

	/**
	 * Report whether the latest fetch was skipped because another refresh held the lock.
	 *
	 * @return bool
	 */
	public static function was_last_refresh_locked() {
		return self::$last_fetch_locked;
	}

	/**
	 * Perform an uncached controller request.
	 *
	 * @param string $transient_key Existing compatibility transient key.
	 * @return array<string, mixed>
	 */
	private static function perform_controller_request( $transient_key ) {
		$attempted_at  = time();
		$expected_host = self::get_expected_host();
		if ( '' === $expected_host ) {
			$data = array(
				'status' => 'default',
				'code'   => 0,
			);
			self::update_runtime_result( 'invalid_local_host', 'invalid_local_host', 0, false, $attempted_at );
			set_transient( $transient_key, $data, 0.1 * MINUTE_IN_SECONDS );
			return $data;
		}

		// 正常時は次のパスに対しライセンス認証を行う
		$url  = 'https://cuerda.org/feed/user/' . rawurlencode( $expected_host ) . '/authentication/controller.json';
		$args = array(
			'timeout'             => 5,
			'method'              => 'GET',
			'user-agent'          => 'cuerda-feed-api',
			'sslverify'           => true,
			'redirection'         => 0,
			'reject_unsafe_urls'  => true,
			'limit_response_size' => 65536,
			'headers'             => array(
				'Accept' => 'application/json',
			),
		);

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			$result  = self::classify_wp_error( $response );
			$message = $response->get_error_message();
			self::update_runtime_result( $result, $result, 0, false, $attempted_at );
			if ( strpos( $message, 'Connection refused' ) !== false ) {
				$data = array(
					'status' => 'firewall',
					'code'   => 0,
				);
			} else {
				$data = array(
					'status' => 'default',
					'code'   => 0,
				);
			}
			set_transient( $transient_key, $data, 0.1 * MINUTE_IN_SECONDS );
			return $data;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$body     = null;

		if ( 429 === $code ) {
			$data = array(
				'status' => 'invalid',
				'code'   => $code,
			);
			self::update_runtime_result( 'rate_limited', 'rate_limited', $code, false, $attempted_at );
		} elseif ( $code >= 500 ) {
			$data = array(
				'status' => 'default',
				'code'   => $code,
			);
			self::update_runtime_result( 'server_error', 'server_error', $code, false, $attempted_at );
		} elseif ( $code >= 400 ) {
			$data = array(
				'status' => 'invalid',
				'code'   => $code,
			);
			self::update_runtime_result( 'client_error', 'client_error', $code, false, $attempted_at );
		} else {
			if ( '' === $raw_body ) {
				self::update_runtime_result( 'empty_response', 'empty_response', $code, false, $attempted_at );
			} else {
				$body = json_decode( $raw_body, true );
				if ( JSON_ERROR_NONE !== json_last_error() ) {
					self::update_runtime_result( 'invalid_json', 'invalid_json', $code, false, $attempted_at );
				} elseif ( ! is_array( $body ) ) {
					self::update_runtime_result( 'invalid_payload', 'cuerda_license_invalid_payload', $code, false, $attempted_at );
				} else {
					self::process_controller_v2( $raw_body, $body, $code, $expected_host, $attempted_at );
				}
			}

			$data = array(
				'status'  => 'valid',
				'code'    => $code,
				'body'    => $body,
				'display' => $body['display'] ?? array(),
				'license' => $body['license'] ?? array(),
			);
		}
		set_transient( $transient_key, $data, 0.1 * MINUTE_IN_SECONDS );
		return $data;
	}

	/**
	 * Return the legacy-compatible technical failure result.
	 *
	 * @return array<string, int|string>
	 */
	private static function default_result() {
		return array(
			'status' => 'default',
			'code'   => 0,
		);
	}

	/**
	 * Get the normalized host used for controller authentication.
	 *
	 * @return string
	 */
	private static function get_expected_host() {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		return Cuerda_License_Controller_Validator::normalize_host( $host );
	}

	/**
	 * Validate and persist an authoritative controller response.
	 *
	 * @param string $raw_body      Raw response body used only to calculate its hash.
	 * @param array  $body          Decoded response body.
	 * @param int    $http_code     HTTP response code.
	 * @param string $expected_host Expected authentication host.
	 * @param int    $received_at   Response receipt time.
	 * @return void
	 */
	private static function process_controller_v2( $raw_body, array $body, $http_code, $expected_host, $received_at ) {
		$validated = Cuerda_License_Controller_Validator::validate( $body, $expected_host );
		if ( is_wp_error( $validated ) ) {
			self::update_runtime_result( 'invalid_payload', $validated->get_error_code(), $http_code, false, $received_at );
			return;
		}

		if ( $validated['issued_at'] > $received_at + ( 5 * MINUTE_IN_SECONDS ) ) {
			self::update_runtime_result( 'future_issued_at', 'future_issued_at', $http_code, false, $received_at );
			return;
		}

		if ( 'allow' === $validated['decision'] && null !== $validated['license_not_after'] && $validated['license_not_after'] <= $received_at ) {
			self::update_runtime_result( 'expired_allow', 'expired_allow', $http_code, false, $received_at );
			return;
		}

		$payload_hash = 'sha256:' . hash( 'sha256', $raw_body );
		$authoritative = Cuerda_License_State::get_last_authoritative();
		if ( is_array( $authoritative ) && $validated['subject_host'] === $authoritative['subject_host'] ) {
			if ( $validated['issued_at'] < $authoritative['issued_at'] ) {
				self::update_runtime_result( 'stale_response', 'stale_response', $http_code, false, $received_at );
				return;
			}

			if ( $validated['issued_at'] === $authoritative['issued_at']
				&& ( $validated['decision'] !== $authoritative['decision']
					|| $validated['response_id'] !== $authoritative['response_id']
					|| $payload_hash !== $authoritative['payload_hash'] )
			) {
				self::update_runtime_result( 'inconsistent_response', 'inconsistent_response', $http_code, false, $received_at );
				return;
			}
		}

		if ( 'allow' === $validated['decision'] ) {
			if ( ! Cuerda_License_State::save_last_good( $validated, $received_at, $payload_hash ) ) {
				self::update_runtime_result( 'invalid_payload', 'last_good_save_failed', $http_code, false, $received_at );
				return;
			}

			if ( ! Cuerda_License_State::save_last_authoritative( $validated, $received_at, $payload_hash ) ) {
				Cuerda_License_State::invalidate_last_good();
				self::update_runtime_result( 'invalid_payload', 'authoritative_save_failed', $http_code, false, $received_at );
				return;
			}

			self::update_runtime_result( 'authoritative_allow', '', $http_code, true, $received_at );
			return;
		}

		if ( ! Cuerda_License_State::save_last_authoritative( $validated, $received_at, $payload_hash ) ) {
			self::update_runtime_result( 'invalid_payload', 'authoritative_save_failed', $http_code, false, $received_at );
			return;
		}

		Cuerda_License_State::invalidate_last_good();
		self::update_runtime_result( 'authoritative_deny', '', $http_code, true, $received_at );
	}

	/**
	 * Update the runtime state after a new controller request.
	 *
	 * @param string $result       Safe result classification.
	 * @param string $error_code   Safe internal error code.
	 * @param int    $http_code    HTTP response code.
	 * @param bool   $success      Whether the response is authoritative.
	 * @param int    $attempted_at Request attempt time.
	 * @return void
	 */
	private static function update_runtime_result( $result, $error_code, $http_code, $success, $attempted_at ) {
		$runtime = Cuerda_License_State::get_runtime();
		if ( ! is_array( $runtime ) ) {
			$runtime = array(
				'schema_version'  => 1,
				'last_attempt_at' => 0,
				'last_success_at' => 0,
				'last_result'     => '',
				'last_error_code' => '',
				'last_http_code'  => 0,
				'failure_count'   => 0,
				'next_check_at'   => 0,
			);
		}

		$runtime['last_attempt_at'] = $attempted_at;
		$runtime['last_result']     = $result;
		$runtime['last_error_code'] = $error_code;
		$runtime['last_http_code']  = max( 0, (int) $http_code );
		if ( $success ) {
			$runtime['last_success_at'] = $attempted_at;
			$runtime['failure_count']   = 0;
			$desired_next               = $attempted_at + ( 6 * HOUR_IN_SECONDS );
		} else {
			$runtime['failure_count'] = min( 100, $runtime['failure_count'] + 1 );
			$desired_next             = $attempted_at + self::get_retry_delay( $runtime['failure_count'] );
		}

		$scheduled                = self::schedule_refresh( $desired_next );
		$runtime['next_check_at'] = false === $scheduled ? 0 : $scheduled;
		Cuerda_License_State::update_runtime( $runtime );
	}

	/**
	 * Get the retry delay for a consecutive failure count.
	 *
	 * @param int $failure_count Consecutive failures.
	 * @return int Delay in seconds.
	 */
	private static function get_retry_delay( $failure_count ) {
		$delays = array(
			1 => 15 * MINUTE_IN_SECONDS,
			2 => 30 * MINUTE_IN_SECONDS,
			3 => HOUR_IN_SECONDS,
			4 => 2 * HOUR_IN_SECONDS,
			5 => 4 * HOUR_IN_SECONDS,
		);

		return isset( $delays[ $failure_count ] ) ? $delays[ $failure_count ] : 6 * HOUR_IN_SECONDS;
	}

	/**
	 * Schedule the requested refresh without postponing an earlier event.
	 *
	 * @param int $desired_timestamp Desired Unix timestamp.
	 * @return int|false Adopted timestamp, or false on failure.
	 */
	private static function schedule_refresh( $desired_timestamp ) {
		$desired_timestamp = max( time() + 1, (int) $desired_timestamp );
		$existing          = wp_next_scheduled( self::REFRESH_HOOK );
		if ( false !== $existing && (int) $existing <= $desired_timestamp + MINUTE_IN_SECONDS ) {
			return (int) $existing;
		}

		if ( false !== $existing ) {
			wp_unschedule_event( (int) $existing, self::REFRESH_HOOK );
		}

		$result = wp_schedule_single_event( $desired_timestamp, self::REFRESH_HOOK );
		if ( is_wp_error( $result ) || false === $result ) {
			return false;
		}

		$scheduled = wp_next_scheduled( self::REFRESH_HOOK );
		return false === $scheduled ? false : (int) $scheduled;
	}

	/** Schedule one site's first refresh. */
	public static function activate_site() {
		self::ensure_refresh_scheduled();
	}

	/** Clear one site's refresh events and lock. */
	public static function deactivate_site() {
		wp_clear_scheduled_hook( self::REFRESH_HOOK );
		delete_transient( self::REFRESH_LOCK );
	}

	/**
	 * Run a callback for the current site or each site in a network.
	 *
	 * @param bool     $network_wide Whether to iterate over all sites.
	 * @param callable $callback     Site callback.
	 * @return void
	 */
	private static function for_each_site( $network_wide, $callback ) {
		if ( ! $network_wide || ! is_multisite() ) {
			call_user_func( $callback );
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			try {
				call_user_func( $callback );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Classify a transport error without persisting its message.
	 *
	 * @param WP_Error $error HTTP request error.
	 * @return string
	 */
	private static function classify_wp_error( WP_Error $error ) {
		$signals = strtolower( implode( ' ', $error->get_error_codes() ) . ' ' . $error->get_error_message() );
		$tls     = array( 'curl error 60', 'certificate', 'ssl', 'peer certificate', 'unable to get local issuer certificate' );
		foreach ( $tls as $signal ) {
			if ( false !== strpos( $signals, $signal ) ) {
				return 'tls_error';
			}
		}

		return 'transport_error';
	}

	/**
	 * 配信先表示情報を取得
	 */
	public static function fetch_display_data() {
		$controller = self::fetch_controller_data();
		return array(
			'code' => $controller['code'] ?? 500,
			'body' => array(
				'display' => $controller['display'] ?? array(),
			),
		);
	}

	/**
	 * 配信先ライセンス情報を取得
	 */
	public static function fetch_license_data() {
		$controller = self::fetch_controller_data();
		return array(
			'code' => $controller['code'] ?? 500,
			'body' => array(
				'license' => $controller['license'] ?? array(),
			),
		);
	}
}
