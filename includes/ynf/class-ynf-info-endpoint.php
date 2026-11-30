<?php
/**
 * Public YNF delivery settings status page.
 *
 * Returns plain text with optional public support diagnostics.
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * YNF 情報エンドポイントの表示処理を担当する.
 */
final class Cuerda_YNF_Info_Endpoint {

	/**
	 * ルーターから呼び出される描画関数
	 */
	public static function render() {
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );

		/* translators: Heading of the public YNF status page. */
		echo esc_html__( '[Yahoo! News] Delivery Settings Status', 'cuerda-feed-total' ) . "\n\n";

		// --- ライセンスチェック（無効なら状況一覧を出さず終了） ---
		if ( function_exists( 'cuerda_check_license_status' ) ) {
			$license  = cuerda_check_license_status( 'ynf' );
			$is_valid = true;

			if ( is_array( $license ) ) {
				// 想定パターン1: ['status' => 'valid' / 'invalid']
				if ( isset( $license['status'] ) ) {
					$is_valid = ( $license['status'] === 'valid' );
				} elseif ( isset( $license['accept'] ) ) {
					// 想定パターン2: ['accept' => 1 / 0]
					$is_valid = ( (int) $license['accept'] === 1 );
				}
			} else {
				// 想定パターン3: 'valid' / 'invalid' や true / false など
				$is_valid = ( $license === 'valid' || $license === true || (int) $license === 1 );
			}

			if ( ! $is_valid ) {
				// 他 ISP と同じ英語メッセージに揃える
				printf(
					/* translators: %s: ISP code (e.g. ynf) */
					esc_html__( 'License invalid for ISP: %s', 'cuerda-feed-total' ),
					'ynf'
				);
				echo "\n";

				// ここで終了：設定状態を表示しない
				return;
			}
		}

		$ftp_enabled = in_array( get_option( 'cuerda_ynf_ftp_put', '0' ), array( '1', 1, true ), true );
		if ( ! $ftp_enabled ) {
			echo esc_html__( 'FTP delivery is disabled in settings.', 'cuerda-feed-total' ) . "\n";
		} else {
			echo esc_html__( 'FTP delivery is enabled in settings.', 'cuerda-feed-total' ) . "\n";
			if ( self::has_required_ftp_settings() ) {
				echo esc_html__( 'Required FTP settings are present.', 'cuerda-feed-total' ) . "\n";
			} else {
				echo esc_html__( 'Required FTP settings are incomplete.', 'cuerda-feed-total' ) . "\n";
			}
		}

		$admin = filter_input( INPUT_GET, 'admin', FILTER_UNSAFE_RAW, FILTER_REQUIRE_SCALAR );
		if ( is_string( $admin ) && in_array( strtolower( trim( $admin ) ), array( 'true', '1' ), true ) ) {
			require_once dirname( __DIR__ ) . '/functions-admin-debug.php';
			cuerda_output_admin_debug_comment( 'ynf' );
		}
	}

	/**
	 * Check for the presence of required FTP settings without using them.
	 *
	 * @return bool Whether all required fields are present.
	 */
	private static function has_required_ftp_settings() {
		$required = array(
			'cuerda_ynf_ftp_server',
			'cuerda_ynf_ftp_user_name',
			'cuerda_ynf_ftp_password',
			'cuerda_ynf_ftp_remote_dir',
		);

		foreach ( $required as $option_name ) {
			$value = get_option( $option_name, '' );
			if ( ! is_string( $value ) || '' === $value ) {
				return false;
			}
		}

		return true;
	}
}
