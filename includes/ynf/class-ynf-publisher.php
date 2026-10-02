<?php
/**
 * YNF FTP Publisher (Ver4)
 *
 * - 投稿ステータス遷移をフックして、YNF 向け XML/アイキャッチを FTP-SSL(PASV) で PUT
 * - リビジョン/状態/固定DateId/固定FirstCreatedは postmeta: cuerda_revision_status(JSON) の 'ynf' で管理
 * - 例外/失敗時は cuerda_ynf_debug_info に追記、結果要約は cuerda_ynf_result_info に上書き
 *
 * DateId/FirstCreated 要件:
 * - DateId は「初回入稿日(YYYYMMDD)」で固定（以後変化しない）
 * - FirstCreated は「初回入稿時刻」で固定（以後変化しない）
 * - ThisRevisionCreated は rev=1 の場合 FirstCreated と同値、それ以外は当該PUT時刻
 *
 * 除外ON→削除→OFF 後の re1:
 * - 除外ONで削除(DEL)後、ynf状態をリセットし、OFF後は rev=1 の「新規入稿」として扱う
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; }

if ( ! class_exists( 'Cuerda_YNF_Publisher' ) ) :

	/**
	 * YNF 向けの FTP 配信処理を担当する.
	 */
	class Cuerda_YNF_Publisher {

		/** ロックの生存秒（重複PUT防止） */
		const LOCK_TTL = 180;

		/** 初回公開デバウンス秒 */
		const DEBOUNCE_SECONDS = 4;

		/** 直後の連続PUTを抑止するクールダウン秒 */
		const COOLDOWN_SECONDS = 10;

		/**
		 * デバウンス実行中フラグ.
		 *
		 * @var bool
		 */
		private static $is_debounced_run = false;

		/**
		 * Shutdown 実行中フラグ（thumbnail/meta の確定待ち）.
		 *
		 * @var bool
		 */
		private static $is_shutdown_run = false;

		/**
		 * Publish->publish 更新時の shutdown キュー.
		 *
		 * @var array
		 */
		private static $shutdown_queue = array();

		/**
		 * Init: フック登録.
		 *
		 * @return void
		 */
		public static function init() {

			// 除外トグル専用の即時実行フック
			add_action( 'cuerda_ynf_run_on_exclude_toggle', array( __CLASS__, 'run_on_exclude_toggle' ), 10, 1 );

			// デバウンス実行フック
			add_action( 'cuerda_ynf_run_debounced', array( __CLASS__, 'run_debounced' ), 10, 1 );

			// ステータス遷移（future→publish 含む）
			add_action( 'transition_post_status', array( __CLASS__, 'maybe_handle_transition' ), 10, 3 );

			// publish->publish 更新で thumbnail/meta の確定を待つ（shutdown で処理）
			add_action( 'shutdown', array( __CLASS__, 'run_shutdown_queue' ), 1 );

			// 深夜にデバッグログを空にする（毎日 00:05）
			add_action( 'cuerda_ynf_purge_debug', array( __CLASS__, 'purge_debug_option' ) );
			if ( ! wp_next_scheduled( 'cuerda_ynf_purge_debug' ) ) {
				wp_schedule_event( strtotime( 'tomorrow 00:05' ), 'daily', 'cuerda_ynf_purge_debug' );
			}
		}

		/**
		 * 投稿遷移時: 条件を満たせば FTP-PUT 実行
		 *
		 * @param string  $new 新ステータス.
		 * @param string  $old 旧ステータス.
		 * @param WP_Post $post 投稿オブジェクト.
		 * @return void
		 * @throws RuntimeException 空の XML が生成された場合に内部で捕捉される例外.
		 */
		public static function maybe_handle_transition( $new, $old, $post ) {

			if ( empty( $post ) || empty( $post->ID ) ) {
				return;
			}

			$post_id = (int) $post->ID;

			// A direct INSERT -> publish must wait for its distribution defaults/REST choices.
			if ( 'new' === $old && 'publish' === $new && Cuerda_Post_Ctrl_Storage::defer_new_publish( $post ) ) {
				return;
			}

			// 投稿/自動保存/リビジョン除外
			if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
				return;
			}

			// 有効条件（ライセンス/オプション/ISP有効/対象post_type）
			if ( ! self::is_ynf_enabled() ) {
				return;
			}
			if ( ! self::is_allowed_post_type( (string) $post->post_type ) ) {
				return;
			}

			$is_delete  = ( 'publish' === $old && 'publish' !== $new );
			$is_publish = ( 'publish' === $new );

			// 新規公開は即時PUTせずデバウンス（画像/関連リンク確定を待つ）
			if ( $is_publish && 'publish' !== $old && ! self::$is_debounced_run ) {
				// ガード中は予約を増やさない
				if ( self::is_activity_guard( $post_id ) ) {
					self::debug_log( sprintf( '[debounce] guard skip schedule #%d', $post_id ) );
					return;
				}
				self::touch_activity_guard( $post_id, 20 );

				if ( self::maybe_schedule_debounced_publish( $post_id ) ) {
					self::debug_log( sprintf( '[debounce] scheduled on new publish #%d', $post_id ) );
				} else {
					self::debug_log( sprintf( '[debounce] already scheduled #%d', $post_id ) );
				}
				return;
			}

			// publish->publish 更新は、thumbnail/meta の確定後に 1回だけ実行（shutdown）
			if ( $is_publish && 'publish' === $old && ! $is_delete && ! self::$is_debounced_run && ! self::$is_shutdown_run ) {
				self::$shutdown_queue[ $post_id ] = array(
					'new' => (string) $new,
					'old' => (string) $old,
				);
				self::debug_log( sprintf( '[shutdown-defer] queued publish update #%d', $post_id ) );
				return;
			}

			// publish 以外の遷移は対象外（削除のみ例外で処理）
			if ( ! $is_publish && ! $is_delete ) {
				return;
			}

			// publish で、投稿別除外が ON の場合は配信しない
			// ※除外ONに伴う削除は run_on_exclude_toggle から疑似遷移で入る
			if ( $is_publish && self::is_post_excluded( $post_id ) ) {
				self::debug_log( sprintf( '[skip] excluded (publish) #%d', $post_id ) );
				return;
			}

			// 直後の連続PUT抑止（Gutenberg等で publish->publish が短時間に2回走る対策）
			$cool_key = 'cuerda_ynf_put_cooldown_' . $post_id;
			if ( get_transient( $cool_key ) ) {
				self::debug_log( sprintf( '[cooldown] skip duplicate PUT #%d', $post_id ) );
				return;
			}

			// 二重実行ロック
			$lock_key = 'cuerda_ynf_put_lock_' . $post_id;
			if ( get_transient( $lock_key ) ) {
				self::debug_log( sprintf( '[lock] already processing #%d', $post_id ) );
				return;
			}
			set_transient( $lock_key, 1, self::LOCK_TTL );

			$result_html  = '';
			$cleanup_files = array();

			try {

				// 現在の状態取得
				$st  = self::get_revision_status_array( $post_id );
				$ynf = ( isset( $st['ynf'] ) && is_array( $st['ynf'] ) ) ? $st['ynf'] : array();

				$cur_rev = isset( $ynf['rev'] ) ? (int) $ynf['rev'] : 0;
				$cur_status = isset( $ynf['status'] ) ? (int) $ynf['status'] : 0;

				// カテゴリ/タグ/著者など、配信ポリシーの最終判定.
				// 既配信記事が条件外になった場合は削除電文へ切り替える。
				if ( ! self::should_handle_post( $post_id ) ) {
					if ( $is_delete ) {
						self::debug_log( sprintf( '[policy] allow delete despite mismatch #%d', $post_id ) );
					} elseif ( $cur_rev > 0 && 3 !== $cur_status ) {
						$is_delete = true;
						self::debug_log( sprintf( '[policy] mismatch after publish; send DEL #%d', $post_id ) );
					} else {
						self::debug_log( sprintf( '[skip] policy: post #%d', $post_id ) );
						return;
					}
				}

				// 未入稿の削除は送る意味がないのでスキップ（不要なDELを避ける）
				if ( $is_delete && $cur_rev <= 0 ) {
					self::debug_log( sprintf( '[skip] delete but never published #%d', $post_id ) );
					return;
				}

				// 次リビジョン決定
				// 直前が「削除(status=3)」なら、再 publish は “新規入稿(rev=1)” とみなす
				$republish_as_new = ( ! $is_delete && 'publish' === $new && 3 === $cur_status );

				if ( $republish_as_new ) {
					$next_rev = 1;
					self::debug_log( sprintf( '[republish-as-new] #%d (prev status=3)', (int) $post_id ) );
				} else {
					$next_rev = $is_delete ? max( 1, $cur_rev + 1 ) : ( $cur_rev <= 0 ? 1 : $cur_rev + 1 );
				}

				// この PUT の入稿時刻（GMT Unix）
				$sent_ts = (int) time();

				// 固定 DateId / 固定 FirstCreated（無ければ推定→確定）
				$fixed_date_id  = isset( $ynf['date_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $ynf['date_id'] ) : '';
				$fixed_first_ts = isset( $ynf['first_created_ts'] ) ? (int) $ynf['first_created_ts'] : 0;

				// 壊れ値ガード（1970 系の誤確定を防ぐ）
				$min_valid_ts = 946684800; // 2000-01-01 00:00:00 UTC

				if ( $fixed_first_ts > 0 && $fixed_first_ts < $min_valid_ts ) {
					$fixed_first_ts = 0;
				}
				if ( strlen( $fixed_date_id ) === 8 && (int) $fixed_date_id < 20000101 ) {
					$fixed_date_id = '';
				}

				// 既配信（rev>0）で固定値が無い場合は「初回相当」を推定して保持する（更新でDateIdを変えないため）
				if ( $next_rev > 1 && $fixed_first_ts <= 0 ) {

					$first_sent_meta = (int) get_post_meta( $post_id, '_cuerda_ynf_first_sent', true );

					// _cuerda_ynf_first_sent が壊れている（例: 1）場合は採用しない
					if ( $first_sent_meta >= $min_valid_ts ) {
						$fixed_first_ts = $first_sent_meta;
					} else {
						// 最終手段：公開日時（GMT）を初回相当とみなす
						$fixed_first_ts = (int) get_post_time( 'U', true, $post_id );
					}
				}

				// date_id が無い場合は first_created_ts から生成（壊れ値は弾いた後）
				if ( strlen( $fixed_date_id ) !== 8 && $fixed_first_ts >= $min_valid_ts ) {
					$fixed_date_id = self::format_local_date_ymd( $fixed_first_ts );
				}

				// 新規入稿（rev=1）だけは「このPUT時刻」で固定値を確定する
				if ( $next_rev === 1 ) {
					$fixed_first_ts = $sent_ts;
					$fixed_date_id  = self::format_local_date_ymd( $sent_ts );
				}

				// 最終安全弁（まだ空/壊れなら publish 日で埋める）
				if ( $fixed_first_ts < $min_valid_ts ) {
					$fixed_first_ts = (int) get_post_time( 'U', true, $post_id );
				}
				if ( strlen( $fixed_date_id ) !== 8 ) {
					$fixed_date_id = self::format_local_date_ymd( $fixed_first_ts );
				}

				// アイキャッチを XML より先に準備し、存在しない写真を参照させない。
				$photo = array(
					'available' => false,
					'content'   => '',
					'cleanup'   => array(),
					'fingerprint' => '',
				);

				if ( ! class_exists( 'Cuerda_YNF_Article' ) ) {
					require_once __DIR__ . '/class-ynf-article.php';
				}
				$is_multi    = ! $is_delete && Cuerda_YNF_Article::enabled();
				$icatch_flag = (int) get_option( 'cuerda_ynf_icatch', 0 );
				if ( ! $is_multi && ! $is_delete && 1 === $icatch_flag ) {
					$thumb_id = (int) get_post_thumbnail_id( $post_id );
					if ( $thumb_id > 0 ) {
						$photo = self::prepare_ynf_photo( $thumb_id, $cleanup_files );
					}
				}

				// ファイル名（DateId と一致させる）
				$media_id_raw = (string) get_option( 'cuerda_ynf_id', '' );
				$media_id     = preg_replace( '/[^A-Za-z0-9_-]/', '', $media_id_raw );
				if ( '' === $media_id ) {
					$media_id = 'cuerda'; }

				$news_id       = str_pad( (string) $post_id, 8, '0', STR_PAD_LEFT );
				$multi_article = null;
				$multi_uploads = array();
				if ( $is_multi ) {
					if ( ! class_exists( 'Cuerda_Feed_Generator_YNF' ) ) {
						require_once dirname( __DIR__ ) . '/rss/class-feed-generator-ynf.php';
					}
					$multi_article = Cuerda_Feed_Generator_YNF::build_multi_article(
						$post_id,
						array(
							'date_id'  => $fixed_date_id,
							'news_id'  => $news_id,
							'media_id' => $media_id,
							'rev'      => $next_rev,
						)
					);
					foreach ( $multi_article['images'] as $item ) {
						$prepared = self::prepare_ynf_photo( $item['attachment_id'], $cleanup_files );
						if ( empty( $prepared['available'] ) ) {
							throw new RuntimeException( sprintf( 'YNF adopted image preparation failed: attachment=%d number=%02d.', $item['attachment_id'], $item['image_number'] ) );
						}
						$multi_uploads[] = array(
							'filename'    => $item['filename'],
							'content'     => $prepared['content'],
							'fingerprint' => $prepared['fingerprint'],
						);
					}
				}

				$filenames = self::build_filenames(
					$post_id,
					(int) $next_rev,
					(bool) $is_delete,
					(string) $media_id,
					(string) $fixed_date_id,
					(string) $news_id,
					! empty( $photo['available'] ) ? 'jpg' : ''
				);

				// XML 構築（YNF generator へ委譲）。写真準備結果と最終 PUT 名を明示的に渡す。
				$xml_args = array(
					'rev'              => (int) $next_rev,
					'is_delete'        => (bool) $is_delete,
					'date_id'          => (string) $fixed_date_id,
					'first_created_ts' => (int) $fixed_first_ts,
					'sent_ts'          => (int) $sent_ts,
					'photo_available'  => ! empty( $photo['available'] ),
					'photo_filename'   => ! empty( $photo['available'] ) ? (string) $filenames['icatch'] : '',
				);
				if ( $is_multi ) {
					$xml_args['multi_article'] = $multi_article;
				}

				$xml = self::build_xml_for_post( $post_id, $xml_args );

				if ( '' === trim( (string) $xml ) ) {
					throw new RuntimeException( 'empty XML (license invalid or generator returned empty).' );
				}

				// 冪等スキップ（正規化XMLで比較）
				$icatch_fingerprint = $is_delete ? 'del' : ( $is_multi ? implode( '|', array_column( $multi_uploads, 'fingerprint' ) ) : (string) $photo['fingerprint'] );
				$norm_xml           = self::normalize_xml_for_hash( $xml );

				$hash_now  = hash( 'sha256', 'DEL=' . (int) $is_delete . '|XML=' . $norm_xml . '|IC=' . $icatch_fingerprint );
				$hash_prev = (string) get_post_meta( $post_id, '_cuerda_ynf_last_hash', true );

				if ( $hash_prev && hash_equals( $hash_prev, $hash_now ) ) {
					self::debug_log( sprintf( '[idemp] same content hash. continue PUT (rev will advance) #%d', $post_id ) );
				}

				// FTP 送信
				self::ftp_put_all(
					array(
						'xml_body'     => (string) $xml,
						'xml_filename' => (string) $filenames['xml'],
						'icatch_blob'  => ! empty( $photo['available'] ) ? (string) $photo['content'] : '',
						'icatch_name'  => (string) $filenames['icatch'],
						'images'       => $multi_uploads,
						'is_delete'    => (bool) $is_delete,
					)
				);

				// 成功直後の短時間クールダウン（連続リクエスト対策）
				set_transient( 'cuerda_ynf_put_cooldown_' . $post_id, 1, self::COOLDOWN_SECONDS );

				// 成功ログ＋冪等ハッシュ保存
				update_post_meta( $post_id, '_cuerda_ynf_last_hash', $hash_now );
				$min_valid_ts      = 946684800; // 2000-01-01 UTC
				$first_sent_exists = (int) get_post_meta( $post_id, '_cuerda_ynf_first_sent', true );
				if ( $first_sent_exists <= 0 && (int) $fixed_first_ts >= $min_valid_ts ) {
					update_post_meta( $post_id, '_cuerda_ynf_first_sent', (int) $fixed_first_ts );
				}

				// 任意: 利用状況ログ（optout=1 の場合は送らない）
				if ( (string) get_option( 'cuerda_total_optout_log', '' ) !== '1' ) {
					self::send_usage_log();
				}

				// 状態を postmeta: cuerda_revision_status に確定反映
				$status = $is_delete ? 3 : ( $next_rev === 1 ? 1 : 2 );

				$st = self::get_revision_status_array( $post_id );
				if ( ! isset( $st['ynf'] ) || ! is_array( $st['ynf'] ) ) {
					$st['ynf'] = array();
				}
				$st['ynf']['rev']              = (int) $next_rev;
				$st['ynf']['status']           = (int) $status;
				$st['ynf']['updated']          = (int) $sent_ts;         // GMT Unix
				$st['ynf']['date_id']          = (string) $fixed_date_id; // YYYYMMDD 固定
				$st['ynf']['first_created_ts'] = (int) $fixed_first_ts;   // GMT Unix 固定

				self::save_revision_status_array( $post_id, $st );

				// 除外ONに伴う削除の場合：ynf状態をリセット（次回OFFで rev=1 新規入稿にする）
				if ( $is_delete && self::is_post_excluded( $post_id ) && function_exists( 'cuerda_withdraw_on_exclude' ) && cuerda_withdraw_on_exclude( 'ynf' ) ) {
					self::debug_log( sprintf( '[exclude] delete done; reset ynf state #%d', $post_id ) );
					self::reset_ynf_publish_state( $post_id );
				}

				self::unschedule_debounced( $post_id );

				$result_html = sprintf(
					'<p>[%s] #%d を %s で配信しました（rev=%d, xml=%s%s）。</p>',
					esc_html( current_time( 'Y-m-d H:i:s' ) ),
					$post_id,
					$is_delete ? '削除' : ( $next_rev === 1 ? '新規' : '更新' ),
					(int) $next_rev,
					esc_html( (string) $filenames['xml'] ),
					$is_multi ? ', images=' . count( $multi_uploads ) : ( ! empty( $filenames['icatch'] ) ? ', icatch=' . esc_html( (string) $filenames['icatch'] ) : '' )
				);

				update_option( 'cuerda_ynf_result_info', $result_html );

			} catch ( Throwable $e ) {

				self::debug_log( '[error] ' . $e->getMessage() );

				$result_html = sprintf(
					'<p>[%s] #%d の配信に失敗しました：%s</p>',
					esc_html( current_time( 'Y-m-d H:i:s' ) ),
					$post_id,
					esc_html( $e->getMessage() )
				);

				update_option( 'cuerda_ynf_result_info', $result_html );

			} finally {
				self::cleanup_temp_files( $cleanup_files );
				delete_transient( $lock_key );
			}
		}

		/* ===== 判定/設定系 ===== */

		/**
		 * YNF 有効判定
		 *
		 * @return bool
		 */
		private static function is_ynf_enabled() {

			// オプション: FTP配信ON
			if ( (int) get_option( 'cuerda_ynf_ftp_put', 0 ) !== 1 ) {
				return false;
			}

			// ISP 有効（cuerda_total_choice）
			$choice = get_option( 'cuerda_total_choice', array() );
			if ( is_string( $choice ) ) {
				$maybe = @unserialize( $choice ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
				if ( is_array( $maybe ) ) {
					$choice = $maybe;
				}
			}
			if ( ! is_array( $choice ) || empty( $choice['ynf'] ) || (string) $choice['ynf'] !== '1' ) {
				return false;
			}

			// ライセンス
			if ( function_exists( 'cuerda_check_license_status' ) ) {
				$ok = cuerda_check_license_status( 'ynf' );
				if ( empty( $ok ) ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * 対象 post_type 判定
		 *
		 * @param string $post_type Post type.
		 * @return bool
		 */
		private static function is_allowed_post_type( $post_type ) {

			if ( function_exists( 'cuerda_get_total_post_types_option' ) ) {
				$types = cuerda_get_total_post_types_option();
				return in_array( (string) $post_type, $types, true );
			}

			$list = get_option( 'cuerda_total_post_type', '' );
			$list = is_string( $list ) ? trim( $list ) : '';
			if ( '' === $list ) {
				return ( 'post' === $post_type );
			}
			$types = array_filter( array_map( 'trim', explode( ',', $list ) ) );
			return in_array( $post_type, $types, true );
		}

		/**
		 * 配信対象か？（外部フィルタで差し替え）
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		private static function should_handle_post( $post_id ) {
			$post = get_post( (int) $post_id );
			if ( ! $post || '' !== (string) $post->post_password ) {
				return false;
			}

			$default = true;
			return (bool) apply_filters( 'cuerda_ynf_should_handle_post', $default, (int) $post_id );
		}

		/**
		 * 投稿別除外（Post Ctrl）
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		private static function is_post_excluded( $post_id ) {

			if ( function_exists( 'cuerda_is_post_excluded_for_isp' ) ) {
				return cuerda_is_post_excluded_for_isp( (int) $post_id, 'ynf' );
			}

			$meta = get_post_meta( (int) $post_id, '_cuerda_post_exclude_ynf', true );
			return ( '1' === (string) $meta );
		}

		/* ===== revision_status helper ===== */

		/**
		 * Revision status の配列を取得する（存在すれば共通関数を利用）.
		 *
		 * @param int $post_id Post ID.
		 * @return array
		 */
		private static function get_revision_status_array( $post_id ) {

			if ( function_exists( 'cuerda_get_revision_status_array' ) ) {
				return (array) cuerda_get_revision_status_array( (int) $post_id );
			}

			$raw = get_post_meta( (int) $post_id, 'cuerda_revision_status', true );

			if ( is_array( $raw ) ) {
				return $raw;
			}
			if ( is_string( $raw ) && '' !== $raw ) {
				$decoded = json_decode( $raw, true );
				if ( is_array( $decoded ) ) {
					return $decoded;
				}
			}
			return array();
		}

		/**
		 * Revision status を保存する（存在すれば共通関数を利用）.
		 *
		 * @param int   $post_id Post ID.
		 * @param array $data    Data.
		 * @return void
		 */
		private static function save_revision_status_array( $post_id, array $data ) {

			if ( function_exists( 'cuerda_save_revision_status_array' ) ) {
				cuerda_save_revision_status_array( (int) $post_id, $data );
				return;
			}

			if ( empty( $data ) ) {
				delete_post_meta( (int) $post_id, 'cuerda_revision_status' );
				return;
			}

			update_post_meta( (int) $post_id, 'cuerda_revision_status', wp_json_encode( $data ) );
		}

		/* ===== XML/ファイル名生成 ===== */

		/**
		 * XML 構築（フィルタ → Generator 呼び出し）
		 *
		 * @param int   $post_id Post ID.
		 * @param array $args    Args.
		 * @return string
		 */
		private static function build_xml_for_post( $post_id, array $args ) {

			$xml = (string) apply_filters( 'cuerda_ynf_build_xml_for_post', '', (int) $post_id, $args );
			if ( '' !== $xml ) {
				return $xml;
			}

			if ( class_exists( 'Cuerda_Feed_Generator_YNF' ) && method_exists( 'Cuerda_Feed_Generator_YNF', 'build_single_post_xml' ) ) {
				return (string) call_user_func( array( 'Cuerda_Feed_Generator_YNF', 'build_single_post_xml' ), (int) $post_id, $args );
			}

			return '';
		}

		/**
		 * ファイル名生成（DateId と一致させる）
		 *
		 * @param int    $post_id    Post ID.
		 * @param int    $rev        Revision.
		 * @param bool   $is_delete  Is delete.
		 * @param string $media_id   Media ID.
		 * @param string $date_id    YYYYMMDD.
		 * @param string $news_id    8 digits.
		 * @param string $icatch_ext Image ext.
		 * @return array{xml:string,icatch:string}
		 */
		private static function build_filenames( $post_id, $rev, $is_delete, $media_id, $date_id, $news_id, $icatch_ext ) {

			$media_id = $media_id ? $media_id : 'cuerda';
			$date_id  = ( strlen( $date_id ) === 8 ) ? $date_id : self::format_local_date_ymd( (int) time() );

			$revision = $is_delete ? 'del' : (string) (int) $rev;
			$base     = $date_id . '-' . $news_id . '-' . $media_id . '-' . $revision;

			$xml_name = $base . '.xml';
			$ic_name  = ( $is_delete || '' === $icatch_ext ) ? '' : ( $base . '-00-view.jpg' );

			$names = array(
				'xml'    => $xml_name,
				'icatch' => $ic_name,
			);

			$names = (array) apply_filters(
				'cuerda_ynf_build_filenames',
				$names,
				(int) $post_id,
				array(
					'rev'       => (int) $rev,
					'is_delete' => (bool) $is_delete,
					'media'     => (string) $media_id,
					'date_id'   => (string) $date_id,
					'news_id'   => (string) $news_id,
					'icext'     => (string) $icatch_ext,
				)
			);

			// Public filter は維持するが、Yahoo!ニュース仕様外の最終 PUT 名は採用しない。
			if ( empty( $names['xml'] ) || $xml_name !== (string) $names['xml'] ) {
				$names['xml'] = $xml_name;
			}
			if ( ! isset( $names['icatch'] ) || $ic_name !== (string) $names['icatch'] ) {
				$names['icatch'] = $ic_name;
			}

			return array(
				'xml'    => (string) $names['xml'],
				'icatch' => (string) $names['icatch'],
			);
		}

		/**
		 * URL から拡張子抽出（jpg/png/gif/webp）
		 *
		 * @param string $url URL.
		 * @return string
		 */
		private static function detect_extension_from_url( $url ) {
			$path = wp_parse_url( (string) $url, PHP_URL_PATH );
			if ( ! $path ) {
				return '';
			}
			$ext = strtolower( (string) pathinfo( (string) $path, PATHINFO_EXTENSION ) );
			$ext = preg_replace( '/[^a-z0-9]/', '', (string) $ext );

			if ( 'jpeg' === $ext ) {
				$ext = 'jpg'; }

			return in_array( $ext, array( 'jpg', 'png', 'gif', 'webp' ), true ) ? $ext : '';
		}

		/* ===== ハッシュ正規化 ===== */

		/**
		 * 冪等性用：XML の可変要素を正規化してからハッシュ化する
		 *
		 * @param string $xml XML.
		 * @return string
		 */
		private static function normalize_xml_for_hash( $xml ) {

			$x = (string) $xml;

			// YNF 固有の可変要素（DateId/FirstCreated は固定なので消さない）
			$x = preg_replace( '#<\s*RevisionId\s*>.*?<\s*/\s*RevisionId\s*>#is', '', $x );
			$x = preg_replace( '#<\s*ThisRevisionCreated\s*>.*?<\s*/\s*ThisRevisionCreated\s*>#is', '', $x );

			// 余分な空白圧縮
			$x = preg_replace( '#\s+#', ' ', $x );
			$x = trim( (string) $x );

			return (string) apply_filters( 'cuerda_ynf_hash_normalize_xml', $x, $xml );
		}

		/* ===== FTP 実処理 ===== */

		/**
		 * FTP PUT（アイキャッチ→XML）.
		 *
		 * @param array $args Args.
		 * @return void
		 * @throws InvalidArgumentException 接続情報が不足している場合.
		 * @throws RuntimeException FTP 接続または送信に失敗した場合.
		 */
		private static function ftp_put_all( array $args ) {

			$server   = sanitize_text_field( (string) get_option( 'cuerda_ynf_ftp_server', '' ) );
			$user     = sanitize_text_field( (string) get_option( 'cuerda_ynf_ftp_user_name', '' ) );
			$pass_raw = (string) get_option( 'cuerda_ynf_ftp_password', '' );
			$remote   = ltrim( (string) get_option( 'cuerda_ynf_ftp_remote_dir', '' ), '/' );

			$secure = (int) get_option( 'cuerda_ynf_ftp_secure', 1 ); // 1: FTPS(default), 0: FTP
			$port   = (int) get_option( 'cuerda_ynf_ftp_port', 21 );

			$pass = ( function_exists( 'cuerda_decrypt_value' ) ) ? (string) cuerda_decrypt_value( $pass_raw ) : (string) $pass_raw;

			$is_delete = ! empty( $args['is_delete'] );

			if ( '' === $server || '' === $user || '' === $pass || '' === $remote ) {
				throw new InvalidArgumentException( 'ftp_put_all: missing server/user/pass/remote_dir' );
			}

			$conn = false;

			if ( 1 === $secure ) {
				$conn = @ftp_ssl_connect( $server, $port ? $port : 21 );
				if ( ! $conn ) {
					throw new RuntimeException( 'ftp_ssl_connect failed.' );
				}
			} else {
				$conn = @ftp_connect( $server, $port ? $port : 21 );
				if ( ! $conn ) {
					throw new RuntimeException( 'ftp_connect failed.' );
				}
			}

			try {

				if ( ! @ftp_login( $conn, $user, $pass ) ) {
					throw new RuntimeException( 'ftp_login failed.' );
				}

				@ftp_pasv( $conn, true );

				$cwd = '/' . trim( $remote, '/' );
				if ( ! @ftp_chdir( $conn, $cwd ) ) {
					throw new RuntimeException( 'ftp_chdir failed.' );
				}

				self::put_sequence(
					$args,
					static function ( $name, $content ) use ( $conn ) {
						self::ftp_fput_from_string( $conn, $name, $content );
					}
				);
				self::debug_log( sprintf( '[put] xml=%s bytes=%d', (string) $args['xml_filename'], strlen( (string) $args['xml_body'] ) ) );

			} finally {

				@ftp_close( $conn );
			}
		}

		/**
		 * Send every image before the XML through the supplied transport.
		 *
		 * @param array    $args Upload manifest and XML.
		 * @param callable $put  Transport callback.
		 * @return void
		 */
		public static function put_sequence( array $args, $put ) {
			if ( empty( $args['is_delete'] ) && ! empty( $args['images'] ) ) {
				foreach ( $args['images'] as $image ) {
					call_user_func( $put, (string) $image['filename'], (string) $image['content'] );
					self::debug_log( sprintf( '[put-image] %s', (string) $image['filename'] ) );
				}
			} elseif ( empty( $args['is_delete'] ) && ! empty( $args['icatch_blob'] ) && ! empty( $args['icatch_name'] ) ) {
				call_user_func( $put, (string) $args['icatch_name'], (string) $args['icatch_blob'] );
				self::debug_log( sprintf( '[put-icatch-first] %s', (string) $args['icatch_name'] ) );
			}
			call_user_func( $put, (string) $args['xml_filename'], (string) $args['xml_body'] );
		}

		/**
		 * 文字列を FTP_BINARY で fput.
		 *
		 * @param resource $conn        FTP connection.
		 * @param string   $remote_name Remote file name.
		 * @param string   $content     Content.
		 * @return void
		 * @throws RuntimeException 一時ストリーム作成または FTP 転送に失敗した場合.
		 */
		private static function ftp_fput_from_string( $conn, $remote_name, $content ) {
			$remote_name = ltrim( (string) $remote_name, '/' );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			$fp = fopen( 'php://temp', 'r+' );
			if ( ! $fp ) {
				throw new RuntimeException(
					sprintf(
						'ftp_fput failed: %s',
						esc_html( (string) $remote_name )
					)
				);
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			fwrite( $fp, (string) $content );
			rewind( $fp );

			$ok = @ftp_fput( $conn, $remote_name, $fp, FTP_BINARY );

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $fp );

			if ( ! $ok ) {
				throw new RuntimeException(
					sprintf(
						'ftp_fput failed: %s',
						esc_html( (string) $remote_name )
					)
				);
			}
		}


		/**
		 * YNF へ送信可能なアイキャッチ JPEG を準備する.
		 *
		 * @param int   $attachment_id Attachment ID.
		 * @param array $cleanup_files Temporary paths registered immediately for outer finally cleanup.
		 * @return array{available:bool,content:string,cleanup:array,fingerprint:string}
		 */
		private static function prepare_ynf_photo( $attachment_id, array &$cleanup_files = array() ) {
			$result = array(
				'available'   => false,
				'content'     => '',
				'cleanup'     => array(),
				'fingerprint' => '',
			);

			$attachment_id = (int) $attachment_id;
			if ( $attachment_id <= 0 ) {
				return $result;
			}

			$attachment_mime = (string) get_post_mime_type( $attachment_id );
			$source          = get_attached_file( $attachment_id );
			$source          = is_string( $source ) ? $source : '';

			if ( '' === $source || ! is_file( $source ) || ! is_readable( $source ) ) {
				$url = self::get_attachment_original_url( $attachment_id );
				if ( '' === $url ) {
					self::debug_log( sprintf( '[icatch] source unavailable (thumb_id=%d) skip', $attachment_id ) );
					return $result;
				}

				$download = self::download_attachment_image( self::maybe_inject_basic_auth( $url ) );
				if ( empty( $download['path'] ) ) {
					return $result;
				}
				$source            = (string) $download['path'];
				$cleanup_files[]   = $source;
				$result['cleanup'] = $cleanup_files;
			}

			$real_mime = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $source ) : '';
			$mime      = '' !== $real_mime ? $real_mime : $attachment_mime;
			$allowed   = array( 'image/jpeg', 'image/pjpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' );

			if ( ! in_array( $mime, $allowed, true ) ) {
				self::debug_log( sprintf( '[icatch] unsupported mime=%s attachment_mime=%s skip', $mime, $attachment_mime ) );
				return $result;
			}

			$editor = wp_get_image_editor( $source );
			if ( is_wp_error( $editor ) ) {
				self::debug_log( sprintf( '[icatch] image editor load failed: %s', $editor->get_error_message() ) );
				return $result;
			}

			$size = $editor->get_size();
			$width  = isset( $size['width'] ) ? (int) $size['width'] : 0;
			$height = isset( $size['height'] ) ? (int) $size['height'] : 0;
			if ( max( $width, $height ) < 300 ) {
				self::debug_log( sprintf( '[icatch] long edge below 300px (%dx%d) skip', $width, $height ) );
				return $result;
			}

			if ( in_array( $mime, array( 'image/jpeg', 'image/pjpeg' ), true ) && self::is_ynf_compliant_jpeg_file( $source ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$content = (string) file_get_contents( $source );
				if ( self::is_jpeg_blob( $content ) ) {
					$result['available']   = true;
					$result['content']     = $content;
					$result['fingerprint'] = hash( 'sha256', $content );
					self::debug_log( sprintf( '[icatch] compliant jpeg reused (%dx%d bytes=%d)', $width, $height, strlen( $content ) ) );
					return $result;
				}
			}

			$temp_base = self::create_temp_file( 'cuerda-ynf-photo' );
			if ( '' === $temp_base ) {
				self::debug_log( '[icatch] temporary file creation failed. skip' );
				return $result;
			}

			$destination       = $temp_base . '.jpg';
			$cleanup_files[]   = $temp_base;
			$cleanup_files[]   = $destination;
			$result['cleanup'] = $cleanup_files;

			$converted = self::convert_to_ynf_jpeg( $source, $destination );
			if ( ! $converted || ! self::is_ynf_compliant_jpeg_file( $destination ) ) {
				self::debug_log( sprintf( '[icatch] conversion failed or output invalid (mime=%s) skip', $mime ) );
				return $result;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$content = (string) file_get_contents( $destination );
			if ( ! self::is_jpeg_blob( $content ) ) {
				self::debug_log( '[icatch] converted output has invalid jpeg signature. skip' );
				return $result;
			}

			$result['available']   = true;
			$result['content']     = $content;
			$result['fingerprint'] = hash( 'sha256', $content );
			self::debug_log( sprintf( '[icatch] converted mime=%s %dx%d bytes=%d quality=90', $mime, $width, $height, strlen( $content ) ) );

			return $result;
		}

		/**
		 * 添付ファイルの「元画像」URL をできるだけ素直に取得する
		 *
		 * @param int $attachment_id Attachment ID.
		 * @return string
		 */
		private static function get_attachment_original_url( $attachment_id ) {

			$attachment_id = (int) $attachment_id;
			if ( $attachment_id <= 0 ) {
				return '';
			}

			// まずは WordPress のオリジナル URL（存在すれば）
			if ( function_exists( 'wp_get_original_image_url' ) ) {
				$u = (string) wp_get_original_image_url( $attachment_id );
				if ( '' !== $u ) {
					return $u;
				}
			}

			// アップロード基準 + meta['file'] で組み立て（フィルタ影響を受けにくい）
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) && ! empty( $meta['file'] ) ) {
				$uploads = wp_upload_dir();
				if ( ! empty( $uploads['baseurl'] ) ) {
					return trailingslashit( (string) $uploads['baseurl'] ) . ltrim( (string) $meta['file'], '/' );
				}
			}

			// 最後に通常の URL（環境によっては webp 差し替えが入る可能性あり）
			$u = (string) wp_get_attachment_url( $attachment_id );
			return $u;
		}

		/**
		 * バイナリが JPEG らしいか（マジックバイト）を判定
		 *
		 * @param string $blob Binary.
		 * @return bool
		 */
		private static function is_jpeg_blob( $blob ) {

			if ( ! is_string( $blob ) || strlen( $blob ) < 3 ) {
				return false;
			}

			return ( "\xFF\xD8\xFF" === substr( $blob, 0, 3 ) );
		}

		/**
		 * Attachment の既存 URL から画像を一時ファイルへ取得する.
		 *
		 * @param string $url URL.
		 * @return array{path:string}
		 */
		private static function download_attachment_image( $url ) {
			$res = wp_remote_get(
				(string) $url,
				array(
					'timeout'     => 20,
					'redirection' => 3,
					'sslverify'   => false,
					'headers'     => array( 'Accept' => 'image/*' ),
				)
			);

			if ( is_wp_error( $res ) ) {
				self::debug_log( sprintf( '[icatch] download error: %s', $res->get_error_message() ) );
				return array( 'path' => '' );
			}

			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( $code < 200 || $code >= 300 ) {
				self::debug_log( sprintf( '[icatch] download http=%d', $code ) );
				return array( 'path' => '' );
			}

			$ct = (string) wp_remote_retrieve_header( $res, 'content-type' );
			if ( '' !== $ct && ( 0 !== stripos( $ct, 'image/' ) || false !== stripos( $ct, 'svg' ) ) ) {
				self::debug_log( sprintf( '[icatch] invalid content-type=%s skip', $ct ) );
				return array( 'path' => '' );
			}

			$body = (string) wp_remote_retrieve_body( $res );
			if ( '' === $body ) {
				self::debug_log( '[icatch] empty download body. skip' );
				return array( 'path' => '' );
			}

			$temp = self::create_temp_file( 'cuerda-ynf-source' );
			if ( '' === $temp ) {
				self::debug_log( '[icatch] download temporary file creation failed. skip' );
				return array( 'path' => '' );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( false === file_put_contents( $temp, $body ) ) {
				self::cleanup_temp_files( array( $temp ) );
				self::debug_log( '[icatch] download temporary file write failed. skip' );
				return array( 'path' => '' );
			}

			$mime = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $temp ) : '';
			if ( 0 !== strpos( $mime, 'image/' ) || 'image/svg+xml' === $mime ) {
				self::cleanup_temp_files( array( $temp ) );
				self::debug_log( sprintf( '[icatch] downloaded body is not a supported raster image mime=%s', $mime ) );
				return array( 'path' => '' );
			}

			return array( 'path' => $temp );
		}

		/**
		 * WordPress 標準の一時ファイルを作成する.
		 *
		 * @param string $name Filename base.
		 * @return string
		 */
		private static function create_temp_file( $name ) {
			if ( ! function_exists( 'wp_tempnam' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			$temp = wp_tempnam( (string) $name );
			return is_string( $temp ) ? $temp : '';
		}

		/**
		 * YNF 用 JPEG へ変換する（白背景、RGB、非プログレッシブ、品質90）.
		 *
		 * @param string $source Source image path.
		 * @param string $destination Destination JPEG path.
		 * @return bool
		 */
		private static function convert_to_ynf_jpeg( $source, $destination ) {
			if ( class_exists( 'Imagick' ) && self::convert_to_ynf_jpeg_imagick( $source, $destination ) ) {
				return true;
			}

			return self::convert_to_ynf_jpeg_gd( $source, $destination );
		}

		/**
		 * Imagick で YNF 用 JPEG を生成する.
		 *
		 * @param string $source Source image path.
		 * @param string $destination Destination JPEG path.
		 * @return bool
		 */
		private static function convert_to_ynf_jpeg_imagick( $source, $destination ) {
			try {
				$image = new Imagick( $source );
				if ( $image->getNumberImages() > 1 ) {
					$image->setIteratorIndex( 0 );
					$first = $image->getImage();
					$image->clear();
					$image = $first;
				}

				$image->setImageBackgroundColor( new ImagickPixel( 'white' ) );
				$flattened = $image->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
				$image->clear();
				$image = $flattened;

				$image->transformImageColorspace( Imagick::COLORSPACE_SRGB );
				$image->setImageColorspace( Imagick::COLORSPACE_SRGB );
				$image->setImageFormat( 'jpeg' );
				$image->setImageInterlaceScheme( Imagick::INTERLACE_NO );
				$image->setImageCompression( Imagick::COMPRESSION_JPEG );
				$image->setImageCompressionQuality( 90 );
				$image->stripImage();
				$ok = $image->writeImage( $destination );
				$image->clear();

				return (bool) $ok;
			} catch ( Throwable $e ) {
				self::debug_log( sprintf( '[icatch] Imagick conversion failed: %s', $e->getMessage() ) );
				return false;
			}
		}

		/**
		 * GD で YNF 用 JPEG を生成する.
		 *
		 * @param string $source Source image path.
		 * @param string $destination Destination JPEG path.
		 * @return bool
		 */
		private static function convert_to_ynf_jpeg_gd( $source, $destination ) {
			if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagejpeg' ) ) {
				return false;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$blob = (string) file_get_contents( $source );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$image = @imagecreatefromstring( $blob );
			if ( false === $image ) {
				return false;
			}

			$width  = imagesx( $image );
			$height = imagesy( $image );
			$canvas = imagecreatetruecolor( $width, $height );
			if ( false === $canvas ) {
				imagedestroy( $image );
				return false;
			}

			$white = imagecolorallocate( $canvas, 255, 255, 255 );
			imagefill( $canvas, 0, 0, $white );
			imagealphablending( $canvas, true );
			imagecopy( $canvas, $image, 0, 0, 0, 0, $width, $height );
			imageinterlace( $canvas, false );
			$ok = imagejpeg( $canvas, $destination, 90 );

			imagedestroy( $canvas );
			imagedestroy( $image );

			return (bool) $ok;
		}

		/**
		 * JPEG が YNF の機械判定可能な要件を満たすか確認する.
		 *
		 * @param string $file JPEG path.
		 * @return bool
		 */
		private static function is_ynf_compliant_jpeg_file( $file ) {
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				return false;
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$info = @getimagesize( $file );
			if ( ! is_array( $info ) || IMAGETYPE_JPEG !== (int) $info[2] ) {
				return false;
			}

			$width    = isset( $info[0] ) ? (int) $info[0] : 0;
			$height   = isset( $info[1] ) ? (int) $info[1] : 0;
			$channels = isset( $info['channels'] ) ? (int) $info['channels'] : 0;
			if ( max( $width, $height ) < 300 || 3 !== $channels ) {
				return false;
			}

			return ! self::is_progressive_jpeg_file( $file );
		}

		/**
		 * JPEG の SOF2 marker を確認する.
		 *
		 * @param string $file JPEG path.
		 * @return bool
		 */
		private static function is_progressive_jpeg_file( $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$data = (string) file_get_contents( $file );
			$len  = strlen( $data );
			$pos  = 2;

			while ( $pos + 1 < $len ) {
				if ( "\xFF" !== $data[ $pos ] ) {
					++$pos;
					continue;
				}

				while ( $pos < $len && "\xFF" === $data[ $pos ] ) {
					++$pos;
				}
				if ( $pos >= $len ) {
					break;
				}

				$marker = ord( $data[ $pos ] );
				++$pos;
				if ( 0xC2 === $marker ) {
					return true;
				}
				if ( 0xDA === $marker || 0xD9 === $marker ) {
					break;
				}
				if ( 0xD8 === $marker || 0x01 === $marker || ( $marker >= 0xD0 && $marker <= 0xD7 ) ) {
					continue;
				}
				if ( $pos + 1 >= $len ) {
					break;
				}

				$segment_length = ( ord( $data[ $pos ] ) << 8 ) + ord( $data[ $pos + 1 ] );
				if ( $segment_length < 2 || $pos + $segment_length > $len ) {
					break;
				}
				$pos += $segment_length;
			}

			return false;
		}

		/**
		 * この処理で作成した一時ファイルだけを削除する.
		 *
		 * @param array $files Temporary paths.
		 * @return void
		 */
		private static function cleanup_temp_files( array $files ) {
			foreach ( array_unique( $files ) as $file ) {
				if ( ! is_string( $file ) || '' === $file || ! file_exists( $file ) ) {
					continue;
				}

				if ( function_exists( 'wp_delete_file' ) ) {
					wp_delete_file( $file );
				} else {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
					@unlink( $file );
				}
			}
		}
		/* ===== デバウンス ===== */

		/**
		 * デバウンス実行: 数秒待ってから publish 新規として処理する
		 *
		 * @param int $post_id Post ID.
		 * @return void
		 */
		public static function run_debounced( $post_id ) {

			$post_id = (int) $post_id;
			$post    = get_post( $post_id );

			if ( ! $post || 'publish' !== $post->post_status ) {
				self::debug_log( sprintf( '[debounce] skip; not publish #%d', $post_id ) );
				return;
			}

			self::$is_debounced_run = true;
			self::maybe_handle_transition( 'publish', 'draft', $post );
			self::$is_debounced_run = false;
		}

		/**
		 * Publish->publish 更新の shutdown キューを処理する.
		 *
		 * - transition_post_status が発火した時点では、_thumbnail_id が未確定のケースがあるため
		 *   shutdown で 1回だけ実行して最終状態に揃える。
		 *
		 * @return void
		 */
		public static function run_shutdown_queue() {

			if ( empty( self::$shutdown_queue ) || self::$is_shutdown_run ) {
				return;
			}

			$queue                = self::$shutdown_queue;
			self::$shutdown_queue = array();

			self::$is_shutdown_run = true;

			foreach ( array_keys( $queue ) as $post_id ) {

				$post_id = (int) $post_id;
				$post    = get_post( $post_id );

				if ( ! $post || 'publish' !== $post->post_status ) {
					continue;
				}

				// 最終状態で 1 回だけ処理
				self::maybe_handle_transition( 'publish', 'publish', $post );
			}

			self::$is_shutdown_run = false;
		}



		/**
		 * デバウンス予定を1件だけ登録
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		private static function maybe_schedule_debounced_publish( $post_id ) {

			$post_id = (int) $post_id;

			if ( wp_get_scheduled_event( 'cuerda_ynf_run_debounced', array( $post_id ) ) ) {
				return false;
			}

			$delay = (int) apply_filters( 'cuerda_ynf_debounce_seconds', self::DEBOUNCE_SECONDS );
			$when  = time() + max( 1, $delay );

			for ( $i = 0; $i < 3; $i++ ) {
				$ok = wp_schedule_single_event( $when, 'cuerda_ynf_run_debounced', array( $post_id ), true );
				if ( true === $ok ) {
					return true;
				}
				if ( wp_get_scheduled_event( 'cuerda_ynf_run_debounced', array( $post_id ) ) ) {
					return true;
				}
				usleep( 200000 );
			}

			return false;
		}

		/**
		 * デバウンス予約を解除（小リトライ）
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		public static function unschedule_debounced( $post_id ) {

			$hook = 'cuerda_ynf_run_debounced';
			$args = array( (int) $post_id );

			if ( ! wp_get_scheduled_event( $hook, $args ) ) {
				return true;
			}

			for ( $i = 0; $i < 3; $i++ ) {
				wp_clear_scheduled_hook( $hook, $args );
				usleep( 200000 );
				if ( ! wp_get_scheduled_event( $hook, $args ) ) {
					return true;
				}
			}

			return ! (bool) wp_get_scheduled_event( $hook, $args );
		}

		/* ===== 除外トグル専用 ===== */

		/**
		 * 除外トグル時に直接呼び出す専用ランナー。
		 * - 除外ON かつ 既配信: del を即時PUT（疑似遷移: old=publish, new=draft）
		 * - 除外OFF かつ publish: 状態がリセットされていれば rev=1 の新規入稿扱い（デバウンス実行）
		 *
		 * @param int $post_id Post ID.
		 * @return void
		 */
		public static function run_on_exclude_toggle( $post_id ) {

			$post_id = (int) $post_id;
			$post    = get_post( $post_id );

			if ( ! $post ) {
				return; }
			if ( ! self::is_ynf_enabled() ) {
				return; }
			if ( ! self::is_allowed_post_type( (string) $post->post_type ) ) {
				return; }

			$excluded = self::is_post_excluded( $post_id );

			$st      = self::get_revision_status_array( $post_id );
			$ynf     = ( isset( $st['ynf'] ) && is_array( $st['ynf'] ) ) ? $st['ynf'] : array();
			$cur_rev = isset( $ynf['rev'] ) ? (int) $ynf['rev'] : 0;

			// 除外ON で、既配信なら削除
			if ( $excluded && $cur_rev > 0 ) {

				// 除外時に withdraw しない運用ならスキップ
				if ( function_exists( 'cuerda_withdraw_on_exclude' ) && ! cuerda_withdraw_on_exclude( 'ynf' ) ) {
					self::debug_log( sprintf( '[exclude] withdraw disabled. skip DEL #%d', $post_id ) );
					return;
				}

				self::debug_log( sprintf( '[exclude] ON & had published. force DEL #%d', $post_id ) );
				self::maybe_handle_transition( 'draft', 'publish', $post );
				return;
			}

			// 除外OFF で publish 中なら、デバウンスで publish 処理へ
			if ( ! $excluded && 'publish' === $post->post_status ) {

				self::debug_log( sprintf( '[exclude] OFF on publish. schedule debounced #%d', $post_id ) );

				self::touch_activity_guard( $post_id, 20 );
				self::maybe_schedule_debounced_publish( $post_id );
			}
		}

		/**
		 * 除外ONの削除後に「新規入稿扱い」に戻すため、ynfエントリを削除し、関連メタも消す
		 *
		 * @param int $post_id Post ID.
		 * @return void
		 */
		private static function reset_ynf_publish_state( $post_id ) {

			$post_id = (int) $post_id;

			$st = self::get_revision_status_array( $post_id );

			if ( isset( $st['ynf'] ) ) {
				unset( $st['ynf'] );
			}

			self::save_revision_status_array( $post_id, $st );

			delete_post_meta( $post_id, '_cuerda_ynf_last_hash' );
			delete_post_meta( $post_id, '_cuerda_ynf_first_sent' );

			self::unschedule_debounced( $post_id );
		}

		/* ===== 小物 ===== */

		/**
		 * Purge debug option.
		 *
		 * @return void
		 */
		public static function purge_debug_option() {
			update_option( 'cuerda_ynf_debug_info', '' );
		}

		/**
		 * Debug log.
		 *
		 * @param mixed $message Message.
		 * @return void
		 */
		private static function debug_log( $message ) {

			if ( is_array( $message ) || is_object( $message ) ) {
				$message = wp_json_encode( $message );
			} elseif ( is_bool( $message ) ) {
				$message = $message ? 'true' : 'false';
			} elseif ( null === $message ) {
				$message = 'null';
			} else {
				$message = (string) $message;
			}

			$now  = '[' . current_time( 'Y-m-d H:i:s' ) . '] ';
			$cur  = (string) get_option( 'cuerda_ynf_debug_info', '' );
			$next = $cur . $now . $message . "\n";

			if ( strlen( $next ) > 100000 ) {
				$next = substr( $next, -80000 );
			}

			update_option( 'cuerda_ynf_debug_info', $next );
		}

		/**
		 * Site TZ の YYYYMMDD.
		 *
		 * @param int $ts_gmt Unix timestamp (GMT).
		 * @return string
		 */
		private static function format_local_date_ymd( $ts_gmt ) {

			$ts_gmt = (int) $ts_gmt;

			if ( function_exists( 'wp_date' ) ) {
				return (string) wp_date( 'Ymd', $ts_gmt );
			}

			// WP 5.2 以前互換用（念のため）
			$gmt = gmdate( 'Y-m-d H:i:s', $ts_gmt );
			return (string) get_date_from_gmt( $gmt, 'Ymd' );
		}

		/**
		 * Basic Auth を URL に埋め込む（既存運用維持）
		 *
		 * @param string $url URL.
		 * @return string
		 */
		private static function maybe_inject_basic_auth( $url ) {

			$user = (string) get_option( 'cuerda_ynf_ldap_user', '' );
			$pass = (string) get_option( 'cuerda_ynf_ldap_pass', '' );

			if ( '' === $user || '' === $pass ) {
				return (string) $url;
			}

			if ( function_exists( 'cuerda_decrypt_value' ) ) {
				$pass = (string) cuerda_decrypt_value( $pass );
			}

			$parts = wp_parse_url( (string) $url );
			if ( empty( $parts['host'] ) ) {
				return (string) $url;
			}

			$auth   = rawurlencode( $user ) . ':' . rawurlencode( $pass );
			$scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : 'https';
			$host   = $parts['host'];
			$port   = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
			$path   = isset( $parts['path'] ) ? $parts['path'] : '/';
			$query  = isset( $parts['query'] ) ? '?' . $parts['query'] : '';
			$frag   = isset( $parts['fragment'] ) ? '#' . $parts['fragment'] : '';

			return sprintf( '%s://%s@%s%s%s%s%s', $scheme, $auth, $host, $port, $path, $query, $frag );
		}

		/**
		 * 直近アクション抑止用のガードをセット（N秒だけデバウンス予約を拒否）
		 *
		 * @param int $post_id Post ID.
		 * @param int $ttl     Seconds.
		 * @return void
		 */
		private static function touch_activity_guard( $post_id, $ttl = 20 ) {
			set_transient( 'cuerda_ynf_guard_' . (int) $post_id, 1, (int) $ttl );
		}

		/**
		 * ガードが効いているか？
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
		private static function is_activity_guard( $post_id ) {
			return (bool) get_transient( 'cuerda_ynf_guard_' . (int) $post_id );
		}

		/**
		 * 利用状況ログ送信（optout=1 の場合は呼ばない）
		 *
		 * @return void
		 */
		private static function send_usage_log() {

			$server    = isset( $_SERVER['SERVER_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '';
			$version   = defined( 'CUERDA_FEED_TOTAL_VERSION' ) ? CUERDA_FEED_TOTAL_VERSION : 'unknown';
			$useragent = 'ynf ftp-put cuerda-feed-log Ver.' . $version;

			$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'No_USER_AGENT';
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : '';

			$referer = $ip . ' - ' . $ua;

			$url = 'https://cuerda.org/feed/user/' . rawurlencode( (string) $server ) . '/authentication/feed_cuerda_log.php';

			wp_remote_get(
				$url,
				array(
					'method'     => 'GET',
					'user-agent' => $useragent,
					'headers'    => array( 'Referer' => $referer ),
					'sslverify'  => false,
					'timeout'    => 3,
				)
			);
		}
	}

endif;
