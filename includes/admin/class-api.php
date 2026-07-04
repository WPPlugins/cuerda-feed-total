<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles controller API requests for the admin UI.
 */
class Cuerda_Feed_API {

	/**
	 * Fetches and caches controller data from the license endpoint.
	 *
	 * @return array<string, mixed>
	 */
	public static function fetch_controller_data() {
		$transient_key = 'cuerda_controller_data';
		$cached        = get_transient( $transient_key );
		if ( $cached !== false ) {
			return $cached;
		}

		$sanitized_server_name = isset( $_SERVER['SERVER_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '';
		// 正常時は次のパスに対しライセンス認証を行う
		$url = 'https://cuerda.org/feed/user/' . $sanitized_server_name . '/authentication/controller.json';
		// 認証サーバーが落ちていてもプラグインが継続利用できるか否かをテストする場合
		// $url = 'https://cuerda.org/feed/user/' . $sanitized_server_name . '/authentication/error500.php';
		// 利用者自身のFWでライセンス認証がブロックされている場合のテストをする場合
		// $url = 'http://127.0.0.1:9999';
		$args = array(
			'timeout'    => 5,
			'method'     => 'GET',
			'user-agent' => 'cuerda-feed-api',
			'sslverify'  => false,
		);

		$response = wp_remote_get( $url, $args );

		if ( is_wp_error( $response ) ) {
			$message = $response->get_error_message();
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

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 500 ) {
			$data = array(
				'status' => 'default',
				'code'   => $code,
			);
		} elseif ( $code >= 400 ) {
			$data = array(
				'status' => 'invalid',
				'code'   => $code,
			);
		} else {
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
