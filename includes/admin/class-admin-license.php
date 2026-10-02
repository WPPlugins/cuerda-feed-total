<?php
/**
 * License admin page.
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * Renders the license admin screen.
 */
class Cuerda_Feed_Admin_License {

	/**
	 * Process a nonce-protected manual controller refresh.
	 *
	 * @return void
	 */
	public static function handle_manual_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to check the license status.', 'cuerda-feed-total' ) );
		}

		check_admin_referer( 'cuerda_license_manual_refresh' );
		Cuerda_Feed_API::fetch_controller_data( true );
		$runtime_after = Cuerda_License_State::get_runtime();

		if ( Cuerda_Feed_API::was_last_refresh_locked() ) {
			$result = 'locked';
		} elseif ( is_array( $runtime_after ) && in_array( $runtime_after['last_result'], array( 'authoritative_allow', 'authoritative_deny' ), true ) ) {
			$result = 'success';
		} else {
			$result = 'failed';
		}

		$url = add_query_arg(
			'cuerda_license_refresh',
			$result,
			admin_url( 'admin.php?page=cuerda-feed-license' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * ライセンス状態一覧ページの描画.
	 */
	public static function display_license_page() {
		echo '<div class="wrap cuerda">';
		echo '<h1>' . esc_html__( 'License Status', 'cuerda-feed-total' ) . '</h1>';

		// 上部の通知（接続エラーなど）を表示。
		cuerda_display_license_status_notice();

		// 外部コントローラ（controller.json）からライセンス情報を取得。
		$data   = Cuerda_Feed_API::fetch_controller_data();
		$code   = isset( $data['code'] ) ? (int) $data['code'] : 0;
		$status = isset( $data['status'] ) ? (string) $data['status'] : '';
		$body   = ( isset( $data['body'] ) && is_array( $data['body'] ) ) ? $data['body'] : array();

		self::display_communication_status();

		// 配信先一覧と「常時有効 ISP」一覧を取得。
		$all_options    = cuerda_get_distribution_options();   // 配信先コード => 情報配列（name など）
		$display_list   = array_keys( $all_options );          // ISP コード一覧
		$always_enabled = cuerda_get_always_enabled_isp_list(); // 例: ['def']

		// 各 ISP ごとのライセンス状態を格納する配列。
		// 'licensed' または 'not_licensed' を設定する。
		$license_states = array();

		foreach ( $display_list as $isp_code ) {
			// デフォルトは Not Licensed として扱う。
			$license_states[ $isp_code ] = 'not_licensed';
		}

		// HTTP ステータスコードに応じた基本ルール:
		// - 4xx: すべて Not Licensed（ただし always_enabled は後で上書きで Licensed）
		// - 5xx: すべて Licensed
		// - それ以外（通常は 2xx）: body['license'] の内容から判定
		if ( $code >= 500 && $code <= 599 ) {
			// 5xx: すべて有効とみなす。
			foreach ( $display_list as $isp_code ) {
				$license_states[ $isp_code ] = 'licensed';
			}
		} elseif ( $code < 400 || $code > 499 ) {
			// 通常（2xx など）。controller.json 内の license 情報を参照。
			if ( isset( $body['license'] ) && is_array( $body['license'] ) ) {
				foreach ( $body['license'] as $isp_key => $entry ) {
					if ( ! is_array( $entry ) ) {
						continue;
					}

					// ISP コードを決定（キーまたはエントリ内の 'isp' を利用）。
					$code_key = '';
					if ( isset( $entry['isp'] ) && is_string( $entry['isp'] ) ) {
						$code_key = $entry['isp'];
					} elseif ( is_string( $isp_key ) ) {
						$code_key = $isp_key;
					}

					if ( '' === $code_key || ! in_array( $code_key, $display_list, true ) ) {
						continue;
					}

					$accept                      = isset( $entry['accept'] ) ? (int) $entry['accept'] : 0;
					$license_states[ $code_key ] = ( 1 === $accept ) ? 'licensed' : 'not_licensed';
				}
			}
			// 4xx の場合はここには来ず、デフォルトの not_licensed のまま。
		}

		// 「常時有効 ISP」（例: def）は、HTTP ステータスや JSON に関わらず常に Licensed 扱い。
		if ( is_array( $always_enabled ) ) {
			foreach ( $always_enabled as $isp_code ) {
				if ( array_key_exists( $isp_code, $license_states ) ) {
					$license_states[ $isp_code ] = 'licensed';
				}
			}
		}

		// gnf が Licensed かどうか（Note 出し分けで使用）。
		$gnf_is_licensed = (
			isset( $license_states['gnf'] ) &&
			'licensed' === $license_states['gnf']
		);

		// テーブルヘッダー出力。
		echo '<table class="widefat fixed striped license-table">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'Distribution Target', 'cuerda-feed-total' ) . '</th>';
		echo '<th>' . esc_html__( 'License', 'cuerda-feed-total' ) . '</th>';
		echo '<th>' . esc_html__( 'Note', 'cuerda-feed-total' ) . '</th>';
		echo '</tr></thead><tbody>';

		// 各 ISP 行の出力。
		foreach ( $display_list as $isp_code ) {
			$label         = isset( $all_options[ $isp_code ]['name'] ) ? $all_options[ $isp_code ]['name'] : $isp_code;
			$license_state = isset( $license_states[ $isp_code ] ) ? $license_states[ $isp_code ] : 'not_licensed';
			$is_licensed   = ( 'licensed' === $license_state );

			$status_class = $is_licensed ? 'valid' : 'invalid';
			$message      = $is_licensed
				? esc_html__( 'Licensed', 'cuerda-feed-total' )
				: esc_html__( 'Not Licensed', 'cuerda-feed-total' );

			// Note 用メッセージ（HTML を含む可能性があるので後で wp_kses_post() で出力）。
			$note_html = '';

			if ( in_array( $isp_code, $always_enabled, true ) ) {
				// 既存仕様: 常時有効 ISP（現時点では def のみ）。
				$note_html = esc_html__(
					'You can use this without submitting an application or purchasing a license.',
					'cuerda-feed-total'
				);
			} elseif (
				// ▼前提条件
				! in_array( $isp_code, $always_enabled, true ) && // always_enabled ではない
				$gnf_is_licensed && // gnf のライセンスが Licensed
				// ▼表示条件
				'not_licensed' === $license_state                  // この ISP のライセンスが Not Licensed
			) {
				// Note メッセージ:
				// 「問合せください。クエルダのお問い合わせフォーム (外部サイト )」
				$link_url  = esc_url( 'https://cuerda.org/support/' );
				$link_text = esc_html__(
					'Cuerda Inquiry Form (external site)',
					'cuerda-feed-total'
				);
				$link_html = '<a href="' . $link_url . '">' . $link_text . '</a>';

				$note_html = sprintf(
					/* translators: %s: Cuerda Inquiry Form link. */
					__(
						'Please contact us via → %s.',
						'cuerda-feed-total'
					),
					$link_html
				);
			}

			echo '<tr>';
			echo '<td>' . esc_html( $label ) . '</td>';
			echo '<td><span class="' . esc_attr( $status_class ) . '">' . esc_html( $message ) . '</span></td>';
			echo '<td>' . ( $note_html ? wp_kses_post( $note_html ) : '' ) . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Display license verification status.
	 *
	 * @return void
	 */
	private static function display_communication_status() {
		$last_good     = Cuerda_License_State::get_last_good();
		$runtime       = Cuerda_License_State::get_runtime();
		$authoritative = Cuerda_License_State::get_last_authoritative();
		$available     = is_array( $last_good );
		$not_found     = __( 'Not available', 'cuerda-feed-total' );

		self::display_refresh_notice( $available, $runtime, $authoritative );

		$known_isps = cuerda_get_distribution_options();
		$isp_names  = array();
		if ( $available ) {
			foreach ( $last_good['licensed_isps'] as $isp ) {
				if ( isset( $known_isps[ $isp ]['name'] ) ) {
					$isp_names[] = $known_isps[ $isp ]['name'];
				}
			}
		}

		$site = '';
		if ( $available ) {
			$site = $last_good['subject_host'];
		} elseif ( is_array( $authoritative ) ) {
			$site = $authoritative['subject_host'];
		} else {
			$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			if ( is_string( $home_host ) ) {
				$site = strtolower( $home_host );
			}
		}

		$license_status = $not_found;
		if ( is_array( $authoritative ) && 'allow' === $authoritative['decision'] ) {
			$license_status = __( 'Active', 'cuerda-feed-total' );
		} elseif ( is_array( $authoritative ) && 'deny' === $authoritative['decision'] ) {
			$license_status = __( 'Inactive', 'cuerda-feed-total' );
		}

		$rows = array(
			__( 'Verification result', 'cuerda-feed-total' )           => $available ? __( 'Verified', 'cuerda-feed-total' ) : __( 'Not verified', 'cuerda-feed-total' ),
			__( 'Site', 'cuerda-feed-total' )                          => '' !== $site ? $site : $not_found,
			__( 'Last checked', 'cuerda-feed-total' )                  => self::format_timestamp( is_array( $runtime ) ? $runtime['last_attempt_at'] : 0, $not_found ),
			__( 'License status', 'cuerda-feed-total' )                => $license_status,
			__( 'License end date', 'cuerda-feed-total' )              => $available ? ( null === $last_good['license_not_after'] ? __( 'No end date specified', 'cuerda-feed-total' ) : self::format_timestamp( $last_good['license_not_after'], $not_found ) ) : $not_found,
			__( 'Licensed distribution targets', 'cuerda-feed-total' ) => $available && ! empty( $isp_names ) ? implode( ', ', $isp_names ) : $not_found,
		);

		echo '<h2>' . esc_html__( 'License Verification Status', 'cuerda-feed-total' ) . '</h2>';
		echo '<table class="widefat striped"><tbody>';
		foreach ( $rows as $label => $value ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="cuerda_license_manual_refresh">';
		wp_nonce_field( 'cuerda_license_manual_refresh' );
		submit_button( __( 'Check license', 'cuerda-feed-total' ), 'secondary', 'submit' );
		echo '</form>';
	}

	/**
	 * Display safe license verification notices.
	 *
	 * @param bool        $available     Whether a verified result is available.
	 * @param array|false $runtime       Runtime status.
	 * @param array|false $authoritative Saved decision data.
	 */
	private static function display_refresh_notice( $available, $runtime, $authoritative ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice parameter; the refresh action checks capability and nonce before changing state.
		$result = isset( $_GET['cuerda_license_refresh'] ) ? sanitize_key( wp_unslash( $_GET['cuerda_license_refresh'] ) ) : '';
		$last   = is_array( $runtime ) ? $runtime['last_result'] : '';

		if ( 'success' === $result ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The license information was successfully verified.', 'cuerda-feed-total' ) . '</p></div>';
		} elseif ( 'locked' === $result ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'A license check is already in progress. Please try again shortly.', 'cuerda-feed-total' ) . '</p></div>';
		} elseif ( 'failed' === $result || ( '' !== $last && ! in_array( $last, array( 'authoritative_allow', 'authoritative_deny' ), true ) ) ) {
			$message = $available
				? __( 'The license information could not be verified. Previously verified license information is being displayed.', 'cuerda-feed-total' )
				: __( 'The license information could not be verified. Please try again later.', 'cuerda-feed-total' );
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $message ) . '</p></div>';
		}

		if ( is_array( $authoritative ) && 'deny' === $authoritative['decision'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The license is inactive. Please check your license or contract status.', 'cuerda-feed-total' ) . '</p></div>';
		}
	}

	/**
	 * Format a UTC timestamp in the site's timezone.
	 *
	 * @param int    $timestamp Unix timestamp.
	 * @param string $fallback  Fallback text.
	 * @return string
	 */
	private static function format_timestamp( $timestamp, $fallback ) {
		return 0 < (int) $timestamp ? wp_date( 'Y-m-d H:i:s T', (int) $timestamp ) : $fallback;
	}
}
