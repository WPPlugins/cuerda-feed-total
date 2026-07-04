<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * 外部ファイルを参照せず常時有効なISP一覧
 *
 * @return array
 */
function cuerda_get_always_enabled_isp_list() {
	return array( 'def' ); // 他にも常時有効なISPがあれば配列で追加
}

/**
 * 利用可能な ISP を取得
 *
 * @return array
 */
function cuerda_get_display_isp_list() {
	$data           = Cuerda_Feed_API::fetch_controller_data();
	$always_enabled = cuerda_get_always_enabled_isp_list();
	$valid_options  = array_keys( cuerda_get_distribution_options() );
	$active         = array();

	if ( ! is_array( $data ) ) {
		// 通信できなかった場合：常時有効ISPのみ
		$active = $always_enabled;
	} elseif ( isset( $data['code'] ) && (int) $data['code'] >= 500 ) {
		// サーバーエラー時：全ISP表示
		$active = $valid_options;
	} elseif ( $data['status'] === 'valid' && isset( $data['display'] ) && is_array( $data['display'] ) ) {
		// 正常に応答があった場合：accept=1のISP + 常時有効ISP
		foreach ( $data['display'] as $entry ) {
			if ( ! empty( $entry['accept'] ) && $entry['accept'] === '1' ) {
				$active[] = $entry['isp'];
			}
		}
		$active = array_merge( $active, $always_enabled );
	} else {
		// firewall, invalid, default など
		$active = $always_enabled;
	}

	return array_values( array_intersect( array_unique( $active ), $valid_options ) );
}

/**
 * ライセンス許可されている ISP を取得
 *
 * @return array
 */
function cuerda_get_license_isp_list() {
	$data           = Cuerda_Feed_API::fetch_controller_data();
	$always_enabled = cuerda_get_always_enabled_isp_list();
	$valid_options  = array_keys( cuerda_get_distribution_options() );
	$list           = array();

	if ( ! is_array( $data ) ) {
		$list = $always_enabled;
	} elseif ( isset( $data['code'] ) && (int) $data['code'] >= 500 ) {
		$list = $valid_options;
	} elseif ( isset( $data['license'] ) && is_array( $data['license'] ) ) {
		foreach ( $data['license'] as $entry ) {
			if ( ! empty( $entry['isp'] ) && $entry['accept'] === '1' ) {
				$list[] = $entry['isp'];
			}
		}
		$list = array_merge( $list, $always_enabled );
	} else {
		$list = $always_enabled;
	}

	return array_values( array_intersect( array_unique( $list ), $valid_options ) );
}

if ( ! function_exists( 'cuerda_display_license_status_notice' ) ) {
	/**
	 * ライセンス取得状態に応じた管理画面通知を表示する。
	 *
	 * @return void
	 */
	function cuerda_display_license_status_notice() {
		$remote_data = Cuerda_Feed_API::fetch_controller_data();
		$status      = $remote_data['status'] ?? 'default';

		switch ( $status ) {
			case 'firewall':
				echo '<div class="notice notice-success settings-error"><p>' .
					esc_html__( 'Access to the license server was blocked by a firewall or security system. Please contact your server administrator to allow access to cuerda.org.', 'cuerda-feed-total' ) .
				'</p></div>';
				break;

			case 'invalid':
				echo '<div class="notice notice-success settings-error"><p>';
				printf(
					wp_kses(
						sprintf(
							// translators: %s is the URL to the external application form
							__( 'You can use the plugin by submitting a usage application. <a href="%s" title="You will be redirected to the application form on an external site." target="_blank" rel="noopener noreferrer">Click here to open the application form</a>.', 'cuerda-feed-total' ),
							esc_url( 'https://cuerda.org/hearing_sheet/' )
						),
						array(
							'a' => array(
								'href'   => array(),
								'title'  => array(),
								'target' => array(),
								'rel'    => array(),
							),
						)
					)
				);
				echo '</p></div>';
				break;

			case 'default':
				echo '<div class="notice notice-success settings-error"><p>' .
					esc_html__( 'The license server is currently under maintenance. This will not affect your ability to use the plugin.', 'cuerda-feed-total' ) .
				'</p></div>';
				break;
		}
	}
}
/**
 * 指定 ISP のライセンス状態を確認する。
 *
 * @param string $isp 確認対象の ISP 名または識別子.
 * @return string ライセンス状態。'valid' または 'invalid'.
 */
function cuerda_check_license_status( $isp ) {
	$licensed = cuerda_get_license_isp_list();
	return in_array( $isp, $licensed, true ) ? 'valid' : 'invalid';
}
