<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }
/**
 * YNF (Yahoo! News Standard Format) generator
 * - Headline/SubHeadline/Summary
 * - Management times in GMT (escaped)
 * - TitleImage hardened (https, ext, dimensions)
 * - RelatedLink finalization (photo first, counts)
 * - Post Ctrl exclude support
 * - RevisionId tracking
 */
class Cuerda_Feed_Generator_YNF {
	/**
	 * Build the opt-in Article once for preview or distribution.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $context Revision and naming context.
	 * @return array
	 */
	public static function build_multi_article( $post_id, array $context ) {
		if ( ! class_exists( 'Cuerda_YNF_Article' ) ) {
			require_once dirname( __DIR__ ) . '/ynf/class-ynf-article.php';
		}
		$html = self::ynf_body_source_html( $post_id );
		if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_regex_delete_only' ) ) ) {
			$html = Cuerda_Content_Processor::apply_regex_delete_only( $html, 'ynf' );
		}
		$plain = static function ( $part ) {
			$body = self::html_to_plain_text( $part );
			$body = self::ynf_apply_sentence_delete( $body );
			return self::ynf_remove_tab_only_lines( $body );
		};
		return Cuerda_YNF_Article::build( $post_id, $html, $context, $plain );
	}
	/**
	 * Target ISP key.
	 *
	 * @var string
	 */
	protected $isp;

	/**
	 * Feed configuration.
	 *
	 * @var array
	 */
	protected $config;

	/**
	 * Initialize the YNF feed generator.
	 *
	 * @param string $isp Target ISP key.
	 * @param array  $config Feed configuration.
	 * @return void
	 */
	public function __construct( $isp, $config ) {
		$this->isp    = sanitize_key( (string) $isp );
		$this->config = is_array( $config ) ? $config : array();
	}

	/**
	 * Generate the YNF feed output.
	 *
	 * @return void
	 */
	public function generate() {
		$buffer_level = ob_get_level();

		// ---- MediaId ----
		$media_id_raw = (string) get_option( 'cuerda_ynf_id', '' );
		if ( $media_id_raw === '' ) {
			header( 'Content-Type: text/plain; charset=UTF-8' );
			printf(
				/* translators: %s: option key name (e.g., cuerda_ynf_id) */
				esc_html__( 'Please set the option "%s" (Yahoo! News Media ID) to preview YNF.', 'cuerda-feed-total' ),
				'cuerda_ynf_id'
			);
			return;
		}
		$media_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $media_id_raw );
		if ( $media_id === '' ) {
			$media_id = 'cuerda'; }

		if ( ! class_exists( 'Cuerda_Feed_Query_Builder' ) ) {
			require_once __DIR__ . '/class-feed-query-builder.php';
		}
		$q = \Cuerda_Feed_Query_Builder::build( $this->isp );
		$public_post = $q ? Cuerda_Feed_Public_Post::advance( $q ) : null;

		header( 'Content-Type: application/xml; charset=UTF-8' );
		ob_start();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML declaration
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

		if ( ! $public_post ) {
			// 空フィード
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo '<YJNewsFeed Version="1.0">' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '<Identification>' . "\n";
			echo "\t\t" . '<MediaId>' . esc_html( $media_id ) . '</MediaId>' . "\n";
			echo "\t\t" . '<DateId>' . esc_html( current_time( 'Ymd' ) ) . '</DateId>' . "\n";
			echo "\t\t" . '<NewsItemId>00000000</NewsItemId>' . "\n";
			echo "\t\t" . '<RevisionId>1</RevisionId>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '</Identification>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo '</YJNewsFeed>' . "\n";
			return;
		}

		$post_id = $public_post->ID;

		// ---- Post Ctrl: YNF 除外（_cuerda_post_exclude_ynf=1） ----
		if ( self::ynf_is_excluded( $post_id ) ) {
			// self::ynf_mark_deleted_if_published( $post_id );
			// 空フィードを返す
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo '<YJNewsFeed Version="1.0">' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '<Identification>' . "\n";
			echo "\t\t" . '<MediaId>' . esc_html( $media_id ) . '</MediaId>' . "\n";
			echo "\t\t" . '<DateId>' . esc_html( current_time( 'Ymd' ) ) . '</DateId>' . "\n";
			echo "\t\t" . '<NewsItemId>00000000</NewsItemId>' . "\n";
			echo "\t\t" . '<RevisionId>1</RevisionId>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '</Identification>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo '</YJNewsFeed>' . "\n";
			wp_reset_postdata();
			return;
		}

		// ---- Identification ----
		// DateId: 初回入稿日(YYYYMMDD)で固定。Publisher から args['date_id'] が渡されればそれを優先。
		$date_id = '';
		if ( isset( $args['date_id'] ) ) {
			$date_id = preg_replace( '/[^0-9]/', '', (string) $args['date_id'] );
		}
		if ( strlen( $date_id ) !== 8 ) {
			$date_id = current_time( 'Ymd' );
		}

		$news_id = str_pad( (string) $post_id, 8, '0', STR_PAD_LEFT );

		ob_start();
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

		$rev_id = isset( $args['rev'] ) ? (int) $args['rev'] : 0;
		if ( $rev_id <= 0 ) {
			$rev_id = method_exists( __CLASS__, 'ynf_touch_revision_and_get_id' )
				? self::ynf_touch_revision_and_get_id( $post_id )
				: 1;
		}

		$is_delete = ! empty( $args['is_delete'] );

		// ---- Management times ----
		// Publisher から渡される固定値を優先:
		// - first_created_ts: 初回入稿時刻（GMT Unix）→ FirstCreated に使用（revに関わらず固定）
		// - sent_ts: 当該 PUT 時刻（GMT Unix）→ ThisRevisionCreated（rev>1）に使用
		$now_gmt = (int) time();

		$first_created_ts = 0;
		if ( isset( $args['first_created_ts'] ) ) {
			$first_created_ts = (int) $args['first_created_ts'];
		}
		if ( $first_created_ts <= 0 ) {
			$first_created_ts = (int) get_post_time( 'U', true, $post_id );
		}
		if ( $first_created_ts > $now_gmt ) {
			$first_created_ts = $now_gmt;
		}

		$sent_ts = 0;
		if ( isset( $args['sent_ts'] ) ) {
			$sent_ts = (int) $args['sent_ts'];
		}
		if ( $sent_ts <= 0 ) {
			$sent_ts = $now_gmt;
		}
		if ( $sent_ts > $now_gmt ) {
			$sent_ts = $now_gmt;
		}

		// サイトのタイムゾーン（例: Asia/Tokyo）での日時文字列へ変換
		if ( function_exists( 'wp_date' ) ) {
			$first_created_local = wp_date( 'Y-m-d\TH:i:s', $first_created_ts );
			$sent_local          = wp_date( 'Y-m-d\TH:i:s', $sent_ts );
		} else {
			$first_created_local = get_date_from_gmt(
				gmdate( 'Y-m-d H:i:s', $first_created_ts ),
				'Y-m-d\TH:i:s'
			);
			$sent_local          = get_date_from_gmt(
				gmdate( 'Y-m-d H:i:s', $sent_ts ),
				'Y-m-d\TH:i:s'
			);
		}

		// 初版（RevisionId=1）の ThisRevisionCreated は FirstCreated と同じ値にする。
		$this_revision_local = ( (int) $rev_id === 1 )
			? $first_created_local
			: $sent_local;

		// ---- Headline / SubHeadline / Summary ----
		$hl_max         = self::ynf_int_option( 'cuerda_ynf_headline_length', 255, 20, 255 );
		$headline       = (string) get_the_title( $post_id );
		$headline_safe  = method_exists( __CLASS__, 'ynf_trim_mb' ) ? self::ynf_trim_mb( $headline, $hl_max ) : $headline;
		$headline_cdata = cuerda_xml_cdata( $headline_safe );
		$sub            = self::ynf_build_subheadline( $post_id, $headline_safe );
		$summary        = self::ynf_build_summary( $post_id );

		// YNF: Summary 出力オプション（0=出力しない, 1=出力する）
		$ynf_output_summary_opt = self::ynf_int_option( 'cuerda_ynf_output_summary', 0, 0, 1 );
		if ( 1 !== $ynf_output_summary_opt ) {
			// オプションが OFF のときは Summary 自体を空にしておく
			$summary = '';
		}

		// ---- Body (plain text in a <p>) ----
		$body = '';
		if ( '1' !== (string) get_option( 'cuerda_ynf_multi_paragraph_images', '0' ) ) {
			$raw_html = self::ynf_body_source_html( $post_id );

			if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_regex_delete_only' ) ) ) {
				$raw_html = Cuerda_Content_Processor::apply_regex_delete_only( $raw_html, 'ynf' );
			}

			$body = method_exists( __CLASS__, 'html_to_plain_text' ) ? self::html_to_plain_text( $raw_html ) : wp_strip_all_tags( $raw_html, false );
			$body = self::ynf_apply_sentence_delete( $body );
			$body = self::ynf_remove_tab_only_lines( $body );
		}

		// ---- Output ----
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo '<YJNewsFeed Version="1.0">' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '<Identification>' . "\n";
		echo "\t\t" . '<MediaId>' . esc_html( $media_id ) . '</MediaId>' . "\n";
			echo "\t\t" . '<DateId>' . esc_html( $date_id ) . '</DateId>' . "\n";
			echo "\t\t" . '<NewsItemId>' . esc_html( $news_id ) . '</NewsItemId>' . "\n";
			echo "\t\t" . '<RevisionId>' . (int) $rev_id . '</RevisionId>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '</Identification>' . "\n";

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '<Management>' . "\n";
		echo "\t\t" . '<FirstCreated>' . esc_html( $first_created_local ) . '</FirstCreated>' . "\n";
		echo "\t\t" . '<ThisRevisionCreated>' . esc_html( $this_revision_local ) . '</ThisRevisionCreated>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '</Management>' . "\n";

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '<NewsLines>' . "\n";

		// Headline: CDATA 用に事前に cuerda_xml_cdata() で安全化済み
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
		echo "\t\t" . '<Headline><![CDATA[' . $headline_cdata . ']]></Headline>' . "\n";

		$ynf_output_summary_opt = get_option( 'cuerda_ynf_output_summary', '' );
		if ( '1' === (string) $ynf_output_summary_opt && '' !== $summary ) {

			// Summary も CDATA 用に安全化
			$summary_cdata = function_exists( 'cuerda_xml_cdata' ) ? cuerda_xml_cdata( $summary ) : $summary;

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
			echo "\t\t" . '<Summary><![CDATA[' . $summary_cdata . ']]></Summary>' . "\n";
		}

		// Summary は管理画面オプションが ON（'1'）かつ要約が空でない場合のみ出力
		$ynf_output_summary_opt = get_option( 'cuerda_ynf_output_summary', '' );
		if ( '1' === (string) $ynf_output_summary_opt && '' !== $summary ) {
			$summary_cdata = cuerda_xml_cdata( $summary );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA
			echo "\t\t" . '<Summary><![CDATA[' . $summary_cdata . ']]></Summary>' . "\n";
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '</NewsLines>' . "\n";

		// ---- Body component ----
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		if ( ! class_exists( 'Cuerda_YNF_Article' ) ) {
			require_once dirname( __DIR__ ) . '/ynf/class-ynf-article.php';
		}
		if ( Cuerda_YNF_Article::enabled() ) {
			try {
				$article = self::build_multi_article(
					$post_id,
					array(
						'date_id'  => $date_id,
						'news_id'  => $news_id,
						'media_id' => $media_id,
						'rev'      => $rev_id,
					)
				);
			} catch ( Throwable $error ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Delivery validation failure is logged for operators; the response escapes the message below.
				error_log( '[Cuerda YNF] ' . $error->getMessage() );
				while ( ob_get_level() > $buffer_level ) {
					ob_end_clean();
				}
				status_header( 422 );
				header( 'Content-Type: text/plain; charset=UTF-8' );
				echo esc_html( $error->getMessage() );
				wp_reset_postdata();
				return;
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated YNF XML fragment is escaped by its renderer; HTML escaping here would corrupt XML.
			echo Cuerda_YNF_Article::render( $article );
		} else {
			echo "\t" . '<Article>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t\t" . '<Paragraph>' . "\n";
			$body_cdata = cuerda_xml_cdata( $body );
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA
			echo "\t\t\t" . '<Body><![CDATA[' . $body_cdata . ']]></Body>' . "\n";
			if ( method_exists( __CLASS__, 'ynf_output_enclosure' ) ) {
				self::ynf_output_enclosure( $post_id, $media_id, $date_id, $news_id, $rev_id, "\t\t\t" );
			}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t\t" . '</Paragraph>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '</Article>' . "\n";
		}

		// ---- RelatedLink (photo first, counts) ----
		self::ynf_output_related_links( $post_id );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo '</YJNewsFeed>' . "\n";

		wp_reset_postdata();
	}

	/* ======================== Helpers ======================== */

		/**
		 * Get a clamped integer option value.
		 *
		 * @param string   $name Option name.
		 * @param int      $default Default value.
		 * @param int|null $min Minimum allowed value.
		 * @param int|null $max Maximum allowed value.
		 * @return int
		 */
	private static function ynf_int_option( $name, $default, $min = null, $max = null ) {
		$raw = get_option( $name, null );
		$val = ( $raw === '' || $raw === null ) ? $default : (int) $raw;
		if ( $min !== null && $val < $min ) {
			$val = $min; }
		if ( $max !== null && $val > $max ) {
			$val = $max; }
		return $val;
	}

		/**
		 * Check whether the post is excluded for YNF.
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
	private static function ynf_is_excluded( $post_id ) {
		return (int) get_post_meta( $post_id, '_cuerda_post_exclude_ynf', true ) === 1;
	}

		/**
		 * 既出記事なら "削除扱い" を記録（cuerda_revision_status の ynf 部分だけ更新）.
		 *
		 * @param int $post_id Post ID.
		 * @return bool
		 */
	private static function ynf_mark_deleted_if_published( $post_id ) {
		if ( ! function_exists( 'cuerda_get_revision_status_array' ) || ! function_exists( 'cuerda_save_revision_status_array' ) ) {
			return false;
		}
		$isp  = 'ynf';
		$data = cuerda_get_revision_status_array( $post_id );
		if ( ! is_array( $data ) ) {
			$data = array(); }
		if ( empty( $data[ $isp ] ) || ! is_array( $data[ $isp ] ) || (int) ( $data[ $isp ]['status'] ?? 0 ) < 1 ) {
			return false;
		}
		$data[ $isp ]['status']  = 3; // delete
		$data[ $isp ]['updated'] = gmdate( 'Y-m-d H:i:s' );
		cuerda_save_revision_status_array( $post_id, $data );
		return true;
	}

		/**
		 * Get the next revision ID without updating the database.
		 *
		 * @param int $post_id Post ID.
		 * @return int
		 */
	private static function ynf_touch_revision_and_get_id( $post_id ) {
		$rev = 0;

		if ( function_exists( 'cuerda_get_revision_status_array' ) ) {
			$data = cuerda_get_revision_status_array( $post_id );
			$rev  = isset( $data['ynf']['rev'] ) ? (int) $data['ynf']['rev'] : 0;
		} else {
			$rev = (int) get_post_meta( $post_id, '_cuerda_ynf_rev', true );
		}

		$next = $rev + 1;
		return ( $next > 0 ) ? (int) $next : 1;
	}

		/**
		 * Trim multibyte text safely without breaking UTF-8.
		 *
		 * @param string $text Source text.
		 * @param int    $max Maximum length.
		 * @return string
		 */
	private static function ynf_trim_mb( $text, $max ) {
		$text = (string) $text;
		$max  = (int) $max;

		if ( '' === $text || $max <= 0 ) {
			return '';
		}

		// mbstring が使える場合はそれを優先.
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
				return $text;
			}
			$cut = mb_substr( $text, 0, $max, 'UTF-8' );
			$cut = rtrim( $cut, ' ,.;:、。．!！?？「」『』…)' );
			return rtrim( $cut ) . '…';
		}

		// iconv が使える場合はそれを優先（mbstring 不要）.
		if ( function_exists( 'iconv_strlen' ) && function_exists( 'iconv_substr' ) ) {
			$len = iconv_strlen( $text, 'UTF-8' );
			if ( false !== $len && $len <= $max ) {
				return $text;
			}
			$tmp = iconv_substr( $text, 0, $max, 'UTF-8' );
			if ( false !== $tmp ) {
				$cut = (string) $tmp;
				$cut = rtrim( $cut, ' ,.;:、。．!！?？「」『』…)' );
				return rtrim( $cut ) . '…';
			}
		}

		// フォールバック: PCRE の UTF-8 モードで 1 文字ずつ安全に切り詰める.
		if ( preg_match_all( '/./us', $text, $m ) ) {
			if ( isset( $m[0] ) && count( $m[0] ) <= $max ) {
				return $text;
			}
			$cut = isset( $m[0] ) ? implode( '', array_slice( $m[0], 0, $max ) ) : '';
			$cut = rtrim( $cut, ' ,.;:、。．!！?？「」『』…)' );
			return rtrim( $cut ) . '…';
		}

		// 最終手段: UTF-8 境界を壊さずに切る（不正バイトは捨て方向）.
		$len = self::ynf_utf8_strlen_fallback( $text, $max + 1 );
		if ( $len <= $max ) {
			return $text;
		}
		$cut = self::ynf_utf8_substr_fallback( $text, $max );
		$cut = rtrim( $cut, ' ,.;:、。．!！?？「」『』…)' );
		return rtrim( $cut ) . '…';
	}

		/**
		 * UTF-8 の “だいたい文字数” を mbstring 無しで数える（必要なら上限で打ち切り）
		 *
		 * @param string $text Source text.
		 * @param int    $limit 0 の場合は最後まで数える。>0 の場合は limit に達したら打ち切り.
		 * @return int
		 */
	private static function ynf_utf8_strlen_fallback( $text, $limit = 0 ) {
		$s     = (string) $text;
		$bytes = strlen( $s );
		$i     = 0;
		$cnt   = 0;

		while ( $i < $bytes ) {
			if ( $limit > 0 && $cnt >= $limit ) {
				break;
			}

			$b0 = ord( $s[ $i ] );

			// 1 byte (ASCII)
			if ( $b0 <= 0x7F ) {
				$i += 1;
				++$cnt;
				continue;
			}

			// 2 bytes
			if ( $b0 >= 0xC2 && $b0 <= 0xDF && $i + 1 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 ) {
					$i += 2;
					++$cnt;
					continue;
				}
			}

			// 3 bytes
			if ( $b0 >= 0xE0 && $b0 <= 0xEF && $i + 2 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				$b2 = ord( $s[ $i + 2 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 && ( $b2 & 0xC0 ) === 0x80 ) {
					$i += 3;
					++$cnt;
					continue;
				}
			}

			// 4 bytes
			if ( $b0 >= 0xF0 && $b0 <= 0xF4 && $i + 3 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				$b2 = ord( $s[ $i + 2 ] );
				$b3 = ord( $s[ $i + 3 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 && ( $b2 & 0xC0 ) === 0x80 && ( $b3 & 0xC0 ) === 0x80 ) {
					$i += 4;
					++$cnt;
					continue;
				}
			}

			// 不正バイトは 1 文字扱いで進める（無限ループ防止）
			$i += 1;
			++$cnt;
		}

		return $cnt;
	}

		/**
		 * UTF-8 を壊さないように “最大 max 文字” を切り出す（mbstring 無し）
		 *
		 * @param string $text Source text.
		 * @param int    $max Maximum number of characters.
		 * @return string
		 */
	private static function ynf_utf8_substr_fallback( $text, $max ) {
		$s     = (string) $text;
		$max   = (int) $max;
		$bytes = strlen( $s );

		if ( $max <= 0 || '' === $s ) {
			return '';
		}

		$i         = 0;
		$cnt       = 0;
		$last_good = 0;

		while ( $i < $bytes && $cnt < $max ) {
			$b0 = ord( $s[ $i ] );

			// 1 byte (ASCII)
			if ( $b0 <= 0x7F ) {
				$i        += 1;
				$last_good = $i;
				++$cnt;
				continue;
			}

			// 2 bytes
			if ( $b0 >= 0xC2 && $b0 <= 0xDF && $i + 1 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 ) {
					$i        += 2;
					$last_good = $i;
					++$cnt;
					continue;
				}
			}

			// 3 bytes
			if ( $b0 >= 0xE0 && $b0 <= 0xEF && $i + 2 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				$b2 = ord( $s[ $i + 2 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 && ( $b2 & 0xC0 ) === 0x80 ) {
					$i        += 3;
					$last_good = $i;
					++$cnt;
					continue;
				}
			}

			// 4 bytes
			if ( $b0 >= 0xF0 && $b0 <= 0xF4 && $i + 3 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				$b2 = ord( $s[ $i + 2 ] );
				$b3 = ord( $s[ $i + 3 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 && ( $b2 & 0xC0 ) === 0x80 && ( $b3 & 0xC0 ) === 0x80 ) {
					$i        += 4;
					$last_good = $i;
					++$cnt;
					continue;
				}
			}

			// 不正バイトは捨て方向（境界安全を優先）
			$i += 1;
		}

		return substr( $s, 0, $last_good );
	}

		/**
		 * 不正 UTF-8 を含む可能性がある文字列を「安全な UTF-8」に寄せる（mbstring不要）。
		 * - まず UTF-8 として妥当か確認
		 * - iconv が使えれば UTF-8//IGNORE で不正シーケンスを除去
		 * - それでもダメならバイト走査で「妥当な UTF-8 シーケンスだけ」残す
		 *
		 * @param string $text Source text.
		 * @return string
		 */
	private static function ynf_force_valid_utf8( $text ) {
		$s = (string) $text;

		if ( '' === $s ) {
			return '';
		}

		// 既に UTF-8 として妥当
		if ( preg_match( '//u', $s ) ) {
			return $s;
		}

		// iconv があればまず「UTF-8として扱い、不正部分を捨てる」
		if ( function_exists( 'iconv' ) ) {
			$tmp = @iconv( 'UTF-8', 'UTF-8//IGNORE', $s );
			if ( is_string( $tmp ) && '' !== $tmp && preg_match( '//u', $tmp ) ) {
				return $tmp;
			}

			// 取り込み元が SJIS/CP932 系だった場合の救済（環境依存だが害は少ない）
			foreach ( array( 'SJIS-win', 'CP932', 'EUC-JP', 'ISO-2022-JP' ) as $enc ) {
				$tmp2 = @iconv( $enc, 'UTF-8//IGNORE', $s );
				if ( is_string( $tmp2 ) && '' !== $tmp2 && preg_match( '//u', $tmp2 ) ) {
					return $tmp2;
				}
			}
		}

		// 最終手段：妥当なUTF-8シーケンスだけ残す
		return self::ynf_utf8_clean_bytes( $s );
	}

		/**
		 * バイト列から「妥当な UTF-8 シーケンスのみ」を抽出して連結する。
		 *
		 * @param string $text Source text.
		 * @return string
		 */
	private static function ynf_utf8_clean_bytes( $text ) {
		$s     = (string) $text;
		$bytes = strlen( $s );

		if ( '' === $s || 0 === $bytes ) {
			return '';
		}

		$chunks = array();
		$i      = 0;

		while ( $i < $bytes ) {
			$b0 = ord( $s[ $i ] );

			// ASCII
			if ( $b0 <= 0x7F ) {
				$chunks[] = $s[ $i ];
				$i       += 1;
				continue;
			}

			// 2 bytes
			if ( $b0 >= 0xC2 && $b0 <= 0xDF && $i + 1 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 ) {
					$chunks[] = substr( $s, $i, 2 );
					$i       += 2;
					continue;
				}
			}

			// 3 bytes
			if ( $b0 >= 0xE0 && $b0 <= 0xEF && $i + 2 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				$b2 = ord( $s[ $i + 2 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 && ( $b2 & 0xC0 ) === 0x80 ) {
					$chunks[] = substr( $s, $i, 3 );
					$i       += 3;
					continue;
				}
			}

			// 4 bytes
			if ( $b0 >= 0xF0 && $b0 <= 0xF4 && $i + 3 < $bytes ) {
				$b1 = ord( $s[ $i + 1 ] );
				$b2 = ord( $s[ $i + 2 ] );
				$b3 = ord( $s[ $i + 3 ] );
				if ( ( $b1 & 0xC0 ) === 0x80 && ( $b2 & 0xC0 ) === 0x80 && ( $b3 & 0xC0 ) === 0x80 ) {
					$chunks[] = substr( $s, $i, 4 );
					$i       += 4;
					continue;
				}
			}

			// 不正バイトは破棄
			$i += 1;
		}

		return implode( '', $chunks );
	}

		/**
		 * Compare texts after normalizing whitespace.
		 *
		 * @param string $a First text.
		 * @param string $b Second text.
		 * @return bool
		 */
	private static function ynf_is_same_text( $a, $b ) {
		$norm = static function ( $s ) {
			$s = (string) $s;
			$s = preg_replace( '/\s+/u', ' ', str_replace( '　', ' ', $s ) );
			return trim( $s );
		};
			return $norm( $a ) === $norm( $b );
	}

		/**
		 * Remove unnecessary spaces inserted between Japanese text fragments.
		 *
		 * @param string $text Source text.
		 * @return string
		 */
	private static function ynf_remove_japanese_boundary_spaces( $text ) {
		$text = (string) $text;
		$result = preg_replace(
			'/(?<=[\x{3040}-\x{30FF}\x{3400}-\x{9FFF}\x{F900}-\x{FAFF}々〆〤、。！？])\s+(?=[\x{3040}-\x{30FF}\x{3400}-\x{9FFF}\x{F900}-\x{FAFF}々〆〤「『（【])/u',
			'',
			$text
		);

		return ( null === $result ) ? $text : (string) $result;
	}

		/**
		 * Build the YNF subheadline string.
		 *
		 * @param int    $post_id Post ID.
		 * @param string $headline Current headline text.
		 * @return string
		 */
	private static function ynf_build_subheadline( $post_id, $headline ) {
		$max        = self::ynf_int_option( 'cuerda_ynf_subheadline_length', 70, 30, 160 );
		$strip_urls = self::ynf_int_option( 'cuerda_ynf_subheadline_strip_urls', 1, 0, 1 );
		$cf_key     = (string) get_option( 'cuerda_ynf_subheadline_cf', '' );
		if ( $cf_key !== '' ) {
			$val = get_post_meta( $post_id, $cf_key, true );
			if ( is_string( $val ) ) {
				$val = trim( wp_strip_all_tags( $val, true ) );
				$val = self::ynf_apply_sentence_delete( $val );
				if ( $val !== '' ) {
					if ( self::ynf_is_same_text( $val, $headline ) ) {
						return ''; }
					return self::ynf_trim_mb( $val, $max );
				}
			}
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$html = (string) apply_filters( 'the_content', (string) get_post_field( 'post_content', $post_id ) );

		if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_regex_delete_only' ) ) ) {
			$html = Cuerda_Content_Processor::apply_regex_delete_only( $html, 'ynf' );
		}

		$text = method_exists( __CLASS__, 'html_to_plain_text' ) ? (string) self::html_to_plain_text( $html ) : wp_strip_all_tags( $html, true );
		$text = self::ynf_apply_sentence_delete( $text );
		$text = preg_replace( '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', (string) $text );
		if ( $strip_urls === 1 ) {
			$text = preg_replace( '#https?://[^\s<>"\']+#iu', '', (string) $text ); }
		$text = str_replace( array( "\r\n", "\r", "\n" ), ' ', (string) $text );
		$text = preg_replace( '/\s{2,}/u', ' ', (string) $text );
		$text = self::ynf_remove_japanese_boundary_spaces( (string) $text );
		$text = trim( (string) $text );
		// Keep the previous no-split behavior on builds without mbregex.
		if ( function_exists( 'mb_split' ) ) {
			$parts = preg_split( '/[。．!！?？]/u', $text, 2 );
			if ( is_array( $parts ) && isset( $parts[0] ) ) {
				$text = trim( (string) $parts[0] );
			}
		}
		if ( $text === '' ) {
			return ''; }
		if ( self::ynf_is_same_text( $text, $headline ) ) {
			return ''; }
		return self::ynf_trim_mb( $text, $max );
	}

		/**
		 * Build the YNF summary string.
		 *
		 * @param int $post_id Post ID.
		 * @return string
		 */
	private static function ynf_build_summary( $post_id ) {
		$limit      = self::ynf_int_option( 'cuerda_ynf_summary_length', 120, 40, 300 );
		$strip_urls = self::ynf_int_option( 'cuerda_ynf_summary_strip_urls', 1, 0, 1 );

		$excerpt = (string) get_post_field( 'post_excerpt', $post_id );
		$excerpt = trim( wp_strip_all_tags( $excerpt, true ) );

		if ( '' === $excerpt ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$html = (string) apply_filters( 'the_content', (string) get_post_field( 'post_content', $post_id ) );

			if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_regex_delete_only' ) ) ) {
				$html = Cuerda_Content_Processor::apply_regex_delete_only( $html, 'ynf' );
			}

			$text    = method_exists( __CLASS__, 'html_to_plain_text' ) ? (string) self::html_to_plain_text( $html ) : wp_strip_all_tags( $html, true );
			$excerpt = (string) $text;
		}

		$excerpt = self::ynf_apply_sentence_delete( $excerpt );
		$excerpt = preg_replace( '/[\\x00-\\x09\\x0B\\x0C\\x0E-\\x1F\\x7F]+/u', ' ', (string) $excerpt );
		if ( 1 === (int) $strip_urls ) {
			$excerpt = preg_replace( "#https?://[^\\s<>\"']+#iu", '', (string) $excerpt );
		}
		$excerpt = str_replace( array( "\r\n", "\r", "\n" ), ' ', (string) $excerpt );
		$excerpt = preg_replace( '/\\s{2,}/u', ' ', (string) $excerpt );
		$excerpt = self::ynf_remove_japanese_boundary_spaces( (string) $excerpt );
		$excerpt = trim( (string) $excerpt );

		if ( '' === $excerpt ) {
			return '';
		}

		// 省略不要ならそのまま返す.
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $excerpt, 'UTF-8' ) <= $limit ) {
			return $excerpt;
		}
		if ( function_exists( 'iconv_strlen' ) ) {
			$len = iconv_strlen( $excerpt, 'UTF-8' );
			if ( false !== $len && $len <= $limit ) {
				return $excerpt;
			}
		}

		$cut = '';

		// mbstring.
		if ( function_exists( 'mb_substr' ) ) {
			$cut = (string) mb_substr( $excerpt, 0, $limit, 'UTF-8' );
		} elseif ( function_exists( 'iconv_substr' ) ) {
			$tmp = iconv_substr( $excerpt, 0, $limit, 'UTF-8' );
			$cut = ( false !== $tmp ) ? (string) $tmp : '';
		}

		// PCRE.
		if ( '' === $cut && preg_match( '~^(.{0,' . (int) $limit . '})(.*)$~us', $excerpt, $m ) ) {
			$cut = (string) $m[1];
		}

		// 最終: UTF-8 境界を壊さずに切る（不正バイトは捨て方向）.
		if ( '' === $cut ) {
			$cut = self::ynf_utf8_substr_fallback( $excerpt, $limit );
		}

		if ( preg_match( '/[。．.!！?？]$/u', $cut ) ) {
			return $cut;
		}

		$cut = rtrim( $cut, ' ,.;:、。．!！?？「」『』…)' );
		return rtrim( $cut ) . '…';
	}

	/**
	 * Select the YNF Body HTML source and append its configured tail field.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function ynf_body_source_html( $post_id ) {
		$post   = get_post( (int) $post_id );
		$source = cuerda_sanitize_content_source( get_option( 'cuerda_ynf_content_source', 'post_content' ) );
		$html   = '';

		if ( 'theme_template' === $source && $post instanceof WP_Post ) {
			$result = Cuerda_Content_Template::render( $post, 'ynf' );
			if ( 'missing' !== $result['status'] ) {
				$html = (string) $result['content'];
			} else {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core content hook is intentional.
				$html = (string) apply_filters( 'the_content', (string) get_post_field( 'post_content', $post_id ) );
			}
		} else {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core content hook is intentional.
			$html = (string) apply_filters( 'the_content', (string) get_post_field( 'post_content', $post_id ) );
		}

		if ( class_exists( 'Cuerda_Content_Processor' ) ) {
			$html = Cuerda_Content_Processor::append_tail_custom_field_html( $html, 'ynf', array(), $post );
		}

		return $html;
	}


		/**
		 * Remove image figures before converting YNF content to plain text.
		 *
		 * YNF Body/Summary are plain text. If only tags are stripped, the img tag
		 * disappears but its figcaption remains as body text. Remove the whole
		 * image figure first so captions do not leak into the text.
		 *
		 * @param string $html Source HTML.
		 * @return string
		 */
	private static function ynf_remove_image_figures_from_html( $html ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return '';
		}

		$patterns = array(
			'#[ \t]*\R*[ \t]*<figure\b[^>]*>(?:(?!</figure>)[\s\S])*?<img\b[\s\S]*?</figure>[ \t]*\R*[ \t]*#iu',
			'#[ \t]*\R*[ \t]*<div\b[^>]*class=(["\'])(?=[^"\']*\bwp-caption\b)[^"\']*\1[^>]*>(?:(?!</div>)[\s\S])*?<img\b[\s\S]*?</div>[ \t]*\R*[ \t]*#iu',
		);

		foreach ( $patterns as $pattern ) {
			$result = preg_replace( $pattern, "\n", $html );
			if ( null !== $result ) {
				$html = (string) $result;
			}
		}

		return $html;
	}

		/**
		 * Apply sentence_delete to YNF plain text without running the full content pipeline.
		 *
		 * @param string $text Plain text.
		 * @return string
		 */
	private static function ynf_apply_sentence_delete( $text ) {
		if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_sentence_delete_only' ) ) ) {
			return Cuerda_Content_Processor::apply_sentence_delete_only( (string) $text, 'ynf' );
		}

		return (string) $text;
	}

		/**
		 * Remove YNF Body lines that contain only tabs and a line ending.
		 *
		 * @param string $text Plain text.
		 * @return string
		 */
	private static function ynf_remove_tab_only_lines( $text ) {
		$text   = (string) $text;
		$result = preg_replace( '~(?:^|(?<=\n)|(?<=\r))\t+(?:\r\n|\r|\n)~', '', $text );

		return ( null === $result ) ? $text : (string) $result;
	}

		/**
		 * Convert HTML into plain text.
		 *
		 * @param string $html Source HTML.
		 * @return string
		 */
	private static function html_to_plain_text( $html ) {
		$html = (string) $html;

		// 不要なショートコード・スクリプト等を削除.
		$html = preg_replace( '/\[\/?(?:caption|gallery|embed|shortcode)[^\]]*\]/i', '', $html );
		$html = preg_replace( '/<script[\s\S]*?<\/script>/i', '', $html );
		$html = preg_replace( '/<style[\s\S]*?<\/style>/i', '', $html );
		$html = preg_replace( '/<!--[\s\S]*?-->/', '', $html );
		$html = self::ynf_remove_image_figures_from_html( $html );

		// 段落や <br> は改行に変換しておく（必要に応じて調整可）.
		$html = preg_replace( '/<\s*br\s*\/?>/i', "\n", $html );
		$html = preg_replace( '/<\/p\s*>/i', "</p>\n", $html );

		// 第2引数 false: 改行コードを消さない.
		$plain = wp_strip_all_tags( $html, false );

		$plain = html_entity_decode( $plain, ENT_QUOTES, 'UTF-8' );

		// 改行コードを LF に正規化.
		$plain = preg_replace( "~\r\n?~u", "\n", $plain );
		// 画像 figure 除去後などに残る余分な空行は 1 行に整理する.
		$plain = preg_replace( "~\n{2,}~u", "\n", $plain );

		return trim( (string) $plain );
	}

		/**
		 * Output an <Enclosure> element inside Article/Paragraph.
		 *
		 * @param int        $post_id Post ID.
		 * @param string     $media_id Media ID.
		 * @param string     $date_id Date ID.
		 * @param string     $news_id News item ID.
		 * @param int        $rev_id Revision ID.
		 * @param string     $indent Output indentation.
		 * @param array|null $photo Publisher-confirmed photo state, or null for legacy preview behavior.
		 * @return void
		 */
	private static function ynf_output_enclosure( $post_id, $media_id, $date_id, $news_id, $rev_id, $indent = "\t\t\t", $photo = null ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		$thumb_id = (int) get_post_thumbnail_id( $post_id );

		$ynf_titleimg_on = method_exists( __CLASS__, 'ynf_int_option' )
		? self::ynf_int_option( 'cuerda_ynf_icatch', 1, 0, 1 )
		: 1;
		if ( (int) $ynf_titleimg_on !== 1 ) {
			return;
		}

		$path = '';
		if ( is_array( $photo ) ) {
			// Publisher 経由では、実際に準備できた写真と最終 PUT 名だけを採用する.
			$path = ! empty( $photo['available'] ) && isset( $photo['filename'] ) ? (string) $photo['filename'] : '';
			if ( '' === $path || basename( $path ) !== $path || ! preg_match( '/^[0-9]{8}-[0-9]{8}-[A-Za-z0-9_-]+-[0-9]+-00-view\.jpg$/', $path ) ) {
				return;
			}
		} else {
			// 公開プレビュー等、Publisher 以外の既存経路は従来どおり JPEG attachment のみ出力する.
			if ( $thumb_id <= 0 ) {
				return;
			}

			$mime = (string) get_post_mime_type( $thumb_id );
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/pjpeg' ), true ) ) {
				return;
			}

			$file = get_attached_file( $thumb_id );
			if ( $file && is_string( $file ) && file_exists( $file ) ) {
				$real = function_exists( 'wp_get_image_mime' ) ? (string) wp_get_image_mime( $file ) : '';
				if ( '' !== $real && ! in_array( $real, array( 'image/jpeg', 'image/pjpeg' ), true ) ) {
					return;
				}
			}

			$media_id_s = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $media_id );
			if ( '' === $media_id_s ) {
				$media_id_s = 'cuerda';
			}
			$path = sprintf(
				'%s-%s-%s-%d-00-view.jpg',
				(string) $date_id,
				(string) $news_id,
				(string) $media_id_s,
				(int) $rev_id
			);
		}

		$caption = '';
		$caption = (string) wp_get_attachment_caption( $thumb_id );
		if ( $caption === '' ) {
			$alt = (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true );
			if ( $alt !== '' ) {
				$caption = $alt;
			}
		}

		// --- Enclosure (TitleImage) 出力ここから ---.
		// Credit を動的に生成（Ver3 と同じ仕様）
		$channel_title = get_option( 'cuerda_ynf_title', '' );
		if ( '' !== $channel_title ) {
			$credit_raw = $channel_title;
		} else {
			$credit_raw = get_bloginfo( 'name' );
		}
		$credit_cdata = function_exists( 'cuerda_xml_cdata' ) ? cuerda_xml_cdata( $credit_raw ) : $credit_raw;
		// Caption 用の元データを決定（Ver3 の enclosure_alt ロジック）
		$enclosure_alt_option = get_option( 'cuerda_ynf_enclosure_alt', 0 );
		// 空文字なら 0 扱い、それ以外は int キャスト.
		$enclosure_alt     = ( '' === $enclosure_alt_option ) ? 0 : (int) $enclosure_alt_option;
		$post_thumbnail_id = get_post_thumbnail_id( $post_id );
		$thumb_title       = '';
		$thumb_caption     = '';

		if ( $post_thumbnail_id ) {
			$post_thumbnail = get_post( $post_thumbnail_id );
			if ( $post_thumbnail instanceof WP_Post ) {
				$thumb_title   = (string) $post_thumbnail->post_title;
				$thumb_caption = (string) $post_thumbnail->post_excerpt;
			}
		}

		// enclosure_alt が 1 のときはタイトル、それ以外はキャプションを優先.
		$alt_caption = ( 1 === $enclosure_alt ) ? $thumb_title : $thumb_caption;
		// どちらも空なら「（写真：Credit）」を自動生成.
		if ( '' === $alt_caption ) {
			$alt_caption = '（写真：' . $credit_raw . '）';
		}
		$cap_cdata = function_exists( 'cuerda_xml_cdata' ) ? cuerda_xml_cdata( $alt_caption ) : $alt_caption;
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . '<Enclosure>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . "\t" . '<Item Seq="1">' . "\n";
		// Caption 出力（必ず何か入っている想定だが、念のため空チェック）.
		if ( '' !== $alt_caption ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA
			echo $indent . "\t\t" . '<Caption><![CDATA[' . $cap_cdata . ']]></Caption>' . "\n";
		}
		// Credit 出力.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA
		echo $indent . "\t\t" . '<Credit><![CDATA[' . $credit_cdata . ']]></Credit>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . "\t\t" . '<Image>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . "\t\t\t" . '<Path>' . esc_html( $path ) . '</Path>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . "\t\t" . '</Image>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . "\t" . '</Item>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo $indent . '</Enclosure>' . "\n";
	}

		/**
		 * Output RelatedLink elements with photo-first normalization.
		 *
		 * @param int $post_id Post ID.
		 * @return void
		 */
	private static function ynf_output_related_links( $post_id ) {
		$max_total     = 6; // 合計最大6
		$max_pc        = self::ynf_int_option( 'cuerda_ynf_rel_count', 5, 0, 5 ); // 空なら5
		$rel_photo_raw = get_option( 'cuerda_ynf_rel_photo', '' );
		$allow_photo   = ( '1' === (string) $rel_photo_raw );
		$rl_max        = self::ynf_int_option( 'cuerda_ynf_related_title_length', 40, 20, 255 );
		$prefer_anchor = self::ynf_int_option( 'cuerda_ynf_rel_photo_url', 0, 0, 1 ) === 1;
		$cf_title_key  = (string) get_option( 'cuerda_ynf_cf_rel_photo_title', '' ); // メタキー
		$cf_url_key    = (string) get_option( 'cuerda_ynf_cf_rel_photo_url', '' );   // メタキー
		$not_tag_raw   = (string) get_option( 'cuerda_ynf_rel__not_tag', '' );
		$tag__not_in   = array_values(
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

		// 1) カスタムフィールドで指定された優先リンク（Type="pc"）
		$links      = array();
		$rel_cf_use = (int) get_option( 'cuerda_ynf_rel_cf_use', 0 );

		if ( 1 === $rel_cf_use && $max_pc > 0 ) {
			// Ver3 互換: rel_cf_use=1 のとき、5ペアまで優先的に PC リンクとして使用
			for ( $i = 1; $i <= 5; $i++ ) {
				$title_meta_key = (string) get_option( 'cuerda_ynf_cf_rel_' . $i . '_title', '' );
				$url_meta_key   = (string) get_option( 'cuerda_ynf_cf_rel_' . $i . '_url', '' );

				if ( '' === $title_meta_key || '' === $url_meta_key ) {
					continue;
				}

				$title_val = get_post_meta( $post_id, $title_meta_key, true );
				$url_val   = get_post_meta( $post_id, $url_meta_key, true );

				if ( ! is_string( $title_val ) ) {
					$title_val = '';
				}
				if ( ! is_string( $url_val ) ) {
					$url_val = '';
				}

				$title_val = trim( $title_val );
				$url_val   = trim( $url_val );

				if ( '' === $title_val || '' === $url_val ) {
					continue;
				}

				if ( ! filter_var( $url_val, FILTER_VALIDATE_URL ) ) {
					continue;
				}

				$links[] = array(
					'type'  => 'pc',
					'title' => $title_val,
					'url'   => $url_val,
				);
			}
		}

		// 2) photo 候補
		// Ver3 と同じく：
		// (1) まずカスタムフィールドから Title/URL を取得
		// (2) どちらか不足している場合のみ本文の画像から補完
		$photo_item = null;

		if ( $allow_photo ) {
			$photo_title = '';
			$photo_url   = '';

			// 2-1) カスタムフィールド優先
			if ( '' !== $cf_title_key && '' !== $cf_url_key ) {
				$t = get_post_meta( $post_id, $cf_title_key, true );
				$u = get_post_meta( $post_id, $cf_url_key, true );

				if ( is_string( $t ) ) {
					$photo_title = trim( $t );
				}
				if ( is_string( $u ) ) {
					$photo_url = trim( $u );
				}
			}

			// 2-2) どちらか欠けている場合のみ本文から補完（img / a > img）
			if ( '' === $photo_title || '' === $photo_url ) {
				$img = self::ynf_detect_first_image_from_content( $post_id );

				if ( $img && ! empty( $img['url'] ) ) {
					$anchor = $prefer_anchor
						? self::ynf_detect_anchor_for_first_image( $post_id )
						: array(
							'href'  => '',
							'title' => '',
						);

					// URL 補完
					if ( '' === $photo_url ) {
						// 本文から URL を採用するのは「リンクURLを使う」が明示的に有効な場合のみ
						if ( $prefer_anchor && ! empty( $anchor['href'] ) ) {
							$photo_url = (string) $anchor['href'];
						}
						// それ以外（オプション空/0 など）は $img['url'] にはフォールバックしない
					}

					// Title 補完
					if ( '' === $photo_title ) {
						if ( $prefer_anchor && ! empty( $anchor['title'] ) ) {
							$photo_title = (string) $anchor['title'];
						} elseif ( ! empty( $img['alt'] ) ) {
							$photo_title = (string) $img['alt'];
						} else {
							$photo_title = get_the_title( $post_id );
						}
					}
				}
			}

			// 最終チェック：両方揃い、URL が妥当であれば photo 候補として確定
			if ( '' !== $photo_title && '' !== $photo_url && filter_var( $photo_url, FILTER_VALIDATE_URL ) ) {
				$photo_item = array(
					'type'  => 'photo',
					'title' => $photo_title,
					'url'   => $photo_url,
				);
			}
		}

		// 3) taxonomy ベース関連記事（tag / category）。必要数 +1 で取得 → current post は PHP 側で除外
		$use_tag  = self::ynf_int_option( 'cuerda_ynf_rel_tag', 0, 0, 1 ) === 1;
		$need_pc  = max( 0, (int) $max_pc );
		$query_pp = $need_pc > 0 ? $need_pc + 1 : 0;

		if ( $query_pp > 0 ) {
			$args = array(
				'post_type'              => get_post_type( $post_id ),
				'post_status'            => 'publish',
				'posts_per_page'         => $query_pp,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'has_password'           => false,
				// VIP推奨のパフォーマンスフラグ
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
			);

			// tax_query は使わず、category__in / tag__in を使用
			if ( $use_tag ) {
				$tags = wp_get_post_terms( $post_id, 'post_tag', array( 'fields' => 'ids' ) );
				if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
					$args['tag__in'] = array_map( 'intval', $tags );
				}
			} else {
				$cats = wp_get_post_terms( $post_id, 'category', array( 'fields' => 'ids' ) );
				if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
					$args['category__in'] = array_map( 'intval', $cats );
				}
			}

			if ( ! empty( $tag__not_in ) ) {
				$args['tag__not_in'] = $tag__not_in;
			}

			require_once __DIR__ . '/class-feed-public-post.php';
			$r = new \WP_Query( Cuerda_Feed_Public_Post::constrain( $args ) );
			if ( $r->have_posts() ) {
				$added = 0;
				while ( Cuerda_Feed_Public_Post::advance( $r ) ) {
					$rel_id = (int) get_the_ID();

					// DBでの post__not_in は使わず、ここで現在記事を除外
					if ( $rel_id === (int) $post_id ) {
						continue;
					}

					$links[] = array(
						'type'  => 'pc',
						'title' => get_the_title(),
						'url'   => get_permalink(),
					);
					++$added;
					if ( $added >= $need_pc ) {
						break;
					}
				}
				wp_reset_postdata();
			}
		}

		if ( empty( $links ) && $photo_item === null ) {
			return;
		}

		// 4) 重複排除・自己URL除外
		$seen     = array();
		$self_url = untrailingslashit( get_permalink( $post_id ) );
		$pc_items = array();

		if ( $photo_item !== null ) {
			$norm = untrailingslashit( (string) $photo_item['url'] );
			if ( $norm !== '' && $norm !== $self_url ) {
				$seen[ $norm ] = true;
			} else {
				$photo_item = null; // 自己URLしかない場合は無効化
			}
		}

		foreach ( $links as $lk ) {
			$url  = (string) ( $lk['url'] ?? '' );
			$norm = untrailingslashit( $url );
			if ( $norm === '' || $norm === $self_url || isset( $seen[ $norm ] ) ) {
				continue;
			}
			$seen[ $norm ] = true;
			$pc_items[]    = array(
				'type'  => 'pc',
				'title' => (string) ( $lk['title'] ?? '' ),
				'url'   => $url,
			);
		}

		// 5) 出力整形（正規化ヘルパで一括適用：photo先頭/Id=1、pc上限、総数上限、自己URL・重複URL排除）
		$candidates = array();
		if ( $photo_item !== null ) {
			$candidates[] = array(
				'type'  => 'photo',
				'title' => (string) $photo_item['title'],
				'url'   => (string) $photo_item['url'],
			);
		}
		if ( ! empty( $pc_items ) ) {
			foreach ( $pc_items as $it ) {
				$candidates[] = array(
					'type'  => 'pc',
					'title' => (string) $it['title'],
					'url'   => (string) $it['url'],
				);
			}
		}

		$normalized = function_exists( 'cuerda_ynf_normalize_related_links' )
		? cuerda_ynf_normalize_related_links( $candidates, get_permalink( $post_id ), $max_pc )
		: array();

		if ( ! empty( $normalized ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '<RelatedLink>' . "\n";

			foreach ( $normalized as $it ) {
				$id    = (int) ( $it['id'] ?? 0 );
				$type  = (string) ( $it['type'] ?? 'pc' );
				$title = (string) ( $it['title'] ?? '' );
				$title = self::ynf_force_valid_utf8( $title );
				if ( method_exists( __CLASS__, 'ynf_trim_mb' ) ) {
					$title = self::ynf_trim_mb( $title, $rl_max );
				}
				$title_cdata = cuerda_xml_cdata( $title );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo "\t\t" . '<Link Id="' . $id . '" Type="' . esc_attr( $type === 'photo' ? 'photo' : 'pc' ) . '">' . "\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				echo "\t\t\t" . '<Url><![CDATA[' . esc_url( (string) ( $it['url'] ?? '' ) ) . ']]></Url>' . "\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				echo "\t\t\t" . '<Title><![CDATA[' . $title_cdata . ']]></Title>' . "\n";
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo "\t\t" . '</Link>' . "\n";
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '</RelatedLink>' . "\n";
		}
	}

		/**
		 * Normalize and validate an image URL.
		 *
		 * @param string $url Source image URL.
		 * @param int    $attachment_id Optional attachment ID.
		 * @return string
		 */
	private static function ynf_normalize_image_url( $url, $attachment_id = 0 ) {
		$url = (string) $url;
		if ( $url === '' ) {
			return ''; }
		if ( preg_match( '#^(data:|javascript:)#i', $url ) ) {
			return ''; }
		if ( self::ynf_int_option( 'cuerda_ynf_force_https_images', 0, 0, 1 ) === 1 ) {
			$url = preg_replace( '#^http://#i', 'https://', $url );
		}
		$allow_webp  = self::ynf_int_option( 'cuerda_ynf_allow_webp', 1, 0, 1 ) === 1;
		$allowed_ext = $allow_webp ? array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ) : array( 'jpg', 'jpeg', 'png', 'gif' );
		$path        = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ext         = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( $ext !== '' && ! in_array( $ext, $allowed_ext, true ) ) {
			if ( $attachment_id > 0 ) {
				$mime = (string) get_post_mime_type( $attachment_id );
				if ( strpos( $mime, 'image/' ) !== 0 || $mime === 'image/svg+xml' ) {
					return ''; }
			} else {
				return '';
			}
		}
		return $url;
	}

		/**
		 * Return width and height for an image.
		 *
		 * @param int   $attachment_id Attachment ID.
		 * @param array $fallback Fallback width and height values.
		 * @return array
		 */
	private static function ynf_get_image_dimensions( $attachment_id = 0, $fallback = array() ) {
		$w = 0;
		$h = 0;
		if ( $attachment_id > 0 ) {
			$meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $meta ) ) {
				if ( ! empty( $meta['width'] ) ) {
					$w = (int) $meta['width']; }
				if ( ! empty( $meta['height'] ) ) {
					$h = (int) $meta['height']; }
			}
		}
		if ( ( $w === 0 || $h === 0 ) && is_array( $fallback ) ) {
			if ( ! empty( $fallback['width'] ) ) {
				$w = (int) $fallback['width']; }
			if ( ! empty( $fallback['height'] ) ) {
				$h = (int) $fallback['height']; }
		}
		return array(
			'width'  => $w,
			'height' => $h,
		);
	}

		/**
		 * Detect the first <img> from the post content.
		 *
		 * @param int $post_id Post ID.
		 * @return array|null
		 */
	private static function ynf_detect_first_image_from_content( $post_id ) {
		$html = (string) get_post_field( 'post_content', $post_id );
		if ( $html === '' ) {
			return null; }
		if ( preg_match( '/<img\b([^>]*)>/i', $html, $m ) ) {
			$attrs = $m[1];
			$src   = '';
			$alt   = '';
			$w     = 0;
			$h     = 0;
			if ( preg_match( '/\bsrc=("|\')(.*?)(\1)/i', $attrs, $ms ) ) {
				$src = (string) $ms[2]; }
			if ( preg_match( '/\balt=("|\')(.*?)(\1)/i', $attrs, $ma ) ) {
				$alt = (string) $ma[2]; }
			if ( preg_match( '/\bwidth=("|\')(\d{1,5})(\1)/i', $attrs, $mw ) ) {
				$w = (int) $mw[2]; }
			if ( preg_match( '/\bheight=("|\')(\d{1,5})(\1)/i', $attrs, $mh ) ) {
				$h = (int) $mh[2]; }
			if ( $src !== '' ) {
				return array(
					'url'    => esc_url_raw( $src ),
					'alt'    => $alt,
					'width'  => $w,
					'height' => $h,
				);
			}
		}
		return null;
	}

		/**
		 * Detect the first anchor wrapping an image from the post content.
		 *
		 * @param int $post_id Post ID.
		 * @return array
		 */
	private static function ynf_detect_anchor_for_first_image( $post_id ) {
		$html = (string) get_post_field( 'post_content', $post_id );
		if ( $html === '' ) {
			return array(
				'href'  => '',
				'title' => '',
			); }

		// <a ...><img ...></a> の簡易検出（最初の一致のみ）
		if ( preg_match( '#<a\b([^>]*)>\s*<img\b[^>]*>\s*</a>#is', $html, $m ) ) {
			$attrs = $m[1];
			$href  = '';
			$title = '';
			if ( preg_match( '/\bhref=("|\')(.*?)(\1)/i', $attrs, $mh ) ) {
				$href = (string) $mh[2]; }
			if ( preg_match( '/\btitle=("|\')(.*?)(\1)/i', $attrs, $mt ) ) {
				$title = (string) $mt[2]; }
			return array(
				'href'  => esc_url_raw( $href ),
				'title' => $title,
			);
		}
		return array(
			'href'  => '',
			'title' => '',
		);
	}

	// デバッグ専用：特定投稿の RelatedLink ブロックだけを出力
		/**
		 * Build YNF XML for a single post (string return, no echo).
		 * Used by FTP publisher. Accepts precomputed revision via $args['rev'] and delete flag via $args['is_delete'].
		 *
		 * @param int   $post_id Target post ID.
		 * @param array $args { rev?:int, is_delete?:bool }.
		 * @return string XML.
		 */
	public static function build_single_post_xml( $post_id, $args = array() ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return ''; }

		// --- ライセンスチェック: 無効なら XML を返さず終了 ---
		if ( function_exists( 'cuerda_check_license_status' ) ) {
			$license  = cuerda_check_license_status( 'ynf' );
			$is_valid = true;

			if ( is_array( $license ) ) {
				if ( isset( $license['status'] ) ) {
					// ['status' => 'valid' / 'invalid'] 想定
					$is_valid = ( $license['status'] === 'valid' );
				} elseif ( isset( $license['accept'] ) ) {
					// ['accept' => 1 / 0] 想定
					$is_valid = ( (int) $license['accept'] === 1 );
				}
			} else {
				// 'valid' / 'invalid' や true / false などを想定
				$is_valid = ( $license === 'valid' || $license === true || (int) $license === 1 );
			}

			if ( ! $is_valid ) {
				// XML を返さない → Publisher 側で "empty XML. skip PUT" となり FTP-PUT されない
				return '';
			}
		}

		$media_id_raw = (string) get_option( 'cuerda_ynf_id', '' );
		if ( $media_id_raw === '' ) {
			return '';
		}

		$media_id_raw = (string) get_option( 'cuerda_ynf_id', '' );
		if ( $media_id_raw === '' ) {
			return '';
		}

		$media_id = preg_replace( '/[^A-Za-z0-9_-]/', '', $media_id_raw );
		if ( $media_id === '' ) {
			$media_id = 'cuerda'; }

		// DateId: 初回入稿日(YYYYMMDD)で固定。Publisher から args['date_id'] が渡されればそれを優先。
		$date_id = '';
		if ( isset( $args['date_id'] ) ) {
			$date_id = preg_replace( '/[^0-9]/', '', (string) $args['date_id'] );
		}
		if ( strlen( $date_id ) !== 8 ) {
			$date_id = current_time( 'Ymd' );
		}

		$news_id = str_pad( (string) $post_id, 8, '0', STR_PAD_LEFT );

		ob_start();
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

		$rev_id = isset( $args['rev'] ) ? (int) $args['rev'] : 0;
		if ( $rev_id <= 0 ) {
			$rev_id = method_exists( __CLASS__, 'ynf_touch_revision_and_get_id' )
				? self::ynf_touch_revision_and_get_id( $post_id )
				: 1;
		}

		$is_delete = ! empty( $args['is_delete'] );

		// ---- Management times ----
		// Publisher から渡される固定値を優先:
		// - first_created_ts: 初回入稿時刻（GMT Unix）→ FirstCreated に使用（revに関わらず固定）
		// - sent_ts: 当該 PUT 時刻（GMT Unix）→ ThisRevisionCreated（rev>1）に使用
		$now_gmt = (int) time();

		$first_created_ts = 0;
		if ( isset( $args['first_created_ts'] ) ) {
			$first_created_ts = (int) $args['first_created_ts'];
		}
		if ( $first_created_ts <= 0 ) {
			$first_created_ts = (int) get_post_time( 'U', true, $post_id );
		}
		if ( $first_created_ts > $now_gmt ) {
			$first_created_ts = $now_gmt;
		}

		$sent_ts = 0;
		if ( isset( $args['sent_ts'] ) ) {
			$sent_ts = (int) $args['sent_ts'];
		}
		if ( $sent_ts <= 0 ) {
			$sent_ts = $now_gmt;
		}
		if ( $sent_ts > $now_gmt ) {
			$sent_ts = $now_gmt;
		}

		// サイトのタイムゾーン（例: Asia/Tokyo）での日時文字列へ変換
		if ( function_exists( 'wp_date' ) ) {
			$first_created_local = wp_date( 'Y-m-d\TH:i:s', $first_created_ts );
			$sent_local          = wp_date( 'Y-m-d\TH:i:s', $sent_ts );
		} else {
			$first_created_local = get_date_from_gmt(
				gmdate( 'Y-m-d H:i:s', $first_created_ts ),
				'Y-m-d\TH:i:s'
			);
			$sent_local          = get_date_from_gmt(
				gmdate( 'Y-m-d H:i:s', $sent_ts ),
				'Y-m-d\TH:i:s'
			);
		}

		// 初版（RevisionId=1）の ThisRevisionCreated は FirstCreated と同じ値にする。
		$this_revision_local = ( (int) $rev_id === 1 )
		? $first_created_local
		: $sent_local;

		$hl_max         = method_exists( __CLASS__, 'ynf_int_option' ) ? self::ynf_int_option( 'cuerda_ynf_headline_length', 255, 20, 255 ) : 40;
		$headline       = (string) get_the_title( $post_id );
		$headline_safe  = method_exists( __CLASS__, 'ynf_trim_mb' ) ? self::ynf_trim_mb( $headline, $hl_max ) : $headline;
		$headline_safe  = self::ynf_force_valid_utf8( $headline_safe );
		$headline_cdata = function_exists( 'cuerda_xml_cdata' ) ? cuerda_xml_cdata( $headline_safe ) : $headline_safe;
		$sub            = method_exists( __CLASS__, 'ynf_build_subheadline' ) ? self::ynf_build_subheadline( $post_id, $headline_safe ) : '';
		$summary        = method_exists( __CLASS__, 'ynf_build_summary' ) ? self::ynf_build_summary( $post_id ) : '';

		$body = '';
		if ( '1' !== (string) get_option( 'cuerda_ynf_multi_paragraph_images', '0' ) ) {
			$raw_html = self::ynf_body_source_html( $post_id );

			if ( class_exists( 'Cuerda_Content_Processor' ) && is_callable( array( 'Cuerda_Content_Processor', 'apply_regex_delete_only' ) ) ) {
				$raw_html = Cuerda_Content_Processor::apply_regex_delete_only( $raw_html, 'ynf' );
			}

			$body = method_exists( __CLASS__, 'html_to_plain_text' ) ? self::html_to_plain_text( $raw_html ) : wp_strip_all_tags( $raw_html, false );
			$body = self::ynf_apply_sentence_delete( $body );
			$body = self::ynf_remove_tab_only_lines( $body );
		}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo '<YJNewsFeed Version="1.0">' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '<Identification>' . "\n";
		echo "\t\t" . '<MediaId>' . esc_html( $media_id ) . '</MediaId>' . "\n";
		echo "\t\t" . '<DateId>' . esc_html( $date_id ) . '</DateId>' . "\n";
		echo "\t\t" . '<NewsItemId>' . esc_html( $news_id ) . '</NewsItemId>' . "\n";
		echo "\t\t" . '<RevisionId>' . (int) $rev_id . '</RevisionId>' . "\n";
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo "\t" . '</Identification>' . "\n";

		if ( ! $is_delete ) {

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '<Management>' . "\n";
			echo "\t\t" . '<FirstCreated>' . esc_html( $first_created_local ) . '</FirstCreated>' . "\n";
			echo "\t\t" . '<ThisRevisionCreated>' . esc_html( $this_revision_local ) . '</ThisRevisionCreated>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '</Management>' . "\n";
			// ---- MetaData: print right after </Management> at the same level ----
			if ( ! function_exists( 'cuerda_render_ynf_metadata' ) ) {
				$__helper = defined( 'CUERDA_PLUGIN_DIR' )
					? trailingslashit( CUERDA_PLUGIN_DIR ) . 'includes/rss/helpers/ynf-metadata.php'
					: __DIR__ . '/helpers/ynf-metadata.php';
				if ( file_exists( $__helper ) ) {
					require_once $__helper;
				}
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- outputting sanitized XML fragment (<MetaData>...)
			echo cuerda_render_ynf_metadata(
				(int) $post_id,
				array(
					'indent'         => "\t",
					'channel_title'  => isset( $channel_title ) ? $channel_title : '',
					'cf_creator_key' => get_option( 'cuerda_ynf_cf_creator', '' ),
				)
			);

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			echo "\t" . '<NewsLines>' . "\n";

			// Headline: CDATA 用に事前に cuerda_xml_cdata() で安全化済み
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
			echo "\t\t" . '<Headline><![CDATA[' . $headline_cdata . ']]></Headline>' . "\n";

			$ynf_output_summary_opt = get_option( 'cuerda_ynf_output_summary', '' );
			if ( '1' === (string) $ynf_output_summary_opt && '' !== $summary ) {

				// Summary も CDATA 用に安全化
				$summary       = self::ynf_force_valid_utf8( $summary );
				$summary_cdata = function_exists( 'cuerda_xml_cdata' ) ? cuerda_xml_cdata( $summary ) : $summary;

				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				echo "\t\t" . '<Summary><![CDATA[' . $summary_cdata . ']]></Summary>' . "\n";
			}

			echo "\t" . '</NewsLines>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML CDATA をそのまま出力。cuerda_xml_cdata() によって CDATA 安全化済み。
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
			if ( ! class_exists( 'Cuerda_YNF_Article' ) ) {
				require_once dirname( __DIR__ ) . '/ynf/class-ynf-article.php';
			}
			if ( Cuerda_YNF_Article::enabled() ) {
				$article = isset( $args['multi_article'] ) ? $args['multi_article'] : self::build_multi_article(
					$post_id,
					array(
						'date_id'  => $date_id,
						'news_id'  => $news_id,
						'media_id' => $media_id,
						'rev'      => $rev_id,
					)
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Validated YNF XML fragment is escaped by its renderer; HTML escaping here would corrupt XML.
				echo Cuerda_YNF_Article::render( $article );
			} else {
				echo "\t" . '<Article>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo "\t\t" . '<Paragraph>' . "\n";
				$body       = self::ynf_force_valid_utf8( $body );
				$body_cdata = function_exists( 'cuerda_xml_cdata' ) ? cuerda_xml_cdata( $body ) : $body;
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CDATA content secured by cuerda_xml_cdata()
				echo "\t\t\t" . '<Body><![CDATA[' . $body_cdata . ']]></Body>' . "\n";
				if ( method_exists( __CLASS__, 'ynf_output_enclosure' ) ) {
					$photo = null;
					if ( array_key_exists( 'photo_available', $args ) || array_key_exists( 'photo_filename', $args ) ) {
						$photo = array(
							'available' => ! empty( $args['photo_available'] ),
							'filename'  => isset( $args['photo_filename'] ) ? (string) $args['photo_filename'] : '',
						);
					}
					self::ynf_output_enclosure( $post_id, $media_id, $date_id, $news_id, $rev_id, "\t\t\t", $photo );
				}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo "\t\t" . '</Paragraph>' . "\n";
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
				echo "\t" . '</Article>' . "\n";
			}

			if ( method_exists( __CLASS__, 'ynf_output_related_links' ) ) {
				self::ynf_output_related_links( $post_id ); }
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- indentation only
		echo '</YJNewsFeed>' . "\n";

		$xml = (string) ob_get_clean();

		if ( '' !== $xml && ! preg_match( '//u', $xml ) ) {
			// 最終防衛線：不正 UTF-8 を除去して XML 自体が壊れるのを防ぐ
			$xml = self::ynf_utf8_clean_bytes( $xml );
		}

		return $xml;
	}

		/**
		 * Render only the RelatedLink block for debug output.
		 *
		 * @param int $post_id Target post ID.
		 * @return void
		 */
	public static function ynf_debug_render_related_links( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return; }

		// 既存の出力関数をそのまま利用（内部で <RelatedLink> ... </RelatedLink> を echo）
		if ( method_exists( __CLASS__, 'ynf_output_related_links' ) ) {
			self::ynf_output_related_links( $post_id );
		}
	}
}
