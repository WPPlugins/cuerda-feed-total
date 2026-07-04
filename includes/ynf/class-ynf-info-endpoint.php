<?php
/**
 * YNF: ?feed=cuerda_total&ynf 用の FTP 状況ページ
 *
 * 出力: text/plain
 * ?admin=true で functions-admin-debug.php の内容を「FTP状況の後」に出力
 * ?ynf_date=Ymd で /done-YYYYMMDD を切替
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
		// admin=true 判定（true/1 を有効）
		$admin_on = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only endpoint: 'admin' toggles view only, no state change.
		if ( isset( $_GET['admin'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only endpoint: 'admin' toggles view only, no state change.
			$admin    = sanitize_text_field( wp_unslash( $_GET['admin'] ) );
			$admin_on = ( 'true' === strtolower( $admin ) || '1' === $admin );
		}

		// 出力ヘッダ（XML ではなくテキスト）
		nocache_headers();
		header( 'Content-Type: text/plain; charset=' . get_option( 'blog_charset' ) );

		/* translators: Heading of YNF result page. 日本語: 画面の先頭見出し */
		echo esc_html__( '[Yahoo! News] Delivery Result', 'cuerda-feed-total' ) . "\n\n";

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

				// ここで終了：以降の「FTP状況一覧」などは出さない
				return;
			}
		}

		// 日付パラメータ（done-YYYYMMDD 切替用）
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only endpoint: 'ynf_date' selects folder; no write occurs.
		$ynf_date = isset( $_GET['ynf_date'] ) ? sanitize_text_field( wp_unslash( $_GET['ynf_date'] ) ) : '';
		if ( '' === $ynf_date ) {
			$ynf_date = current_time( 'Ymd' );
		}

		// 復号ヘルパーの読み込み（存在すれば）
		if ( ! function_exists( 'cuerda_decrypt_value' ) ) {
			$crypto = dirname( __DIR__ ) . '/helpers/functions-crypto.php';
			if ( file_exists( $crypto ) ) {
				require_once $crypto;
			}
		}
		if ( ! function_exists( 'cuerda_decrypt_password' ) ) {
			$sanitize = dirname( __DIR__ ) . '/functions-sanitization.php';
			if ( file_exists( $sanitize ) ) {
				require_once $sanitize;
			}
		}

		// 接続情報（Ver3 互換のオプション名を利用）
		$ftp_server     = (string) get_option( 'cuerda_ynf_ftp_server', '' );
		$ftp_user_name  = (string) get_option( 'cuerda_ynf_ftp_user_name', '' );
		$ftp_user_pass  = (string) get_option( 'cuerda_ynf_ftp_password', '' ); // 暗号化の可能性あり
		$ftp_remote_dir = (string) get_option( 'cuerda_ynf_ftp_remote_dir', '' );

		// 接続方式とポート
		$ftp_port    = (int) get_option( 'cuerda_ynf_ftp_port', 21 );
		$ftp_secure  = (int) get_option( 'cuerda_ynf_ftp_secure', 1 ); // 1: FTPS, 0: FTP
		$ynf_ftp_put = (string) get_option( 'cuerda_ynf_ftp_put', '0' );

		// パスワード復号（新/旧形式どちらにも対応）
		$decrypted = 0;
		if ( function_exists( 'cuerda_decrypt_password' ) ) {
			$dec = (string) cuerda_decrypt_password( $ftp_user_pass );
			if ( '' !== $dec ) {
				$ftp_user_pass = $dec;
				$decrypted     = 1;
			}
		} elseif ( function_exists( 'cuerda_decrypt_value' ) ) {
			$dec = (string) cuerda_decrypt_value( $ftp_user_pass );
			if ( '' !== $dec ) {
				$ftp_user_pass = $dec;
				$decrypted     = 1;
			}
		}

		// 見出し用の簡易サマリ（admin=true のとき最後に出す）
		$summary = self::build_summary(
			$ynf_ftp_put,
			$ftp_secure,
			$ftp_port,
			$ftp_server,
			$ftp_user_name,
			$ftp_remote_dir,
			$ynf_date,
			$ftp_user_pass,
			$decrypted
		);

		// 「FTP サーバーへ配信する」チェック判定
		if ( '1' !== $ynf_ftp_put ) {
			/* translators: Shown when YNF FTP push is disabled. 日本語: 管理画面でFTP配信が無効のときの注意文 */
			echo esc_html__( 'FTP delivery is disabled in settings.', 'cuerda-feed-total' ) . "\n";
			if ( $admin_on ) {
				self::output_admin_tail( $summary );
			}
			return;
		}

		$dir_feed = $ftp_remote_dir;
		$dir_ng   = '/done-ng';
		$dir_done = '/done-' . $ynf_date;

		// 入力チェック
		if ( '' === $ftp_server || '' === $ftp_user_name || '' === $ftp_user_pass || '' === $ftp_remote_dir ) {
			/* translators: Error when required connection fields are missing. 日本語: 接続必須項目が足りない場合 */
			echo esc_html__( 'Missing connection settings (server/user/pass/remote).', 'cuerda-feed-total' ) . "\n";
			if ( $admin_on ) {
				self::output_admin_tail( $summary );
			}
			return;
		}

		// PHP FTP 拡張チェック（接続方式に応じて）
		if ( 1 === $ftp_secure ) {
			if ( ! function_exists( 'ftp_ssl_connect' ) ) {
				/* translators: %d is secure flag (1). 日本語: secure=1(FTPS) のときの拡張チェック */
				printf( "%s\n", esc_html( sprintf( __( 'PHP FTP/SSL extension is not available (secure=%d).', 'cuerda-feed-total' ), (int) $ftp_secure ) ) );
				if ( $admin_on ) {
					self::output_admin_tail( $summary );
				}
				return;
			}
		} else {
			if ( ! function_exists( 'ftp_connect' ) ) {
				/* translators: %d is secure flag (0). 日本語: secure=0(FTP) のときの拡張チェック */
				printf( "%s\n", esc_html( sprintf( __( 'PHP FTP extension is not available (secure=%d).', 'cuerda-feed-total' ), (int) $ftp_secure ) ) );
				if ( $admin_on ) {
					self::output_admin_tail( $summary );
				}
				return;
			}
		}

		// 接続（FTPS/FTP をオプションに合わせて選択）
		$conn_id = false;
		if ( 1 === $ftp_secure ) {
			$conn_id = @ftp_ssl_connect( $ftp_server, ( $ftp_port !== 0 ) ? $ftp_port : 21 );
		} else {
			$conn_id = @ftp_connect( $ftp_server, ( $ftp_port !== 0 ) ? $ftp_port : 21 );
		}

		if ( ! $conn_id ) {
			/* translators: 1: secure flag, 2: port. 日本語: 接続失敗（secure/port 表示） */
			printf(
				"%s\n",
				esc_html(
					sprintf(
						/* translators: 1: Secure connection flag (0=off, 1=on), 2: FTP port number. */
						__( 'Failed to connect to the FTP server (secure=%1$d, port=%2$d).', 'cuerda-feed-total' ),
						(int) $ftp_secure,
						(int) $ftp_port
					)
				)
			);
			if ( $admin_on ) {
				self::output_admin_tail( $summary );
			}
			return;
		}

		try {
			// ログイン
			if ( true !== @ftp_login( $conn_id, $ftp_user_name, $ftp_user_pass ) ) {
				/* translators: Shown when FTP login fails. 日本語: ログイン失敗時のメッセージ */
				echo esc_html__( 'Failed to log in to the FTP server (check username/password/encryption).', 'cuerda-feed-total' ) . "\n";
				if ( $admin_on ) {
					self::output_admin_tail( $summary );
				}
				return;
			}

			// パッシブモードを有効にする
			@ftp_pasv( $conn_id, true );

			// 見出し（各タイトルはここで翻訳してから渡す）
			/* translators: %s: remote directory path. 日本語: 配信ディレクトリのタイトル */
			$title_feed = sprintf( __( '▼ Feed directory %s — files', 'cuerda-feed-total' ), $dir_feed );
			/* translators: %s: remote directory path for NG (failed). 日本語: 失敗ディレクトリのタイトル */
			$title_ng = sprintf( __( '▼ Failed directory %s — files', 'cuerda-feed-total' ), $dir_ng );
			/* translators: %s: remote directory path for DONE (success per date). 日本語: 成功ディレクトリのタイトル */
			$title_done = sprintf( __( '▼ Success directory %s — files', 'cuerda-feed-total' ), $dir_done );

			// 配信ディレクトリ
			self::print_dir_list( $conn_id, $dir_feed, esc_html( $title_feed ) );

			// 失敗ディレクトリ
			self::print_dir_list( $conn_id, $dir_ng, esc_html( $title_ng ) );

			// 成功ディレクトリ（/done-YYYYMMDD）
			if ( @ftp_chdir( $conn_id, $dir_done ) ) {
				$files = @ftp_nlist( $conn_id, '.' );
				if ( is_array( $files ) ) {
					// タイトル（$title_* はすでに esc_html 済み）
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\n" . $title_done . "\n";
					/* translators: Parameter hint appended after the done-list. 日本語: 日付指定の案内文 */
					echo esc_html__( '&ynf_date=Ymd parameter is available.', 'cuerda-feed-total' ) . "\n";
					foreach ( $files as $file ) {
						if ( '.' === $file || '..' === $file ) {
							continue;
						}
						echo esc_html( $file ) . "\n";
					}
				} else {
					/* translators: %s: directory path. 日本語: ファイル一覧の取得に失敗 */
					printf( "\n%s\n", esc_html( sprintf( __( '%s: failed to retrieve file list', 'cuerda-feed-total' ), $dir_done ) ) );
				}
			} else {
				/* translators: %s: directory path. 日本語: 成功ディレクトリが存在しない */
				printf( "\n%s\n", esc_html( sprintf( __( '▼ Success directory %s does not exist yet.', 'cuerda-feed-total' ), $dir_done ) ) );
				/* translators: Parameter hint appended when done directory does not exist. 日本語: 日付指定の案内文 */
				echo esc_html__( '&ynf_date=Ymd parameter is available.', 'cuerda-feed-total' ) . "\n";
			}
		} finally {
			@ftp_close( $conn_id );
		}

		// 成功パスの末尾で admin 情報を追加（FTP状況の後に出す）
		if ( $admin_on ) {
			self::output_admin_tail( $summary );
		}
	}

	/**
	 * ディレクトリ一覧の共通出力
	 *
	 * @param resource $conn_id FTP connection.
	 * @param string   $dir     Remote directory.
	 * @param string   $title   Section title (already escaped).
	 */
	private static function print_dir_list( $conn_id, $dir, $title ) {
		if ( @ftp_chdir( $conn_id, $dir ) ) {
			$files = @ftp_nlist( $conn_id, '.' );
			if ( is_array( $files ) ) {
				// $title は上流で esc_html 済み
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\n" . $title . "\n";
				foreach ( $files as $file ) {
					if ( '.' === $file || '..' === $file ) {
						continue;
					}
					echo esc_html( $file ) . "\n";
				}
			} else {
				/* translators: %s: directory path. 日本語: ファイル一覧の取得に失敗 */
				printf( "\n%s\n", esc_html( sprintf( __( '%s: failed to retrieve file list', 'cuerda-feed-total' ), $dir ) ) );
			}
		} else {
			/* translators: %s: directory path. 日本語: ディレクトリの移動に失敗 */
			printf( "%s\n", esc_html( sprintf( __( '%s: failed to change directory', 'cuerda-feed-total' ), $dir ) ) );
		}
	}

	/**
	 * Admin=true のときに末尾へ「YNF として」設定状況を付ける.
	 * さらに functions-admin-debug.php の cuerda_output_admin_debug_comment() を実行して追記.
	 *
	 * @param string $summary 事前に作ったサマリ文字列（内部でエスケープ済み）.
	 */
	private static function output_admin_tail( $summary ) {
		echo "\n";
		// まず YNF の設定サマリ（$summary は既にエスケープ済み）
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $summary . "\n\n";

		// functions-admin-debug.php を読み込んで出力
		if ( ! function_exists( 'cuerda_output_admin_debug_comment' ) ) {
			$dbg = dirname( __DIR__ ) . '/functions-admin-debug.php';
			if ( file_exists( $dbg ) ) {
				require_once $dbg;
			}
		}
		if ( function_exists( 'cuerda_output_admin_debug_comment' ) ) {
			$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			// Ensure 'ynf=1' is present in the request URI for downstream debug output (do not touch superglobals).
			if ( function_exists( 'add_query_arg' ) && false === strpos( $req_uri, 'ynf=' ) ) {
				$req_uri = add_query_arg( 'ynf', '1', $req_uri );
			}
			ob_start();
			// 引数必須: (ISPキー, リクエストURI)
			$ret = cuerda_output_admin_debug_comment( 'ynf', $req_uri );
			$buf = ob_get_clean();
			if ( is_string( $ret ) && '' !== $ret ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $ret;
				if ( '' !== $buf ) {
					echo "\n";
				}
			}
			if ( '' !== $buf ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $buf;
			}
		} else {
			/* translators: Shown when functions-admin-debug.php is missing. 日本語: デバッグ関数が見つからない場合 */
			echo esc_html__( '(functions-admin-debug.php not found)', 'cuerda-feed-total' ) . "\n";
		}

		echo "\n";
	}

	/**
	 * YNF 設定の簡易サマリ（伏字付き）.
	 * 返り値はすべて esc_html 済みの文字列.
	 *
	 * @param string $put 配信設定の有効フラグ.
	 * @param int    $secure FTPS 利用フラグ.
	 * @param int    $port 接続ポート番号.
	 * @param string $server FTP サーバー名.
	 * @param string $user FTP ユーザー名.
	 * @param string $remote_dir リモートディレクトリ.
	 * @param string $ynf_date 表示対象の日付文字列.
	 * @param string $pass 復号後を含むパスワード文字列.
	 * @param int    $decrypted 復号できたかどうかのフラグ.
	 * @return string
	 */
	private static function build_summary( $put, $secure, $port, $server, $user, $remote_dir, $ynf_date, $pass, $decrypted ) {
		$masked_user = ( '' !== $user )
			? ( mb_substr( $user, 0, 1 ) . str_repeat( '*', max( 0, mb_strlen( $user ) - 2 ) ) . mb_substr( $user, -1 ) )
			: '';
		$pass_len    = ( '' !== $pass ) ? strlen( $pass ) : 0;

		$mode_label = ( 1 === (int) $secure )
			/* translators: Connection mode label. 日本語: 接続モードのラベル */
			? __( 'FTPS', 'cuerda-feed-total' )
			/* translators: Connection mode label. 日本語: 接続モードのラベル */
			: __( 'FTP', 'cuerda-feed-total' );

		$lines = array();

		/* translators: Section heading for option summary. 日本語: オプション設定状況の見出し */
		$lines[] = esc_html__( '▼ Option summary (YNF)', 'cuerda-feed-total' );

		/* translators: 1: put (0/1), 2: secure flag (0/1), 3: mode label (FTPS/FTP), 4: port number, 5: password length, 6: decrypted flag (0/1). 日本語: サマリ行の各プレースホルダ説明 */
		$lines[] = esc_html(
			sprintf(
				/* translators: 1: PUT target summary (e.g. "xml=..., bytes=..."), 2: Secure flag (0/1), 3: Security mode label, 4: Port number, 5: Password length, 6: Decrypted flag (0/1). */
				__( 'put=%1$s secure=%2$d (%3$s) port=%4$d passlen=%5$d decrypted=%6$d', 'cuerda-feed-total' ),
				(string) $put,
				(int) $secure,
				$mode_label,
				(int) $port,
				(int) $pass_len,
				(int) $decrypted
			)
		);

		// 機微情報（server/user/remote_dir/ynf_date）が必要な場合は以下をアンコメント
		// /* translators: %s: server host. 日本語: サーバホスト */
		// $lines[] = esc_html( sprintf( __( 'server=%s', 'cuerda-feed-total' ), $server ) );
		// /* translators: %s: masked username. 日本語: マスク済みユーザー名 */
		// $lines[] = esc_html( sprintf( __( 'user=%s', 'cuerda-feed-total' ), $masked_user ) );
		// /* translators: %s: remote dir. 日本語: リモートディレクトリ */
		// $lines[] = esc_html( sprintf( __( 'remote_dir=%s', 'cuerda-feed-total' ), $remote_dir ) );
		// /* translators: %s: date. 日本語: 日付 */
		// $lines[] = esc_html( sprintf( __( 'ynf_date=%s', 'cuerda-feed-total' ), $ynf_date ) );

		// 2行空けで返す（見栄え）
		return implode( "\n\n", $lines );
	}
}
