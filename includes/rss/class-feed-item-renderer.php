<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Renderer' ) ) {
	$cuerda_cft_content_renderer = plugin_dir_path( __FILE__ ) . 'content/class-content-renderer.php';
	if ( file_exists( $cuerda_cft_content_renderer ) ) {
		require_once $cuerda_cft_content_renderer;
	}
}

/**
 * Render RSS item elements for each configured ISP.
 */
class Cuerda_Feed_Item_Renderer {

	/**
	 * Render all <item> elements for the current query.
	 *
	 * @param WP_Query $query Feed query object.
	 * @param array    $config Feed configuration.
	 * @param string   $isp Target ISP key.
	 * @return void
	 */
	public static function render( $query, $config, $isp ) {

		// インデント用タブ（関連リンクや広告出力で使用）
		$tab3 = "\t\t\t";
		$tab4 = "\t\t\t\t";
		$tab5 = "\t\t\t\t\t";

		// 各投稿ごとに副作用なく使えるよう、元の設定を退避
		$base_config = is_array( $config ) ? $config : array();

		while ( $query->have_posts() ) {
			$query->the_post();
			$post = get_post();

			// ★ ここがポイント：毎ループごとに config を元に戻す
			$config = $base_config;

			// --- [Post Ctrl Exclude] 除外ONでも既配信なら「削除」へ合流 ---
			$__force_delete_via_normal = false; // 非 goo：通常削除フローへ合流
			$__force_delete_via_future = false; // future に戻った配信済み投稿を削除通知へ
			$__pid                     = (int) $post->ID;
			$__isp_key                 = sanitize_key( (string) $isp );

			$__excluded = false;
			if ( function_exists( 'cuerda_is_post_excluded_for_isp' ) ) {
				$__excluded = cuerda_is_post_excluded_for_isp( $__pid, (string) $isp );
			} elseif ( class_exists( 'Cuerda_Post_Ctrl' ) ) {
				$__excluded = ! Cuerda_Post_Ctrl::is_allowed_for_isp( $__pid, (string) $isp );
			}

			if ( $__excluded ) {
				// 一度でも配信済みの投稿だけ「削除」対象にする。未配信は無出力。
				if ( 1 === (int) get_post_meta( $__pid, '_cuerda_total_has_publish', true ) ) {
					// コメント文言切替用の理由フラグ
					if ( ! isset( $config['delete'] ) || ! is_array( $config['delete'] ) ) {
						$config['delete'] = array();
					}
					$config['delete']['_reason'] = 'post_ctrl';

					// publish のままでも delete を発火させるため一時的に追加
					if ( empty( $config['delete']['statuses'] ) ) {
						$config['delete']['statuses'] = array( 'publish' );
					} elseif ( ! in_array( 'publish', (array) $config['delete']['statuses'], true ) ) {
						$config['delete']['statuses'][] = 'publish';
					}

					$__force_delete_via_normal = true;
				} else {
					// 一度も配信されていない除外投稿はフィードに出さない
					continue;
				}
			}
			// --- [/Post Ctrl Exclude] ---

			// Per-ISP 配信コントロール: post_ctrl 合流時は early-continue をバイパス
			if ( empty( $__force_delete_via_normal ) && class_exists( 'Cuerda_Post_Ctrl' ) ) {
				if ( ! Cuerda_Post_Ctrl::is_allowed_for_isp( (int) $post->ID, (string) $isp ) ) {
					continue;
				}
			}

			$post_status = get_post_status( $post );

			// --- [Future] 未来公開（future / post_date が未来）の扱い ---
			// - 未配信: 出力しない
			// - 既配信: delete item を出す（削除通知）
			if ( empty( $__force_delete_via_normal ) ) {
				$now_gmt_ts       = (int) time(); // GMT
				$post_date_gmt_ts = (int) get_post_time( 'U', true, $post );  // GMT

				$__is_future = ( 'future' === (string) $post_status );
				if ( $post_date_gmt_ts > 0 && $post_date_gmt_ts > $now_gmt_ts ) {
					$__is_future = true; // 念のため：ステータスが publish でも未来日なら future 扱い
				}

				if ( $__is_future ) {
					$__was_distributed = false;

					// 1) ISP別の配信台帳（revision_status）で判定できるなら最優先
					if ( function_exists( 'cuerda_get_revision_status_array' ) ) {
						$__rs = cuerda_get_revision_status_array( $__pid );
						if ( is_array( $__rs ) && isset( $__rs[ (string) $isp ] ) && is_array( $__rs[ (string) $isp ] ) ) {
							if ( ! empty( $__rs[ (string) $isp ]['status'] ) ) {
								$__was_distributed = true;
							}
						}
					}

					// 2) フォールバック：一度でも配信済み（全体フラグ）
					if ( ! $__was_distributed && 1 === (int) get_post_meta( $__pid, '_cuerda_total_has_publish', true ) ) {
						$__was_distributed = true;
					}

					// 未配信 future はフィードに出さない
					if ( ! $__was_distributed ) {
						continue;
					}

					// 既配信 future は delete へ合流
					if ( ! isset( $config['delete'] ) || ! is_array( $config['delete'] ) ) {
						$config['delete'] = array();
					}
					if ( empty( $config['delete']['_reason'] ) ) {
						$config['delete']['_reason'] = 'future';
					}

					// delete の発火条件に「future」を一時的に追加（delete_statuses がある場合はそちらにも）
					if ( empty( $config['delete']['statuses'] ) ) {
						$config['delete']['statuses'] = array();
					}
					if ( ! in_array( (string) $post_status, (array) $config['delete']['statuses'], true ) ) {
						$config['delete']['statuses'][] = (string) $post_status;
					}

					if ( isset( $config['delete_statuses'] ) ) {
						if ( ! is_array( $config['delete_statuses'] ) ) {
							$config['delete_statuses'] = array();
						}
						if ( ! in_array( (string) $post_status, (array) $config['delete_statuses'], true ) ) {
							$config['delete_statuses'][] = (string) $post_status;
						}
					}

					$__force_delete_via_future = true;
				}
			}
			// --- [/Future] ---

			$item_disallowed_status = $config['item_disallowed_status'] ?? array();
			if (
				in_array( $post_status, (array) $item_disallowed_status, true )
				&& empty( $__force_delete_via_normal )
				&& empty( $__force_delete_via_future )
			) {
				continue;
			}

			// --- 削除判定（通常削除 or post_ctrl 合流） ---
			$deletable_statuses  = $config['delete_statuses'] ?? ( $config['delete']['statuses'] ?? array() );
			$__is_status_delete  = in_array( (string) $post_status, (array) $deletable_statuses, true );
			$__is_delete_context = ( $__is_status_delete || $__force_delete_via_normal || $__force_delete_via_future );

			// ★ delete 文脈 + 抑止系 ISP は item を出力しない（def/trl）
			if ( $__is_delete_context && in_array( $__isp_key, array( 'def', 'trl' ), true ) ) {
				// 既存のリビジョンステータス更新は先に実行
				self::update_revision_status_or_cleanup( $post, $config, $isp );
				continue;
			}

			// ★ goo の post_ctrl 削除だけ「最小構成」で即出力して抜ける
			if ( $__is_delete_context && $__force_delete_via_normal && 'goo' === $__isp_key ) {
				echo "\n\t\t<item>\n";
				self::render_guid( $post, $config, $isp );
				self::render_delete( $post, $config, $isp ); // コメントは render_delete() 側で post_ctrl 専用（now private）を出す
				echo "\t\t</item>\n";
				continue;
			}

			// ★ 非 goo は従来フローのまま（ヘッダあり）。通常削除もここで同じ動作。
			echo "\n\t\t<item>\n";
			self::render_guid( $post, $config, $isp );
			self::render_title( $post, $config, $isp );
			self::render_link( $post, $config, $isp );

			// ★ yjt の delete 文脈では pubDate を空出力、author は出さない
			if ( $__is_delete_context && 'yjt' === $__isp_key ) {
				if ( empty( $config['empty_statuses'] ) ) {
					$config['empty_statuses'] = array();
				}
				if ( ! in_array( (string) $post_status, (array) $config['empty_statuses'], true ) ) {
					$config['empty_statuses'][] = (string) $post_status;
				}
			}

			self::render_pubdate( $post, $config, $isp );

			// gnf / lnr は削除コンテキストでも modified を出したい（gnf:modified / oa:lastPubDate）
			$should_render_modified = ( ! $__is_delete_context || in_array( $__isp_key, array( 'gnf', 'lnr' ), true ) );

			// lnr の delete 文脈では post_status が trash 等になり得るため、oa:lastPubDate の許可ステータスに現在値を追加
			if (
				$__is_delete_context
				&& 'lnr' === $__isp_key
				&& isset( $config['modified'] )
				&& is_array( $config['modified'] )
				&& ! empty( $config['modified']['tag'] )
				&& 'oa:lastPubDate' === (string) $config['modified']['tag']
			) {
				if ( empty( $config['modified']['statuses'] ) ) {
					$config['modified']['statuses'] = array();
				}
				if ( ! in_array( (string) $post_status, (array) $config['modified']['statuses'], true ) ) {
					$config['modified']['statuses'][] = (string) $post_status;
				}
			}

			if ( $should_render_modified ) {
				self::render_modified( $post, $config, $isp );
			}

			// expire は従来どおり削除コンテキストでは出さない
			if ( ! $__is_delete_context ) {
				self::render_expire( $post, $config, $isp );
			}

			// 削除タグ（通常削除／post_ctrl 合流どちらでも発火）
			self::render_delete( $post, $config, $isp );

			// 以降は ISP 仕様に応じて（従来どおり）
			self::update_revision_status_or_cleanup( $post, $config, $isp );

			if ( ! $__is_delete_context ) {
				self::render_status( $post, $config, $isp );
				self::render_lnr_pub_status( $post, $config, $isp, $__is_delete_context );
			}

			if ( ! ( $__is_delete_context && 'yjt' === $__isp_key ) ) {
				self::render_author( $post, $config, $isp );
			}

			self::render_category( $post, $config, $isp );
			self::render_area_city( $post, $config, $isp );
			self::render_keyword( $post, $config, $isp );
			self::render_description( $post, $config, $isp );
			self::render_content( $post, $config, $isp );
			self::render_analytics( $post, $config, $isp );
			self::render_enclosure_video( $post, $config, $isp );
			self::render_enclosure( $post, $config, $isp );
			self::render_snf_alternate_thumbnail( $post, $config, $isp );

			self::render_related_links(
				$post,
				$config,
				$isp,
				array(
					'tab3' => $tab3,
					'tab4' => $tab4,
					'tab5' => $tab5,
				)
			);

			if ( 'snf' === $isp ) {
				self::render_snf_advertisement_static(
					$post,
					$config,
					$isp,
					array(
						'tab3' => $tab3,
						'tab4' => $tab4,
					)
				);
			}

			echo "\t\t</item>\n";
		}

		wp_reset_postdata();
	}

		/**
		 * Render the RSS item guid element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	protected static function render_guid( $post, $config, $isp ) {
		$guid_type = $config['guid'] ?? 'id';
		if ( $guid_type === 'none' ) {
			return;
		}

		$permalink    = esc_url( get_permalink( $post ) );
		$guid         = ( $guid_type === 'permalink' ) ? $permalink : intval( $post->ID );
		$is_permalink = ( $guid_type === 'permalink' ) ? 'true' : 'false';

		printf( "\t\t\t<guid isPermaLink=\"%s\">%s</guid>\n", esc_attr( $is_permalink ), esc_html( $guid ) );
	}

		/**
		 * Render the RSS item title element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	protected static function render_title( $post, $config, $isp ) {
		$status          = get_post_status( $post );
		$title_exclude   = $config['title_exclude_statuses'] ?? array();
		$decode_entities = $config['title_decode_html_entity'] ?? false;
		if ( in_array( $status, $title_exclude, true ) ) {
			return;
		}

		$title = get_the_title( $post );
		// CDATA内で &amp; などが二重変換されないようデコード後エスケープ
		if ( $decode_entities ) {
			$title = html_entity_decode( $title, ENT_QUOTES, 'UTF-8' );
		}

		printf( "\t\t\t<title><![CDATA[%s]]></title>\n", cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
	}

		/**
		 * Render the RSS item link element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	protected static function render_link( $post, $config, $isp ) {
		$status   = get_post_status( $post );
		$statuses = $config['output_link'] ?? array();
		if ( ! in_array( (string) $status, (array) $statuses, true ) ) {
			return;
		}

		$rel_urlpass_raw = Cuerda_Options_Helper::opt( 'cuerda_total_rel_urlpass', '' );

		// 置換URLが空なら通常のパーマリンクを採用
		if ( $rel_urlpass_raw === '' ) {
			printf( "\t\t\t<link>%s</link>\n", esc_url( get_permalink( $post ) ) );
			return;
		}

		$structure = (string) get_option( 'permalink_structure' );
		$base      = trailingslashit( esc_url_raw( $rel_urlpass_raw ) );
		$permalink = get_permalink( $post );

		// パースして各要素を取得
		$perma_parts = wp_parse_url( $permalink );
		$path        = isset( $perma_parts['path'] ) ? (string) $perma_parts['path'] : '';
		$query       = isset( $perma_parts['query'] ) ? (string) $perma_parts['query'] : '';
		$fragment    = isset( $perma_parts['fragment'] ) ? (string) $perma_parts['fragment'] : '';

		// --- ケース1: %post_id% を使う構造 → 「ID + サフィックス（例 .html）」で出力 ---
		if ( strpos( $structure, '%post_id%' ) !== false ) {
			$suffix = '';
			if ( preg_match( '#%post_id%([^/]*)#', $structure, $m ) ) {
				$suffix = isset( $m[1] ) ? (string) $m[1] : '';
			}
			$rel_url = $base . (string) $post->ID . $suffix;

			// 念のためクエリ/フラグメントを維持
			if ( $query !== '' ) {
				$rel_url .= ( strpos( $rel_url, '?' ) === false ? '?' : '&' ) . $query;
			}
			if ( $fragment !== '' ) {
				$rel_url .= '#' . $fragment;
			}

			printf( "\t\t\t<link>%s</link>\n", esc_url( $rel_url ) );
			return;
		}

		// --- ケース2: Pretty Permalink（%postname% 等） ---
		if ( $structure !== '' ) {
			// サイトのベースパスを剥がして相対パス化
			$site_basepath = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ); // 例: /wp-dev/
			if ( $site_basepath !== '' && strpos( $path, $site_basepath ) === 0 ) {
				$path = substr( $path, strlen( $site_basepath ) ); // 例: 2025/10/05/postname/
			}
			$path    = ltrim( (string) $path, '/' );
			$rel_url = $base . $path; // 例: http://.../pppp/2025/10/05/postname/

			if ( $query !== '' ) {
				$rel_url .= ( strpos( $rel_url, '?' ) === false ? '?' : '&' ) . $query;
			}
			if ( $fragment !== '' ) {
				$rel_url .= '#' . $fragment;
			}

			printf( "\t\t\t<link>%s</link>\n", esc_url( $rel_url ) );
			return;
		}

		// --- ケース3: プレーン形式（permalink_structure が空） → /?p=123 など ---
		// 末尾スラッシュつき base の直下にクエリを連結する（/ssss/?p=123 となる）
		$rel_url = trailingslashit( $base );
		if ( $query !== '' ) {
			$rel_url .= ( strpos( $rel_url, '?' ) === false ? '?' : '&' ) . $query;
		}
		if ( $fragment !== '' ) {
			$rel_url .= '#' . $fragment;
		}

		printf( "\t\t\t<link>%s</link>\n", esc_url( $rel_url ) );
	}

		/**
		 * Render the RSS item pubDate element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_pubdate( $post, $config, $isp ) {
		$status            = get_post_status( $post );
		$suppress_statuses = $config['suppress_statuses'] ?? array();
		$empty_statuses    = $config['empty_statuses'] ?? array();
		$adjust_on_publish = $config['adjust_on_publish'] ?? false;

		// 指定されたステータスでは出力を抑制
		if ( in_array( $status, $suppress_statuses, true ) ) {
			return;
		}

		// 空出力ステータスなら空の pubDate を出力
		if ( in_array( $status, $empty_statuses, true ) ) {
			echo "\t\t\t<pubDate></pubDate>\n";
			return;
		}

		// 公開済みに対して補正をかける場合
		if ( $adjust_on_publish && $status === 'publish' ) {
			$post_id           = $post->ID;
			$original_time_gmt = get_post_time( 'U', true, $post ); // UNIX TIMESTAMP（GMT）
			$current_time_gmt  = time();
			$revisions         = wp_get_post_revisions( $post_id );
			$revision_count    = is_array( $revisions ) ? count( $revisions ) : 0;
			$diff_seconds      = $current_time_gmt - $original_time_gmt;

			$adjustment = ( $diff_seconds <= 48 * HOUR_IN_SECONDS )
				? $revision_count * MINUTE_IN_SECONDS
				: $revision_count * HOUR_IN_SECONDS;

			$tani                = ( $diff_seconds <= 48 * HOUR_IN_SECONDS ) ? 'MINUTE' : 'HOUR';
			$adjusted_time_gmt   = $original_time_gmt + $adjustment;
			$adjusted_time_local = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $adjusted_time_gmt ), DATE_RFC2822 );

			printf(
				"\t\t\t<!-- PLUS %s %s -->\n",
				esc_html( $revision_count ),
				esc_html( $tani )
			);
			printf( "\t\t\t<pubDate>%s</pubDate>\n", esc_html( $adjusted_time_local ) );
			return;
		}

		// 通常パス：post_date_gmt をベースに pubDate 出力
		$pub_time_gmt = $post->post_date_gmt;

		// 未設定（空やゼロ値）の場合は post_date を GMT に変換
		if ( empty( $pub_time_gmt ) || $pub_time_gmt === '0000-00-00 00:00:00' ) {
			$pub_time_gmt = get_gmt_from_date( $post->post_date );
		}

		$pub_date_local = get_date_from_gmt( $pub_time_gmt, DATE_RFC2822 );
		printf( "\t\t\t<pubDate>%s</pubDate>\n", esc_html( $pub_date_local ) );
	}

		/**
		 * Render the RSS item modified element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_modified( $post, $config, $isp ) {
		if ( empty( $config['modified']['tag'] ) ) {
			return;
		}

		$status           = get_post_status( $post );
		$modified_config  = $config['modified'];
		$allowed_statuses = $modified_config['statuses'] ?? array( 'publish' );

		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			return;
		}

		$tag    = $modified_config['tag'];
		$format = $modified_config['format'] ?? DATE_RFC2822;
		$value  = get_post_modified_time( $format, false, $post );

		printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $value ), esc_html( $tag ) );
	}

		/**
		 * Render the RSS item expiration element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_expire( $post, $config, $isp ) {
		// 基本ガード
		if ( empty( $config['expire'] ) || ! is_array( $config['expire'] ) ) {
			return;
		}

		$tag = isset( $config['expire']['tag'] ) ? (string) $config['expire']['tag'] : '';
		if ( $tag === '' ) {
			return;
		}

		// WP_Post 安全確認
		if ( empty( $post ) || ! ( $post instanceof WP_Post ) ) {
			return;
		}

		// 公開以外は出力しない
		if ( get_post_status( $post ) !== 'publish' ) {
			return;
		}

		// ISPキーを防御的に正規化
		$isp_key = sanitize_key( (string) $isp );
		if ( $isp_key === '' ) {
			return;
		}

		// feed-config 側の default が無い場合でも Notice を出さない
		$default_days = 0; // 0 の場合は下で自然に「出力しない」動作へ
		if ( isset( $config['expire']['default'] ) ) {
			$maybe_default = (string) $config['expire']['default'];
			if ( ctype_digit( $maybe_default ) ) {
				$default_days = (int) $maybe_default;
			}
		}

		$option_name = 'cuerda_' . $isp_key . '_expire';
		$days_raw    = Cuerda_Options_Helper::opt( $option_name, (string) $default_days );
		$days        = is_numeric( $days_raw ) ? (int) $days_raw : 0;

		// 0 以下や非数値は出力しない
		if ( $days <= 0 ) {
			return;
		}

		$created_ts = get_post_time( 'U', true, $post );
		if ( ! is_numeric( $created_ts ) ) {
			return;
		}

		$expire_ts      = (int) $created_ts + ( $days * DAY_IN_SECONDS );
		$expire_rfc2822 = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $expire_ts ), DATE_RFC2822 );

		printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $expire_rfc2822 ), esc_html( $tag ) );
	}

		/**
		 * Render the RSS item delete element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_delete( $post, $config, $isp ) {
		if ( empty( $config['delete']['statuses'] ) ) {
			return;
		}

		$status        = get_post_status( $post );
		$delete_config = $config['delete'];

		// まず「この投稿が削除出力対象か」だけを判定
		if ( ! in_array( $status, (array) $delete_config['statuses'], true ) ) {
			return;
		}

		// ここからコメント（delete確定後に出す）
		$delete_reason = isset( $delete_config['_reason'] ) ? (string) $delete_config['_reason'] : '';

		if ( 'post_ctrl' === $delete_reason ) {
			// 配信コントロール由来の削除（publishのまま）だけ専用コメント
			$msg = apply_filters(
				'cuerda_delete_comment',
				'This item is now private.',
				$status,
				$isp,
				$post,
				$delete_reason
			);
			printf( "\t\t\t<!-- %s -->\n", esc_html( $msg ) );
		} else {
			// 通常の削除（draft/private/trash等）コメントは従来どおり
			$status_messages = array(
				'future'  => 'This item has been changed to a future date.',
				'private' => 'This item has been made private.',
				'trash'   => 'This item has been moved to trash.',
				'draft'   => 'This item is now a draft.',
				'pending' => 'This item is pending review.',
			);
			if ( isset( $status_messages[ $status ] ) ) {
				$msg = apply_filters(
					'cuerda_delete_comment',
					$status_messages[ $status ],
					$status,
					$isp,
					$post,
					$delete_reason
				);
				printf( "\t\t\t<!-- %s -->\n", esc_html( $msg ) );
			}
		}

		// ↓ 以降は従来どおり：ISPごとの delete 出力（固定 or 動的）
		if ( ! empty( $delete_config['output'] ) ) {
			if ( preg_match( '/^<([^ >]+)>(.*?)<\/\1>$/', $delete_config['output'], $m ) ) {
				$tag   = $m[1];
				$value = $m[2];
				printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $value ), esc_html( $tag ) );
				return;
			}
			if ( preg_match( '/^<([a-zA-Z0-9:_-]+)(\s+[^>]*)?\/>$/', $delete_config['output'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\t\t\t" . $delete_config['output'] . "\n";
				return;
			}
		}

		if ( ! empty( $delete_config['dynamic'] ) && ! empty( $delete_config['tag'] ) && ! empty( $delete_config['format'] ) ) {
			$tag      = $delete_config['tag'];
				$date = ( isset( $delete_config['_reason'] ) && $delete_config['_reason'] === 'post_ctrl' ) ? date_i18n( $delete_config['format'], current_time( 'timestamp' ) ) : get_post_modified_time( $delete_config['format'], false, $post );
			printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $date ), esc_html( $tag ) );
		}
	}

		/**
		 * Update or clean up the per-ISP revision status ledger.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function update_revision_status_or_cleanup( $post, $config, $isp ) {
		if ( empty( $isp ) ) {
			return;
		}
		if ( empty( $config['status'] ) || ! is_array( $config['status'] ) ) {
			return;
		}

		$post_id            = $post->ID;
		$current_status     = get_post_status( $post );
		$deletable_statuses = $config['delete_statuses'] ?? $config['delete']['statuses'] ?? array();
		// --- [Post Ctrl Exclude] 除外ONは「削除」として扱い、以降の通常カウントをスキップ ---
		$isp_key  = sanitize_key( (string) $isp );
		$excluded = (int) get_post_meta( $post_id, '_cuerda_post_exclude_' . $isp_key, true );
		if ( 1 === $excluded ) {
			if ( 1 === (int) get_post_meta( $post_id, '_cuerda_total_has_publish', true ) ) {
				$data = cuerda_get_revision_status_array( $post_id );
				if ( ! is_array( $data ) ) {
					$data = array(); }
				if ( ! isset( $data[ $isp_key ] ) || ! is_array( $data[ $isp_key ] ) ) {
					$data[ $isp_key ] = array();
				}
				$delete_code                 = (int) apply_filters( 'cuerda_revision_status_code_delete', 3 );
				$data[ $isp_key ]['status']  = $delete_code;
				$data[ $isp_key ]['updated'] = gmdate( 'Y-m-d H:i:s' );
				cuerda_save_revision_status_array( $post_id, $data );
			} else {
				// 未配信ならエントリ削除
				cuerda_delete_isp_revision_status( $post_id, $isp );
			}
			return;
		}
		// --- [/Post Ctrl Exclude] ---

		// --- [Future] 既配信の future は「削除コード」で保持（再公開時に update 扱いにする） ---
		if ( 'future' === (string) $current_status ) {
			$data = cuerda_get_revision_status_array( $post_id );
			if ( ! is_array( $data ) ) {
				$data = array();
			}

			$has_entry = ( isset( $data[ $isp ] ) && is_array( $data[ $isp ] ) && ! empty( $data[ $isp ]['status'] ) );

			// 既配信判定：revision_status が無くても全体フラグでフォールバック
			if ( ! $has_entry && 1 !== (int) get_post_meta( $post_id, '_cuerda_total_has_publish', true ) ) {
				// 未配信 future は何もしない（念のためISPエントリだけ削除）
				cuerda_delete_isp_revision_status( $post_id, $isp );
				return;
			}

			if ( ! isset( $data[ $isp ] ) || ! is_array( $data[ $isp ] ) ) {
				$data[ $isp ] = array();
			}

			$delete_code             = (int) apply_filters( 'cuerda_revision_status_code_delete', 3 );
			$data[ $isp ]['status']  = $delete_code;
			$data[ $isp ]['updated'] = gmdate( 'Y-m-d H:i:s' );
			cuerda_save_revision_status_array( $post_id, $data );
			return;
		}
		// --- [/Future] ---

		// 削除対象ステータス：ISPエントリのみ削除（他キー温存）
		if ( in_array( $current_status, $deletable_statuses, true ) ) {
			cuerda_delete_isp_revision_status( $post_id, $isp );
			return;
		}

		// 既存データ読み込み（安全）
		$data = cuerda_get_revision_status_array( $post_id );

		$last_updated     = isset( $data[ $isp ]['updated'] ) ? strtotime( $data[ $isp ]['updated'] ) : 0;
		$current_modified = strtotime( get_post_modified_time( 'Y-m-d H:i:s', false, $post ) );

		if ( ! isset( $data[ $isp ] ) ) {
			// はじめて配信対象になった
			$data[ $isp ] = array(
				'status'  => 1,
				'updated' => gmdate( 'Y-m-d H:i:s' ),
			);
		} elseif ( $current_modified > $last_updated ) {
			// 記事が更新されていれば ISP ステータスを+1
			$data[ $isp ]['status']  = (int) $data[ $isp ]['status'] + 1;
			$data[ $isp ]['updated'] = gmdate( 'Y-m-d H:i:s' );
		}

		// 保存（JSON 統一）
		cuerda_save_revision_status_array( $post_id, $data );
	}

		/**
		 * Render LINE NEWS specific oa:pubStatus.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @param bool    $is_delete_context Whether the item is in delete context.
		 * @return void
		 */
	protected static function render_lnr_pub_status( $post, $config, $isp, $is_delete_context = false ) {
		unset( $post, $config ); // 将来拡張用（引数互換性保持）

		if ( $is_delete_context ) {
			return;
		}

		if ( 'lnr' !== sanitize_key( (string) $isp ) ) {
			return;
		}

		echo "\t\t\t<oa:pubStatus>2</oa:pubStatus>\n";
	}

		/**
		 * Render the RSS item status element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_status( $post, $config, $isp ) {
		$status_config = $config['status'] ?? array();

		if (
		! is_array( $status_config ) ||
		empty( $status_config['type'] ) ||
		get_post_status( $post ) !== 'publish'
		) {
			return;
		}

		$type       = $status_config['type'];
		$tag        = $status_config['tag'] ?? '';
		$attr       = $status_config['attribute'] ?? '';
		$value      = $status_config['value'] ?? '';
		$value_new  = $status_config['create'] ?? '';
		$value_edit = $status_config['update'] ?? '';

		if ( empty( $tag ) ) {
			return;
		}

		// status を内部キー（_cuerda_revision_status）から取得（ヘルパ経由）
		$post_id = (int) $post->ID;
		$json    = cuerda_get_revision_status( $post_id );
		$data    = json_decode( (string) $json, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		// ISPごとの status 値（int）を取り出す
		$rev_status = isset( $data[ $isp ]['status'] ) ? intval( $data[ $isp ]['status'] ) : 0;

		// ----- 出力分岐 -----

		if ( $type === 'dynamic' ) {
			if ( $rev_status === 1 && $value_new !== '' ) {
				printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $value_new ), esc_html( $tag ) );
			} elseif ( $rev_status >= 2 && $value_edit !== '' ) {
				printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $value_edit ), esc_html( $tag ) );
			}
			return;
		}

		if ( $type === 'static' ) {
			if ( $value === '' ) {
				return;
			}
			printf( "\t\t\t<%s>%s</%s>\n", esc_html( $tag ), esc_html( $value ), esc_html( $tag ) );
			return;
		}

		if ( $type === 'self_closing' ) {
			if ( $value === '' ) {
				return;
			}
			if ( $attr ) {
				printf( "\t\t\t<%s %s=\"%s\" />\n", esc_html( $tag ), esc_html( $attr ), esc_attr( $value ) );
			} else {
				printf( "\t\t\t<%s />\n", esc_html( $tag ) );
			}
		}
	}

		/**
		 * Render the RSS item author element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_author( $post, $config, $isp ) {
		$status        = get_post_status( $post );
		$author_config = $config['author'] ?? null;
		$isp_key       = sanitize_key( (string) $isp );

		if ( empty( $author_config ) || empty( $author_config['tag'] ) ) {
			return;
		}

		$tag            = $author_config['tag'] ?? null;
		$nested_tag     = $author_config['nested_tag'] ?? null;
		$nested_url_tag = $author_config['nested_url_tag'] ?? null; // 追加
		$allowed_status = $author_config['status'] ?? null;

		if ( empty( $tag ) ) {
			return;
		}

		// ステータスによる出力判定（設定があれば適用）
		if ( is_array( $allowed_status ) && ! in_array( $status, $allowed_status, true ) ) {
			return;
		}

		if ( 'lnr' === $isp_key ) {
			if ( 1 === Cuerda_Options_Helper::int( 'cuerda_lnr_exclude_imgauthor', 0 ) ) {
				return;
			}

			// lnr は enclosure が1件も出ない item では oa:imgAuthor を出力しない。
			if ( ! self::has_lnr_item_enclosure( $post ) ) {
				return;
			}
		}

		// authorName（既存ロジック）
		$cf_creator_option = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_cf_creator', '' );
		$cf_creator        = $cf_creator_option !== '' ? $cf_creator_option : '';
		$channel_title     = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_title', '' );
		$cf_value          = ! empty( $cf_creator ) ? get_post_meta( $post->ID, $cf_creator, true ) : '';
		$output            = $cf_value;
		if ( '' === $output ) {
			$output = $channel_title;
		}
		if ( '' === $output ) {
			$output = get_the_author_meta( 'display_name', $post->post_author );
		}

		// 念のため CDATA 安全化（既存コメントの意図に合わせる）
		if ( function_exists( 'cuerda_xml_cdata' ) ) {
			$output = cuerda_xml_cdata( $output );
		}

		// nested_url_tag がある場合：2子要素形式（lnr の oa:imgAuthor を満たす）
		if ( ! empty( $nested_tag ) && ! empty( $nested_url_tag ) ) {

			// 1) 投稿カスタムフィールド（任意：キー名をオプションで指定）
			$cf_creator_url_key = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_cf_creator_url', '' );
			$cf_url_value       = $cf_creator_url_key !== '' ? get_post_meta( $post->ID, $cf_creator_url_key, true ) : '';

			// 2) 固定オプション（任意）
			$opt_author_url = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_author_url', '' );

			// 3) フォールバック（空にしない）
			$author_url = $cf_url_value;
			if ( '' === $author_url ) {
				$author_url = $opt_author_url;
			}
			if ( '' === $author_url ) {
				$author_url = home_url( '/' );
			}

			printf(
				"\t\t\t<%s>\n\t\t\t\t<%s><![CDATA[%s]]></%s>\n\t\t\t\t<%s>%s</%s>\n\t\t\t</%s>\n",
				esc_html( $tag ),
				esc_html( $nested_tag ),
				$output, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content is prepared (cuerda_xml_cdata)
				esc_html( $nested_tag ),
				esc_html( $nested_url_tag ),
				esc_url( $author_url ),
				esc_html( $nested_url_tag ),
				esc_html( $tag )
			);

			return;
		}

		// 既存：子要素1つのネスト形式
		if ( $nested_tag ) {
			printf(
				"\t\t\t<%s>\n\t\t\t\t<%s><![CDATA[%s]]></%s>\n\t\t\t</%s>\n",
				esc_html( $tag ),
				esc_html( $nested_tag ),
				$output, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html( $nested_tag ),
				esc_html( $tag )
			);
			return;
		}

		// 既存：単純形式
		printf(
			"\t\t\t<%s><![CDATA[%s]]></%s>\n",
			esc_html( $tag ),
			$output, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			esc_html( $tag )
		);
	}

	/**
	 * Determine whether the current lnr item will output at least one enclosure element.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private static function has_lnr_item_enclosure( $post ) {
		if ( empty( $post ) || ! ( $post instanceof WP_Post ) ) {
			return false;
		}

		$post_id = (int) $post->ID;
		if ( $post_id <= 0 ) {
			return false;
		}

		if ( 1 === Cuerda_Options_Helper::int( 'cuerda_lnr_video', 0 ) ) {
			$videos = get_attached_media( 'video', $post_id );
			if ( ! empty( $videos ) ) {
				foreach ( $videos as $video ) {
					if ( ! ( $video instanceof WP_Post ) ) {
						continue;
					}

					$raw_url = wp_get_attachment_url( $video->ID );
					if ( $raw_url && wp_http_validate_url( $raw_url ) ) {
						return true;
					}
				}
			}
		}

		if ( 1 === Cuerda_Options_Helper::int( 'cuerda_lnr_icatch', 0 ) ) {
			$thumb_id = (int) get_post_meta( $post_id, '_thumbnail_id', true );
			if ( $thumb_id > 0 ) {
				$img_url = wp_get_attachment_url( $thumb_id );
				if ( ! empty( $img_url ) ) {
					return true;
				}
			}
		}

		if (
			1 !== Cuerda_Options_Helper::int( 'cuerda_lnr_image', 0 )
			|| 'publish' !== (string) get_post_status( $post )
		) {
			return false;
		}

		$thumb_id  = (int) get_post_meta( $post_id, '_thumbnail_id', true );
		$thumb_url = '';
		if ( $thumb_id > 0 ) {
			$thumb_url_raw = wp_get_attachment_url( $thumb_id );
			if ( $thumb_url_raw && wp_http_validate_url( $thumb_url_raw ) ) {
				$thumb_url = esc_url_raw( set_url_scheme( $thumb_url_raw, 'https' ) );
			}
		}

		$images = get_attached_media( 'image', $post_id );
		if ( empty( $images ) || ! is_array( $images ) ) {
			return false;
		}

		foreach ( $images as $image ) {
			if ( ! ( $image instanceof WP_Post ) ) {
				continue;
			}

			$att_id = (int) $image->ID;
			if ( $thumb_id > 0 && $att_id === $thumb_id ) {
				continue;
			}

			$raw_url = wp_get_attachment_url( $att_id );
			if ( ! $raw_url || ! wp_http_validate_url( $raw_url ) ) {
				continue;
			}

			$url = esc_url_raw( set_url_scheme( $raw_url, 'https' ) );
			if ( '' === $url ) {
				continue;
			}
			if ( '' !== $thumb_url && $url === $thumb_url ) {
				continue;
			}

			return true;
		}

		return false;
	}

		/**
		 * Render the RSS item category element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_category( $post, $config, $isp ) {
		if ( empty( $isp ) || empty( $config['category'] ) || ! is_array( $config['category'] ) ) {
			return;
		}

		$category_config  = $config['category'];
		$tag              = $category_config['tag'] ?? 'category';
		$allowed_statuses = $category_config['statuses'] ?? array();
		$status           = get_post_status( $post );

		if ( ! empty( $allowed_statuses ) && ! in_array( $status, $allowed_statuses, true ) ) {
			return;
		}

		// 1) fixed_value（常に固定値）最優先
		if ( ! empty( $category_config['fixed_value'] ) ) {
			printf(
				"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				esc_html( $tag ),
				esc_html( $category_config['fixed_value'] ),
				esc_html( $tag )
			);
			return;
		}

		// 2) absolute_option（先頭固定値）優先
		$absolute_option   = $category_config['absolute_option'] ?? '';
		$category_absolute = ( '' !== $absolute_option ) ? Cuerda_Options_Helper::opt( $absolute_option, '' ) : '';
		if ( ! empty( $category_absolute ) ) {
			printf(
				"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				esc_html( $tag ),
				esc_html( $category_absolute ),
				esc_html( $tag )
			);
			return;
		}

		// 3) カテゴリー取得
		$categories = get_the_category( $post );

		// 4) mapping_option_pre（例: gnf, spb）最優先
		if ( ! empty( $category_config['mapping_option_pre'] ) ) {
			if ( ! empty( $categories ) ) {
				$term_id     = $categories[0]->term_id;
				$term_name   = $categories[0]->name;
				$option_name = $category_config['mapping_option_pre'] . $term_id;
				$cat_id      = Cuerda_Options_Helper::opt( $option_name );

				if ( ! empty( $cat_id ) ) {
					printf(
						"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
						esc_html( $tag ),
						esc_html( $cat_id ),
						esc_html( $tag )
					);
					printf( "\t\t\t<!-- The original category is [%s] -->\n", esc_html( $term_name ) );
					return;
				}
			}
			if ( ! empty( $category_config['default'] ) ) {
				printf(
					"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					esc_html( $tag ),
					esc_html( $category_config['default'] ),
					esc_html( $tag )
				);
				printf( "\t\t\t<!-- Default category because no mapping found -->\n" );
			}
			return;
		}

		// 5) 出力モード決定（後方互換: multiple → mode）
		$mode     = $category_config['mode'] ?? null; // 'single' | 'joined' | 'repeat'
		$multiple = $category_config['multiple'] ?? null; // 旧オプション
		if ( null === $mode ) {
			// 旧 multiple が true なら joined, それ以外は single
			$mode = ( true === $multiple ) ? 'joined' : 'single';
		}
		$mode = in_array( $mode, array( 'single', 'joined', 'repeat' ), true ) ? $mode : 'single';

		// 6) 空時のデフォルト処理
		if ( empty( $categories ) || is_wp_error( $categories ) ) {
			if ( ! empty( $category_config['default'] ) ) {
				printf(
					"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					esc_html( $tag ),
					esc_html( $category_config['default'] ),
					esc_html( $tag )
				);
			}
			return;
		}

		// 7) モード別出力
		if ( 'single' === $mode ) {
			$cat = $categories[0];
			printf(
				"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				esc_html( $tag ),
				esc_html( (string) $cat->name ),
				esc_html( $tag )
			);
			return;
		}

		if ( 'joined' === $mode ) {
			$delimiter      = $category_config['delimiter'] ?? ',';
			$category_names = wp_list_pluck( $categories, 'name' );
			// 念のため文字列化
			$category_names = array_map(
				static function ( $v ) {
					return (string) $v;
				},
				$category_names
			);
			$output         = implode( $delimiter, array_map( 'esc_html', $category_names ) );
			printf(
				"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				esc_html( $tag ),
				esc_html( $output ),
				esc_html( $tag )
			);
			return;
		}

		// 'repeat'：カテゴリごとにタグを繰り返し出力
		foreach ( $categories as $cat ) {
			if ( ! isset( $cat->name ) ) {
				continue;
			}
			printf(
				"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				esc_html( $tag ),
				esc_html( (string) $cat->name ),
				esc_html( $tag )
			);
		}
	}

		/**
		 * Render area and city related elements.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	private static function render_area_city( $post, $config, $isp ) {

		$area_config = $config['area'] ?? null;

		$statuses = $area_config['statuses'] ?? array( 'publish' ); // デフォルトを publish のみに
		$status   = get_post_status( $post );

		// 出力対象でない場合はreturn
		if ( ! in_array( $status, $statuses, true ) ) {
			return;
		}

		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$csv_path          = plugin_dir_path( __FILE__ ) . 'data/area_code.csv';
		$region_table_path = plugin_dir_path( __FILE__ ) . 'data/region-table.php';
		$postcontent       = get_post_field( 'post_content', $post->ID );
		$area_city_option  = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_area_city', 0 );
		if ( ! $area_city_option ) {
			return;
		}

		$csv_content = $wp_filesystem->get_contents( $csv_path );
		if ( $csv_content === false ) {
			return;
		}
		$lines   = array_map(
			static function ( $line ) {
				return str_getcsv( $line, ',', '"', '' );
			},
			explode( "\n", $csv_content )
		);
		$headers = array_shift( $lines );

		$matches = array();
		foreach ( $lines as $line ) {
			if ( count( $line ) < count( $headers ) ) {
				continue;
			}
			$row_data = array_combine( $headers, $line );
			$pattern  = '/(?<!東)' . preg_quote( $row_data['地域名'], '/' ) . '/u';
			if ( preg_match_all( $pattern, $postcontent, $matches_all, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches_all[0] as $match_info ) {
					$matches[] = array(
						'pref_code' => $row_data['都道府県コード'],
						'city_code' => $row_data['地域コード'],
						'pref_name' => $row_data['都道府県名'],
						'area_name' => $row_data['地域名'],
						'position'  => $match_info[1],
					);
				}
			}
		}

		if ( empty( $matches ) ) {
			return;
		}

		$area_config = $config['area'] ?? array(
			'output_type' => '',
			'elements'    => array(),
		);
		$output_type = $area_config['output_type'];
		$elements    = $area_config['elements'] ?? array();

		switch ( $output_type ) {
			case 'block_pref':
				$region_table_content = $wp_filesystem->get_contents( $region_table_path );
				if ( $region_table_content === false ) {
					return;
				}
				$region_table = include $region_table_path;
				if ( ! is_array( $region_table ) ) {
					return;
				}
				$pref_name_map = self::get_pref_name_map( $csv_path );

				usort( $matches, fn( $a, $b ) => $a['position'] - $b['position'] );
				$first_match = $matches[0];
				$block_name  = $region_table[ $pref_name_map[ $first_match['pref_code'] ] ] ?? '';

				if ( $block_name ) {
					$pref_in_block = array();
					foreach ( $matches as $match ) {
						$pref_name = $pref_name_map[ $match['pref_code'] ] ?? '';
						if ( isset( $region_table[ $pref_name ] ) && $region_table[ $pref_name ] === $block_name ) {
							$pref_in_block[ $match['pref_code'] ] = $pref_name;
						}
					}
					$pref_list = implode( ',', array_unique( $pref_in_block ) );
					echo "\t\t\t<{$elements['area_tag']}><![CDATA[" . cuerda_xml_cdata( wp_strip_all_tags( (string) $block_name ) ) . "]]></{$elements['area_tag']}>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()

					echo "\t\t\t<{$elements['pref_tag']}><![CDATA[" . cuerda_xml_cdata( wp_strip_all_tags( (string) $pref_list ) ) . "]]></{$elements['pref_tag']}>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()

				}
				break;

			case 'oa_codes':
				$grouped = self::group_matches_by_pref( $matches );
				foreach ( $grouped as $pref_code => $cities ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\t\t\t<{$elements['pref_tag']}>" . esc_html( $pref_code ) . "</{$elements['pref_tag']}>\n";
					foreach ( $cities as $city_code ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo "\t\t\t<{$elements['city_tag']}>" . esc_html( $city_code ) . "</{$elements['city_tag']}>\n";
					}
				}
				break;

			case 'nested_area':
				$grouped = self::group_matches_by_pref( $matches );
				foreach ( $grouped as $pref_code => $cities ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\t\t\t<{$elements['container_tag']}>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\t\t\t\t<{$elements['pref_tag']}>" . esc_html( $pref_code ) . "</{$elements['pref_tag']}>\n";
					foreach ( $cities as $city_code ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo "\t\t\t\t<{$elements['city_tag']}>" . esc_html( $city_code ) . "</{$elements['city_tag']}>\n";
					}
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\t\t\t</{$elements['container_tag']}>\n";
				}
				break;

			default:
				return;
		}
	}

		/**
		 * Collect matched area/city codes with their positions for debugging.
		 *
		 * @param string $csv_path CSV file path.
		 * @param string $postcontent Post content string.
		 * @return array
		 */
	private static function get_area_city_codes_with_positions_debug( $csv_path, $postcontent ) {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$csv_content = $wp_filesystem->get_contents( $csv_path );
		$lines       = array_map(
			static function ( $line ) {
				return str_getcsv( $line, ',', '"', '' );
			},
			explode( "\n", $csv_content )
		);
		$headers     = array_shift( $lines );
		$matches     = array();
		foreach ( $lines as $line ) {
			if ( count( $line ) < count( $headers ) ) {
				continue;
			}
			$row_data = array_combine( $headers, $line );
			$pattern  = '/(?<!東)' . preg_quote( $row_data['地域名'], '/' ) . '/u';
			if ( preg_match_all( $pattern, $postcontent, $matches_all, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches_all[0] as $match_info ) {
					$matches[] = array(
						'pref_code' => $row_data['都道府県コード'],
						'city_code' => $row_data['地域コード'],
						'pref_name' => $row_data['都道府県名'],
						'area_name' => $row_data['地域名'],
						'position'  => $match_info[1],
					);
				}
			}
		}
		return $matches;
	}

		/**
		 * Group matched city codes by prefecture code.
		 *
		 * @param array $matches Matched area rows.
		 * @return array
		 */
	private static function group_matches_by_pref( $matches ) {
		$grouped = array();
		foreach ( $matches as $match ) {
			$pref_code = $match['pref_code'];
			$city_code = $match['city_code'];
			if ( ! isset( $grouped[ $pref_code ] ) ) {
				$grouped[ $pref_code ] = array();
			}
			if ( $city_code !== $pref_code . '000' ) {
				$grouped[ $pref_code ][] = $city_code;
			} elseif ( empty( $grouped[ $pref_code ] ) ) {
				$grouped[ $pref_code ] = array();
			}
		}
		return $grouped;
	}

		/**
		 * Build a prefecture code to name mapping from the CSV.
		 *
		 * @param string $csv_path CSV file path.
		 * @return array
		 */
	private static function get_pref_name_map( $csv_path ) {
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		$csv_content   = $wp_filesystem->get_contents( $csv_path );
		$lines         = array_map(
			static function ( $line ) {
				return str_getcsv( $line, ',', '"', '' );
			},
			explode( "\n", $csv_content )
		);
		$headers       = array_shift( $lines );
		$pref_name_map = array();
		foreach ( $lines as $line ) {
			if ( count( $line ) < count( $headers ) ) {
				continue;
			}
			$row_data  = array_combine( $headers, $line );
			$pref_code = $row_data['都道府県コード'] ?? '';
			$pref_name = $row_data['都道府県名'] ?? '';
			if ( $pref_code && $pref_name && ! isset( $pref_name_map[ $pref_code ] ) ) {
				$pref_name_map[ $pref_code ] = $pref_name;
			}
		}
		return $pref_name_map;
	}

		/**
		 * Render keyword elements for supported ISPs.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_keyword( $post, $config, $isp ) {
		if ( ! in_array( $isp, array( 'gnf', 'spb' ), true ) ) {
			return; // このISPでは keyword 要素は不要
		}

		$tags = get_the_tags( $post->ID );
		if ( ! $tags || is_wp_error( $tags ) ) {
			return; // タグが存在しない場合は出力しない
		}

		// 最大出力数（例：gnfは10、spbは全タグ）を設定可能
		$max_keywords = ( $isp === 'gnf' ) ? 10 : null;

		// タグ名を抽出し、配列に格納
		$tag_names = array_map(
			static function ( $tag ) {
				return $tag->name;
			},
			$tags
		);

		if ( $max_keywords !== null ) {
			$tag_names = array_slice( $tag_names, 0, $max_keywords );
		}

		$output       = implode( ',', array_map( 'esc_html', $tag_names ) );
		$element_name = ( $isp === 'gnf' ) ? 'gnf:keyword' : 'keyword';
		printf(
			"\t\t\t<%s><![CDATA[%s]]></%s>\n", // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
			esc_html( $element_name ),
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$output,
			esc_html( $element_name )
		);
	}

		/**
		 * Render the RSS item description element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_description( $post, $config, $isp ) {

		$description_config = $config['description'] ?? null;

		if ( empty( $description_config ) || empty( $description_config['text_count'] ) ) {
			return;
		}

		$text_count   = intval( $description_config['text_count'] ?? 50 ); // 直接取得
		$remove_array = array( "\r\n", "\r", "\n", ' ', '&nbsp;', '　' );

		// ↓これはいけません。投稿本文に <!--more--> があるとバグが発生します。
		// $excerpt = strip_shortcodes(get_the_content($post));
		// なので、↓これに関数の引数を変更しました。
		$excerpt = strip_shortcodes( get_the_content() );

		$excerpt     = preg_replace( '/<!--[\s\S]*?-->/', '', $excerpt );
		$description = wp_trim_words( $excerpt, $text_count, '…' );
		$description = str_replace( $remove_array, '', $description );
		if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_sentence_delete_only' ) ) ) {
			$description = Cuerda_Content_Processor::apply_sentence_delete_only( $description, $isp );
		}

		if ( $description === '' ) {
			$description = 'ご指定の本文はありません。';
		} else {
			$description = esc_html( $description );
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		printf( "\t\t\t<description><![CDATA[%s]]></description>\n", $description ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
	}

		/**
		 * Render analytics elements.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_analytics( $post, $config, $isp ) {
		$analytics_configs = array(
			'analytics'    => '',
			'analytics_gn' => '_gn',
			'analytics_st' => '_st',
		);

		foreach ( $analytics_configs as $config_key => $suffix ) {
			if ( ! empty( $config[ $config_key ] ) ) {
				$option_name     = 'cuerda_' . $isp . '_' . $config_key;
				$analytics_value = Cuerda_Options_Helper::opt( $option_name, '' );
				if ( ! empty( $analytics_value ) ) {
					$tag = esc_html( $isp ) . ':analytics' . $suffix;

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\t\t\t<{$tag}><![CDATA[\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo $analytics_value . "\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo "\t\t\t]]></{$tag}>\n";
				}
			}
		}
	}

		/**
		 * Render enclosure and related media elements.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	public static function render_enclosure( $post, $config, $isp ) {
		$post_id = $post->ID;
		$status  = get_post_status( $post );

		$options = array(
			'enc_video'       => Cuerda_Options_Helper::int( "cuerda_{$isp}_video", 0 ),
			'enc_icatch'      => Cuerda_Options_Helper::int( "cuerda_{$isp}_icatch", 0 ),
			'enc_attached'    => Cuerda_Options_Helper::int( "cuerda_{$isp}_image", 0 ),
			'enclosure_alt'   => Cuerda_Options_Helper::int( "cuerda_{$isp}_enclosure_alt", 0 ),
			'cf_creator'      => Cuerda_Options_Helper::opt( "cuerda_{$isp}_cf_creator", '' ),
			'cf_creator_url'  => Cuerda_Options_Helper::opt( "cuerda_{$isp}_cf_creator_url", '' ),
			'article_summary' => Cuerda_Options_Helper::opt( "cuerda_{$isp}_article_summary", '' ),
			'isp'             => $isp,
		);

		if ( $options['enc_video'] ) {
			self::render_enclosure_video( $post_id, $status, $options );
		}
		if ( $options['enc_icatch'] ) {
			self::render_enclosure_icatch( $post_id, $status, $options );
		}
		if ( ! empty( $options['enc_attached'] ) ) {
			self::render_enclosure_attached( $post_id, $status, $options );
		}
	}

		/**
		 * Render video media enclosure elements.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	protected static function render_enclosure_video( $post, $config, $isp ) {
		// グローバルに post を使うコードがある場合の安全策
		if ( empty( $post ) || ! ( $post instanceof WP_Post ) ) {
			return;
		}

		// 設定で video を有効にしているか
		$enabled = Cuerda_Options_Helper::int( 'cuerda_' . sanitize_key( $isp ) . '_video', 0 );
		if ( 1 !== $enabled ) {
			return;
		}

		// この要素を扱う ISP（拡張可能）
		$supported_isps = apply_filters( 'cuerda_supported_video_isps', array( 'goo', 'lnr', 'snf' ) );
		if ( ! in_array( $isp, $supported_isps, true ) ) {
			return;
		}

		// goo は特定ステータスでは出力しない（拡張可能）
		$status       = get_post_status( $post );
		$goo_excluded = apply_filters( 'cuerda_goo_video_excluded_statuses', array( 'future', 'private', 'trash', 'draft', 'pending' ) );
		if ( 'goo' === $isp && in_array( (string) $status, $goo_excluded, true ) ) {
			return;
		}

		// 記事に添付された video を取得
		$videos = get_attached_media( 'video', $post->ID );
		if ( empty( $videos ) ) {
			return;
		}

		$indent  = "\t\t\t";
		$seen    = array(); // URLの重複排除
		$max_map = apply_filters(
			'cuerda_video_max_items_per_isp',
			array(
				'goo' => 10,
				'lnr' => 10,
				'snf' => 10,
			)
		);
		$printed = 0;
		$max     = isset( $max_map[ $isp ] ) ? (int) $max_map[ $isp ] : 10;

		foreach ( $videos as $video ) {
			if ( $printed >= $max ) {
				break;
			}

			// URL（GUIDではなく添付URLを使用）
			$raw_url = wp_get_attachment_url( $video->ID );
			if ( ! $raw_url || ! wp_http_validate_url( $raw_url ) ) {
				continue;
			}
			$url = esc_url_raw( set_url_scheme( $raw_url, 'https' ) );
			if ( '' === $url || isset( $seen[ $url ] ) ) {
				continue;
			}

			// ファイルサイズ：ローカルなら filesize() を最優先、外部は HEAD、結果は transient キャッシュ
			$size          = 0;
			$transient_key = 'cuerda_video_size_' . (int) $video->ID;
			$cached_length = get_transient( $transient_key );
			if ( false !== $cached_length && is_numeric( $cached_length ) ) {
				$size = (int) $cached_length;
			} else {
				$path = get_attached_file( $video->ID );
				if ( $path && file_exists( $path ) ) {
					$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				if ( $size <= 0 ) {
					$response = wp_remote_head( $url, array( 'timeout' => 10 ) );
					if ( ! is_wp_error( $response ) ) {
						$len = wp_remote_retrieve_header( $response, 'content-length' );
						if ( is_numeric( $len ) ) {
							$size = (int) $len;
						}
					}
				}
				if ( $size > 0 ) {
					set_transient( $transient_key, $size, HOUR_IN_SECONDS ); // 60分キャッシュ
				}
			}

			// MIME
				$v_type = get_post_mime_type( $video );
			if ( ! $v_type ) {
				$ft     = wp_check_filetype( $url );
				$v_type = ! empty( $ft['type'] ) ? $ft['type'] : 'video/mp4';
			}

			// goo 用 rev（更新時刻：GMT基準）
			$rev = '';
			if ( 'goo' === $isp ) {
				$rev = get_post_modified_time( 'YmdHis', true, $video );
			}

			// 代替テキスト（キャプション相当）
			$alt = '';
			if ( ! empty( $video->post_excerpt ) ) {
				$alt = $video->post_excerpt;
			}

			// lnr 用: 添付動画のアイキャッチ（サムネイル）
			$thumb_url  = '';
			$thumb_type = '';
			if ( 'lnr' === $isp ) {
				$thumb_id = get_post_thumbnail_id( $video->ID );
				if ( $thumb_id ) {
					$thumb_url_raw = wp_get_attachment_url( $thumb_id );
					if ( $thumb_url_raw && wp_http_validate_url( $thumb_url_raw ) ) {
						$thumb_url  = esc_url_raw( set_url_scheme( $thumb_url_raw, 'https' ) );
						$thumb_type = get_post_mime_type( $thumb_id );
						if ( ! $thumb_type ) {
							$thumb_type = 'image/jpeg';
						}
					}
				}
			}

			// 共通コメント
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $indent . "<!-- video -->\n";

			if ( 'goo' === $isp ) {
				// <enclosure type="" rev="" length="" url="" [alt] [thumb] />
				$attrs   = array();
				$attrs[] = 'type="' . esc_attr( $v_type ) . '"';
				if ( '' !== $rev ) {
					$attrs[] = 'rev="' . esc_attr( $rev ) . '"';
				}
				if ( $size > 0 ) {
					$attrs[] = 'length="' . esc_attr( (string) $size ) . '"';
				}
				$attrs[] = 'url="' . esc_url( $url ) . '"';
				if ( '' !== $alt ) {
					$attrs[] = 'alt="' . esc_attr( $alt ) . '"';
				}
				if ( '' !== $thumb_url ) {
					$attrs[] = 'thumb="' . esc_url( $thumb_url ) . '"';
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $indent . '<enclosure ' . implode( ' ', $attrs ) . " />\n";
				$seen[ $url ] = true;
				++$printed;
				continue;
			}

			if ( 'lnr' === $isp ) {
				// 先に thumbnail enclosure（あれば）
				if ( '' !== $thumb_url ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo $indent . '<enclosure type="' . esc_attr( $thumb_type ) . '" url="' . esc_url( $thumb_url ) . "\" />\n";
				}
				// 本体
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $indent . '<enclosure type="' . esc_attr( $v_type ) . '"'
					. ( $size > 0 ? ' length="' . esc_attr( (string) $size ) . '"' : '' )
					. ' url="' . esc_url( $url ) . "\" />\n";
				$seen[ $url ] = true;
				++$printed;
				continue;
			}

			if ( 'snf' === $isp ) {
				// <snf:video url="" [caption] />
				$attrs   = array();
				$attrs[] = 'url="' . esc_url( $url ) . '"';
				if ( '' !== $alt ) {
					$attrs[] = 'caption="' . esc_attr( $alt ) . '"';
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo $indent . '<snf:video ' . implode( ' ', $attrs ) . " />\n";
				$seen[ $url ] = true;
				++$printed;
				continue;
			}
		}
	}

		/**
		 * Render iCatch media enclosure elements.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $status Current post status.
		 * @param array  $opt Render options.
		 * @return void
		 */
	private static function render_enclosure_icatch( $post_id, $status, $opt ) {

		$isp = isset( $opt['isp'] ) ? sanitize_key( (string) $opt['isp'] ) : '';
		if ( $isp === '' ) {
			return; }

		if ( $isp === 'goo' ) {
			$goo_excluded = array( 'future', 'private', 'trash', 'draft', 'pending' );
			if ( in_array( (string) $status, $goo_excluded, true ) ) {
				return;
			}
		}

		$to_cdata = static function ( $text ) {
			return str_replace( ']]>', ']]]]><![CDATA[>', (string) $text ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
		};

			// 画像出典（cf_creator が指定されていて値があれば後段で付加）
			$creator_val = '';
		if ( ! empty( $opt['cf_creator'] ) ) {
			$creator_val = (string) get_post_meta( $post_id, $opt['cf_creator'], true );
		}

			$thumb_id = (int) get_post_meta( $post_id, '_thumbnail_id', true );
		if ( ! $thumb_id ) {
			return;
		}

			$img_url = wp_get_attachment_url( $thumb_id );
		if ( empty( $img_url ) ) {
			return;
		}

			// 相対→絶対の保険
		if ( strpos( $img_url, 'http' ) !== 0 ) {
			$img_url = trailingslashit( home_url() ) . ltrim( (string) $img_url, '/' );
		}

			$type          = (string) get_post_field( 'post_mime_type', $thumb_id );
			$thumb_post    = get_post( $thumb_id );
			$thumb_title   = $thumb_post ? (string) $thumb_post->post_title : '';
			$thumb_caption = $thumb_post ? (string) $thumb_post->post_excerpt : '';

			$base_caption = ( isset( $opt['enclosure_alt'] ) && (int) $opt['enclosure_alt'] === 1 ) ? $thumb_title : $thumb_caption;
			$base_caption = trim( (string) $base_caption );

			$caption_with_credit = $base_caption;
		if ( $creator_val !== '' ) {
			$caption_with_credit .= '（画像出典：' . $creator_val . '）';
		}

			// タイトル優先 or キャプション優先
			$alt_caption = ( isset( $opt['enclosure_alt'] ) && (int) $opt['enclosure_alt'] === 1 ) ? $thumb_title : $thumb_caption;

			// ファイルサイズ：get_attached_file() でローカルパスを取得して安全に filesize
			$file_path = get_attached_file( $thumb_id );
			$file_size = '';
		if ( $file_path && @is_readable( $file_path ) ) { // is_readable は十分軽い
			$fsize = @filesize( $file_path );
			if ( $fsize !== false ) {
				$file_size = (string) $fsize;
			}
		}
			// 取得失敗時は length を出さない

			$isp = isset( $opt['isp'] ) ? sanitize_key( (string) $opt['isp'] ) : '';

			echo "\t\t\t<!-- icatch -->\n";

		switch ( $isp ) {
			// ===== yjt =====
			case 'yjt':
				// yj:caption に出典を足す
				$cap = $alt_caption;
				if ( $creator_val !== '' ) {
					$cap .= '（画像出典：' . $creator_val . '）';
				}
				echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $img_url ) . '"';
				if ( $file_size !== '' ) {
					echo ' length="' . esc_attr( $file_size ) . '"';
				}
				echo ' yj:caption="' . esc_attr( $cap ) . "\" />\n";
				break;

			// ===== goo / spb =====
			case 'goo':
			case 'spb':
				$caption_attr = ( $isp === 'goo' ) ? 'alt' : 'caption';
				echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $img_url ) . '"';
				if ( $alt_caption !== '' || $creator_val !== '' ) {
					$cap = $alt_caption;
					if ( $creator_val !== '' ) {
						$cap .= '（画像出典：' . $creator_val . '）';
					}
					echo ' ' . esc_attr( $caption_attr ) . '="' . esc_attr( $cap ) . '"';
				}
				echo " />\n";
				break;

			// ===== dcm =====
			case 'dcm':
				echo "\t\t\t" . '<enclosure img="' . esc_url( $img_url ) . "\" />\n";
				break;

			// ===== snf =====
			case 'snf':
				echo "\t\t\t" . '<media:thumbnail url="' . esc_url( $img_url ) . "\" />\n";
				break;

			// ===== gnf =====
			case 'gnf':
				echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $img_url ) . '"';
				if ( $file_size !== '' ) {
					echo ' length="' . esc_attr( $file_size ) . '"';
				}
				if ( $alt_caption !== '' || $creator_val !== '' ) {
					$cap = $alt_caption;
					if ( $creator_val !== '' ) {
						$cap .= '（画像出典：' . $creator_val . '）';
					}
					echo ' caption="' . esc_attr( $cap ) . '"';
				}
				echo " />\n";
				break;

			// ===== lnr =====
			case 'lnr':
				echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $img_url ) . "\" />\n";
				break;

			// ===== ldn =====
			case 'ldn':
				echo "\t\t\t" . "<ldnfeed:image>\n";
				echo "\t\t\t\t" . '<ldnfeed:image_link>' . esc_url( $img_url ) . "</ldnfeed:image_link>\n";
				if ( $caption_with_credit !== '' || $alt_caption !== '' ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inside CDATA; sanitized by to_cdata() to prevent "]]>" breaker
					echo "\t\t\t\t" . '<ldnfeed:image_subject><![CDATA[' . $to_cdata( $alt_caption . $caption_with_credit ) . "]]></ldnfeed:image_subject>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				}
				echo "\t\t\t" . "</ldnfeed:image>\n";
				break;

			// ===== isn =====
			case 'isn':
				echo "\t\t\t" . "<image>\n";
				echo "\t\t\t\t" . '<url>' . esc_url( $img_url ) . "</url>\n";
				if ( $caption_with_credit !== '' || $alt_caption !== '' ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inside CDATA; sanitized by to_cdata() to prevent "]]>" breaker
					echo "\t\t\t\t" . '<caption><![CDATA[' . $to_cdata( $alt_caption . $caption_with_credit ) . "]]></caption>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				}
				echo "\t\t\t" . "</image>\n";
				break;

			// ===== trl =====
			case 'trl':
				// 配信元名/URL は cf があればそれを、なければサイト名/URL
				$copyright_text = '';
				$copyright_url  = '';

				$site_name = get_bloginfo( 'name' );
				$site_url  = home_url( '/' );

				// チャンネルタイトルを優先できるように（任意）
				if ( ! empty( $opt['channel_title'] ) ) {
					$site_name = (string) $opt['channel_title'];
				}

				// 出典 CF（テキスト/URL）が両方ある場合はそれを使う
				if ( ! empty( $creator_val ) && ! empty( $opt['cf_creator_url'] ) ) {
					$c_url = (string) get_post_meta( $post_id, $opt['cf_creator_url'], true );
					if ( $c_url !== '' ) {
						$copyright_text = $creator_val;
						$copyright_url  = $c_url;
					}
				}

				if ( $copyright_text === '' ) {
					$copyright_text = $site_name;
					$copyright_url  = $site_url;
				}

				echo "\t\t\t" . '<trill:image url="' . esc_url( $img_url ) . "\">\n";
				echo "\t\t\t\t" . '<trill:copyright url="' . esc_url( $copyright_url ) . "\">\n";
				// 中身はテキストノードとして出力
				echo "\t\t\t\t" . esc_html( $copyright_text ) . "\n";
				echo "\t\t\t\t" . "</trill:copyright>\n";
				echo "\t\t\t" . "</trill:image>\n";
				break;

			// ===== ant =====
			case 'ant':
				echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $img_url ) . '"></enclosure>' . "\n";
				break;

			// 未対応コードは何も出さない
			default:
				break;
		}
	}

		/**
		 * Render attached image enclosure elements.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $status Current post status.
		 * @param array  $opt Render options.
		 * @return void
		 */
	private static function render_enclosure_attached( $post_id, $status, $opt ) {

		$isp = isset( $opt['isp'] ) ? sanitize_key( (string) $opt['isp'] ) : '';
		if ( '' === $isp ) {
			return;
		}

		// 原則、公開コンテンツのみ（delete文脈や trash 等による誤出力を防ぐ）
		if ( 'publish' !== (string) $status ) {
			return;
		}

		$to_cdata = static function ( $text ) {
			return str_replace( ']]>', ']]]]><![CDATA[>', (string) $text );
		};

			// 画像出典（投稿の CF）
			$creator_val = '';
		if ( ! empty( $opt['cf_creator'] ) ) {
			$creator_val = (string) get_post_meta( (int) $post_id, (string) $opt['cf_creator'], true );
		}

			// アイキャッチを除外（重複出力防止）
			$thumb_id  = (int) get_post_meta( (int) $post_id, '_thumbnail_id', true );
			$thumb_url = '';
		if ( $thumb_id ) {
			$thumb_url_raw = wp_get_attachment_url( $thumb_id );
			if ( $thumb_url_raw && wp_http_validate_url( $thumb_url_raw ) ) {
				$thumb_url = esc_url_raw( set_url_scheme( $thumb_url_raw, 'https' ) );
			}
		}

			$images = get_attached_media( 'image', (int) $post_id );
		if ( empty( $images ) || ! is_array( $images ) ) {
			return;
		}

			// 出力上限（万一の大量出力を防止）
			$max_map = apply_filters(
				'cuerda_attached_image_max_items_per_isp',
				array(
					'lnr' => 20,
					'goo' => 20,
					'gnf' => 20,
					'yjt' => 20,
					'snf' => 20,
				)
			);
		$max         = isset( $max_map[ $isp ] ) ? (int) $max_map[ $isp ] : 20;

		// ID順で安定化
		ksort( $images, SORT_NUMERIC );

		$seen    = array();
		$printed = 0;

		foreach ( $images as $image ) {
			if ( $printed >= $max ) {
				break;
			}
			if ( ! ( $image instanceof WP_Post ) ) {
				continue;
			}

			$att_id = (int) $image->ID;
			if ( $thumb_id && $att_id === $thumb_id ) {
				continue;
			}

			$raw_url = wp_get_attachment_url( $att_id );
			if ( ! $raw_url || ! wp_http_validate_url( $raw_url ) ) {
				continue;
			}

			$url = esc_url_raw( set_url_scheme( $raw_url, 'https' ) );
			if ( '' === $url ) {
				continue;
			}
			if ( '' !== $thumb_url && $url === $thumb_url ) {
				continue;
			}
			if ( isset( $seen[ $url ] ) ) {
				continue;
			}

			$type = get_post_mime_type( $image );
			if ( ! $type ) {
				$ft   = wp_check_filetype( $url );
				$type = $ft['type'] ? $ft['type'] : 'image/jpeg';
			}

			$att_title   = (string) $image->post_title;
			$att_caption = (string) $image->post_excerpt;
			$alt_caption = ( isset( $opt['enclosure_alt'] ) && (int) $opt['enclosure_alt'] === 1 ) ? $att_title : $att_caption;
			$alt_caption = trim( (string) $alt_caption );

			// length が必要な ISP のみ計測
			$file_size = '';
			if ( in_array( $isp, array( 'gnf', 'yjt' ), true ) ) {
				$file_path = get_attached_file( $att_id );
				if ( $file_path && @is_readable( $file_path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$fsize = @filesize( $file_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					if ( false !== $fsize ) {
						$file_size = (string) $fsize;
					}
				}
			}

			$did_output = false;

			switch ( $isp ) {
				case 'lnr':
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $url ) . '" />' . "\n";
					$did_output = true;
					break;

				case 'yjt':
					$cap = $alt_caption;
					if ( '' !== $creator_val ) {
						$cap .= '（画像出典：' . $creator_val . '）';
					}
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $url ) . '"';
					if ( '' !== $file_size ) {
						echo ' length="' . esc_attr( $file_size ) . '"';
					}
					echo ' yj:caption="' . esc_attr( $cap ) . '" />' . "\n";
					$did_output = true;
					break;

				case 'goo':
				case 'spb':
					$caption_attr = ( 'goo' === $isp ) ? 'alt' : 'caption';
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $url ) . '"';
					if ( '' !== $alt_caption || '' !== $creator_val ) {
						$cap = $alt_caption;
						if ( '' !== $creator_val ) {
							$cap .= '（画像出典：' . $creator_val . '）';
						}
						echo ' ' . esc_attr( $caption_attr ) . '="' . esc_attr( $cap ) . '"';
					}
					echo " />\n";
					$did_output = true;
					break;

				case 'gnf':
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $url ) . '"';
					if ( '' !== $file_size ) {
						echo ' length="' . esc_attr( $file_size ) . '"';
					}
					if ( '' !== $alt_caption || '' !== $creator_val ) {
						$cap = $alt_caption;
						if ( '' !== $creator_val ) {
							$cap .= '（画像出典：' . $creator_val . '）';
						}
						echo ' caption="' . esc_attr( $cap ) . '"';
					}
					echo " />\n";
					$did_output = true;
					break;

				case 'dcm':
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<enclosure img="' . esc_url( $url ) . '" />' . "\n";
					$did_output = true;
					break;

				case 'snf':
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<media:thumbnail url="' . esc_url( $url ) . '" />' . "\n";
					$did_output = true;
					break;

				case 'ldn':
					$cap = $alt_caption;
					if ( '' !== $creator_val ) {
						$cap .= '（画像出典：' . $creator_val . '）';
					}
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t<ldnfeed:image>\n";
					echo "\t\t\t\t<ldnfeed:image_link>" . esc_url( $url ) . "</ldnfeed:image_link>\n";
					if ( '' !== $cap ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inside CDATA; protected by to_cdata()
						echo "\t\t\t\t<ldnfeed:image_subject><![CDATA[" . $to_cdata( $cap ) . "]]></ldnfeed:image_subject>\n";
					}
					echo "\t\t\t</ldnfeed:image>\n";
					$did_output = true;
					break;

				case 'isn':
					$cap = $alt_caption;
					if ( '' !== $creator_val ) {
						$cap .= '（画像出典：' . $creator_val . '）';
					}
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t<image>\n";
					echo "\t\t\t\t<url>" . esc_url( $url ) . "</url>\n";
					if ( '' !== $cap ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inside CDATA; protected by to_cdata()
						echo "\t\t\t\t<caption><![CDATA[" . $to_cdata( $cap ) . "]]></caption>\n";
					}
					echo "\t\t\t</image>\n";
					$did_output = true;
					break;

				case 'trl':
					$copyright_text = '';
					$copyright_url  = '';
					$site_name      = get_bloginfo( 'name' );
					$site_url       = home_url( '/' );

					if ( ! empty( $opt['channel_title'] ) ) {
						$site_name = (string) $opt['channel_title'];
					}

					if ( ! empty( $creator_val ) && ! empty( $opt['cf_creator_url'] ) ) {
						$c_url = (string) get_post_meta( (int) $post_id, (string) $opt['cf_creator_url'], true );
						if ( '' !== $c_url ) {
							$copyright_text = $creator_val;
							$copyright_url  = $c_url;
						}
					}

					if ( '' === $copyright_text ) {
						$copyright_text = $site_name;
						$copyright_url  = $site_url;
					}

					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t<trill:image url=\"" . esc_url( $url ) . "\">\n";
					echo "\t\t\t\t<trill:copyright url=\"" . esc_url( $copyright_url ) . "\">\n";
					echo "\t\t\t\t" . esc_html( $copyright_text ) . "\n";
					echo "\t\t\t\t</trill:copyright>\n";
					echo "\t\t\t</trill:image>\n";
					$did_output = true;
					break;

				case 'ant':
					echo "\t\t\t<!-- attached -->\n";
					echo "\t\t\t" . '<enclosure type="' . esc_attr( $type ) . '" url="' . esc_url( $url ) . '"></enclosure>' . "\n";
					$did_output = true;
					break;

				default:
					// 未対応 ISP は何も出力しない
					break;
			}

			if ( $did_output ) {
				$seen[ $url ] = true;
				++$printed;
			}
		}
	}

		/**
		 * Render the SNF alternate thumbnail element.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @return void
		 */
	protected static function render_snf_alternate_thumbnail( $post, $config, $isp ) {
		if ( $isp !== 'snf' ) {
			return;
		}

		$fallback_url = Cuerda_Options_Helper::opt( 'cuerda_snf_thumbnail', '' );
		if ( empty( $fallback_url ) ) {
			return;
		}

		// アイキャッチがあれば代替は出さない
		if ( has_post_thumbnail( $post ) ) {
			return;
		}

		// 添付画像が1枚でもあれば代替は出さない（軽量クエリ）
		$has_attached_image = (bool) get_posts(
			array(
				'post_parent'    => $post->ID,
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);

		if ( $has_attached_image ) {
			return;
		}

		// 出力（インデントは固定文字列、属性は適切にエスケープ）
		echo "\t\t\t<!-- alternate -->\n";
		printf( "\t\t\t<media:thumbnail url=\"%s\" />\n", esc_url( $fallback_url ) );
	}

	/**
	 * 関連リンク出力
	 *
	 * @param WP_Post $post Post object.
	 * @param array   $config Feed configuration.
	 * @param string  $isp Target ISP key.
	 * @param array   $ctx Rendering context such as tab strings.
	 * @return void
	 */
	public static function render_related_links( $post, $config, $isp, $ctx = array() ) {
		$rel_cfg = $config['related'] ?? null;
		if ( empty( $rel_cfg ) ) {
			return; // この ISP は関連リンク未対応
		}

		// インデント（存在しない場合のフォールバック）
		$tab3 = $ctx['tab3'] ?? "\t\t\t";
		$tab4 = $ctx['tab4'] ?? "\t\t\t\t";
		$tab5 = $ctx['tab5'] ?? "\t\t\t\t\t";

		// パーマリンク構造と rel_urlpass の関係を吸収して URL を作る（%post_id% の拡張子も継承）
		$build_item_url = static function ( $post_id, $rel_urlpass ) {
			$structure = (string) get_option( 'permalink_structure', '' );

			// rel_urlpass 未設定なら素直にパーマリンク
			if ( $rel_urlpass === '' ) {
				return get_permalink( $post_id );
			}

			// ベースURLは末尾スラッシュを一律1つに正規化
			$base = rtrim( (string) $rel_urlpass, '/' );

			// プレーン形式（?p=ID）
			if ( $structure === '' ) {
				return $base . '/?p=' . (int) $post_id;
			}

			// 構造に %post_id% が含まれている場合：%post_id% の「後ろ側（サフィックス）」を継承
			// 例: "/article/%post_id%.html" → サフィックスは ".html"
			if ( strpos( $structure, '%post_id%' ) !== false ) {
				$parts  = explode( '%post_id%', $structure, 2 );
				$before = $parts[0] ?? '';
				$after  = $parts[1] ?? '';
				$suffix = (string) $after; // ".html" 等
				return $base . '/' . (int) $post_id . $suffix;
			}

			// それ以外の “きれいなURL” 構造：IDを素直に連結（末尾スラッシュで整形）
			return trailingslashit( $base . '/' ) . (int) $post_id;
		};

			// ステータスによるスキップ（goo / yjt など）
			$status        = get_post_status( $post );
			$skip_statuses = $rel_cfg['skip_statuses'] ?? array();
		if ( ! empty( $skip_statuses ) && in_array( $status, $skip_statuses, true ) ) {
			return;
		}

			// 件数
			// - 空（未設定）の場合       : デフォルト件数
			// - 0 が明示的に指定された場合 : 「出力しない」として終了
			// - 1 以上の数値が指定された場合: デフォルト件数を上限に採用
			$count_default = (int) ( $rel_cfg['count_default'] ?? 3 );

			// 共通ヘルパー経由で取得（文字列として）
			$raw_count = Cuerda_Options_Helper::str( 'cuerda_' . $isp . '_rel_count', '' );
			$raw_count = trim( (string) $raw_count );

		if ( $raw_count === '' ) {
			// 未設定 → デフォルト件数
			$rel_count = $count_default;
		} elseif ( ! is_numeric( $raw_count ) ) {
			// 想定外の文字列など → 念のためデフォルトにフォールバック
			$rel_count = $count_default;
		} else {
			$count_option = (int) $raw_count;

			if ( 0 === $count_option ) {
				// 0 が明示的に指定された → 関連リンクを出力しない
				return;
			}

			if ( $count_option < 0 ) {
				// マイナス値など → デフォルトにフォールバック
				$rel_count = $count_default;
			} else {
				// デフォルト件数を上限にクリップ
				$rel_count = min( $count_option, $count_default );
			}
		}

		if ( $rel_count <= 0 ) {
			return;
		}

			// タグ優先（1ならタグ、0ならカテゴリ）
			$prefer_tag = Cuerda_Options_Helper::int( 'cuerda_' . $isp . '_rel_tag', 0 );

			// 投稿タイプ
			$post_type_option = Cuerda_Options_Helper::str( 'cuerda_total_post_type', 'post' );
			$post_types       = $post_type_option ? array_map( 'trim', explode( ',', $post_type_option ) ) : array( 'post' );

			// 公開ステータス（通常の関連リンクではオプションに従う）
			$publish_status = Cuerda_Options_Helper::opt( 'cuerda_total_post_status', array( 'publish' ) );
		if ( empty( $publish_status ) ) {
			$publish_status = array( 'publish' );
		}

			// 除外タグ
			$not_tag_raw = Cuerda_Options_Helper::str( 'cuerda_' . $isp . '_rel__not_tag', '' );
			$tag__not_in = array_values(
				array_filter(
					array_map(
						'absint',
						array_filter(
							array_map( 'trim', explode( ',', $not_tag_raw ) ),
							'strlen'
						)
					)
				)
			);

		// URL 置換
		$rel_urlpass = Cuerda_Options_Helper::str( 'cuerda_total_rel_urlpass', '' );

		// snf: 広告代替出力フラグ
		$snf_ad = Cuerda_Options_Helper::int( 'cuerda_snf_rel_ad', 0 );

		// 配信元名称（snf advertiser に使用）
		$channel_title = Cuerda_Options_Helper::str( 'cuerda_' . $isp . '_title', '' );
		if ( $channel_title === '' ) {
			$channel_title = Cuerda_Options_Helper::str( 'name' );
		}

		// 対象タクソノミー（タグ or カテゴリ）
		$tag_ids = array();
		$cat_ids = array();

		$post_tags = get_the_tags( $post->ID );
		$post_tags = is_array( $post_tags ) ? $post_tags : array();

		$post_cats = get_the_category( $post->ID );
		if ( is_wp_error( $post_cats ) || ! is_array( $post_cats ) ) {
			$post_cats = array();
		}

		/*
		 * 関連リンク候補は、まず同一タグまたは同一カテゴリの記事から取得する。
		 * - prefer_tag = 1 の場合: tag → category
		 * - それ以外          : category → tag
		 * 対象投稿にタグ・カテゴリのいずれも存在しない場合は、
		 * 同一 post type の公開記事から取得する。
		 */
		if ( 1 === $prefer_tag ) {
			if ( ! empty( $post_tags ) ) {
				foreach ( $post_tags as $t ) {
					if ( isset( $t->term_id ) ) {
						$tag_ids[] = (int) $t->term_id;
					}
				}
			}

			if ( empty( $tag_ids ) && ! empty( $post_cats ) ) {
				foreach ( $post_cats as $c ) {
					if ( isset( $c->term_id ) ) {
						$cat_ids[] = (int) $c->term_id;
					}
				}
			}
		} else {
			if ( ! empty( $post_cats ) ) {
				foreach ( $post_cats as $c ) {
					if ( isset( $c->term_id ) ) {
						$cat_ids[] = (int) $c->term_id;
					}
				}
			}

			if ( empty( $cat_ids ) && ! empty( $post_tags ) ) {
				foreach ( $post_tags as $t ) {
					if ( isset( $t->term_id ) ) {
						$tag_ids[] = (int) $t->term_id;
					}
				}
			}
		}

		// クエリ引数（第1パス：タグ／カテゴリベース候補IDを取得。post__not_in は使わない）
		$base = array(
			'post_type'              => $post_types,
			'post_status'            => $publish_status,
			'posts_per_page'         => max( (int) $rel_count + 1, 1 ), // 自分を除外しても足りるよう +1
			'ignore_sticky_posts'    => true,
			'has_password'           => false,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'fields'                 => 'ids', // ID のみにして軽量化
		);

		if ( ! empty( $tag_ids ) ) {
			$base['tag__in'] = $tag_ids;
		}
		if ( ! empty( $cat_ids ) ) {
			$base['category__in'] = $cat_ids;
		}
		if ( ! empty( $tag__not_in ) ) {
			$base['tag__not_in'] = $tag__not_in;
		}

		$candidate_ids = array();

		if ( ! empty( $tag_ids ) || ! empty( $cat_ids ) ) {
			// 第1パス：同一タグ／同一カテゴリ
			$candidate_ids = get_posts( $base ); // ID配列
		} else {
			// fallback：taxonomy が得られない場合は同一 post type の公開記事
			$current_post_type = get_post_type( $post );

			if ( is_string( $current_post_type ) && '' !== $current_post_type ) {
				$fallback_args = array(
					'post_type'              => $current_post_type,
					'post_status'            => 'publish',
					'posts_per_page'         => max( (int) $rel_count + 1, 1 ),
					'ignore_sticky_posts'    => true,
					'has_password'           => false,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'update_post_meta_cache' => false,
					'fields'                 => 'ids',
				);

				if ( ! empty( $tag__not_in ) ) {
					$fallback_args['tag__not_in'] = $tag__not_in;
				}

				$candidate_ids = get_posts( $fallback_args ); // ID配列
			}
		}

		// PHP側で「自分自身」を除外
		$self_id       = (int) $post->ID;
		$candidate_ids = array_values(
			array_filter(
				array_map( 'intval', (array) $candidate_ids ),
				static function ( $id ) use ( $self_id ) {
					return $id !== $self_id;
				}
			)
		);

		// 上限件数に調整（最大 rel_count 件）
		$candidate_ids = array_slice( $candidate_ids, 0, (int) $rel_count );

		$format = $rel_cfg['format'] ?? 'generic';

		/*
		* ============================================================
		* LNR 専用ロジック：
		*   - cuerda_lnr_rel_newpost_count が空 → これまで通り candidate_ids のみ
		*   - 1〜5 → 先頭: candidate_ids から normal 部、末尾: サイト全体から新着部
		*   - 出力は ID 配列の順番どおりに foreach で行うので、「通常 → 新着」が必ず保証される
		* ============================================================
		*/
		if ( 'lnr' === $format ) {
			$lnr_new_count = Cuerda_Options_Helper::int( 'cuerda_lnr_rel_newpost_count', 0 );

			$final_ids = array();

			if ( $lnr_new_count <= 0 ) {
				// オプション未設定 or 0 以下 → 従来どおりカテゴリ／タグベースのみ
				$final_ids = $candidate_ids;
			} else {
				// 1〜5 にクリップし、かつ rel_count を超えないようにする
				$lnr_new_count = max( 1, min( 5, (int) $lnr_new_count, (int) $rel_count ) );

				// 通常リンクに割り当てる本数
				$normal_max = max( (int) $rel_count - $lnr_new_count, 0 );

				$normal_ids = array();
				if ( $normal_max > 0 && ! empty( $candidate_ids ) ) {
					$normal_ids = array_slice( $candidate_ids, 0, $normal_max );
				}

				// 新着抽出時に除外する ID（自記事＋通常リンク）
				$exclude_ids   = $normal_ids;
				$exclude_ids[] = $self_id;
				$exclude_ids   = array_values( array_unique( array_map( 'intval', $exclude_ids ) ) );

				$new_ids = array();

				if ( $lnr_new_count > 0 ) {
					// 除外対象（自記事＋通常リンク）を考慮して少し多めに取得しておく
					$posts_per_page = max(
						$lnr_new_count + count( $exclude_ids ),
						$lnr_new_count
					);

					$new_posts_args = array(
						'post_type'              => $post_types,
						'post_status'            => 'publish', // 新着は常に publish のみ
						'posts_per_page'         => $posts_per_page,
						'ignore_sticky_posts'    => true,
						'has_password'           => false,
						'orderby'                => 'date',
						'order'                  => 'DESC',
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
						'update_post_meta_cache' => false,
						'fields'                 => 'ids',
						// ※ post__not_in は使わず、PHP 側で除外
					);

					if ( ! empty( $tag__not_in ) ) {
						$new_posts_args['tag__not_in'] = $tag__not_in;
					}

					$raw_ids = get_posts( $new_posts_args );

					// 除外リストをルックアップテーブル化
					$exclude_lookup = array();
					foreach ( $exclude_ids as $ex_id ) {
						$ex_id = (int) $ex_id;
						if ( $ex_id > 0 ) {
							$exclude_lookup[ $ex_id ] = true;
						}
					}

					$new_ids = array();

					foreach ( (array) $raw_ids as $maybe_id ) {
						$maybe_id = (int) $maybe_id;
						if ( $maybe_id <= 0 ) {
							continue;
						}
						if ( isset( $exclude_lookup[ $maybe_id ] ) ) {
							continue; // 自記事 or 通常リンクに使ったものはスキップ
						}

						$new_ids[] = $maybe_id;

						// 指定件数に達したら終了
						if ( count( $new_ids ) >= $lnr_new_count ) {
							break;
						}
					}

					// 念のためクリップ
					$new_ids = array_slice( $new_ids, 0, $lnr_new_count );
				}

				// 「通常 → 新着」の順番で ID を結合
				$final_ids = array_merge( $normal_ids, $new_ids );

				// 念のため最終的にも rel_count を超えないようにクリップ
				$final_ids = array_slice( $final_ids, 0, (int) $rel_count );
			}

			// 1件もなければ何も出力しない
			if ( empty( $final_ids ) ) {
				return;
			}

			// ★ WP_Query を使わず、ID 配列の順にそのまま出力することで
			// 「通常リンク → 新着投稿」の順序を確実に保証する
			foreach ( $final_ids as $rel_id ) {
				$rel_id = (int) $rel_id;
				if ( $rel_id <= 0 ) {
					continue;
				}

				$title = get_the_title( $rel_id );
				if ( '' === $title ) {
					continue;
				}

				$url = $build_item_url( $rel_id, $rel_urlpass );

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "<oa:reflink>\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab4 . '<oa:refTitle><![CDATA[' . cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) . "]]></oa:refTitle>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab4 . '<oa:refUrl>' . esc_url( $url ) . "</oa:refUrl>\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "</oa:reflink>\n";
			}

			return;
		}

		/*
		* ここから先は「LNR 以外」の ISP 用：従来どおり WP_Query で共通処理
		*/

		// 候補が無ければ関連コンテナは出さない
		if ( empty( $candidate_ids ) ) {
			return;
		}

		// 第2パス：本体取得（順序は第1パスの順を維持）
		$rel_query_args = array(
			'post_type'              => $post_types,
			'post_status'            => $publish_status,
			'posts_per_page'         => count( $candidate_ids ),
			'ignore_sticky_posts'    => true,
			'has_password'           => false,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			'post__in'               => $candidate_ids,
			'orderby'                => 'post__in',
		);
		if ( ! empty( $tag__not_in ) ) {
			$rel_query_args['tag__not_in'] = $tag__not_in;
		}

		$rel_query = new WP_Query( $rel_query_args );

		if ( ! ( $rel_query instanceof WP_Query ) || ! $rel_query->have_posts() ) {
			return;
		}

		if ( ! ( $rel_query instanceof WP_Query ) || ! $rel_query->have_posts() ) {
			return;
		}

		// ISP ごとの出力（format で選択）
		switch ( $format ) {

			case 'goo': // <smp:relation><smp:caption/><smp:url/></smp:relation>
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . "<smp:relation>\n";
					echo $tab4 . '<smp:caption><![CDATA[' . cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) . "]]></smp:caption>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . '<smp:url>' . esc_url( $url ) . "</smp:url>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . "</smp:relation>\n";
				}
				wp_reset_postdata();
				return;

			case 'gnf': // <gnf:relatedLink title="" link="" [thumbnail=""] />
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . '<gnf:relatedLink title="' . esc_attr( wp_strip_all_tags( $title ) ) . '" link="' . esc_url( $url ) . '"';

					$thumb = get_the_post_thumbnail_url( get_the_ID(), 'thumbnail' );
					if ( $thumb ) {
						echo ' thumbnail="' . esc_url( $thumb ) . '"';
					}
					echo " />\n";
				}
				wp_reset_postdata();
				return;

			case 'snf_ad': // <snf:advertisement><snf:sponsoredLink ... /></snf:advertisement>
				if ( 1 !== $snf_ad ) {
					wp_reset_postdata();
					return;
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "<snf:advertisement>\n";
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . '<snf:sponsoredLink link="' . esc_url( $url ) . '"';

					$thumb = get_the_post_thumbnail_url( get_the_ID(), 'thumbnail' );
					if ( $thumb ) {
						echo ' thumbnail="' . esc_url( $thumb ) . '"';
					}
					echo ' title="' . esc_attr( wp_strip_all_tags( $title ) ) . '"';
					echo ' advertiser="' . esc_attr( $channel_title ) . '"';
					echo " />\n";
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "</snf:advertisement>\n";
				wp_reset_postdata();
				return;

			case 'dcm': // <relatedLink title="" link="" [thumbnail=""] />
			case 'spb': // <relatedLink title="" url="" />
				$is_dcm = ( 'dcm' === $format );
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . '<relatedLink title="' . esc_attr( wp_strip_all_tags( $title ) ) . '" ' . ( $is_dcm ? 'link="' : 'url="' ) . esc_url( $url ) . '"';

					if ( $is_dcm ) {
						$thumb = get_the_post_thumbnail_url( get_the_ID(), 'thumbnail' );
						if ( $thumb ) {
							echo ' thumbnail="' . esc_url( $thumb ) . '"';
						}
					}
					echo " />\n";
				}
				wp_reset_postdata();
				return;

			case 'ldn': // <ldnfeed:rel><ldnfeed:rel_subject/><ldnfeed:rel_link/></ldnfeed:rel>
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . "<ldnfeed:rel>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . '<ldnfeed:rel_subject><![CDATA[' . cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) . "]]></ldnfeed:rel_subject>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . '<ldnfeed:rel_link>' . esc_url( $url ) . "</ldnfeed:rel_link>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . "</ldnfeed:rel>\n";
				}
				wp_reset_postdata();
				return;

			case 'isn': // <relatedLinks><relatedLink><title/><url/></relatedLink>...</relatedLinks>
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "<relatedLinks>\n";
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . "<relatedLink>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab5 . '<title><![CDATA[' . cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) . "]]></title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab5 . '<url>' . esc_url( $url ) . "</url>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . "</relatedLink>\n";
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "</relatedLinks>\n";
				wp_reset_postdata();
				return;

			case 'yjt': // <yj:related><yj:link yj:url="">CDATA(title)</yj:link>...</yj:related>
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "<yj:related>\n";
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					echo $tab4 . '<yj:link yj:url="' . esc_url( $url ) . '"><![CDATA[' . cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) . ']]></yj:link>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo $tab3 . "</yj:related>\n";
				wp_reset_postdata();
				return;

			case 'trl': // <trill:relatedItem><trill:title/><trill:link/></trill:relatedItem>
				while ( $rel_query->have_posts() ) {
					$rel_query->the_post();
					$title = (string) get_the_title();
					$url   = $build_item_url( get_the_ID(), $rel_urlpass );

					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . "<trill:relatedItem>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . '<trill:title><![CDATA[' . cuerda_xml_cdata( wp_strip_all_tags( (string) $title ) ) . "]]></trill:title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab4 . '<trill:link>' . esc_url( $url ) . "</trill:link>\n";
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
					echo $tab3 . "</trill:relatedItem>\n";
				}
				wp_reset_postdata();
				return;

			default:
				// 何もしない
				wp_reset_postdata();
				return;
		}
	}

		/**
		 * Render static SNF advertisement elements.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @param array   $ctx Rendering context such as tab strings.
		 * @return void
		 */
	public static function render_snf_advertisement_static( $post, $config, $isp, $ctx = array() ) {
		if ( $isp !== 'snf' ) {
			return;
		}

		$ads_cfg = $config['ads'] ?? null;
		if ( empty( $ads_cfg ) || empty( $ads_cfg['static_slots'] ) ) {
			return; // 設定なし
		}

		// rel_ad が 0 のときだけ手動広告を出す（自動は別ロジック）
		$auto_flag_option = $ads_cfg['auto_flag_option'] ?? 'cuerda_snf_rel_ad'; // デフォルト互換
		$rel_ad           = Cuerda_Options_Helper::int( $auto_flag_option, 0 );
		if ( $rel_ad === 1 ) {
			return; // 自動出力モードなので手動は出さない
		}

		// インデント
		$tab3 = $ctx['tab3'] ?? "\t\t\t";
		$tab4 = $ctx['tab4'] ?? "\t\t\t\t";

		// 手動スロットの収集（link と advertiser が必須、title/thumbnail は任意）
		$slots = array();
		foreach ( (array) $ads_cfg['static_slots'] as $slot ) {
			$opt_link       = (string) ( $slot['link'] ?? '' );
			$opt_title      = (string) ( $slot['title'] ?? '' );
			$opt_thumbnail  = (string) ( $slot['thumbnail'] ?? '' );
			$opt_advertiser = (string) ( $slot['advertiser'] ?? '' );

			$link       = trim( Cuerda_Options_Helper::str( $opt_link, '' ) );
			$title      = Cuerda_Options_Helper::str( $opt_title, '' );
			$thumbnail  = trim( Cuerda_Options_Helper::str( $opt_thumbnail, '' ) );
			$advertiser = trim( Cuerda_Options_Helper::str( $opt_advertiser, '' ) );

			// 最低要件：リンクと広告主があること
			if ( $link !== '' && $advertiser !== '' ) {
				$slots[] = array(
					'link'       => $link,
					'title'      => $title,
					'thumbnail'  => $thumbnail,
					'advertiser' => $advertiser,
				);
			}
		}

		if ( empty( $slots ) ) {
			return; // 出力対象なし
		}

		// 出力
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $tab3 . "<snf:advertisement>\n";

		foreach ( $slots as $s ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo $tab4 . '<snf:sponsoredLink link="' . esc_url( $s['link'] ) . '"';

			if ( $s['thumbnail'] !== '' ) {
				echo ' thumbnail="' . esc_url( $s['thumbnail'] ) . '"';
			}
			if ( $s['title'] !== '' ) {
				echo ' title="' . esc_attr( $s['title'] ) . '"';
			}

			echo ' advertiser="' . esc_attr( $s['advertiser'] ) . "\" />\n";
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $tab3 . "</snf:advertisement>\n";
	}

		/**
		 * Backward-compatible wrapper for content rendering.
		 *
		 * @param WP_Post $post Post object.
		 * @param array   $config Feed configuration.
		 * @param string  $isp Target ISP key.
		 * @param array   $ctx Rendering context.
		 * @return string
		 */
	protected static function render_content( $post, $config, $isp, $ctx = array() ) {

		// ステータスゲート
		$status  = get_post_status( $post );
		$allowed = isset( $config['content']['statuses'] )
		? (array) $config['content']['statuses']
		: array( 'publish' ); // デフォルト保険

		// 厳格比較で判定
		if ( ! in_array( (string) $status, array_map( 'strval', $allowed ), true ) ) {
			return ''; // 許可されないステータス → 本文は出さない
		}

		/*
		* Instagram 公式埋め込みタグが wpautop/the_content によって崩れないよう、
		* 必要な場合のみ the_content フィルタの先頭（wpautop より前）で退避します。
		*
		* - lnr は仕様上、公式埋め込みが必須のため常に保護
		* - その他 ISP は content-config.php の embed 設定で instagram が有効な場合のみ保護
		*/
		$added_filter = false;
		if ( self::should_add_the_content_preserve_filter( $post, $isp ) ) {
			self::$content_filter_ctx = array(
				'isp'         => (string) $isp,
				'content_cfg' => self::get_content_config_for_filter( $isp ),
			);

			// wpautop (通常 priority 10) より前に動かす
			add_filter( 'the_content', array( __CLASS__, 'filter_the_content_preserve_social_embeds' ), 8 );
			$added_filter = true;
		}

		try {
			$callable = apply_filters( 'cuerda/content_renderer_callable', null, $post, $config, $isp );

			if ( is_callable( $callable ) ) {
				return call_user_func( $callable, $post, $config, $isp, $ctx );
			}

			return Cuerda_Content_Renderer::render( $post, $config, $isp, $ctx );
		} finally {
			if ( $added_filter ) {
				remove_filter( 'the_content', array( __CLASS__, 'filter_the_content_preserve_social_embeds' ), 8 );
				self::$content_filter_ctx = array();
			}
		}
	}

		/**
		 * Temporary context used while running the_content.
		 *
		 * @var array<string,mixed>
		 */
	private static $content_filter_ctx = array();

		/**
		 * Preserve social embeds before wpautop runs.
		 *
		 * @param string $content The content.
		 * @return string
		 */
	public static function filter_the_content_preserve_social_embeds( $content ) {
		if ( ! is_string( $content ) || empty( self::$content_filter_ctx['isp'] ) ) {
			return $content;
		}
		if ( ! class_exists( 'Cuerda_Content_Processor' ) ) {
			return $content;
		}

		$isp         = (string) self::$content_filter_ctx['isp'];
		$content_cfg = ( isset( self::$content_filter_ctx['content_cfg'] ) && is_array( self::$content_filter_ctx['content_cfg'] ) )
			? self::$content_filter_ctx['content_cfg']
			: array();

		return Cuerda_Content_Processor::preserve_social_embeds( $content, $isp, $content_cfg );
	}

		/**
		 * Determine whether the preserve filter should be added before wpautop.
		 *
		 * @param WP_Post $post Post object.
		 * @param string  $isp  ISP key.
		 * @return bool
		 */
	protected static function should_add_the_content_preserve_filter( $post, $isp ) {
		$isp = sanitize_key( (string) $isp );

		// 埋め込み候補が無ければ何もしない（不要な filter の付替えを避ける）
		$raw = isset( $post->post_content ) ? (string) $post->post_content : '';
		if ( false === stripos( $raw, 'instagram-media' ) ) {
			return false;
		}

		// lnr は仕様上、公式埋め込みが必須のため常に保護する
		if ( 'lnr' === $isp ) {
			return true;
		}

		// その他 ISP は content-config.php 側で instagram が有効な場合のみ
		$content_cfg = self::get_content_config_for_filter( $isp );
		$embed_cfg   = ( isset( $content_cfg['embed'] ) && is_array( $content_cfg['embed'] ) ) ? $content_cfg['embed'] : array();
		$enabled     = ! empty( $embed_cfg['enabled'] );
		$providers   = ( isset( $embed_cfg['providers'] ) && is_array( $embed_cfg['providers'] ) ) ? $embed_cfg['providers'] : array();

		return ( $enabled && ! empty( $providers['instagram'] ) );
	}

		/**
		 * Get ISP-specific content-config.php settings when available.
		 *
		 * @param string $isp ISP key.
		 * @return array
		 */
	protected static function get_content_config_for_filter( $isp ) {
		static $cache = array();

		$key = sanitize_key( (string) $isp );
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		// 既存のヘルパー/クラスがあればそれを優先
		if ( function_exists( 'cuerda_get_content_config' ) ) {
			$cfg = cuerda_get_content_config( $key );
			if ( is_array( $cfg ) ) {
				$cache[ $key ] = $cfg;
				return $cache[ $key ];
			}
		}

		if ( class_exists( 'Cuerda_Content_Config' ) && method_exists( 'Cuerda_Content_Config', 'get' ) ) {
			$cfg = Cuerda_Content_Config::get( $key );
			if ( is_array( $cfg ) ) {
				$cache[ $key ] = $cfg;
				return $cache[ $key ];
			}
		}

		// 直接ファイルを読む（return 配列の形式を想定）
		$file = plugin_dir_path( __FILE__ ) . 'content/content-config.php';
		if ( file_exists( $file ) ) {
			$all = require $file;
			if ( is_array( $all ) ) {
				if ( isset( $all[ $key ] ) && is_array( $all[ $key ] ) ) {
					$cache[ $key ] = $all[ $key ];
					return $cache[ $key ];
				}
				if ( isset( $all['default'] ) && is_array( $all['default'] ) ) {
					$cache[ $key ] = $all['default'];
					return $cache[ $key ];
				}
			}
		}

		$cache[ $key ] = array();
		return $cache[ $key ];
	}
}
