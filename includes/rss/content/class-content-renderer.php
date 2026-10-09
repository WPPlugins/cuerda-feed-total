<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Renderer' ) ) {
	/**
	 * Renders feed content blocks.
	 */
	final class Cuerda_Content_Renderer {

		/**
		 * 本文出力
		 *
		 * @param WP_Post $post   投稿オブジェクト.
		 * @param array   $config feed-config.php の ISP 別設定.
		 * @param string  $isp    ISP キー（ynf, trl など）.
		 * @param array   $ctx    インデント等のコンテキスト.
		 */
		public static function render( $post, $config, $isp, $ctx = array() ) {
			$tab3 = isset( $ctx['tab3'] ) ? $ctx['tab3'] : "\t\t\t";

			// 要素名は feed-config.php 側の content セクションから取得（従来通り）.
			$feed_content_cfg = isset( $config['content'] ) && is_array( $config['content'] ) ? $config['content'] : array();
			$content_element  = isset( $feed_content_cfg['content_element'] ) ? (string) $feed_content_cfg['content_element'] : 'content:encoded';

			// 配信先固有の本文加工設定を取得.
			$content_cfg = Cuerda_Content_Config::get( $isp );

			$source = cuerda_sanitize_content_source( get_option( 'cuerda_' . sanitize_key( (string) $isp ) . '_content_source', 'post_content' ) );
			if ( 'theme_template' === $source ) {
				$result = Cuerda_Content_Template::render( $post, $isp );
				if ( 'missing' === $result['status'] ) {
					$raw_html = self::get_post_content( $post, $isp );
				} else {
					$raw_html = (string) $result['content'];
				}
			} else {
				$raw_html = self::get_post_content( $post, $isp );
			}

			// The tail field belongs to the selected source and must be processed once.
			$raw_html = Cuerda_Content_Processor::append_tail_custom_field_html( $raw_html, $isp, $content_cfg, $post );

			// アイキャッチ画像を本文冒頭に差し込む（ISP + オプションに応じて）.
			$raw_html = self::prepend_icatch_if_enabled( $raw_html, $post, $isp );

			$final_html = trim( (string) Cuerda_Content_Processor::process( $raw_html, $isp, $content_cfg, $post ) );

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo $tab3 . '<' . $content_element . '><![CDATA[' . $final_html . ']]></' . $content_element . '>' . "\n";
		}

		/**
		 * Get post content through the existing WordPress content filter path.
		 *
		 * @param WP_Post $post Post object.
		 * @param string  $isp  Target ISP key.
		 * @return string
		 */
		private static function get_post_content( $post, $isp ) {
			$content = (string) get_post_field( 'post_content', $post->ID );
			$marker  = '';
			if ( 'gnf' === $isp ) {
				// Prevent wpautop from splitting consecutive breaks outside p inside div.
				$marker  = '<!--cft-gnf-br-' . md5( uniqid( '', true ) ) . '-->';
				$content = self::protect_gnf_div_breaks( $content, $marker );
			}
			$content = (string) apply_filters(
				'the_content', // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core content hook is intentional.
				$content
			);
			return '' === $marker ? $content : str_replace( $marker, '', $content );
		}

		/**
		 * Insert a temporary separator only between consecutive breaks in div text.
		 *
		 * @param string $html   Source HTML.
		 * @param string $marker Temporary HTML comment.
		 * @return string
		 */
		private static function protect_gnf_div_breaks( $html, $marker ) {
			$tokens = preg_split( '/(<(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>)/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( false === $tokens ) {
				return $html;
			}
			$output   = '';
			$div_depth = 0;
			$p_depth   = 0;
			$last_br   = false;
			foreach ( $tokens as $token ) {
				if ( preg_match( '/^<\s*(\/?)\s*(div|p|br)\b/i', $token, $match ) ) {
					$tag = strtolower( $match[2] );
					if ( 'div' === $tag ) {
						$div_depth += '/' === $match[1] ? -1 : 1;
						$div_depth  = max( 0, $div_depth );
					} elseif ( 'p' === $tag ) {
						$p_depth += '/' === $match[1] ? -1 : 1;
						$p_depth  = max( 0, $p_depth );
					}
					if ( 'br' === $tag && $last_br && $div_depth > 0 && 0 === $p_depth ) {
						$output .= $marker;
					}
					$last_br = 'br' === $tag;
				} elseif ( '' !== trim( $token ) ) {
					$last_br = false;
				}
				$output .= $token;
			}
			return $output;
		}

		/**
		 * Adds a featured-image figure to the start of content when add_icatch is enabled.
		 *
		 * - オプションは ISP ごとに `cuerda_{isp}_add_icatch` を使用します。
		 * - キャプション表示の ON/OFF は `cuerda_{isp}_hide_icatch_caption` で制御します。
		 *   - 1 のとき figcaption を出力しない。
		 * - クレジット用のオプション/カスタムフィールドは以下を想定しています。
		 *   - 配信タイトル   : cuerda_{isp}_title
		 *   - 画像クレジット : cuerda_{isp}_cf_creator
		 *   - クレジットURL  : cuerda_{isp}_cf_creator_url
		 *   - キャプション元 : cuerda_{isp}_enclosure_alt (1=タイトル / それ以外=キャプション優先)
		 *
		 * @param string  $raw_html 元の本文 HTML.
		 * @param WP_Post $post     投稿オブジェクト.
		 * @param string  $isp      ISP キー.
		 * @return string figure を先頭に付加した本文 HTML.
		 */
		protected static function prepend_icatch_if_enabled( $raw_html, $post, $isp ) {
			if ( ! ( $post instanceof WP_Post ) ) {
				return $raw_html;
			}

			$post_id = (int) $post->ID;
			if ( $post_id <= 0 ) {
				return $raw_html;
			}

			$isp_key = sanitize_key( (string) $isp );
			if ( '' === $isp_key ) {
				return $raw_html;
			}

			$option_prefix = 'cuerda_' . $isp_key . '_';

			// 管理画面オプション: 本文冒頭にアイキャッチ画像を出力する.
			$add_icatch = (int) get_option( $option_prefix . 'add_icatch', 0 );
			if ( 1 !== $add_icatch ) {
				return $raw_html;
			}

			if ( ! has_post_thumbnail( $post_id ) ) {
				return $raw_html;
			}

			$thumb_id = (int) get_post_thumbnail_id( $post_id );
			if ( $thumb_id <= 0 ) {
				return $raw_html;
			}

			$thumb = wp_get_attachment_image_src( $thumb_id, 'full' );
			if ( ! is_array( $thumb ) || empty( $thumb[0] ) ) {
				return $raw_html;
			}

			$image_url = $thumb[0];

			$attachment    = get_post( $thumb_id );
			$image_title   = ( $attachment instanceof WP_Post ) ? (string) $attachment->post_title : '';
			$image_caption = ( $attachment instanceof WP_Post ) ? (string) $attachment->post_excerpt : '';

			// enclosure_alt: 1 ならタイトルを ALT に、それ以外はキャプション（空ならタイトル）.
			$enclosure_alt = (int) get_option( $option_prefix . 'enclosure_alt', 0 );
			if ( 1 === $enclosure_alt ) {
				$alt_caption = $image_title;
			} else {
				$alt_caption = $image_caption;
			}
			if ( '' === $alt_caption ) {
				$alt_caption = $image_title;
			}

			// 新オプション:
			// hide_icatch_caption: 1 なら <figcaption> 内にキャプション（画像キャプション／タイトル）を出力しない.
			// hide_icatch_credit : 1 なら <figcaption> 内にクレジット情報を出力しない.
			$hide_caption = (int) get_option( $option_prefix . 'hide_icatch_caption', 0 );
			$hide_credit  = (int) get_option( $option_prefix . 'hide_icatch_credit', 0 );

			$figure_html  = '<figure>' . "\n";
			$figure_html .= '<img src="' . esc_url( $image_url ) . '" alt="' . esc_attr( $alt_caption ) . '" />' . "\n";

			// 両方 1 の場合は <figcaption> 自体を出力しない（パターン4）。
			if ( 1 === $hide_caption && 1 === $hide_credit ) {
				$figure_html .= '</figure>' . "\n";
				return $figure_html . $raw_html;
			}

			// ここから <figcaption> を組み立て.
			// 配信元名称（チャンネルタイトル）: 未設定ならサイト名.
			$channel_title = (string) get_option( $option_prefix . 'title', '' );
			if ( '' === $channel_title ) {
				$channel_title = (string) get_bloginfo( 'name' );
			}

			// 画像クレジット用カスタムフィールド.
			$cf_creator_key     = (string) get_option( $option_prefix . 'cf_creator', '' );
			$cf_creator_url_key = (string) get_option( $option_prefix . 'cf_creator_url', '' );

			$creator_name = ( '' !== $cf_creator_key )
				? (string) get_post_meta( $post_id, $cf_creator_key, true )
				: '';
			$creator_url  = ( '' !== $cf_creator_url_key )
				? (string) get_post_meta( $post_id, $cf_creator_url_key, true )
				: '';

			// クレジット部分.
			$credit_part = '';
			if ( 1 !== $hide_credit ) {
				if ( '' !== $creator_name && '' !== $creator_url ) {
					$credit_part = sprintf(
						'<a href="%s">%s</a>',
						esc_url( $creator_url ),
						esc_html( $creator_name )
					);
				} else {
					$credit_part = sprintf(
						'<a href="%s">%s</a>',
						esc_url( home_url( '/' ) ),
						esc_html( $channel_title )
					);
				}
			}

			// キャプション部分（画像キャプション or タイトル）.
			$alt_esc      = esc_html( $alt_caption );
			$caption_part = '';
			if ( 1 !== $hide_caption && '' !== $alt_esc ) {
				$caption_part = $alt_esc;
			}

			// 両方のフラグに応じて figcaption を決定.
			// A) hide_caption=0, hide_credit=0 → 「<a>クレジット</a> ： キャプション」
			// B) hide_caption=1, hide_credit=0 → 「<a>クレジット</a>」
			// C) hide_caption=0, hide_credit=1 → 「キャプション」
			// D) hide_caption=1, hide_credit=1 → 上で return 済み（<figcaption>なし）
			$figcaption = '';
			if ( '' !== $credit_part && '' !== $caption_part ) {
				$figcaption = sprintf( '%s ： %s', $credit_part, $caption_part );
			} elseif ( '' !== $credit_part ) {
				$figcaption = $credit_part;
			} elseif ( '' !== $caption_part ) {
				$figcaption = $caption_part;
			}

			if ( '' !== $figcaption ) {
				$figure_html .= '<figcaption>' . $figcaption . '</figcaption>' . "\n";
			}

			$figure_html .= '</figure>' . "\n";

			return $figure_html . $raw_html;
		}
	}
}
