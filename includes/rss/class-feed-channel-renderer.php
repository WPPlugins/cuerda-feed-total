<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RSS チャンネル要素を描画する.
 */
class Cuerda_Feed_Channel_Renderer {

	/**
	 * チャンネル要素全体を描画する.
	 *
	 * @param string $isp 配信先 ISP キー.
	 * @param array  $config 描画設定.
	 * @return void
	 */
	public static function render( $isp, $config ) {
		echo "\t<channel>\n";

		$title_option_key = "cuerda_{$isp}_title";
		$title            = Cuerda_Options_Helper::opt( $title_option_key, '' );
		if ( empty( $title ) ) {
			$title = get_bloginfo( 'name' );
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "\t\t<title><![CDATA[" . $title . "]]></title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()

		$link_url = Cuerda_Options_Helper::opt( 'cuerda_total_link_override', '' );
		if ( empty( $link_url ) ) {
			$link_url = home_url( '/' );
		}
		echo "\t\t<link>" . esc_url( $link_url ) . "</link>\n";

		// description（Ver3 の挙動を踏襲：ISPごとの上書き可、ynf だけは出力しない）
		if ( ! empty( $config['include_description'] ) && strtolower( (string) $isp ) !== 'ynf' ) {
			$desc_option_key = "cuerda_{$isp}_blogdescription";
			$desc_override   = Cuerda_Options_Helper::opt( $desc_option_key, '' );
			$description     = ( $desc_override !== '' ) ? $desc_override : get_bloginfo( 'description' );

			// 値はエスケし、タグは CDATA で包む
			echo "\t\t<description><![CDATA[" . cuerda_xml_cdata( wp_strip_all_tags( (string) $description ) ) . "]]></description>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()

		}

		if ( ! empty( $config['include_language'] ) ) {
			echo "\t\t<language>" . esc_html( get_bloginfo( 'language' ) ) . "</language>\n";
		}

		if ( ! empty( $config['include_copyright'] ) ) {
			$copyright = Cuerda_Options_Helper::opt( 'cuerda_' . strtolower( $isp ) . '_copyright', '' );
			if ( $copyright ) {
				echo "\t\t<copyright><![CDATA[" . cuerda_xml_cdata( wp_strip_all_tags( (string) $copyright ) ) . "]]></copyright>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()

			}
		}

		// pubDate / lastBuildDate
		$date_element = $config['date_element'] ?? null; // 'pubDate' | 'lastBuildDate' | 'none'
		if ( ! in_array( $date_element, array( 'pubDate', 'lastBuildDate' ), true ) ) {
			// 出力しない指定
		} else {
			// 対象 post_type（オプション → 配列化・正規化）
			$post_type_raw = Cuerda_Options_Helper::opt( 'cuerda_total_post_type', 'post' );
			if ( is_array( $post_type_raw ) ) {
				$post_types = array_values( array_filter( array_map( 'strval', $post_type_raw ) ) );
			} else {
				$post_types = array_filter( array_map( 'trim', explode( ',', (string) $post_type_raw ) ) );
			}
			if ( empty( $post_types ) ) {
				$post_types = array( 'post' ); }
			$post_types = array_map( 'sanitize_key', $post_types );

			// 条件：post_status=publish AND post_type IN (...)
			$max_ts = self::get_channel_max_timestamp( $post_types );

			// フォールバック方針（config で制御）
			$fallback = $config['date_fallback'] ?? 'site'; // 'omit' | 'now' | 'site'
			if ( $max_ts <= 0 ) {
				if ( $fallback === 'omit' ) {
					$max_ts = 0;
				} elseif ( $fallback === 'now' ) {
					$max_ts = time();
				} else { // 'site'
					// サイト全体の「最終更新（GMT）」をフォールバックに
					$last_gmt_mysql = get_lastpostmodified( 'gmt' );
					$max_ts         = $last_gmt_mysql ? (int) mysql2date( 'U', $last_gmt_mysql, true ) : time();
				}
			}

			if ( $max_ts > 0 || $fallback !== 'omit' ) {
				$tz        = self::resolve_timezone( $config ); // DateTimeZone を返す想定（既存）
				$formatted = ( new DateTimeImmutable( '@' . $max_ts ) )
					->setTimezone( $tz )
					->format( DATE_RFC2822 );

				if ( $date_element === 'pubDate' ) {
					echo "\t\t<pubDate>" . esc_html( $formatted ) . "</pubDate>\n";
				} else {
					echo "\t\t<lastBuildDate>" . esc_html( $formatted ) . "</lastBuildDate>\n";
				}
			}
		}

		// ttl
		if ( ! empty( $config['include_ttl'] ) ) {
			$key = 'cuerda_' . strtolower( $isp ) . '_ttl';
			$ttl = cuerda_get_option_with_default( $key, $isp, 'ttl_default_value' );
			if ( $ttl ) {
				echo "\t\t<ttl>" . esc_html( $ttl ) . "</ttl>\n";
			}
		}

		// logo / darkmodelogo / wide_logo
		self::render_logo( $isp, $config );

		// <item> 出力
		if ( ! empty( $config['include_items'] ) ) {
			$combine_items = ! empty( $config['delete']['minimal'] );
			$query         = Cuerda_Feed_Query_Builder::build( $isp, array(), $combine_items );
			if ( $query->have_posts() || $combine_items ) {
				Cuerda_Feed_Item_Renderer::render( $query, $config, $isp );
				wp_reset_postdata();
			}
		}

		echo "\n\t</channel>\n";
		echo "</rss>\n";
	}

	/**
	 * 指定 post_type 群・publish の投稿を対象に、
	 * - MAX(post_date_gmt)
	 * - MAX(post_modified_gmt)
	 * のうち大きい方の GMT UNIX タイムスタンプを返す。
	 *
	 * @param string[] $post_types 対象の post_type 一覧.
	 * @return int GMT UNIX timestamp（なければ 0）
	 */
	private static function get_channel_max_timestamp( array $post_types ) {
		global $wpdb;

		$post_types = array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
		if ( empty( $post_types ) ) {
			return 0;
		}

		// --- キャッシュ ---
		$cache_group = 'cuerda-feed-total';
		$cache_key   = 'max_ts_public_' . md5( implode( '|', $post_types ) );
		$cached      = wp_cache_get( $cache_key, $cache_group );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		$params = array_merge( array( 'publish' ), $post_types );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"
				SELECT
					MAX(CASE WHEN p.post_date_gmt <> '0000-00-00 00:00:00' THEN p.post_date_gmt END) AS max_date_gmt,
					MAX(CASE WHEN p.post_modified_gmt <> '0000-00-00 00:00:00' THEN p.post_modified_gmt END) AS max_mod_gmt
				FROM {$wpdb->posts} AS p
				WHERE p.post_status = %s
				  AND p.post_password = ''
				  AND p.post_type IN (" . implode( ', ', array_fill( 0, count( $post_types ), '%s' ) ) . ')
				',
				$params
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

		if ( ! is_array( $row ) ) {
			$ttl = (int) apply_filters( 'cuerda_feed_channel_max_ts_cache_ttl', 60, $post_types );
			wp_cache_set( $cache_key, 0, $cache_group, $ttl );
			return 0;
		}

		$max_date = ! empty( $row['max_date_gmt'] ) ? (int) mysql2date( 'U', $row['max_date_gmt'], true ) : 0;
		$max_mod  = ! empty( $row['max_mod_gmt'] ) ? (int) mysql2date( 'U', $row['max_mod_gmt'], true ) : 0;
		$max_ts   = max( $max_date, $max_mod, 0 );

		// --- キャッシュ保存 (デフォルト60秒) ---
		$ttl = (int) apply_filters( 'cuerda_feed_channel_max_ts_cache_ttl', 60, $post_types );
		wp_cache_set( $cache_key, $max_ts, $cache_group, $ttl );

		return $max_ts;
	}

	/**
	 * チャンネル日付出力用のタイムゾーンを解決する.
	 *
	 * @param array $config 描画設定.
	 * @return DateTimeZone
	 */
	private static function resolve_timezone( array $config ): DateTimeZone {
		$tz_spec = $config['timezone'] ?? 'site';

		if ( $tz_spec === 'site' ) {
			return wp_timezone(); // WP管理画面のタイムゾーン設定
		}
		if ( $tz_spec === 'UTC' ) {
			return new DateTimeZone( 'UTC' );
		}
		if ( $tz_spec === 'JST' ) {
			return new DateTimeZone( 'Asia/Tokyo' );
		}

		// IANA形式 (例: "Europe/London") が来た場合
		try {
			return new DateTimeZone( $tz_spec );
		} catch ( \Exception $e ) {
			return wp_timezone(); // フォールバック
		}
	}

	/**
	 * チャンネル用ロゴ要素を描画する.
	 *
	 * @param string $isp 配信先 ISP キー.
	 * @param array  $config 描画設定.
	 * @return void
	 */
	private static function render_logo( $isp, $config ) {
		$prefix = 'cuerda_' . strtolower( $isp );

		// -----------------------
		// 1) 通常ロゴ (snf:logo 等)
		// -----------------------
		if ( ! empty( $config['include_logo'] ) && ! empty( $config['logo_element'] ) ) {
			$url = get_option( $prefix . '_logo', '' );
			if ( $url ) {
				$logo_conf = $config['logo_element'];

				// タグ名 (デフォルトは isp=snf の場合 snf:logo)
				$tag = $logo_conf['tag'] ?? ( ( $isp === 'snf' ) ? 'snf:logo' : 'logo' );

				// タグ名バリデーション (QName: prefix:local OK)
				if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_.-]*(?::[A-Za-z_][A-Za-z0-9_.-]*)?$/', $tag ) ) {
					$tag = 'logo';
				}

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\t\t<{$tag}>\n";
				echo "\t\t\t<url>" . esc_url( $url ) . "</url>\n";

				if ( ! empty( $logo_conf['wrap_children']['title'] ) ) {
					echo "\t\t\t<title><![CDATA[" . cuerda_xml_cdata( (string) get_bloginfo( 'name' ) ) . "]]></title>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				}
				if ( ! empty( $logo_conf['wrap_children']['link'] ) ) {
					echo "\t\t\t<link>" . esc_url( home_url( '/' ) ) . "</link>\n";
				}

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\t\t</{$tag}>\n";
			}
		}

		// -----------------------
		// 2) ダークモードロゴ
		// -----------------------
		if ( ! empty( $config['include_darkmodelogo'] ) ) {
			$dark = get_option( $prefix . '_darkmodelogo', '' );
			if ( $dark ) {
				$dark_conf = $config['darkmode_logo_element'] ?? array();

				// タグ名 (デフォルトは isp=snf の場合 snf:darkModelogo)
				$dark_tag = $dark_conf['tag'] ?? ( ( $isp === 'snf' ) ? 'snf:darkModelogo' : 'darkmodelogo' );

				if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_.-]*(?::[A-Za-z_][A-Za-z0-9_.-]*)?$/', $dark_tag ) ) {
					$dark_tag = ( $isp === 'snf' ) ? 'snf:darkModelogo' : 'darkmodelogo';
				}

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\t\t<{$dark_tag}>\n";
				echo "\t\t\t<url>" . esc_url( $dark ) . "</url>\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo "\t\t</{$dark_tag}>\n";
			}
		}

		// -----------------------
		// 3) ワイドロゴ (gnf 用)
		// -----------------------
		if ( ! empty( $config['include_widelogo'] ) ) {
			$wide = get_option( $prefix . '_wide_logo', '' );
			if ( $wide ) {
				echo "\t\t<gnf:wide_image_link>" . esc_url( $wide ) . "</gnf:wide_image_link>\n";
			}
		}
	}
}
