<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Processor' ) ) {
	// phpcs:disable Squiz.Commenting.ClassComment, Squiz.Commenting.FunctionComment, Squiz.Commenting.VariableComment, Generic.Commenting.DocComment, WordPress.NamingConventions.ValidVariableName -- Legacy processor mixes DOM APIs, callback signatures, and localized inline docs that do not map cleanly to these sniffs.
	class Cuerda_Content_Processor {

		/**
		 * 本文加工の統合パイプライン
		 *
		 * @param string  $html
		 * @param string  $isp
		 * @param array   $cfg   content-config.php の ISP 別設定
		 * @param WP_Post $post
		 * @return string
		 */
		public static function process( $html, $isp, $cfg = array(), $post = null ) {
			// Only inline-first divs need their breaks kept until the GNF paragraph pass.
			$gnf_inline_div = 'gnf' === $isp && preg_match( '/<div\b[^>]*>\s*<(?:span|a|em|strong)\b/i', (string) $html );
			// 入力の安全化
			$content = self::sanitize_input( $html, $isp, $cfg, $post );

			// YouTube 埋め込み（必要なときのみ）
			// - content-config.php: ['youtube_enabled' => true] で有効化
			// - apply_youtube() は iframe/URL を検出して先頭に <iframe> を追加
			$content = self::apply_youtube( $content, $isp, $cfg, $post );

			// 連想配列に格納された特定の正規表現を削除
			$content = self::apply_regular_expression_delete( $content, $isp );

			// lnr では Instagram Reel 埋め込みを無条件で削除
			$content = self::remove_instagram_reel_embeds( $content, $isp );
			$content = self::remove_orphan_instagram_embed_scripts( $content, $isp );

			// SNS埋め込みタグをトークン化して一時退避（復元は別の後段で）
			$content_cfg = self::content_cfg_for_isp( $isp );
			$content     = self::preserve_social_embeds( $content, $isp, $content_cfg );

			// 入力直後〜初期整形あたりで最初に実施
			$content = self::normalize_tag_internal_whitespace( $content );

			// 制御コードを削除（全 ISP 共通 / UTF-8 対応）
			$content = self::remove_control_codes( $content, $isp, $cfg, $post );

			// 不正なシングルクォートをダブルクォートに置換（タグ属性のみ対象）
			$content = self::normalize_attr_quotes( $content, $isp, $cfg, $post );

			// 閉じタグの直前にある無意味な半角/全角スペースを削除
			$content = self::trim_spaces_around_tags( $content, $isp, $cfg, $post );

			// aリンク除去— 全ISP共通
			$content = self::remove_anchor_links( $content, $isp, $cfg, $post );
			$content = self::repair_preserved_anchor_block_paragraphs( $content, $isp, $cfg, $post );

			// figcaption が無い figure にだけ自動補完する
			$content = self::ensure_figcaption( $content, $isp, $cfg, $post );

			// キャプション適正化
			$content = self::normalize_captions_lnr( $content, $isp, $cfg, $post );

			// UL / OL 修復（content-config を内部で参照）
			$content = self::maybe_fix_unordered_lists( $content, $isp, $cfg, $post );
			$content = self::maybe_fix_ordered_lists( $content, $isp, $cfg, $post );

			// table 除去（3値ロジック：content-config 明示 > 管理画面）
			$content = self::maybe_remove_tables( $content, $isp, $cfg, $post );

			// Ver3 互換: table を inline/block 変換（remove_table とは独立）
			$content = Cuerda_Content_Steps::transform_tables_v3( $content, $isp, $cfg, $post );

			// 全ISP共通の軽量ノーマライズ
			$content = self::normalize_common_light( $content );

			$html = self::maybe_remove_script_tags( $html, $content_config ?? array() );

			// 明示的に禁止されたタグの削除（SNS埋め込みは preserve_social_embeds() で退避済み）
			$pattern = '/<\s*(?:iframe|script|style)(\s+|>)[\s\S]*?<\s*\/(?:iframe|script|style)\s*>/imsu';
			$content = preg_replace( $pattern, '', $content );

			// $content = nl2br( $content ); あるいは preg_replace で \n→<br>
			if ( ! empty( $content_cfg['nl2br_outside_tags'] ) ) {
				// kses 許可に <br> が無いなら無意味なのでスキップ
				if ( ! empty( $kses_allow ) && isset( $kses_allow['br'] ) ) {
					$content = self::nl2br_outside_tags( $content );
				}
			}

			// 許可タグ以外の除去（allowed-html.php を元に wp_kses でサニタイズ）
			$content = self::enforce_allowed_html_from_file( $content, $isp, $content_cfg );

			// 明示的に禁止された属性の削除
			$content_cfg = self::content_cfg_for_isp( $isp ); // 念のため確実にここでも
			$content     = self::strip_denied_attributes( $content, $isp, $content_cfg );
			$content     = self::strip_elements_keep_inner( $content, $content_cfg );

			// 図版・キャプション等の最終クリーニング
			if ( ! empty( $cfg[ $isp ]['figure_cleanup'] ) ) {
				$content = self::cleanup_figures( $content, $isp, $cfg, $post );
			}

			// div 剥がし（SNS 復元の前）
			$content = self::remove_div_tags_keep_inner( $content );

			// SNS埋め込みを復元（lnr の Instagram blockquote は最終段で復元するため、ここでは保持する）
			$content = self::restore_social_embeds_and_transform( $content, $isp, $content_cfg, false );

			// 復元直後に script を最終除去（復活対策）
			$content = self::maybe_remove_script_tags( $content, $content_cfg );

			// dcm 専用で、tableタグにスタイル付与
			$content = self::apply_table_styles_dcm( $content, $isp, $cfg );

			// 末尾ステップ: 任意文字列削除（全 ISP 共通）
			$content = self::delete_configured_sentences( $content, $isp );

			// 相対パスの画像URLを絶対URLに補完（imgタグのみ）
			$content = self::fix_relative_img_src( $content );

			// 画像パスが不正（http/https または / で始まらない）な <img> を削除
			$content = self::drop_img_with_invalid_src( $content );

			// リンクが相対パスの場合、サイトFQDNを補って絶対パスにする（aタグの href 属性のみ・常時実行）
			$content = self::absolutize_relative_anchor_hrefs( $content );

			// リンクパスが非httpsの場合強制的にhttpsに変換する（内部・外部問わず／クォート両対応）
			$content = self::force_https_in_anchor_hrefs( $content );

			// リンクパスが不正（http/https または / で始まらない、または空）な <a> を削除（テキストは残す）
			$content = self::remove_invalid_anchors_keep_text( $content );

			// 空の alt をタイトルで補完（config で有効時のみ）
			$content = self::apply_fix_empty_alt( $content, $isp, $cfg, $post );

			// 意図せずエスケープされたコメントタグをデコードしコメント内容が表示されないようにする
			$content = self::sanitize_escaped_comments( $content );

			// data-src を src に修正（全ISP共通）
			$content = self::fix_img_data_src( $content );

			// ISPごとのタグ変換
			$content = self::apply_transform_rules( $content, $isp, $cfg );

			// プレーンテキストモードなら、ここで段落化して確定（以降の改行系は不要）
			if ( self::is_plaintext_mode( $isp, $cfg ) ) {
				$content = self::maybe_convert_plaintext( $content, $isp, $cfg, $post );

				// 段落化後に復元（instagram を段落化処理に巻き込まない）
				$content = self::restore_social_embeds_and_transform( $content, $isp, $content_cfg, true );

				$content = self::remove_instagram_reel_embeds( $content, $isp );
				$content = self::remove_orphan_instagram_embed_scripts( $content, $isp );
				$content = self::cleanup_lnr_instagram_reel_artifacts( $content, $isp );

				return (string) $content;
			}

			// 非プレーンテキスト：改行→<br>補完 → 過剰な <br> の正規化
			$content = self::add_br_for_linebreaks( $content, $isp, $cfg, $post );
			$content = self::squash_empty_lines( $content, $isp, $cfg, $post );
			$content = self::remove_leading_newlines( $content, $isp, $cfg, $post );

			// 3個以上連続した br 要素を2個にまとめる
			$content = self::normalize_br( $content );

			// 終了タグ直後の <br> を削除（全 ISP 常時実行）
			$content = self::remove_br_after_closing_tag( $content, $isp, $cfg, $post );

			// 3個以上の <br> を 2個に圧縮（全ISP共通・常時実行）
			$content = self::collapse_consecutive_br( $content );

			// 段落先頭の余計な <br> を除去し、<br> しか入っていない空段落を削除
			$content = self::trim_leading_br_in_paragraphs( $content );
			$content = self::remove_br_only_paragraphs( $content );

			// br→p（安全条件付き）
			if ( ! empty( $cfg['wrap_br_to_p'] ) && ! $gnf_inline_div ) {
				$content = self::wrap_br_text_into_p( $content, $isp, $cfg, $post );
			}

			// 空の p/h/span の削除（区切り文字も考慮）
			if ( ! empty( $cfg['remove_empty_inline'] ) ) {
				$content = self::remove_empty_inline_blocks( $content, $isp, $cfg, $post );
			}

			// wpautop が figure / anchor / comment 周辺に残した孤立 </p> を除去
			$content = self::remove_orphan_closing_paragraphs( $content );

			// <li><p>…</p></li> → <li>…</li>
			if ( ! empty( $cfg['flatten_li_p'] ) ) {
				$content = self::flatten_li_paragraphs( $content, $isp, $cfg, $post );
			}

			// 空行以外の行の先頭がHTMLタグではない、又はインライン要素タイプから始まる場合、先頭に p タグ、末尾に p 終了タグをマークアップ
			if ( self::should_treat_as_plaintext( $content ) && ! $gnf_inline_div ) {
				$content = self::autop_lines( $content, $isp, $cfg, $post );
			}
			if ( 'gnf' === $isp ) {
				$content = self::gnf_wrap_uncontained_inline_content( $content );
			}

			// (1) <p>直下が media/script/noscript だけの段落をアンラップ
			$content = self::unwrap_media_block_paragraphs( $content );

			// (2) loading="..." を一括除去（img/iframe/video/audio/embed/source）
			$content = self::strip_loading_attributes( $content );

			// (3) YouTube の nocookie → www に正規化
			$content = self::normalize_youtube_embed_domains( $content );

			// (4) ISP 方針で iframe の width/height を落とす
			if ( ! empty( $cfg['strip_iframe_dimensions'] ) ) {
				$content = self::strip_dimension_attributes( $content, 'iframe' );
			}

			if ( $isp === 'ldn' ) {
				$content = self::ldn_force_bulleted_paragraphs( $content );
			}

			// isn / ldn：連続「・…<br>」を <p> に束ねる
			if ( $isp === 'isn' || $isp === 'ldn' ) {
				$content = self::ldn_force_bulleted_paragraphs( $content );
			}

			if ( $isp === 'trl' ) {
				$content = self::trl_collapse_dt_dd_pairs( $content );
			}

			// 最終段でSNS埋め込みを復元（lnr の Instagram 埋め込みはここまで保護される）
			$content = self::restore_social_embeds_and_transform( $content, $isp, $content_cfg, true );
			$content = self::remove_instagram_reel_embeds( $content, $isp );
			$content = self::remove_orphan_instagram_embed_scripts( $content, $isp );

			// Instagram の公式埋め込みは、復元直前にトークンへ置換されるため、
			// wpautop / 段落化 / 改行補完の影響で <p> / <br> が混入するケースがある。
			// 公式埋め込みそのものは触らず「外側だけ」正規化する。
			$content = self::normalize_instagram_embed_markup( $content );

			// <p><script>...</script></p> 等のラップ除去（保険）
			$content = self::unwrap_media_block_paragraphs( $content );
			$content = self::merge_image_caption_paragraphs( $content, $isp );
			$content = self::remove_trailing_breaks_in_caption_tags( $content );
			$content = self::trim_media_paragraph_whitespace( $content );
			$content = self::normalize_ant_trailing_breaks( $content, $isp );
			$content = self::normalize_lnr_breaks_before_paragraphs( $content, $isp );
			$content = self::cleanup_lnr_instagram_reel_artifacts( $content, $isp );
			if ( 'gnf' === $isp ) {
				$content = self::gnf_collapse_br_in_paragraphs( $content );
			}

			return (string) $content;
		}

		/**
		 * 入力の安全化
		 */
		private static function sanitize_input( $html, $isp, $cfg, $post ) {
			return is_string( $html ) ? $html : '';
		}

		/**
		 * content-config.php を読み、ISPごとの配列を返す（キャッシュ付き）
		 */
		private static function content_cfg_for_isp( $isp ) {
			static $CACHE = null;
			if ( $CACHE === null ) {
				$file  = __DIR__ . '/content-config.php'; // 配置に合わせて調整
				$cfg   = is_readable( $file ) ? include $file : array();
				$CACHE = is_array( $cfg ) ? $cfg : array();
			}
			$isp = (string) $isp;
			return $CACHE[ $isp ] ?? array();
		}

		/**
		 * 制御コードを削除（全 ISP 共通 / UTF-8 対応）
		 * \x00-\x09
		 * → NULL (0x00) から 水平タブ (0x09) までの制御コード。
		 * （例：NUL, SOH, STX, ETX, EOT, ENQ, ACK, BEL, BS, TAB）
		 *
		 * \x0B
		 * → 垂直タブ (VT)。あまり使われない制御コード。
		 *
		 * \x0C
		 * → フォームフィード (FF)。印刷時の改ページに使用されていたコード。
		 *
		 * \x0E-\x1F
		 * → シフトアウト (SO, 0x0E) から ユニットセパレータ (US, 0x1F) までの制御コード群。
		 * （例：SO, SI, DLE, DC1〜DC4, NAK, SYN, ETB, CAN, EM, SUB, ESC, FS, GS, RS, US）
		 *
		 * \x7F
		 * → DEL (削除文字)。ASCIIで「削除」を意味する制御コード。
		 */
		public static function remove_control_codes( $content, $isp, $cfg, $post ) {
			return preg_replace( '/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]+/u', '', (string) $content );
		}

		/**
		 * 閉じタグの直前にある無意味な半角/全角スペースを削除
		 */
		public static function trim_spaces_around_tags( $content, $isp, $cfg, $post ) {
			// 「閉じタグの直前にある無意味な半角/全角スペース」を削除
			return preg_replace( '/>(?:[ 　]+)</u', '><', (string) $content );
		}

		/**
		 * 本文に YouTube 埋め込みを追加（冒頭）
		 * - content-config.php: ['youtube_enabled' => true] のとき有効
		 * - CF 名は content-config の 'cf_youtube_meta_key' 優先、なければグローバル option 'cuerda_total_cf_youtube'
		 * - CF / 全 postmeta / 本文 から iframe or URL を検出
		 */
		public static function apply_youtube( $content, $isp, $cfg, $post ) {

			if ( ! $post instanceof WP_Post ) {
				// error_log('[CFT] apply_youtube: $post is not WP_Post, skipped.');
				return $content;
			}

			if ( empty( $cfg['youtube_enabled'] ) ) {
				return $content;
			}

			if ( self::has_youtube_iframe_in_body( $content ) ) {
				return $content; // 既存の <iframe> を尊重し、一切触らない
			}

			// 1) CF キー決定（content-config > グローバルオプション）
			$cf_key = '';
			if ( ! empty( $cfg['cf_youtube_meta_key'] ) && is_string( $cfg['cf_youtube_meta_key'] ) ) {
				$cf_key = $cfg['cf_youtube_meta_key'];
				// error_log("[CFT] apply_youtube: using cf_youtube_meta_key='{$cf_key}' from content-config.");
			} else {
				$cf_key = (string) Cuerda_Options_Helper::opt( 'cuerda_total_cf_youtube', '' );
				// if ($cf_key === '') { ... }
			}

			$raw_val = '';
			if ( $cf_key !== '' ) {
				$raw_val = get_post_meta( $post->ID, $cf_key, true );
				if ( is_array( $raw_val ) ) {
					$raw_val = (string) reset( $raw_val );
				}
				// if ($raw_val === '' || $raw_val === null) { ... }
			}

			// 2) 埋め込みの決定
			$iframe = '';

			// 2-a) CF に <iframe>
			if ( is_string( $raw_val ) && stripos( $raw_val, '<iframe' ) !== false ) {
				$iframe = self::sanitize_iframe( $raw_val );
				// error_log('[CFT] apply_youtube: found iframe in CF.');

				// 2-b) CF に URL
			} elseif ( is_string( $raw_val ) && $raw_val !== '' ) {
				$iframe = self::build_youtube_iframe_from_text( $raw_val );
				// if ($iframe !== '') { ... }
			}

			// 2-c) 全 postmeta を総当り
			if ( $iframe === '' ) {
				$all_meta = get_post_meta( $post->ID );
				if ( is_array( $all_meta ) ) {
					foreach ( $all_meta as $k => $vals ) {
						foreach ( (array) $vals as $v ) {
							if ( ! is_string( $v ) || $v === '' ) {
								continue; }
							if ( stripos( $v, '<iframe' ) !== false && stripos( $v, 'youtube' ) !== false ) {
								$iframe = self::sanitize_iframe( $v );
								// error_log("[CFT] apply_youtube: found iframe in postmeta key '{$k}'.");
								break 2;
							}
							$tmp = self::build_youtube_iframe_from_text( $v );
							if ( $tmp !== '' ) {
								$iframe = $tmp;
								// error_log("[CFT] apply_youtube: built iframe from postmeta key '{$k}'.");
								break 2;
							}
						}
					}
				}
			}

			// 2-d) 本文から検出（<iframe> 優先→URL）
			if ( $iframe === '' ) {
				if ( preg_match( '#<iframe\b[^>]*src=["\']https?://[^"\']*youtube[^"\']*["\'][^>]*>.*?</iframe>#is', $content, $m ) ) {
					$iframe = self::sanitize_iframe( $m[0] );
					// error_log('[CFT] apply_youtube: found iframe in body.');
				} else {
					$iframe = self::build_youtube_iframe_from_text( $content );
					// if ($iframe !== '') { ... }
				}
			}

			// 3) 何も見つからなければ終了
			if ( $iframe === '' ) {
				// error_log('[CFT] apply_youtube: no iframe or URL found. skipped.');
				return $content;
			}

			// 4) 既に本文に同一 iframe が含まれていたら二重化しない
			$needle = trim( $iframe );
			if ( stripos( $content, $needle ) !== false ) {
				// error_log('[CFT] apply_youtube: iframe already present in body. not prepending.');
				return $content;
			}

			// 5) 冒頭に追加
			$content = $iframe . "\n" . $content;
			// error_log('[CFT] apply_youtube: iframe prepended successfully.');
			return $content;
		}

		/**
		 * タグ内ホワイトスペース正規化:
		 * 開始/終了タグの中（<...>）で、クォート外の \r \n \t や連続スペースを 1つの半角スペースへ圧縮。
		 * 引用符内（"...", '...'）の中身は完全に保護する。
		 *
		 * 例）
		 * <iframe
		 *   src="..."\n
		 *   width="500"
		 * >
		 *   → <iframe src="..." width="500">
		 *
		 * @param string $html HTML.
		 * @return string
		 */
		private static function normalize_tag_internal_whitespace( $html ) {
			$html   = (string) $html;
			$len    = strlen( $html );
			$out    = '';
			$in_tag = false;
			$quote  = '';

			for ( $i = 0; $i < $len; $i++ ) {
				$ch = $html[ $i ];

				if ( ! $in_tag ) {
					// タグ外
					if ( $ch === '<' ) {
						$in_tag = true;
						$out   .= '<';
					} else {
						$out .= $ch;
					}
					continue;
				}

				// タグ内
				if ( $quote !== '' ) {
					// 引用符内は生のまま
					if ( $ch === $quote ) {
						$quote = '';
					}
					$out .= $ch;
					continue;
				}

				// 引用符開始
				if ( $ch === '"' || $ch === "'" ) {
					$quote = $ch;
					$out  .= $ch;
					continue;
				}

				// タグ終端
				if ( $ch === '>' ) {
					// ' >' を避けるため直前スペースを削る
					$out    = rtrim( $out, " \t\r\n" );
					$out   .= '>';
					$in_tag = false;
					continue;
				}

				// クォート外のホワイトスペースは 1スペースに正規化
				if ( $ch === "\r" || $ch === "\n" || $ch === "\t" || $ch === ' ' ) {
					$out .= ' ';
					// 連続ホワイトスペースをまとめてスキップ
					while ( $i + 1 < $len ) {
						$nx = $html[ $i + 1 ];
						if ( $nx === ' ' || $nx === "\t" || $nx === "\n" || $nx === "\r" ) {
							++$i;
						} else {
							break;
						}
					}
					continue;
				}

				$out .= $ch;
			}

			return $out;
		}

		/** 任意テキストから YouTube videoId を抽出し、公式埋め込み <iframe> を生成（Ver3互換）
		 *  - youtube-nocookie.com → youtube.com に正規化
		 *  - watch?v= / youtu.be / shorts / embed など主要URLを網羅
		 *  - t= / start= の開始位置を /embed?start=秒 に変換
		 *  - loading 属性は付与しない（RSSでは不要）
		 */
		protected static function build_youtube_iframe_from_text( $text ) {
			if ( ! is_string( $text ) || $text === '' ) {
				return '';
			}

			// ざっくり URL を拾う
			if ( ! preg_match( '#https?://[^\s<>"\']+#i', $text, $m_url ) ) {
				return '';
			}
			$url = $m_url[0];

			// nocookie → www 正規化
			$url = preg_replace( '#^(https?:)?//(?:www\.)?youtube\-nocookie\.com#i', '$1//www.youtube.com', $url );

			$parts = wp_parse_url( $url );
			if ( empty( $parts['host'] ) ) {
				return '';
			}
			$host = strtolower( $parts['host'] );
			$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';
			$q    = array();
			if ( ! empty( $parts['query'] ) ) {
				wp_parse_str( $parts['query'], $q );
			}

			$vid = '';
			if ( $host === 'youtu.be' ) {
				$vid = ltrim( $path, '/' );
			} elseif ( strpos( $host, 'youtube.com' ) !== false && preg_match( '#^/(?:watch|shorts|embed)/?#i', $path ) ) {
				if ( preg_match( '#^/watch#i', $path ) ) {
					$vid = isset( $q['v'] ) ? (string) $q['v'] : '';
				} elseif ( preg_match( '#^/(?:shorts|embed)/([^/?#]+)#i', $path, $mm ) ) {
					$vid = $mm[1];
				}
			}
			if ( $vid === '' || ! preg_match( '#^[A-Za-z0-9_-]{6,15}$#', $vid ) ) {
				return '';
			}

			// start/t を秒へ
			$start = 0;
			if ( isset( $q['start'] ) && is_numeric( $q['start'] ) ) {
				$start = (int) $q['start'];
			} elseif ( ! empty( $q['t'] ) ) {
				if ( preg_match( '#(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?#i', (string) $q['t'], $mm ) && ( $mm[1] !== '' || $mm[2] !== '' || $mm[3] !== '' ) ) {
					$start = ( (int) ( ( $mm[1] !== '' ) ? $mm[1] : 0 ) ) * 3600 + ( (int) ( ( $mm[2] !== '' ) ? $mm[2] : 0 ) ) * 60 + ( (int) ( ( $mm[3] !== '' ) ? $mm[3] : 0 ) );
				} elseif ( preg_match( '#^\d+$#', (string) $q['t'] ) ) {
					$start = (int) $q['t'];
				}
			}

			$src = 'https://www.youtube.com/embed/' . rawurlencode( $vid );
			if ( $start > 0 ) {
				$src .= '?start=' . $start;
			}

			// 幅・高さ・loading は付けない（Ver3 互換）
			$attrs = array(
				'src'             => $src,
				'title'           => 'YouTube video player',
				'frameborder'     => '0',
				'allow'           => 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share',
				'referrerpolicy'  => 'strict-origin-when-cross-origin',
				'allowfullscreen' => null,
			);

			$html = '<iframe';
			foreach ( $attrs as $k => $v ) {
				if ( $v === null ) {
					$html .= ' ' . $k;
				} else {
					$html .= ' ' . $k . '="' . ( $k === 'src' ? esc_url( $v ) : esc_attr( (string) $v ) ) . '"';
				}
			}
			$html .= '></iframe>';
			return $html;
		}

		private static function has_youtube_iframe_in_body( $html ): bool {
			return (bool) preg_match(
				'#<iframe\b[^>]*\bsrc=["\']https?://(?:www\.)?(?:youtube\.com|youtube\-nocookie\.com)/embed/[^"\']+["\'][^>]*>.*?</iframe>#is',
				(string) $html
			);
		}

		/** テキストから YouTube 情報を抽出して配列で返す
		 * 返り値: ['video_id' => string, 'start' => int|null]
		 */
		private static function parse_youtube_from_text( $text ) {
			// テキスト中の URL を粗く拾う（最初の一致を採用）
			if ( ! preg_match( '#https?://[^\s<>"\']+#i', $text, $m_url ) ) {
				return array();
			}
			$url = $m_url[0];

			// nocookie → www 正規化（プロトコル相対含む）
			$url = preg_replace( '#^(https?:)?//(?:www\.)?youtube\-nocookie\.com#i', '$1//www.youtube.com', $url );

			$parts = wp_parse_url( $url );
			if ( empty( $parts['host'] ) ) {
				return array();
			}

			$host = strtolower( (string) $parts['host'] );
			$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';

			// 1) youtu.be/VIDEO
			if ( $host === 'youtu.be' ) {
				$video_id = ltrim( $path, '/' );

				// 2) youtube.com/shorts/VIDEO
			} elseif ( strpos( $host, 'youtube.com' ) !== false && preg_match( '#^/shorts/([^/?#]+)#i', $path, $mm ) ) {
				$video_id = $mm[1];

				// 3) youtube.com/embed/VIDEO
			} elseif ( strpos( $host, 'youtube.com' ) !== false && preg_match( '#^/embed/([^/?#]+)#i', $path, $mm ) ) {
				$video_id = $mm[1];

				// 4) youtube.com/watch?v=VIDEO
			} elseif ( strpos( $host, 'youtube.com' ) !== false && preg_match( '#^/watch#i', $path ) ) {
				$q = array();
				if ( ! empty( $parts['query'] ) ) {
					wp_parse_str( $parts['query'], $q );
				}
				$video_id = isset( $q['v'] ) ? (string) $q['v'] : '';
			} else {
				return array();
			}

			// VIDEO ID 妥当性（11文字が一般的）。ゆるめに 6〜15 を許容
			if ( ! preg_match( '#^[A-Za-z0-9_-]{6,15}$#', (string) $video_id ) ) {
				return array();
			}

			// 開始秒 (t= / start=)
			$start = null;
			$q     = array();
			if ( ! empty( $parts['query'] ) ) {
				wp_parse_str( $parts['query'], $q );
			}
			if ( isset( $q['start'] ) && is_numeric( $q['start'] ) ) {
				$start = (int) $q['start'];
			} elseif ( isset( $q['t'] ) ) {
				$start = self::parse_youtube_time_to_seconds( (string) $q['t'] );
			}

			return array(
				'video_id' => $video_id,
				'start'    => $start,
			);
		}

		/** t=1h2m3s / t=90 / 1m30s などを秒へ */
		private static function parse_youtube_time_to_seconds( $t ) {
			$t = trim( (string) $t );
			// h m s 形式
			if ( preg_match( '#(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?#i', $t, $mm ) && ( $mm[1] !== '' || $mm[2] !== '' || $mm[3] !== '' ) ) {
				$h = (int) ( ( $mm[1] !== '' ) ? $mm[1] : 0 );
				$m = (int) ( ( $mm[2] !== '' ) ? $mm[2] : 0 );
				$s = (int) ( ( $mm[3] !== '' ) ? $mm[3] : 0 );
				return $h * 3600 + $m * 60 + $s;
			}
			// 純数字
			if ( preg_match( '#^\d+$#', $t ) ) {
				return (int) $t;
			}
			return 0;
		}

		/**
		 * 指定タグから width/height 属性を除去（RSS用）
		 */
		private static function strip_dimension_attributes( $html, $tags = 'iframe|img|video' ) {

			$html = (string) $html;
			$tags = (string) $tags;

			// width=... / height=... を開始タグ内から削除（値の有無・引用の有無を許容）
			$pattern = '/(<(?:' . $tags . ')\b[^>]*?)\s+(?:width|height)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)([^>]*>)/i';

			// 同一タグ内に複数回現れる場合に備えて数回繰り返す
			for ( $i = 0; $i < 3; $i++ ) {
				$before = $html;
				$html   = preg_replace( $pattern, '$1$2', $html );
				if ( $before === $html ) {
					break;
				}
			}

			// 属性削除後に生じた余分なスペースを軽く整形
			$html = preg_replace( '/<(\w+)\s{2,}/', '<$1 ', $html );
			return $html;
		}

		/** 安全な属性だけを許可して iframe をサニタイズ */
		protected static function sanitize_iframe( $content ) {
			$allowed = array(
				'iframe' => array(
					'src'             => true,
					'width'           => true,
					'height'          => true,
					'frameborder'     => true,
					'allow'           => true,
					'allowfullscreen' => true,
					'loading'         => true,
					'title'           => true,
					'referrerpolicy'  => true,
				),
			);
			return wp_kses( $content, $allowed );
		}

		/**
		 * img/iframe/video/audio/embed/source から loading 属性を除去（RSS最終出力用）
		 */
		private static function strip_loading_attributes( $html ) {

			$html = (string) $html;

			// 対象タグ
			$tags = 'img|iframe|video|audio|embed|source';

			// 開始タグ内の loading=... を除去（値の有無/引用/空白/順序を許容）
			// 例: <img loading="lazy">, <iframe loading='eager'>, <video loading=lazy>
			$pattern = '/(<(?:' . $tags . ')\b[^>]*?)\s+loading\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)([^>]*>)/i';

			// 複数回現れる場合に備えて、変化がなくなるまで数回実行
			for ( $i = 0; $i < 3; $i++ ) {
				$before = $html;
				$html   = preg_replace( $pattern, '$1$2', $html );
				if ( $before === $html ) {
					break;
				}
			}

			// 属性削除で生じた余分な空白を軽く整える（開始タグ直前の複数スペース→1つ）
			$html = preg_replace( '/<(\w+)\s{2,}/', '<$1 ', $html );

			return $html;
		}

		/**
		 * 本文末尾にカスタムフィールドを追加
		 *
		 * @param string      $content 元の本文HTML
		 * @param string      $isp  ISPキー
		 * @param WP_Post|int $post 投稿オブジェクトまたはID
		 * @return string 加工後HTML
		 */
		public static function append_tail_custom_field_html( $content, $isp, $cfg, $post ) {
			$post_id    = is_object( $post ) ? $post->ID : (int) $post;
			$option_key = 'cuerda_' . $isp . '_cf_tailoutput';

			$cf_tailoutput = (string) Cuerda_Options_Helper::opt( $option_key, '' );

			if ( $post_id > 0 && $cf_tailoutput !== '' ) {
				$cf_infor = get_post_meta( $post_id, $cf_tailoutput, true );
				if ( ! empty( $cf_infor ) ) {
					$content .= "\n" . $cf_infor;
				}
			}

			return $content;
		}

		// タグ属性内のシングルクォート値をダブルクォートに正規化
		private static function normalize_attr_quotes( $content, $isp, $cfg, $post ) {
			return preg_replace_callback(
				'/<([a-z][^\s>\/]*)(\s[^>]*?)?>/iu',   // タグ全体を対象（閉じタグは対象外）
				function ( $m ) {
					$tag = $m[0];

					// <script> / <style> は触らない（JS/CSSのクォート破壊防止）
					$lower = strtolower( $m[1] );
					if ( $lower === 'script' || $lower === 'style' ) {
						return $tag;
					}

					// 属性のうち、値が単一引用符のものだけ " に置換
					// 例:  data-x='y'  →  data-x="y"
					$attrRe = '/(\s)([a-zA-Z_:][\w:.\-]*?)\s*=\s*\'([^\'>]*)\'/u';
					return preg_replace( $attrRe, '$1$2="$3"', $tag );
				},
				(string) $content
			);
		}


		/**
		 * Aタグ除去（content-config の2フラグでISP毎に制御）
		 * - 同時trueは remove_a_all($atag) を優先
		 * - 未指定は get_option(cuerda_{$isp}_atag / _alink) にフォールバック
		 */
		private static function remove_anchor_links( $content, $isp, $cfg, $post ) {
			if ( ! is_string( $content ) || $content === '' ) {
				return '';
			}

			$anchor_policy = self::resolve_anchor_policy( $isp, $cfg );
			if ( $anchor_policy === 'all' ) {
				return preg_replace( '/<a\b[^>]*>.*?<\/a>/is', '', (string) $content );
			}
			if ( $anchor_policy === 'strip' ) {
				return preg_replace( '/<a\b[^>]*>(.*?)<\/a>/is', '$1', (string) $content );
			}

			return $content;
		}

		/**
		 * Aタグ処理ポリシーを解決
		 *
		 * @return string all|strip|keep
		 */
		private static function resolve_anchor_policy( $isp, $cfg ) {
			if ( ! is_array( $cfg ) ) {
				$cfg = array();
			}

			// 0) force（最優先）
			// 'anchor' => 'all' | 'strip' | false | null
			$force_anchor = null;
			if ( isset( $cfg['force'] ) && is_array( $cfg['force'] ) ) {
				$force_anchor = $cfg['force']['anchor'] ?? null;
			}

			if ( $force_anchor === 'all' ) {
				return 'all';
			}
			if ( $force_anchor === 'strip' ) {
				return 'strip';
			}
			if ( $force_anchor === false ) {
				return 'keep';
			}

			// 1) content-config のフラグ（true/false/未設定）を取得
			$cfg_remove_all = array_key_exists( 'remove_a_all', $cfg ) ? (bool) $cfg['remove_a_all'] : null;
			$cfg_strip_keep = array_key_exists( 'strip_a_keep_text', $cfg ) ? (bool) $cfg['strip_a_keep_text'] : null;

			// 2) 未指定(null)なら管理画面オプションへフォールバック
			if ( $cfg_remove_all === null ) {
				$atag_raw       = Cuerda_Options_Helper::opt( "cuerda_{$isp}_atag", 0 );
				$cfg_remove_all = ( $atag_raw !== '' && (int) $atag_raw === 1 );
			}
			if ( $cfg_strip_keep === null ) {
				$alink_raw      = Cuerda_Options_Helper::opt( "cuerda_{$isp}_alink", 0 );
				$cfg_strip_keep = ( $alink_raw !== '' && (int) $alink_raw === 1 );
			}

			// 3) 実行（優先順位: remove_a_all > strip_a_keep_text）
			if ( $cfg_remove_all ) {
				return 'all';
			}
			if ( $cfg_strip_keep ) {
				return 'strip';
			}

			return 'keep';
		}

		/**
		 * wpautop が block 要素ラップの a タグ周辺へ混入させた </p> を修復
		 *
		 * preserve 方針の ISP だけを対象に、
		 * `<a ...></p>` → `<p><a ...>`、`<p></a></p>` → `</a></p>` へ戻す。
		 */
		private static function repair_preserved_anchor_block_paragraphs( $content, $isp, $cfg, $post ) {
			if ( self::resolve_anchor_policy( $isp, $cfg ) !== 'keep' ) {
				return (string) $content;
			}

			$content = (string) $content;
			$content = preg_replace(
				'/(^|\R)\h*(<a\b[^>]*>)\h*<\/p>\h*(?=\R|$)/iu',
				'$1<p>$2',
				$content
			);
			$content = preg_replace(
				'/(^|\R)\h*<p>\h*<\/a>\h*<\/p>/iu',
				'$1</a></p>',
				$content
			);

			return (string) $content;
		}

		/**
		 * プレーンテキストモードが「実際に有効か」を判定
		 * - ISP がプレーンテキスト機能をサポートしている（supports_plaintext）
		 * - かつ ユーザーオプション（cuerda_{$isp}_text_html 等）が 1
		 */
		private static function is_plaintext_mode( $isp, $cfg ) {
			if ( empty( $cfg['supports_plaintext'] ) ) {
				return false;
			}
			$option_key = ! empty( $cfg['plaintext_option_key'] )
				? (string) $cfg['plaintext_option_key']
				: 'cuerda_' . $isp . '_text_html';
			$text_html  = (int) Cuerda_Options_Helper::int( $option_key, 0 );
			return ( $text_html === 1 );
		}

		/**
		 * プレーンテキストの本文をHTML化する
		 */
		public static function maybe_convert_plaintext( $content, $isp, $cfg, $post ) {
			// 実際に有効でなければ原文のまま
			if ( ! self::is_plaintext_mode( $isp, $cfg ) ) {
				return (string) $content;
			}

			// 1) すべての HTML タグを除去（改行は保持）
			$plain = wp_strip_all_tags( (string) $content, true );

			// 2) 改行を LF に正規化
			$plain = preg_replace( "/\r\n|\r|\n/u", "\n", $plain );
			$plain = trim( $plain );
			if ( $plain === '' ) {
				return '';
			}

			// 3) 改行で段落化
			$paragraphized = '<p>' . preg_replace( "/\n/u", "</p>\n<p>", $plain ) . '</p>';

			return (string) $paragraphized;
		}


		// figcaption が無い <figure> にだけ自動補完する（統一シグネチャ版）
		private static function ensure_figcaption( $content, $isp, $cfg, $post ) {
			// content-config: 未設定は無効 / true で有効
			$force = array_key_exists( 'force_figcaption', (array) $cfg ) ? (bool) $cfg['force_figcaption'] : false;
			if ( ! $force ) {
				return $content;
			}

			// figcaption に入れるテキストを決定（ISPタイトルがあれば優先）
			// ※ プラグイン方針に合わせて Options Helper を使用
			$title = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_title', '' );
			if ( '' === $title ) {
				$title = get_bloginfo( 'name' );
			}
			$caption = esc_html( (string) $title );

			$empty_is_missing = ! empty( $cfg['figcaption_empty_is_missing'] );

			// figure 単位で処理：既に figcaption があれば何もしない（空扱い設定なら埋める）
			$result = preg_replace_callback(
				'/<figure\b[^>]*>.*?<\/figure>/imsu',
				function ( $m ) use ( $caption, $empty_is_missing ) {
					$figure = $m[0];

					// すでに figcaption があるか？
					if ( preg_match( '/<figcaption\b[^>]*>.*?<\/figcaption>/imsu', $figure ) ) {
						// 空の figcaption を「無い」とみなして埋めるオプション
						if ( $empty_is_missing && preg_match( '/<figcaption\b[^>]*>\s*<\/figcaption>/imsu', $figure ) ) {
							return preg_replace(
								'/(<figcaption\b[^>]*>)(\s*)<\/figcaption>/imsu',
								'$1' . $caption . '</figcaption>',
								$figure,
								1
							);
						}
						// 既存の figcaption は尊重（上書きしない）
						return $figure;
					}

					// figcaption が無い → 閉じ </figure> 直前に補完
					return preg_replace(
						'/<\/figure>\s*$/imsu',
						'<figcaption>' . $caption . '</figcaption></figure>',
						$figure,
						1
					);
				},
				(string) $content
			);

			return is_string( $result ) ? $result : $content;
		}

		/**
		 * UL/LI の構造修復:
		 *  - 孤立 <li> を <ul> で包む（連続する兄弟 <li> 単位でグルーピング）
		 *  - <ul> の直下が単一の <ul> で他要素が無いとき一重化
		 *  - DOMDocument による自動クローズで開始/終了タグの欠落も補正
		 */
		public static function maybe_fix_unordered_lists( $content, $isp, $cfg, $post ) {
			$cc = is_array( $cfg ) ? $cfg : array();
			if ( ! empty( $cc['ul_fix']['enabled'] ) ) {
				return self::fix_unordered_lists(
					$content,
					(bool) ( $cc['ul_fix']['wrap_orphan_li'] ?? true ),
					(bool) ( $cc['ul_fix']['dedupe_nested_ul'] ?? true )
				);
			}
			return $content;
		}

		public static function maybe_fix_ordered_lists( $content, $isp, $cfg, $post ) {
			$cc = is_array( $cfg ) ? $cfg : array();
			if ( ! empty( $cc['ol_fix']['enabled'] ) ) {
				return self::fix_ordered_lists(
					$content,
					(bool) ( $cc['ol_fix']['wrap_orphan_li'] ?? true ),
					(bool) ( $cc['ol_fix']['dedupe_nested_ol'] ?? true )
				);
			}
			return $content;
		}

		public static function fix_unordered_lists( $content, $wrap_orphan_li = true, $dedupe_nested_ul = true ) {
			$content = (string) $content;

			// DOM 準備（フラグメントなので div コンテナでラップ）
			$container_html = '<div id="__cft_ulroot__">' . $content . '</div>';

			$dom = new DOMDocument( '1.0', 'UTF-8' );
			// 不正HTMLも読み込めるよう libxml エラーを握りつぶす
			$prev = libxml_use_internal_errors( true );
			$dom->loadHTML(
				'<?xml encoding="utf-8" ?>' . $container_html,
				LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED
			);
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );

			$xpath = new DOMXPath( $dom );
			$root  = $xpath->query( '//*[@id="__cft_ulroot__"]' )->item( 0 );
			if ( ! $root ) {
				return $content; // 予防的
			}

			// 1) 孤立 <li> を連続グループごとに <ul> で包む
			if ( $wrap_orphan_li ) {
				// root 配下を順に走査し、UL/OL 以外の親直下に現れる <li> を検出
				$walker = function ( DOMNode $parent ) use ( &$walker, $dom ) {
					if ( ! $parent->hasChildNodes() ) {
						return;
					}

					$buffer = array();
					$flush  = function () use ( &$buffer, $dom, $parent ) {
						if ( empty( $buffer ) ) {
							return;
						}
						// 連続<li>群を <ul> で包む
						$ul = $dom->createElement( 'ul' );
						// バッファの順に parent から取り外して <ul> に移す
						foreach ( $buffer as $li ) {
							$ul->appendChild( $li );
						}
						// 挿入位置: 最初の group の直前
						$anchor = $ul->firstChild ? $ul->firstChild : $ul;
						$first  = $ul->firstChild ? $ul->firstChild : null;

						// バッファ先頭の直前に <ul> を挿入
						$first_in_buffer = $ul->firstChild ? $ul->firstChild : null; // ダミー
						// 実際の挿入は最初に抽出した<li>の直前
						$first_li = $ul->firstChild; // この時点では空なので後で参照不可
						// 代わりに buffer[0]（既に親から取り外されている）を覚えられないため、
						// 親の childNodes を走査して空き位置を検出できない。
						// → 対策: 取り外す前に参照ノードを記憶しておく。
					};
					// 参照ノード記憶付きでやり直し
				};

				// 上のクロージャは途中で挿入位置の問題があるため、明示的な一周で実装
				$queue = array( $root );
				while ( $queue ) {
					/** @var DOMNode $node */
					$node = array_shift( $queue );
					// 子も見る
					foreach ( iterator_to_array( $node->childNodes ?? array() ) as $child ) {
						if ( $child instanceof DOMElement ) {
							$queue[] = $child;
						}
					}
					// UL/OL の直下はスキップ（既に正しい親）
					if ( $node instanceof DOMElement ) {
						$tag = strtolower( $node->tagName );
						if ( $tag === 'ul' || $tag === 'ol' ) {
							continue;
						}
					}

					// 兄弟を走査し、連続<li>の塊を見つけて包む
					$children = iterator_to_array( $node->childNodes ?? array() );
					$i        = 0;
					while ( $i < count( $children ) ) {
						$run      = array();
						$startRef = null;
						// 連続する<li>を収集
						while ( $i < count( $children ) ) {
							$c = $children[ $i ];
							if ( $c instanceof DOMElement && strtolower( $c->tagName ) === 'li' ) {
								if ( $startRef === null ) {
									$startRef = $c;
								}
								$run[] = $c;
								++$i;
							} elseif ( $c instanceof DOMText && trim( $c->nodeValue ) === '' && ! empty( $run ) ) {
								// 連続<li>の間の空白は run に含めず飛ばす（次で継続判定）
								++$i;
							} else {
								break;
							}
						}

						if ( ! empty( $run ) ) {
							// すでに親が UL/OL なら何もしない
							$parentTag = ( $run[0]->parentNode instanceof DOMElement ) ? strtolower( $run[0]->parentNode->tagName ) : '';
							if ( $parentTag !== 'ul' && $parentTag !== 'ol' ) {
								$ul = $dom->createElement( 'ul' );
								// startRef の直前に <ul> を挿入
								$node->insertBefore( $ul, $startRef );
								// run の要素を順に <ul> に移動（移動すると $children は古くなるので注意）
								foreach ( $run as $li ) {
									$ul->appendChild( $li );
								}
							}
						} else {
							++$i;
						}
					}
				}
			}

			// 2) <ul> 直下が単一の <ul> だけ（LIs が無い）なら一重化
			if ( $dedupe_nested_ul ) {
				while ( true ) {
					$changed = false;
					$uls     = $xpath->query( '//ul' );
					foreach ( $uls as $ul ) {
						// 子要素を数える
						$childElements = array();
						foreach ( iterator_to_array( $ul->childNodes ?? array() ) as $c ) {
							if ( $c instanceof DOMElement ) {
								$childElements[] = $c;
							}
						}
						if ( count( $childElements ) === 1 && strtolower( $childElements[0]->tagName ) === 'ul' ) {
							$inner = $childElements[0];
							// inner の子を外側の ul に移動
							foreach ( iterator_to_array( $inner->childNodes ?? array() ) as $grand ) {
								$ul->insertBefore( $grand, $inner );
							}
							$ul->removeChild( $inner );
							$changed = true;
						}
					}
					if ( ! $changed ) {
						break;
					}
				}
			}

			// 3) 出力（ラップ div を剥がす）
			$result = '';
			foreach ( iterator_to_array( $root->childNodes ?? array() ) as $child ) {
				$result .= $dom->saveHTML( $child );
			}
			return $result;
		}

		// 既存 fix_unordered_lists() の直後に追加
		public static function fix_ordered_lists( $content, $wrap_orphan_li = true, $dedupe_nested_ol = true ) {
			return self::fix_list_structure( $content, 'ol', $wrap_orphan_li, $dedupe_nested_ol );
		}

		/**
		 * 共通：UL/OL の構造修復
		 *  - 孤立 <li> を連続塊ごとに <ul>/<ol> で包む
		 *  - 親 <ul>/<ol> 直下が単一の <ul>/<ol> だけなら一重化
		 *  - DOMDocument による自動補完で欠落タグも補正
		 *
		 * @param string    $content
		 * @param 'ul'|'ol' $listTag
		 */
		protected static function fix_list_structure( $content, $listTag = 'ul', $wrap_orphan_li = true, $dedupe_nested = true ) {
			$content        = (string) $content;
			$container_html = '<div id="__cft_listroot__">' . $content . '</div>';

			$dom  = new DOMDocument( '1.0', 'UTF-8' );
			$prev = libxml_use_internal_errors( true );
			$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $container_html, LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );

			$xpath = new DOMXPath( $dom );
			$root  = $xpath->query( '//*[@id="__cft_listroot__"]' )->item( 0 );
			if ( ! $root ) {
				return $content;
			}

			// 1) 孤立 <li> を wrap（親が ul/ol でない直下に連続する <li> の塊）
			if ( $wrap_orphan_li ) {
				$queue = array( $root );
				while ( $queue ) {
					/** @var DOMNode $node */
					$node = array_shift( $queue );

					foreach ( iterator_to_array( $node->childNodes ?? array() ) as $child ) {
						if ( $child instanceof DOMElement ) {
							$queue[] = $child;
						}
					}

					if ( $node instanceof DOMElement ) {
						$tag = strtolower( $node->tagName );
						if ( $tag === 'ul' || $tag === 'ol' ) {
							continue; // 正しい親の下は対象外
						}
					}

					$children = iterator_to_array( $node->childNodes ?? array() );
					$i        = 0;
					while ( $i < count( $children ) ) {
						$run      = array();
						$startRef = null;

						while ( $i < count( $children ) ) {
							$c = $children[ $i ];
							if ( $c instanceof DOMElement && strtolower( $c->tagName ) === 'li' ) {
								if ( $startRef === null ) {
									$startRef = $c;
								}
								$run[] = $c;
								++$i;
							} elseif ( $c instanceof DOMText && trim( $c->nodeValue ) === '' && ! empty( $run ) ) {
								// 連続<li>の間の空白はスキップして継続
								++$i;
							} else {
								break;
							}
						}

						if ( ! empty( $run ) ) {
							$parentTag = ( $run[0]->parentNode instanceof DOMElement ) ? strtolower( $run[0]->parentNode->tagName ) : '';
							if ( $parentTag !== 'ul' && $parentTag !== 'ol' ) {
								$list = $dom->createElement( $listTag );
								$node->insertBefore( $list, $startRef );
								foreach ( $run as $li ) {
									$list->appendChild( $li );
								}
							}
						} else {
							++$i;
						}
					}
				}
			}

			// 2) ネスト一重化：<ol>直下が単一の <ol> だけなら平坦化（ul も同様に動作）
			if ( $dedupe_nested ) {
				while ( true ) {
					$changed = false;
					$lists   = $xpath->query( '//' . $listTag );
					foreach ( $lists as $lst ) {
						$childElements = array();
						foreach ( iterator_to_array( $lst->childNodes ?? array() ) as $c ) {
							if ( $c instanceof DOMElement ) {
								$childElements[] = $c;
							}
						}
						if ( count( $childElements ) === 1 && strtolower( $childElements[0]->tagName ) === $listTag ) {
							$inner = $childElements[0];
							foreach ( iterator_to_array( $inner->childNodes ?? array() ) as $grand ) {
								$lst->insertBefore( $grand, $inner );
							}
							$lst->removeChild( $inner );
							$changed = true;
						}
					}
					if ( ! $changed ) {
						break;
					}
				}
			}

			// 3) コンテナ剥がして返す
			$out = '';
			foreach ( iterator_to_array( $root->childNodes ?? array() ) as $child ) {
				$out .= $dom->saveHTML( $child );
			}
			return $out;
		}

		/**
		 * table 除去：3値ロジック
		 * - remove_table が未設定(null) → 管理画面 (cuerda_{$isp}_table) に従う
		 * - remove_table が false 明示 → 除去しない（UI が 1 でも無効）
		 * - remove_table が true 明示 → 除去する（UI が 0 でも有効）
		 */
		public static function maybe_remove_tables( $content, $isp, $cfg, $post ) {
			// 0) force（最優先）
			// 'tables' => true | false | null
			$force_tables = null;
			if ( isset( $cfg['force'] ) && is_array( $cfg['force'] ) ) {
				$force_tables = $cfg['force']['tables'] ?? null;
			}

			if ( $force_tables === true ) {
				return preg_replace( '/<\s*table\b[^>]*>.*?<\/table\s*>/imsu', '', (string) $content );
			}
			if ( $force_tables === false ) {
				return $content;
			}

			// 1) content-config 明示（true/false/null）
			$has_key = array_key_exists( 'remove_table', $cfg );
			$force   = $has_key ? $cfg['remove_table'] : null; // true/false/null

			// 2) 未指定(null)なら 管理画面オプションへフォールバック
			$ui_opt = (int) Cuerda_Options_Helper::opt( "cuerda_{$isp}_table", 0 );

			$should_remove = ( $force === true ) || ( $force === null && $ui_opt === 1 );

			if ( $should_remove ) {
				return preg_replace( '/<\s*table\b[^>]*>.*?<\/table\s*>/imsu', '', (string) $content );
			}
			return $content;
		}

		/**
		 * SNS埋め込み（許可SNSのみ）を一時退避。
		 * - iframe/script/blockquote/div をトークン化
		 *   ※ 復元は別ステップで行います（ここでは行いません）
		 *
		 * @param string $html
		 * @param string $isp
		 * @param array  $content_cfg content-config の ['embed' => ...]
		 * @return string
		 */
		private static $EMBED_STORE = array();
		public static function preserve_social_embeds( $html, $isp, $content_cfg = array() ) {
			$html = (string) $html;

			// すでにトークン化済みなら冪等化して何もしない
			if ( stripos( $html, '[[CFT_EMBED_' ) !== false ) {
				return $html;
			}

			// embed 設定
			$embed_cfg  = is_array( $content_cfg['embed'] ?? null ) ? $content_cfg['embed'] : array();
			$providers  = is_array( $embed_cfg['providers'] ?? null ) ? $embed_cfg['providers'] : array();
			$is_enabled = ! empty( $embed_cfg['enabled'] );

			$isp_key = sanitize_key( (string) $isp );
			if ( 'lnr' === $isp_key ) {
				// LINE NEWS: Instagram は「そのまま出力」要件のため、設定に関わらず保護する
				$is_enabled = true;
				if ( ! is_array( $providers ) ) {
					$providers = array();
				}
				$providers['instagram'] = true;
			}

			if ( ! $is_enabled || empty( $providers ) ) {
				return $html;
			}

			// 候補がなければスキップ（軽量化）
			if ( ! self::has_embed_candidate( $html, (array) $providers ) ) {
				return $html;
			}

			// 一時ストアを初期化
			self::$EMBED_STORE = array();
			$idx               = 0;

			// プロバイダ別の検出レシピ（ブロック単位でマッチ）
			$recipes = array(
				'youtube'    => array(
					array(
						'tag' => 'iframe',
						'rx'  => '~<iframe\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//www\.(?:youtube|youtube\-nocookie)\.com/embed/[^"\'<>]*["\']?[^>]*>.*?</iframe>~imsu',
					),
				),
				'twitter'    => array(
					array(
						'tag' => 'blockquote',
						'rx'  => '~<blockquote\b[^>]*\bclass\s*=\s*["\'][^"\']*\btwitter\-tweet\b[^"\']*["\'][^>]*>.*?</blockquote>~imsu',
					),
					array(
						'tag' => 'script',
						'rx'  => '~<script\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//platform\.twitter\.com/widgets\.js[^"\'<>]*["\']?[^>]*>\s*</script>~imsu',
					),
				),
				'instagram'  => array(
					array(
						'tag' => 'blockquote',
						'rx'  => '~<blockquote\b[^>]*\bclass\s*=\s*(?:"[^"]*\binstagram\-media\b[^"]*"|\'[^\']*\binstagram\-media\b[^\']*\'|[^\s>]*\binstagram\-media\b[^\s>]*)(?:[^>]*)>.*?</blockquote>~imsu',
					),

					array(
						'tag' => 'script',
						'rx'  => '~<script\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//www\.instagram\.com/embed\.js[^"\'<>]*["\']?[^>]*>\s*</script>~imsu',
					),
				),
				'tiktok'     => array(
					array(
						'tag' => 'blockquote',
						'rx'  => '~<blockquote\b[^>]*\bclass\s*=\s*["\'][^"\']*\btiktok\-embed\b[^"\']*["\'][^>]*>.*?</blockquote>~imsu',
					),
					array(
						'tag' => 'script',
						'rx'  => '~<script\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//www\.tiktok\.com/embed\.js[^"\'<>]*["\']?[^>]*>\s*</script>~imsu',
					),
				),
				'facebook'   => array(
					array(
						'tag' => 'iframe',
						'rx'  => '~<iframe\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//(?:www|m)\.facebook\.com/(?:plugins/(?:post|video|page)\.php|watch|[^"\'<>]+)["\']?[^>]*>.*?</iframe>~imsu',
					),
					array(
						'tag' => 'div',
						'rx'  => '~<div\b[^>]*\bclass\s*=\s*["\'][^"\']*\bfb\-(?:post|video|page)\b[^"\']*["\'][^>]*>.*?</div>~imsu',
					),
					array(
						'tag' => 'div',
						'rx'  => '~<div\b[^>]*\bid\s*=\s*["\']fb\-root["\'][^>]*>\s*</div>~imsu',
					),
					array(
						'tag' => 'script',
						'rx'  => '~<script\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//connect\.facebook\.net/[^"\'<>]*/sdk\.js[^"\'<>]*["\']?[^>]*>\s*</script>~imsu',
					),
				),
				'googlemap'  => array(
					array(
						'tag' => 'iframe',
						'rx'  => '~<iframe\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//(?:www\.)?google\.(?:com|co\.[a-z]{2})/maps/[^"\']+["\']?[^>]*>.*?</iframe>~imsu',
					),
				),
				'vimeo'      => array(
					array(
						'tag' => 'iframe',
						'rx'  => '~<iframe\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//player\.vimeo\.com/video/[^"\'<>]+["\']?[^>]*>.*?</iframe>~imsu',
					),
				),
				'vine'       => array(
					array(
						'tag' => 'iframe',
						'rx'  => '~<iframe\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//vine\.co/v/[^"\'<>]+["\']?[^>]*>.*?</iframe>~imsu',
					),
				),
				'brightcove' => array(
					array(
						'tag' => 'iframe',
						'rx'  => '~<iframe\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//players\.brightcove\.net/[^"\'<>]+["\']?[^>]*>.*?</iframe>~imsu',
					),
				),
			);

			foreach ( $providers as $prov => $on ) {
				if ( empty( $on ) || empty( $recipes[ $prov ] ) ) {
					continue;
				}
				foreach ( $recipes[ $prov ] as $rule ) {
					$tag = $rule['tag'];
					$rx  = $rule['rx'];

					$html = preg_replace_callback(
						$rx,
						function ( $m ) use ( &$idx, $prov, $tag ) {
							$orig                        = $m[0];
							$token                       = '[[CFT_EMBED_' . ( ++$idx ) . '_' . substr( sha1( $orig ), 0, 10 ) . ']]';
							self::$EMBED_STORE[ $token ] = array(
								'provider' => $prov,
								'tag'      => $tag,
								'html'     => $orig,
							);
							return $token; // プレーンテキストのトークンに置換（< > を使わない）
						},
						$html
					);
				}
			}

			return $html;
		}

		// トークン化したSNSタグを復元
		// - lnr の Instagram 埋め込み（blockquote）は、後段の置換から保護するため最終段で復元する
		// - $force_restore_all=true の場合は、残っている全トークンをすべて復元してストアをクリアする
		public static function restore_social_embeds_and_transform( $html, $isp, $content_cfg = array(), $force_restore_all = true ) {
			$html = (string) $html;

			if ( ! empty( self::$EMBED_STORE ) ) {
				$isp_key = sanitize_key( (string) $isp );

				// lnr の Instagram blockquote だけは、最終段までトークンのまま保持する（=他の置換対象にしない）
				$preserve_instagram_blockquote = ( ! $force_restore_all && 'lnr' === $isp_key );

				$remaining = array();

				foreach ( self::$EMBED_STORE as $token => $payload ) {
					$provider = isset( $payload['provider'] ) ? (string) $payload['provider'] : '';
					$tag      = isset( $payload['tag'] ) ? (string) $payload['tag'] : '';

					if ( $preserve_instagram_blockquote && 'instagram' === $provider && 'blockquote' === $tag ) {
						$remaining[ $token ] = $payload;
						continue; // 復元せずトークンのまま保持
					}

					$replace = $payload['html'];

					// $replace = self::transform_embed_html($replace, $provider, $isp, $content_cfg);

					$html = str_replace( $token, $replace, $html );
				}

				// 後処理：残り（lnr の Instagram blockquote など）だけを保持
				self::$EMBED_STORE = $remaining;
			}

			return $html;
		}

		/**
		 * <iframe> の src が youtube-nocookie.com の場合に youtube.com へ正規化（Ver3互換）
		 * - 余計な属性やクエリは変更しない
		 * - //www.youtube-nocookie.com などのプロトコル相対にも対応
		 */
		private static function normalize_youtube_embed_domains( $html ) {
			$html = (string) $html;

			// <iframe ... src="...youtube-nocookie.com..."> だけを対象
			$pattern = '/(<iframe\b[^>]*\bsrc\s*=\s*)(["\'])(https?:\/\/|\/\/)?((?:www\.)?youtube\-nocookie\.com)(\/[^"\']*)(\2)/i';

			$html = preg_replace_callback(
				$pattern,
				// 配列分割は PHP 7.1+ 前提
				static function ( $m ) {
					$prefix = $m[1];        // <iframe ... src=
					$quote  = $m[2];        // ' or "
					$proto  = isset( $m[3] ) ? $m[3] : '';  // https:// or // or empty
					$host   = $m[4];        // youtube-nocookie.com (with optional www.)
					$path   = $m[5];        // /embed/VIDEO...（クエリ含む）

					// ドメインだけ置換（www の有無は維持）
					$new_host = preg_replace(
						'/^((?:www\.)?)youtube\-nocookie\.com$/i',
						'$1youtube.com',
						$host
					);

					// プロトコルはそのまま（なければ空のまま）
					$new_url = $proto . $new_host . $path;

					return $prefix . $quote . $new_url . $quote;
				},
				$html
			);

			return $html;
		}

		/**
		 * Regular-expression deletion only (public wrapper).
		 *
		 * @param string $content HTML.
		 * @param string $isp     ISP key.
		 * @return string
		 */
		public static function apply_regex_delete_only( $content, $isp ) {
			return self::apply_regular_expression_delete( (string) $content, (string) $isp );
		}

		/**
		 * 正規表現で一致した部分を削除（全ISP共通・config不要）
		 * 例: option cuerda_{$isp}_regular_expression_delete に
		 *     'loading=".+?", frameborder=".+?"' のようにカンマ区切りで登録する。
		 */
		private static function apply_regular_expression_delete( $content, $isp ) {
			$opt_key = 'cuerda_' . $isp . '_regular_expression_delete';
			$raw     = (string) Cuerda_Options_Helper::opt( $opt_key, '' );

			if ( $raw === '' ) {
				return $content;
			}

			// 全角カンマにも一応対応
			$raw = str_replace( array( '，', '、' ), ',', $raw );

			$parts = array_map( 'trim', explode( ',', $raw ) );
			$parts = array_filter(
				$parts,
				static function ( $p ) {
					return $p !== '';
				}
			);

			if ( empty( $parts ) ) {
				return $content;
			}

			// 無効なパターンは事前に弾く（@で警告抑止）
			$valid = array();
			foreach ( $parts as $p ) {
				// 区切り文字は / より衝突が少ない ~ を使用。imsu で幅広く一致させる。
				$test = '~(?:' . $p . ')~imsu';
				$ok   = @preg_match( $test, '' );
				if ( $ok !== false ) {
					$valid[] = $p;
				}
			}

			if ( empty( $valid ) ) {
				return $content;
			}

			// まとめて置換。ドットに改行も含めたいので s を付与（imsu）
			$regex = '~(?:' . implode( ')|(?:', $valid ) . ')~imsu';

			/**
			 * 単純に空文字で削除すると、本文中の改行（\n）も巻き込んで消えてしまい
			 * RSS の可読性が落ちるケースがあるため、以下の方針で置換する。
			 *
			 * - HTML要素（<...>）を含むマッチは、要素境界を保つ目的で "\n" に置換
			 * - それ以外（属性値の一部など）は従来どおり空文字で削除
			 */
			$result = @preg_replace_callback(
				$regex,
				static function ( $m ) {
					$matched = isset( $m[0] ) ? (string) $m[0] : '';
					if ( $matched === '' ) {
						return '';
					}
					if ( strpos( $matched, '<' ) !== false || strpos( $matched, '>' ) !== false ) {
						return "\n";
					}
					if ( strpos( $matched, "\n" ) !== false || strpos( $matched, "\r" ) !== false ) {
						return "\n";
					}
					return '';
				},
				(string) $content
			);

			return ( $result === null ) ? (string) $content : (string) $result;
		}

		private static function has_embed_candidate( string $html, array $providers ): bool {
			$tokens = array();

			foreach ( $providers as $p => $on ) {
				if ( empty( $on ) ) {
					continue;
				}
				switch ( $p ) {
					case 'youtube':
						$tokens[] = 'youtube.com';
						$tokens[] = 'youtube-nocookie.com';
						$tokens[] = 'youtu.be';
						break;
					case 'twitter':
						$tokens[] = 'twitter.com';
						$tokens[] = 'x.com';
						$tokens[] = 'platform.twitter.com';
						break;
					case 'instagram':
						$tokens[] = 'instagram.com';
						$tokens[] = 'instagr.am';
						break;
					case 'tiktok':
						$tokens[] = 'tiktok.com';
						break;
					case 'facebook':
						$tokens[] = 'facebook.com';
						$tokens[] = 'connect.facebook.net';
						break;
					case 'googlemap':
						$tokens[] = 'google.com/maps';
						$tokens[] = 'maps.google.';
						break;
					case 'vimeo':
						$tokens[] = 'player.vimeo.com';
						break;
					case 'vine':
						$tokens[] = 'vine.co';
						$tokens[] = 'platform.vine.co';
						break;
					case 'brightcove':
						$tokens[] = 'players.brightcove.net';
						break;
				}
			}

			if ( ! $tokens ) {
				return false;
			}

			$html_lc = strtolower( $html );
			foreach ( array_unique( $tokens ) as $t ) {
				if ( strpos( $html_lc, $t ) !== false ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * 全ISP共通の軽量ノーマライズ
		 * - brタグの文法統一：<br>, <br/>, <br /> を <br> へ
		 * - 連続スペースの圧縮：テキストノードのみ（タグ内は触らない）/ 全角空白も対象
		 * - 連続改行の圧縮：テキストノードのみ（2個以上→1個）
		 * - 空リンク（href="" / name=""）の削除（アンカーテキストは保持）
		 * - ページ内リンク（#...）と tel: リンクのプレーン化（アンカーテキストを保持）
		 *
		 * @param string $content
		 * @return string
		 */
		public static function normalize_common_light( $content ) {
			$content = (string) $content;

			// 1) brタグの文法統一（属性は想定しない方針ならこれでOK）
			// <br>, <br/>, <br /> を全て <br> に揃える（大文字小文字無視）
			$content = preg_replace( '/<\s*br\s*\/?\s*>/i', '<br>', $content );

			// 2) テキストノードだけを加工するため、タグで分割
			$parts = preg_split( '/(<[^>]+>)/u', $content, -1, PREG_SPLIT_DELIM_CAPTURE );

			foreach ( $parts as $i => $part ) {
				// タグっぽいものはスキップ（<...> で始まる）
				if ( $part !== '' && $part[0] === '<' ) {
					continue;
				}

				$text = $part;

				// 2-1) 連続スペース圧縮（半角/全角）。&nbsp; は壊さない。
				// &nbsp; を一時退避してから圧縮→戻す
				$text = str_replace( '&nbsp;', '__CFT_NBSP__', $text );
				// 全角空白も半角に寄せたいなら次行のコメントアウトを外す：
				// $text = str_replace('　', ' ', $text);
				$text = preg_replace( '/ {2,}/u', ' ', $text );
				$text = str_replace( '__CFT_NBSP__', '&nbsp;', $text );

				// 2-2) 連続改行（2つ以上）→ 1つに圧縮
				$text = preg_replace( '/\n{2,}/u', "\n", $text );

				$parts[ $i ] = $text;
			}

			$content = implode( '', $parts );

			// 3) 空リンク削除（href="" or name="" の a 要素）
			// アンカーテキストは残す
			// 例: <a href="">text</a> -> text
			$content = preg_replace(
				'/<a\b[^>]*?(?:href|name)\s*=\s*"(?:\s*)"\s*[^>]*>(.*?)<\/a>/isu',
				'$1',
				$content
			);

			// 4) ページ内リンク（#...）と tel: リンクをプレーン化（アンカーテキストだけ残す）
			$content = preg_replace(
				'/<a\b[^>]*?(?:href|name)\s*=\s*"(?:#|tel:)[^"]*"\s*[^>]*>(.*?)<\/a>/isu',
				'$1',
				$content
			);

			return $content;
		}

		/**
		 * 不要な <div> タグを除去し、中身は残す（全 ISP 共通・常時）
		 * 例: <div class="x">Text</div> => Text
		 */
		private static function remove_div_tags_keep_inner( $content ) {
			// 開始/終了 div を素直に剥がす。中身は保持。
			return preg_replace( '/<\/?div\b[^>]*>/imu', '', (string) $content );
		}

		/**
		 * ISPごとの禁止属性を除去する（値あり・なし両対応、クォート種別も網羅）
		 */
		private static function strip_denied_attributes( string $html, string $isp, array $content_cfg ): string {
			$deny = $content_cfg['deny_attrs'] ?? array();
			if ( empty( $deny ) ) {
				return $html;
			}

			// 安全のため属性名は preg_quote
			$deny_quoted = array_map( static fn( $a ) => preg_quote( $a, '/' ), $deny );
			$attr_alt    = implode( '|', $deny_quoted );

			/**
			 * パターンのポイント
			 *  - 先頭に空白必須：\s+（他属性との境界を確実化）
			 *  - 属性名は (?:attr1|attr2|...)
			 *  - 値は任意（= があってもなくてもOK）。ある場合は:
			 *      = "..."  or  = '...'  or  = unquoted(\S+)
			 *  - 大文字小文字無視 /i、改行等にも対応 /m
			 */
			$pattern = '/\s+(?:' . $attr_alt . ')\s*(?:=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+))?/im';

			return preg_replace( $pattern, '', $html );
		}

		/**
		 * 不要要素をタグのみ除去（中身は保持）
		 * 例：div を <div ...> → ''、</div> → '' に
		 */
		private static function strip_elements_keep_inner( string $html, array $content_cfg ): string {
			$targets = $content_cfg['strip_elements'] ?? array();
			if ( empty( $targets ) ) {
				return $html;
			}

			// 各要素について開閉タグを落とす
			foreach ( $targets as $tag ) {
				$t = preg_quote( $tag, '/' );
				// 開タグ（属性ありも含む）を除去
				$html = preg_replace( '/<\s*' . $t . '\b[^>]*>/im', '', $html );
				// 閉タグを除去
				$html = preg_replace( '/<\s*\/\s*' . $t . '\s*>/im', '', $html );
			}

			return $html;
		}

		/**
		 * allowed-html.php の ISP 別許可表を使って wp_kses で許可タグ以外を除去する。
		 *
		 * @param string $html
		 * @param string $isp
		 * @param array  $content_cfg  content-config.php の ISP 設定（任意で以下キーを利用）
		 *   - deny_attr: "(class|style|id|...)" のような属性ブラックリスト正規表現
		 *   - force_ban_tags: ['iframe','script','style'] のように、最終的にタグごと丸ごと落とす配列（既定: 未使用）
		 * @return string
		 */
		private static function enforce_allowed_html_from_file( $html, $isp, $content_cfg = array() ) {
			if ( ! is_string( $html ) || $html === '' ) {
				return (string) $html;
			}

			// ---- 1) allowed-html.php を一度だけロード＆キャッシュ -------------------
			static $ALLOW_MAP = null;
			if ( $ALLOW_MAP === null ) {
				// このクラスは includes/rss/content/ 内にある想定
				$path = plugin_dir_path( __FILE__ ) . 'allowed-html.php';
				// フォールバック（構成変更時の救済が必要なら適宜追加）
				if ( ! file_exists( $path ) ) {
					$alt  = dirname( __DIR__ ) . '/content/allowed-html.php';
					$path = file_exists( $alt ) ? $alt : $path;
				}
				$loaded    = file_exists( $path ) ? include $path : array();
				$ALLOW_MAP = is_array( $loaded ) ? $loaded : array();
			}

			// ---- 2) ISPごとの許可表を取得（common / * を前にマージしてから ISP で上書き） ----
			$allow_for_isp = array();
			if ( ! empty( $ALLOW_MAP['common'] ) && is_array( $ALLOW_MAP['common'] ) ) {
				$allow_for_isp = self::array_merge_deep( $allow_for_isp, $ALLOW_MAP['common'] );
			}
			if ( ! empty( $ALLOW_MAP['*'] ) && is_array( $ALLOW_MAP['*'] ) ) {
				$allow_for_isp = self::array_merge_deep( $allow_for_isp, $ALLOW_MAP['*'] );
			}
			if ( ! empty( $ALLOW_MAP[ $isp ] ) && is_array( $ALLOW_MAP[ $isp ] ) ) {
				$allow_for_isp = self::array_merge_deep( $allow_for_isp, $ALLOW_MAP[ $isp ] );
			}

			// ---- 3) wp_kses 許可形式へ正規化（属性値 [] → true に変換） --------------
			$kses_allow = array();
			foreach ( $allow_for_isp as $tag => $attrs ) {
				$tag = is_string( $tag ) ? strtolower( trim( $tag ) ) : '';
				if ( $tag === '' ) {
					continue; }

				if ( is_array( $attrs ) ) {
					$norm = array();
					foreach ( $attrs as $attr => $_v ) {
						$attr = is_string( $attr ) ? strtolower( trim( $attr ) ) : '';
						if ( $attr !== '' ) {
							$norm[ $attr ] = true; } // ← wp_kses 互換
					}
					$kses_allow[ $tag ] = $norm;
				} else {
					// 値が配列でなければ「属性なし許可」
					$kses_allow[ $tag ] = array();
				}
			}

			// ---- 4) 許可タグ以外の除去（WordPress 標準） -----------------------------
			// allowed-html.php 由来の $kses_allow を第一に用いる
			if ( ! empty( $kses_allow ) ) {
				$html = wp_kses( $html, $kses_allow );
			} else {
				// フォールバック（万一テーブルが取得できなかった場合のみ）
				$html = self::maybe_apply_allowed_html( $html, $isp );
			}

			// ---- 5) 属性のブラックリスト（任意：content-config 側で差異を吸収） -----
			// 例）"(class|style|id|width|height|srcset|sizes|background|bgcolor|border)"
			if ( ! empty( $content_cfg['deny_attr'] ) && is_string( $content_cfg['deny_attr'] ) ) {
				$deny_attr_rx = '~\s+(?:' . $content_cfg['deny_attr'] . ')\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i';
				$html         = preg_replace( $deny_attr_rx, '', $html );
			}

			// ---- 6) タグの強制禁止（必要な場合のみ。普段は固定除去ステップを優先） ----
			// すでに別工程で iframe/script/style を落としているなら未設定でOK。
			if ( ! empty( $content_cfg['force_ban_tags'] ) && is_array( $content_cfg['force_ban_tags'] ) ) {
				$ban_tags = array_filter( array_map( 'strtolower', $content_cfg['force_ban_tags'] ) );
				if ( $ban_tags ) {
					// <tag ...> ... </tag> と <tag .../> の両方をざっくり除去
					$tag_alt = implode( '|', array_map( 'preg_quote', $ban_tags ) );
					$html    = preg_replace( '~</?(?:' . $tag_alt . ')\b[^>]*>~i', '', $html );
				}
			}

			return $html;
		}

		/**
		 * タグ=>属性配列（二段構造）を想定した簡易ディープマージ。
		 * 同じタグは属性キーの和集合でマージ（後勝ちでキー追加）。
		 */
		private static function array_merge_deep( array $base, array $over ): array {
			foreach ( $over as $tag => $attrs ) {
				if ( ! isset( $base[ $tag ] ) ) {
					$base[ $tag ] = $attrs;
					continue; }
				if ( is_array( $base[ $tag ] ) && is_array( $attrs ) ) {
					$base[ $tag ] = array_merge( $base[ $tag ], $attrs );
				} else {
					$base[ $tag ] = $attrs;
				}
			}
			return $base;
		}

		// dcm 専用で、tableタグにスタイル付与
		private static function apply_table_styles_dcm( $content, $isp, $cfg ) {
			if ( $isp !== 'dcm' || empty( $cfg['table_style_dcm'] ) ) {
				return $content;
			}

			// 付与するスタイル定義
			$table_style = 'border-collapse:collapse;width:100%;border-right:1px solid #ccc;border-bottom:1px solid #ccc';
			$td_style    = 'border-left:1px solid #ccc;border-top:1px solid #ccc;padding:0.5em 0.5em';
			$th_style    = 'border-left:1px solid #ccc;border-top:1px solid #ccc;padding:0.5em 0.5em;background:#eee;text-align:center';

			// 既に同等のスタイルが含まれていれば上書きしない（冪等）
			$has_table_style = static function ( $attr, $needle ) {
				return (bool) preg_match( '~style\s*=\s*["\'][^"\']*' . preg_quote( $needle, '~' ) . '[^"\']*["\']~i', $attr );
			};

			// 既存 style を除去（他属性は温存）
			$strip_style = static function ( $attr ) {
				$attr = preg_replace( '~\sstyle\s*=\s*(["\']).*?\1~is', '', (string) $attr );
				// 重複空白の整理
				$attr = preg_replace( '~\s+~', ' ', trim( $attr ) );
				return $attr;
			};

			// <table ...> を処理
			$content = preg_replace_callback(
				'/<\s*table\b([^>]*)>/imsu',
				function ( $m ) use ( $table_style, $has_table_style, $strip_style ) {
					$attr = $m[1] ?? '';
					if ( $has_table_style( $attr, 'border-collapse:collapse' ) ) {
						return $m[0]; // 既に適用済み
					}
					$attr  = $strip_style( $attr );
					$space = $attr !== '' ? ' ' : '';
					return '<table' . $space . $attr . ' style="' . $table_style . '">';
				},
				$content
			);

			// <td ...> を処理
			$content = preg_replace_callback(
				'/<\s*td\b([^>]*)>/imsu',
				function ( $m ) use ( $td_style, $has_table_style, $strip_style ) {
					$attr = $m[1] ?? '';
					if ( $has_table_style( $attr, 'border-left:1px solid #ccc' ) ) {
						return $m[0]; // 既に適用済み
					}
					$attr  = $strip_style( $attr );
					$space = $attr !== '' ? ' ' : '';
					return '<td' . $space . $attr . ' style="' . $td_style . '">';
				},
				$content
			);

			// <th ...> を処理
			$content = preg_replace_callback(
				'/<\s*th\b([^>]*)>/imsu',
				function ( $m ) use ( $th_style, $has_table_style, $strip_style ) {
					$attr = $m[1] ?? '';
					if ( $has_table_style( $attr, 'background:#eee' ) ) {
						return $m[0]; // 既に適用済み
					}
					$attr  = $strip_style( $attr );
					$space = $attr !== '' ? ' ' : '';
					return '<th' . $space . $attr . ' style="' . $th_style . '">';
				},
				$content
			);

			return $content;
		}

		/**
		 * Apply only the configured sentence deletion step.
		 *
		 * @param string $content Content text.
		 * @param string $isp     ISP key.
		 * @return string
		 */
		public static function apply_sentence_delete_only( $content, $isp ) {
			return self::delete_configured_sentences( (string) $content, (string) $isp );
		}

		/**
		 * 設定された任意文字列を本文から削除（全 ISP 共通）
		 * オプション名: cuerda_{isp}_sentence_delete
		 * 例) 管理画面入力: "PR文言その1,この行を消す,※広告"
		 */
		private static function delete_configured_sentences( $content, $isp ) {
			$opt = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_sentence_delete', '' );
			if ( $opt === '' ) {
				return (string) $content;
			}

			// カンマ区切り → 配列化 → 前後空白除去 → 空要素除去
			$terms = array_values(
				array_filter(
					array_map( 'trim', explode( ',', $opt ) ),
					static function ( $s ) {
						return $s !== ''; }
				)
			);
			if ( empty( $terms ) ) {
				return (string) $content;
			}

			// 正規表現のメタ文字をエスケープ（区切り / を明示）
			$escaped = array_map(
				static function ( $s ) {
					return preg_quote( $s, '/' ); },
				$terms
			);

			// 大文字小文字を無視・UTF-8対応（i,u）
			$pattern = '/(' . implode( '|', $escaped ) . ')/iu';

			return preg_replace( $pattern, '', (string) $content );
		}

		/**
		 * 相対パスの画像URLを絶対URLに補完（imgタグのみ）
		 */
		private static function fix_relative_img_src( $content ) {
			$base_url = esc_url( home_url() );

			// <img ... src="/xxx"> を <img ... src="https://example.com/xxx"> に変換
			return preg_replace(
				'/<img([^>]+)src="\/([^"]+)"/im',
				'<img$1src="' . $base_url . '/$2"',
				(string) $content
			);
		}

		/**
		 * 画像パスが不正（http/https または / で始まらない）な <img> を削除
		 *
		 * @param string $html
		 * @return string
		 */
		private static function drop_img_with_invalid_src( $html ) {
			$html = (string) $html;

			$html = preg_replace(
				'~<img\b[^>]*\bsrc\s*=\s*(?:"((?!https?:|\/)[^"]+)"|\'((?!https?:|\/)[^\']+)\')[^>]*\/?>~i',
				'',
				$html
			);

			return (string) $html;
		}

		/**
		 * リンクが相対パスの場合、サイトFQDNを補って絶対パスに（a[href] のみ・常時実行）
		 * プロトコル相対（//）は対象外
		 *
		 * @param string $html
		 * @return string
		 */
		private static function absolutize_relative_anchor_hrefs( $html ) {
			$html       = (string) $html;
			$__cft_base = esc_url( home_url() );

			$html = preg_replace(
				// <a ... href="/xxx"> を対象。/ の直後が / でない (= // プロトコル相対は除外)
				'~(<a\b[^>]*\bhref\s*=\s*)(["\'])(\/(?!/)[^"\']*)(\2)~i',
				'$1$2' . $__cft_base . '$3$4',
				$html
			);

			return (string) $html;
		}

		/**
		 * 非 https のリンクパスを https に強制変換（内部・外部問わず／クォート両対応）
		 *
		 * @param string $html
		 * @return string
		 */
		private static function force_https_in_anchor_hrefs( $html ) {
			$html = (string) $html;

			$html = preg_replace(
				// href="http://..." または href='http://...' を https に
				'~(<a\b[^>]*\bhref\s*=\s*)(["\'])http://~i',
				'$1$2https://',
				$html
			);

			return (string) $html;
		}

		/**
		 * リンクパスが不正（http/https または / で始まらない、または空）の <a> を除去（テキストは残す）
		 *
		 * @param string $html
		 * @return string
		 */
		private static function remove_invalid_anchors_keep_text( $html ) {
			$html = (string) $html;

			$html = preg_replace(
				'~<a\b[^>]*\bhref\s*=\s*(?:"((?!https?:|/)[^"]*)"|\'((?!https?:|/)[^\']*)\')[^>]*>(.*?)</a>~ims',
				'$3',
				$html
			);

			return (string) $html;
		}

		/**
		 * 空の alt に記事タイトルを補う（content-config の 'fix_empty_alt' が true のときのみ）
		 *
		 * @param string              $content
		 * @param string              $isp
		 * @param array<string,mixed> $cfg   content-config.php の ISP 別設定
		 * @param WP_Post|null        $post
		 * @return string
		 */
		private static function apply_fix_empty_alt( $content, $isp, $cfg, $post ) {
			// フラグ未設定 or false はスキップ（未設定は false 相当）
			if ( empty( $cfg['fix_empty_alt'] ) ) {
				return (string) $content;
			}

			// そもそも alt="" / alt='' が無ければスキップ（高速化）
			if ( stripos( $content, 'alt=""' ) === false && stripos( $content, "alt=''" ) === false ) {
				// 空白のみ（alt="   "）にも対応するため、軽く網を広げる
				if ( stripos( $content, ' alt=' ) === false ) {
					return (string) $content;
				}
			}

			// タイトル決定（$post 優先 → ループのタイトル → サイト名）
			$post_id = is_object( $post ) ? (int) $post->ID : 0;
			$title   = $post_id > 0 ? get_the_title( $post_id ) : get_the_title();
			if ( $title === '' ) {
				$title = get_bloginfo( 'name' );
			}
			$title_attr = esc_attr( (string) $title );

			// alt="" / alt='' / alt="   "（空白のみ）をタイトルに置換
			// \s* により空白のみも捕捉、引用符は後方参照で同一種類を維持
			return (string) preg_replace(
				'/\salt\s*=\s*([\'"])\s*\1/imu',
				' alt="' . $title_attr . '"',
				(string) $content
			);
		}

		/**
		 * 3個以上連続した <br> を2個にまとめる
		 */
		private static function normalize_br( $content ) {
			return preg_replace( '/(<br\s*\/?>){3,}/ims', '<br><br>', (string) $content );
		}

		/**
		 * テキストノードのみ改行→<br> 変換（タグと <script>/<style>/<iframe> の中身は保護）
		 *
		 * @param string $html HTML.
		 * @return string
		 */
		private static function nl2br_outside_tags( $html ) {
			$html    = (string) $html;
			$pattern = '/(<(?:script|style|iframe|pre|code|textarea)\b[^>]*>.*?<\/(?:script|style|iframe|pre|code|textarea)>|<[^>]+>)/is';
			$parts   = preg_split( $pattern, $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $parts ) ) {
				return nl2br( $html ); }

			$out = '';
			foreach ( $parts as $chunk ) {
				if ( $chunk === '' ) {
					continue; }
				if ( $chunk[0] === '<' ) {
					$out .= $chunk; // タグ or 保護ブロックはそのまま
				} else {
					$out .= preg_replace( "/\r\n|\r|\n/", '<br>', $chunk );
				}
			}
			return $out;
		}

		/**
		 * 終了タグ直後の <br> を削除
		 *
		 * @param string  $content
		 * @param string  $isp
		 * @param array   $cfg
		 * @param WP_Post $post
		 * @return string
		 */
		private static function remove_br_after_closing_tag( $content, $isp, $cfg, $post ) {
			if ( 'gnf' === $isp ) {
				// Inline elements such as span and a can be followed by a meaningful break.
				return preg_replace( '/<\/(p|div|blockquote|ul|ol|li|table|thead|tbody|tfoot|tr|td|th|figure|figcaption|h[1-6]|pre|nav)>\s*<br\s*\/?>/ims', '</$1>', (string) $content );
			}
			return preg_replace( '/<\/(\w+)>\s*<br\s*\/?>/ims', '</$1>', (string) $content );
		}

		/** Wrap GNF inline runs left outside a paragraph after div tags are removed. */
		private static function gnf_wrap_uncontained_inline_content( $content ) {
			$blocks = array( 'address', 'article', 'aside', 'audio', 'blockquote', 'canvas', 'details', 'div', 'dl', 'dt', 'dd', 'embed', 'figure', 'figcaption', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header', 'hr', 'iframe', 'li', 'main', 'nav', 'object', 'ol', 'p', 'picture', 'pre', 'section', 'svg', 'table', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th', 'ul', 'video' );
			$tokens = preg_split( '/(<(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>)/s', (string) $content, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( false === $tokens ) {
				return (string) $content;
			}

			$output  = '';
			$pending = '';
			$stack   = array();
			foreach ( $tokens as $token ) {
				if ( preg_match( '/^<\s*(\/?)\s*([a-z][a-z0-9]*)\b/i', $token, $matches ) && in_array( strtolower( $matches[2] ), $blocks, true ) ) {
					$tag = strtolower( $matches[2] );
					if ( '/' === $matches[1] && ( empty( $stack ) || end( $stack ) !== $tag ) ) {
						return (string) $content;
					}
					if ( empty( $stack ) && '/' !== $matches[1] ) {
						$output .= self::gnf_wrap_inline_run( $pending );
						$pending = '';
					}
					$output .= $token;
					if ( '/' === $matches[1] ) {
						array_pop( $stack );
					} elseif ( ! preg_match( '/\/\s*>$/', $token ) && ! in_array( $tag, array( 'embed', 'hr' ), true ) ) {
						$stack[] = $tag;
					}
				} elseif ( empty( $stack ) ) {
					$pending .= $token;
				} else {
					$output .= $token;
				}
			}
			if ( ! empty( $stack ) ) {
				return (string) $content;
			}
			return $output . self::gnf_wrap_inline_run( $pending );
		}

		/** Keep surrounding whitespace outside a newly added GNF paragraph. */
		private static function gnf_wrap_inline_run( $html ) {
			if ( '' === trim( strip_tags( $html ) ) ) {
				return $html;
			}
			$inline_stack = array();
			preg_match_all( '/<\s*(\/?)\s*(a|span|em|strong)\b[^>]*>/i', $html, $tags, PREG_SET_ORDER );
			foreach ( $tags as $tag ) {
				$name = strtolower( $tag[2] );
				if ( '/' === $tag[1] ) {
					if ( empty( $inline_stack ) || array_pop( $inline_stack ) !== $name ) {
						return $html;
					}
				} else {
					$inline_stack[] = $name;
				}
			}
			if ( ! empty( $inline_stack ) ) {
				return $html;
			}
			preg_match( '/^(\s*)(.*?)(\s*)$/su', $html, $parts );
			return $parts[1] . '<p>' . $parts[2] . '</p>' . $parts[3];
		}

		/** Collapse consecutive breaks only inside a complete, simple GNF paragraph. */
		private static function gnf_collapse_br_in_paragraphs( $content ) {
			$tokens = preg_split( '/(<(?:[^>"\']+|"[^"]*"|\'[^\']*\')*>)/s', (string) $content, -1, PREG_SPLIT_DELIM_CAPTURE );
			if ( false === $tokens ) {
				return (string) $content;
			}

			$output          = '';
			$paragraph_open  = '';
			$paragraph_body  = '';
			$paragraph_valid = true;
			$protected       = array();
			foreach ( $tokens as $token ) {
				$is_tag  = preg_match( '/^<\s*(\/?)\s*([a-z][a-z0-9]*)\b/i', $token, $matches );
				$name    = $is_tag ? strtolower( $matches[2] ) : '';
				$closing = $is_tag && '/' === $matches[1];

				if ( '' !== $paragraph_open ) {
					if ( 'p' === $name ) {
						if ( ! $closing ) {
							return (string) $content;
						}
						$body    = $paragraph_valid ? preg_replace( '~(?:<br\s*/?>\s*){1,}<br\s*/?>~i', '<br>', $paragraph_body ) : $paragraph_body;
						$output .= $paragraph_open . $body . $token;
						$paragraph_open  = '';
						$paragraph_body  = '';
						$paragraph_valid = true;
						continue;
					}
					if ( $is_tag && preg_match( '/^(?:address|article|aside|audio|blockquote|canvas|code|details|div|dl|dt|dd|embed|figure|figcaption|footer|form|h[1-6]|header|hr|iframe|li|main|nav|object|ol|picture|pre|section|svg|table|tbody|thead|tfoot|tr|td|th|ul|video)$/', $name ) ) {
						$paragraph_valid = false;
					}
					$paragraph_body .= $token;
					continue;
				}

				if ( $is_tag && in_array( $name, array( 'blockquote', 'div', 'pre', 'code' ), true ) ) {
					if ( $closing ) {
						if ( empty( $protected ) || array_pop( $protected ) !== $name ) {
							return (string) $content;
						}
					} elseif ( ! preg_match( '/\/\s*>$/', $token ) ) {
						$protected[] = $name;
					}
				}
				if ( empty( $protected ) && 'p' === $name && ! $closing ) {
					$paragraph_open = $token;
					continue;
				}
				$output .= $token;
			}
			return '' !== $paragraph_open || ! empty( $protected ) ? (string) $content : $output;
		}

		/**
		 * 3個以上連続した <br> を 2個に圧縮
		 */
		private static function collapse_consecutive_br( $content ) {
			// <br> / <br/> / <br /> の連続、かつ間の空白や改行も許容して圧縮
			return preg_replace( '/(?:<br\s*\/?>\s*){3,}/ims', '<br><br>', (string) $content );
		}

		/**
		 * <p> の先頭にだけ連続した <br> がある場合、それらを除去（本文は残す）
		 * 例: <p><br><br>Text</p> → <p>Text</p>
		 */
		private static function trim_leading_br_in_paragraphs( $content ) {
			$content = (string) $content;

			// <p ...> の直後にある <br> 群だけを落とす（属性・空白・&nbsp;・全角スペース対応）
			$pattern     = '~<p\b([^>]*)>\s*(?:<br\s*\/?>\s*)+~imu';
			$replacement = '<p$1>';
			return (string) preg_replace( $pattern, $replacement, $content );
		}

		/**
		 * <p> が <br> と空白類だけの場合は丸ごと除去
		 * 例: <p><br><br></p> → ''、<p>&nbsp;</p> → ''
		 */
		private static function remove_br_only_paragraphs( $content ) {
			$content = (string) $content;

			// &nbsp;（\xC2\xA0）と全角スペース（\xE3\x80\x80）を明示的に許容
			$pattern = '~<p\b[^>]*>\s*(?:<br\s*\/?>\s*|&nbsp;|\xC2\xA0|\xE3\x80\x80|\s)+<\/p>~imu';
			return (string) preg_replace( $pattern, '', $content );
		}

		/**
		 * 行単位で孤立した </p> を除去
		 *
		 * wpautop 済み本文で figure / anchor / comment の並びが崩れると、
		 * 開きタグの対応先を失った </p> だけが単独行で残ることがある。
		 * こうした閉じタグは RSS 出力上のノイズになるため、安全に取り除く。
		 */
		private static function remove_orphan_closing_paragraphs( $content ) {
			$content = str_replace( array( "\r\n", "\r" ), "\n", (string) $content );
			$lines   = explode( "\n", $content );
			$kept    = array();
			$balance = 0;

			foreach ( $lines as $line ) {
				$trimmed     = trim( $line );
				$open_count  = preg_match_all( '/<p\b[^>]*>/i', $line );
				$close_count = preg_match_all( '/<\/p>/i', $line );

				// 開き段落が存在しない状態の単独 </p> だけを孤立タグとして除去する。
				if ( $trimmed === '</p>' && $balance <= 0 ) {
					continue;
				}

				$kept[] = $line;
				$balance += (int) $open_count - (int) $close_count;
				if ( $balance < 0 ) {
					$balance = 0;
				}
			}

			return implode( "\n", $kept );
		}

		/**
		 * <img> の直後にあるキャプション段落を 1 つの段落へ束ねる
		 *
		 * dcm/spb/ldn/isn は figcaption を <p> 化するため、
		 * `<img ...><p>caption</p>` を `<p><img ...><br>caption</p>` に寄せる。
		 */
		private static function merge_image_caption_paragraphs( $content, $isp ) {
			if ( ! in_array( $isp, array( 'dcm', 'spb', 'ldn', 'isn' ), true ) ) {
				return (string) $content;
			}

			return (string) preg_replace_callback(
				'#<img\b([^>]*)>\s*<p\b[^>]*>([\s\S]*?)</p>#i',
				static function ( $m ) {
					$img_attrs = isset( $m[1] ) ? trim( (string) $m[1] ) : '';
					$caption   = isset( $m[2] ) ? (string) $m[2] : '';

					$caption = preg_replace( '#<br\s*/?>\s*$#i', '', $caption );
					$caption = trim( (string) $caption );

					$img = '<img' . ( $img_attrs !== '' ? ' ' . $img_attrs : '' ) . '>';

					if ( $caption === '' ) {
						return '<p>' . $img . '</p>';
					}

					return '<p>' . $img . '<br>' . $caption . '</p>';
				},
				(string) $content
			);
		}

		/**
		 * figcaption/cite の末尾にだけ残った <br> を除去
		 */
		private static function remove_trailing_breaks_in_caption_tags( $content ) {
			return (string) preg_replace(
				'#<br\s*/?>\s*(?=</(?:figcaption|cite)>)#i',
				'',
				(string) $content
			);
		}

		/**
		 * <p> 直後の不要な空白を詰める
		 *
		 * 画像やリンクから始まる段落でだけ実施し、通常テキストの先頭空白は維持する。
		 */
		private static function trim_media_paragraph_whitespace( $content ) {
			return (string) preg_replace(
				'/<p>\s+(?=<(?:a|img|figure)\b)/i',
				'<p>',
				(string) $content
			);
		}

		/**
		 * ant の末尾にだけ残った余計な <br> 群を 1 つへ圧縮
		 */
		private static function normalize_ant_trailing_breaks( $content, $isp ) {
			if ( $isp !== 'ant' ) {
				return (string) $content;
			}

			return (string) preg_replace(
				'/(?:<br\s*\/?>\s*){2,}\z/i',
				'<br>',
				(string) $content
			);
		}

		/**
		 * lnr の段落直前にだけ残った冗長な <br> 群を除去する
		 *
		 * the_content 由来の装飾ラッパーを剥がした後、空白行が <br> として残る場合がある。
		 * lnr では段落タグの直前に連なる <br> は不要なため、最終段で取り除く。
		 */
		private static function normalize_lnr_breaks_before_paragraphs( $content, $isp ) {
			if ( 'lnr' !== $isp ) {
				return (string) $content;
			}

			return (string) preg_replace(
				'/(?:\s*<br\s*\/?>\s*)+(?=<p\b)/i',
				"\n",
				(string) $content
			);
		}

		/**
		 * 意図せずエスケープされたコメントタグをデコードし、
		 * コメント内容が表示されないようにする
		 *
		 * @param string $content
		 * @return string
		 */
		private static function sanitize_escaped_comments( $content ) {
			// &lt;!-- ... --&gt; を <!-- Comment Out --> に置換
			$content = preg_replace(
				'/&lt;!--[\s\S]*?--&gt;/imsu',
				'<!-- Comment Out -->',
				(string) $content
			);

			// コメント閉じタグ直後に <br> が残っていたら削除
			$content = preg_replace(
				'/-->\s*<br\s*\/?>/ims',
				'-->',
				$content
			);

			return (string) $content;
		}

		/**
		 * data-src を使用した img 要素を修正
		 * - data-src の値を src に強制反映（既存 src があっても上書き）
		 * - data-src 属性は削除
		 * - その他の属性は保持
		 */
		private static function fix_img_data_src( $content ) {
			return preg_replace_callback(
				'~<img\b[^>]*\bdata-src\s*=\s*(["\'])(.*?)\1[^>]*>~imsu',
				function ( $m ) {
					$tag = $m[0];

					// data-src の値を取得
					if ( ! preg_match( '~\bdata-src\s*=\s*(["\'])(.*?)\1~imsu', $tag, $mm ) ) {
						return $tag;
					}
					$src = $mm[2];

					// <img と > の間の属性部分と閉じ方（/ の有無）を分離
					if ( ! preg_match( '~^<img\b(.*?)(/?)>~imsu', $tag, $tm ) ) {
						return $tag;
					}
					$attrs   = $tm[1];          // 例:  class="x" alt="y" data-src="..." src="..."
					$selfend = $tm[2];          // 例: "/" or ""

					// 既存の src と data-src を除去（前後の空白ごと）
					$attrs = preg_replace( '~\s+\bsrc\s*=\s*(["\']).*?\1~imsu', '', $attrs );
					$attrs = preg_replace( '~\s+\bdata-src\s*=\s*(["\']).*?\1~imsu', '', $attrs );

					// 余分な空白を整形
					$attrs = trim( $attrs );

					// src を先頭に付与し、残りの属性をそのまま接続
					$rest = ( $attrs !== '' ) ? ' ' . $attrs : '';

					return '<img src="' . $src . '"' . $rest . $selfend . '>';
				},
				(string) $content
			);
		}

		/**
		 * ISPごとのタグ変換
		 */
		private static function apply_transform_rules( $content, $isp, $cfg ) {
			$rules = self::resolve_transform_rules( $isp, $cfg );
			if ( empty( $rules ) ) {
				return (string) $content;
			}

			foreach ( $rules as $rule ) {
				$op = (string) ( $rule['op'] ?? '' );
				if ( $op === '' ) {
					continue;
				}

				switch ( $op ) {
					case 'strip_comments':
						// <!-- ... --> を全削除
						$content = preg_replace( '/<!--[\s\S]*?-->/u', '', (string) $content );
						break;

					case 'rename':
						$from = (string) ( $rule['from'] ?? '' );
						$to   = (string) ( $rule['to'] ?? '' );
						if ( $from === '' || $to === '' ) {
							break;
						}
						$rx_open  = '~<\s*' . preg_quote( $from, '~' ) . '\b[^>]*>~imsu';
						$rx_close = '~<\s*/\s*' . preg_quote( $from, '~' ) . '\s*>~imsu';

						$content = preg_replace( $rx_open, '<' . $to . '>', (string) $content );
						$content = preg_replace( $rx_close, '</' . $to . '>', (string) $content );
						break;

					case 'unwrap':
						$from = (string) ( $rule['from'] ?? '' );
						if ( $from === '' ) {
							break;
						}
						$rx_open  = '~<\s*' . preg_quote( $from, '~' ) . '\b[^>]*>~imsu';
						$rx_close = '~<\s*/\s*' . preg_quote( $from, '~' ) . '\s*>~imsu';

						$content = preg_replace( $rx_open, '', (string) $content );
						$content = preg_replace( $rx_close, '', (string) $content );
						break;

					case 'wrap_text':
						$from   = (string) ( $rule['from'] ?? '' );
						$before = (string) ( $rule['before'] ?? '' );
						$after  = (string) ( $rule['after'] ?? '' );
						if ( $from === '' ) {
							break;
						}
						$rx      = '~<\s*' . preg_quote( $from, '~' ) . '\b[^>]*>([\s\S]*?)<\s*/\s*' . preg_quote( $from, '~' ) . '\s*>~imsu';
						$content = preg_replace( $rx, $before . '$1' . $after, (string) $content );
						break;

					case 'remove_by_rx':
						$rx = (string) ( $rule['rx'] ?? '' );
						if ( $rx !== '' ) {
							$content = preg_replace( $rx, '', (string) $content );
						}
						break;

					default:
						// 未知の op は無視
						break;
				}
			}

			return (string) $content;
		}

		private static function load_transform_presets() {
			static $cache = null;
			if ( is_array( $cache ) ) {
				return $cache;
			}

			// content-transform-map.php はこのファイルと同じディレクトリ想定
			$path = __DIR__ . '/content-transform-map.php';
			if ( file_exists( $path ) ) {
				$map   = include $path;
				$cache = is_array( $map ) ? $map : array();
			} else {
				$cache = array();
			}
			return $cache;
		}

		private static function resolve_transform_rules( $isp, $cfg ) {
			$transform = is_array( $cfg['transform'] ?? null ) ? $cfg['transform'] : array();
			if ( empty( $transform['enabled'] ) ) {
				return array();
			}

			$mode = (string) ( $transform['mode'] ?? 'append' );
			if ( ! in_array( $mode, array( 'append', 'prepend', 'replace' ), true ) ) {
				$mode = 'append';
			}

			// 1) プリセット結合
			$base_rules = array();
			$ref        = $transform['ref'] ?? null;
			if ( ! empty( $ref ) ) {
				$presets = self::load_transform_presets();
				$refs    = is_array( $ref ) ? $ref : array( $ref );
				foreach ( $refs as $r ) {
					$key = (string) $r;
					if ( $key === '' ) {
						continue;
					}
					if ( ! empty( $presets[ $key ]['rules'] ) && is_array( $presets[ $key ]['rules'] ) ) {
						$base_rules = array_merge( $base_rules, $presets[ $key ]['rules'] );
					}
				}
			}

			// 2) ISP 側追加分
			$extra = array();
			if ( ! empty( $transform['rules'] ) && is_array( $transform['rules'] ) ) {
				$extra = $transform['rules'];
			}

			// 3) mode に応じて合成
			if ( $mode === 'replace' ) {
				return $extra;
			}
			if ( $mode === 'prepend' ) {
				return array_merge( $extra, $base_rules );
			}
			// append（既定）
			return array_merge( $base_rules, $extra );
		}

		/**
		 * 行末の改行を <br> に補う（Ver3 互換）
		 *
		 * - 行の末尾が '>' で終わっていない場合、その行末の改行直前に <br> を補う
		 * - タグ直後の改行は変換しない
		 */
		private static function add_br_for_linebreaks( $content, $isp, $cfg, $post ) {
			$content = (string) $content;

			// 行末がタグ終端（">"）の場合は改行を維持し、それ以外は <br> を補う。
			// ただし、SNS埋め込みの保護トークンは改行補完の対象外（復元後の公式埋め込みが崩れるため）。
			return (string) preg_replace_callback(
				'/^(.+?)\r?\n/mu',
				function ( $m ) {
					$line = $m[1];

					// 例: [[CFT_EMBED_3F6A2B9C]] のような保護トークンは無加工で通す
					if ( preg_match( '/^\s*\[\[CFT_EMBED_[A-Z0-9]+\]\]\s*$/u', $line ) ) {
						return $m[0];
					}

					// タグ終端（空白を許容）ならそのまま
					if ( preg_match( '/>\s*$/u', $line ) ) {
						return $m[0];
					}

					return $line . '<br>' . "\n";
				},
				$content
			);
		}

		/**
		 * preg_replace の安全ラッパー（共通ユーティリティ）
		 * - null（エラー）なら元の文字列を返す
		 */
		private static function preg_safe( $pattern, $replacement, $subject, $flags = 0, $limit = -1 ) {
			$result = @preg_replace( $pattern, $replacement, $subject, $limit );
			return ( $result === null ) ? $subject : $result;
		}


		/**
		 * 空行（連続 <br>）の過剰挿入を抑制
		 * 行頭に連続する <br> の束を 1 個に圧縮（add_br_for_linebreaks の直後を想定）
		 * フラグ: i=大小無視, m=複数行, u=UTF-8
		 */
		private static function squash_empty_lines( $content, $isp, $cfg, $post ) {
			$pattern     = '/^(?:\h*<br\s*\/?>\h*(?:\r?\n)?){2,}/imu';
			$replacement = "<br>\n";
			return (string) self::preg_safe( $pattern, $replacement, (string) $content );
		}

		/**
		 * 先頭の改行を除去
		 * - 文頭の空白＋改行の連続だけを安全に除去
		 * - \A で文頭固定（^ より誤マッチが少ない）
		 */
		private static function remove_leading_newlines( $content, $isp, $cfg, $post ) {
			$pattern     = '/\A(?:\h*(?:\r?\n))+/u';
			$replacement = '';
			return (string) self::preg_safe( $pattern, $replacement, (string) $content );
		}

		// ポイント
		// ・ sフラグは不使用（. を改行にマッチさせない）
		// ・ \h（水平空白） + 明示的な \r?\n で読みやすく
		// ・ \A を使って文頭限定（mの影響を受けない）
		// ・ preg_safe() でエラー時に原文維持

		/**
		 * ブロック要素が全く無い本文に限り、<br> 区切りを <p>…</p> に変換（安全運用）
		 * - 既に p/div/ul/ol/li/table/figure/h/blockquote 等のブロックがある場合はスキップ
		 * - Ver3 相当の簡易換装だが、破壊的変更を避けるためガードを厳しめにしている
		 */
		private static function wrap_br_text_into_p( $content, $isp, $cfg, $post ) {
			$content = (string) $content;

			// ブロック要素が含まれているなら何もしない（誤変換防止）
			if ( preg_match(
				'~</?(?:p|div|ul|ol|li|table|thead|tbody|tr|td|th|figure|figcaption|blockquote|h[1-6]'
				. '|iframe|embed|object|video|audio|picture|canvas|svg|source|track|script|noscript)'
				. '\b~i',
				$content
			) ) {
				return $content;
			}

			$parts = preg_split( '~<br\s*/?>\s*~i', $content );
			if ( ! is_array( $parts ) || count( $parts ) === 0 ) {
				return $content;
			}

			$parts = array_map(
				static function ( $s ) {
					$s = trim( (string) $s );
					return ( $s === '' ) ? '' : '<p>' . $s . '</p>';
				},
				$parts
			);

			$parts = array_values(
				array_filter(
					$parts,
					static function ( $s ) {
						return $s !== '';
					}
				)
			);
			return (string) implode( "\n", $parts );
		}

		/**
		 * 空の <p>, <h1-6>, <span> を削除
		 * - 空判定：&nbsp; / 半角スペース / 全角スペース（U+3000）/ 区切り文字（table_inline_delimiter）だけ
		 */
		private static function remove_empty_inline_blocks( $content, $isp, $cfg, $post ) {
			$content = (string) $content;

			// 区切り文字（例：「：」や「｜」）。未設定なら空文字。
			$delim_opt = Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_table_inline_delimiter', '' );
			$delim_rx  = $delim_opt !== '' ? preg_quote( (string) $delim_opt, '/' ) : '';

			// &nbsp; は \xC2\xA0（UTF-8）、全角スペースは \xE3\x80\x80
			// \h は horizontal whitespace（u 修飾子と組み合わせ）
			$pattern = '~<(p|h[1-6]|span)\b[^>]*>\s*(?:&nbsp;|\xC2\xA0|\xE3\x80\x80|\h' . ( $delim_rx !== '' ? '|' . $delim_rx : '' ) . ')*\s*</\1>~imu';

			return (string) preg_replace( $pattern, '', $content );
		}

		/**
		 * <li><p>…</p></li> を <li>…</li> に正規化
		 */
		private static function flatten_li_paragraphs( $content, $isp, $cfg, $post ) {
			$content = (string) $content;

			// 属性付き <li> も保持して中身だけフラット化
			$pattern = '~<li\b([^>]*)>\s*<p\b[^>]*>(.*?)</p>\s*</li>~imsu';
			$repl    = '<li$1>$2</li>';

			return (string) preg_replace( $pattern, $repl, $content );
		}

		/**
		 * テキスト行を段落化（<p>…</p>）する軽量オートフォーマッタ
		 * - ブロック要素で始まる/閉じる行は包まない
		 * - 行頭の空白を許容
		 * - 既に <p>…</p> の行は二重に包まない
		 * - <br> の最低限の正規化（Ver3相当の挙動を踏襲しつつ安全寄せ）
		 */
		private static function autop_lines( $content, $isp, $cfg, $post ) {
			// 未指定 / false なら何もしない
			if ( empty( $cfg['autop_lines'] ) ) {
				return (string) $content;
			}

			$content = (string) $content;

			// ---- 改行を \n に正規化（\r\n / \r を \n へ）----
			$content = str_replace( array( "\r\n", "\r" ), "\n", $content );

			// ---- <br> 周辺の最低限の正規化（Ver3 相当を安全寄りに）----
			// 1) 二重改行防止：<br> の直後に既に改行があれば 1 個に
			$content = preg_replace( '/<br>\s*\n/im', '<br>', $content );
			// 2) <br><タグ> になっている箇所に改行を差し込む
			$content = preg_replace( '/<br>\s*</im', "<br>\n<", $content );
			// 3) 空行に存在する単体の <br> を除去
			$content = preg_replace( '/^\s*<br>\s*$/m', '', $content );
			// 4) 各行の行頭空白を整理
			$content = preg_replace( '/^\s*(.+?)$/m', '$1', $content );

			// ---- ブロック要素の既定 ----
			$default_blocks = array(
				'address',
				'area',
				'article',
				'aside',
				'audio',
				'button',
				'blockquote',
				'col',
				'colgroup',
				'dd',
				'datalist',
				'details',
				'dialog',
				'div',
				'dl',
				'dt',
				'embed',
				'fieldset',
				'figcaption',
				'figure',
				'footer',
				'form',
				'h1',
				'h2',
				'h3',
				'h4',
				'h5',
				'h6',
				'iframe',
				'input',
				'header',
				'hgroup',
				'hr',
				'li',
				'legend',
				'label',
				'main',
				'map',
				'nav',
				'noscript',
				'object',
				'optgroup',
				'option',
				'ol',
				'p',
				'q',
				'pre',
				'ruby',
				'rb',
				'rt',
				'select',
				'section',
				'script',
				'table',
				'ul',
				'caption',
				'thead',
				'tbody',
				'tfoot',
				'tr',
				'td',
				'th',
				'video',
				'audio',
				'picture',
				'canvas',
				'svg',
				'source',
				'track',
			);

			// ISP ごとの上書き（任意）
			$block_elements = is_array( $cfg['autop_block_elements'] ?? null )
				? array_values( array_unique( array_map( 'strval', $cfg['autop_block_elements'] ) ) )
				: $default_blocks;

			// 正規表現パターン生成
			$block_tags_pattern = implode(
				'|',
				array_map(
					static function ( $t ) {
						return preg_quote( $t, '/' ); },
					$block_elements
				)
			);

			// 包む要素名（既定 p）。万一の汚染を避けて英数のみ許可
			$elem = ! empty( $cfg['autop_lines_element'] )
				? preg_replace( '/[^a-z0-9]/i', '', (string) $cfg['autop_lines_element'] )
				: 'p';
			if ( $elem === '' ) {
				$elem = 'p';
			}

			// ---- 行に分割して、ブロック要素で始まらない行だけ <p>…</p> ----
			$lines = preg_split( "/\n/", $content );
			foreach ( $lines as &$line ) {
				$trimmed = trim( (string) $line );
				if ( $trimmed === '' ) {
					continue;
				}

				// 既に <p>…</p> の行はスキップ（大雑把だが誤包み防止に有効）
				if ( preg_match( '/^\s*<p\b[\s\S]*<\/p>\s*$/i', $line ) ) {
					continue;
				}

				// 行頭が <block> でも </block> でもない場合のみ段落化
				if ( ! preg_match( "/^\s*<($block_tags_pattern)\b|^\s*<\/($block_tags_pattern)\b/i", $line ) ) {
					$line = '<' . $elem . '>' . $line . '</' . $elem . '>';
				}
			}
			unset( $line );

			$content = implode( "\n", $lines );

			// ---- 仕上げの軽い正規化（Ver3相当+αを安全寄りに）----
			// 行末の </p> 直前にある <br> を除去
			$content = preg_replace( '/<br>\s*<\/' . preg_quote( $elem, '/' ) . '>\s*$/m', '</' . $elem . '>', $content );
			// 冒頭 <p><br> → <p>
			$content = preg_replace( '/^<' . preg_quote( $elem, '/' ) . '>\s*<br>/im', '<' . $elem . '>', $content );
			// 空段落の連発を抑制：<p>\n</p>\n → （空行へ）
			$content = preg_replace( '/^<' . preg_quote( $elem, '/' ) . '>\s*<\/' . preg_quote( $elem, '/' ) . '>\s*$/m', '', $content );
			// ネスト誤りの簡易修正：<p>…<p>…</p></p> → <p>……</p>
			$content = preg_replace(
				'/^<' . preg_quote( $elem, '/' ) . '>(.*?)<' . preg_quote( $elem, '/' ) . '>(.*?)<\/' . preg_quote( $elem, '/' ) . '><\/' . preg_quote( $elem, '/' ) . '>\s*$/im',
				'<' . $elem . '>$1$2</' . $elem . '>',
				$content
			);

			// ISP 固有の後処理（必要時のみ）
			$fixup = (string) ( $cfg['autop_fixup'] ?? '' );
			if ( $fixup !== '' ) {
				$content = self::autop_lines_fixup( $content, $fixup );
			}

			$content = self::unwrap_media_block_paragraphs( $content );
			$content = self::strip_loading_attributes( $content );
			$content = self::normalize_youtube_embed_domains( $content );

			// ISP/設定で制御
			$strip_dims = isset( $cfg['strip_iframe_dimensions'] ) ? (int) $cfg['strip_iframe_dimensions'] : 1;
			// isp ごとの上書き（例：特定 isp は 0 に）
			if ( ! empty( $cfg['per_isp_strip_dimensions'][ $isp ] ) ) {
				$strip_dims = (int) $cfg['per_isp_strip_dimensions'][ $isp ];
			}
			if ( $strip_dims === 1 ) {
				$content = self::strip_dimension_attributes( $content, 'iframe|video|img' );
			}

			return (string) $content;
		}

		/**
		 * <p>…</p> で包まれているだけのメディア（iframe/embed/object/video/audio/picture/svg 等）
		 * を安全にアンラップする最終後処理。
		 */
		private static function unwrap_media_block_paragraphs( $html ) {
			$html = (string) $html;

			// アンラップ対象タグ
			$unwrap_tags = 'iframe|embed|object|video|audio|picture|canvas|svg|source|track|script|noscript';

			// 1) 1回目のアンラップ
			$pattern = '#<p>\s*((?:<(' . $unwrap_tags . ')\b[\s\S]*?>\s*(?:</\2>)?))\s*</p>#i';
			$html    = preg_replace( $pattern, '$1', $html );

			// 2) ネスト・複数段に対応して数回繰り返す
			for ( $i = 0; $i < 3; $i++ ) {
				$before = $html;
				$html   = preg_replace( $pattern, '$1', $html );
				if ( $before === $html ) {
					break;
				}
			}

			return $html;
		}

		/**
		 * lnr では Instagram Reel 埋め込みを無条件で削除する
		 *
		 * 判定基準:
		 * - blockquote.instagram-media 内に /reel/ を含む
		 * - data-instgrm-permalink に /reel/ を含む
		 * - 内部の a href に /reel/ を含む
		 *
		 * 通常の Instagram 投稿埋め込みは残す。
		 *
		 * @param string $html HTML
		 * @param string $isp  ISP key
		 * @return string
		 */
		private static function remove_instagram_reel_embeds( $html, $isp ) {
			if ( 'lnr' !== sanitize_key( (string) $isp ) ) {
				return (string) $html;
			}

			$html = (string) $html;

			if ( stripos( $html, 'instagram' ) === false || stripos( $html, '/reel/' ) === false ) {
				return $html;
			}

			$bundle_rx = '~<blockquote\b[^>]*\bclass\s*=\s*(?:"[^"]*\binstagram\-media\b[^"]*"|\'[^\']*\binstagram\-media\b[^\']*\'|[^\s>]*\binstagram\-media\b[^\s>]*)(?:[^>]*)>.*?</blockquote>(?:\s*<script\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//www\.instagram\.com/embed\.js[^"\']*["\']?[^>]*>\s*</script>)?~imsu';

			$html = preg_replace_callback(
				$bundle_rx,
				static function ( $m ) {
					$bundle = (string) $m[0];
					$probe  = strtolower( html_entity_decode( $bundle, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

					$is_reel = (
						strpos( $probe, 'instagram.com/reel/' ) !== false ||
						strpos( $probe, 'instagr.am/reel/' ) !== false ||
						preg_match( '~\bdata-instgrm-permalink\s*=\s*(["\'])[^"\']*/reel/[^"\']*\1~i', $bundle )
					);

					return $is_reel ? '' : $bundle;
				},
				$html
			);

			return (string) $html;
		}

		/**
		 * Instagram 埋め込み本体が無いのに残った embed.js を除去する
		 *
		 * Reel だけ削除した結果、script だけ残るケースの後始末。
		 *
		 * @param string $html HTML
		 * @param string $isp  ISP key
		 * @return string
		 */
		private static function remove_orphan_instagram_embed_scripts( $html, $isp ) {
			if ( 'lnr' !== sanitize_key( (string) $isp ) ) {
				return (string) $html;
			}

			$html = (string) $html;

			if ( stripos( $html, 'instagram.com/embed.js' ) === false ) {
				return $html;
			}

			if ( stripos( $html, 'instagram-media' ) !== false ) {
				return $html;
			}

			return (string) preg_replace(
				'#<script\b[^>]*instagram\.com/embed\.js[^>]*>\s*</script>#i',
				'',
				$html
			);
		}

		/**
		 * Reel 削除後に残る lnr 固有の空段落・孤立 script 段落を掃除する
		 *
		 * - <p><br></p>
		 * - <p><br><script ...instagram.com/embed.js></script></p>
		 *
		 * @param string $html HTML
		 * @param string $isp  ISP key
		 * @return string
		 */
		private static function cleanup_lnr_instagram_reel_artifacts( $html, $isp ) {
			if ( 'lnr' !== sanitize_key( (string) $isp ) ) {
				return (string) $html;
			}

			$html = (string) $html;

			// 1) <p><br></p> 系の空段落を削除
			$html = preg_replace(
				'~<p>\s*(?:<br\s*/?>\s*|&nbsp;|\xC2\xA0|\xE3\x80\x80)+</p>~iu',
				'',
				$html
			);

			// 2) <p><br><script ...embed.js></script></p> を削除
			$html = preg_replace(
				'~<p>\s*(?:<br\s*/?>\s*)+<script\b[^>]*\bsrc\s*=\s*["\']?(?:https?:)?//www\.instagram\.com/embed\.js[^"\']*["\']?[^>]*>\s*</script>\s*</p>~iu',
				'',
				$html
			);

			return (string) $html;
		}

		/**
		 * Instagram 公式埋め込みの「外側だけ」崩れを復元する
		 *
		 * - <p> で包まれる
		 * - </blockquote> と <script ...embed.js> の間に <br> が挿入される
		 *
		 * これらは wpautop / 自前の段落化・改行補完が、埋め込み保護トークンに作用した結果として発生する。
		 * 公式埋め込み自体（blockquote 内部）は変更せず、外側の余計なラッパーのみ除去する。
		 *
		 * @param string $html HTML
		 * @return string
		 */
		private static function normalize_instagram_embed_markup( $html ) {
			$html = (string) $html;

			if ( stripos( $html, 'instagram-media' ) === false ) {
				return $html;
			}

			// 1) <p> ... </blockquote><br>...<script ...embed.js></script> ... </p>
			$pattern_pair = '#<p>\s*(<blockquote\b[^>]*class=("|\')[^"\']*instagram-media[^"\']*\2[\s\S]*?</blockquote>)\s*(?:<br\s*/?>\s*)+\s*(<script\b[^>]*instagram\.com/embed\.js[^>]*>\s*</script>)\s*</p>#i';
			$html         = preg_replace( $pattern_pair, "$1\n$3", $html );

			// 2) </blockquote><br>...<script ...embed.js></script>（p ラップがない場合も保険）
			$pattern_br = '#(</blockquote>)\s*(?:<br\s*/?>\s*)+\s*(<script\b[^>]*instagram\.com/embed\.js[^>]*>\s*</script>)#i';
			$html       = preg_replace( $pattern_br, "$1\n$2", $html );

			// 3) <p> ... </blockquote> ... </p>（blockquote 単体ラップ）
			$pattern_blockquote = '#<p>\s*(<blockquote\b[^>]*class=("|\')[^"\']*instagram-media[^"\']*\2[\s\S]*?</blockquote>)\s*</p>#i';
			$html               = preg_replace( $pattern_blockquote, '$1', $html );

			// 4) <p><script ...embed.js></script></p>（script 単体ラップ保険）
			$pattern_script = '#<p>\s*(<script\b[^>]*instagram\.com/embed\.js[^>]*>\s*</script>)\s*</p>#i';
			$html           = preg_replace( $pattern_script, '$1', $html );

			return $html;
		}

		/**
		 * 段落化後の ISP 固有整形
		 * $mode: 'dcm_spb' | 'yjt' | 'goo_snf_gnf' | 'trl' | 'isn'
		 */
		private static function autop_lines_fixup( $content, $mode ) {
			$content = (string) $content;

			switch ( $mode ) {
				case 'dcm_spb':
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<p><\s*img\s*(.+?)><\/p>\n<p>(.+?)<\/p>\n<p><\/a><\/p>/im', '<p><a $1><img $2><br>$3</a></p>', $content );
					$content = preg_replace( '/<br><\/a>/im', '</a>', $content );
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<p><\s*img\s*(.+?)><\/p>\n<p><\/a><\/p>/im', '<p><a $1><img $2></a></p>', $content );
					$content = preg_replace( '/<p>\n<p>(.+?)<\/p>\n<\/p>/im', '<p>$1</p>', $content );
					$content = preg_replace( '/<div class= "m_ad(.+?)>\n/im', '', $content );
					$content = preg_replace( '/<\s*(em|strong)\s*><\/\s*(em|strong)\s*>/im', '', $content );
					break;

				case 'yjt':
					$content = preg_replace( '/<p>\n<p><\s*img\s*(.+?)><\/p>\n<p><cite>(.+?)<\/p>\n<p><\/cite><\/p>\n<\/p>/im', '<p><img $1></p>' . "\n" . '<p><cite>$2</cite></p>', $content );
					$content = preg_replace( '/<p>\n<p>([\s\S]*?)<\/p>\n<\/p>/im', '<p>$1</p>', $content );
					break;

				case 'goo_snf_gnf':
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<figure>\n<p><\s*img\s*(.+?)><\/p>\n<figcaption>(.+?)<\/figcaption>\n<\/figure>\n<p><\/a><\/p>/im', '<p><a $1>' . "\n" . '<figure>' . "\n" . '<img $2>' . "\n" . '<figcaption>$3</figcaption>' . "\n" . '</figure>' . "\n" . '</a></p>', $content );
					$content = preg_replace( '/<br><\/figcaption>/im', '</figcaption>', $content );
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<figure>\n<p><\s*img\s*(.+?)><\/p>\n<\/figure>\n<p><\/a><\/p>/im', '<p><a $1>' . "\n" . '<figure>' . "\n" . '<img $2>' . "\n" . '</figure>' . "\n" . '</a></p>', $content );
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<p><\s*img\s*(.+?)><\/p>\n<p><\/a><\/p>/ims', '<p><a $1>' . "\n" . '<img $2>' . "\n" . '</a></p>', $content );
					$content = preg_replace( '/<div class= "m_ad(.+?)>\n/im', '', $content );
					$content = preg_replace( '/<\s*(em|strong)\s*><\/\s*(em|strong)\s*>/im', '', $content );
					$content = preg_replace( '/<p>\n<p>([\s\S]*?)<\/p>\n<\/p>/im', '<p>$1</p>', $content );
					$content = preg_replace( '/^<figure>\n<p><\s*img\s*(.+?)><p>(.+?)<\/p><figcaption><\/figcaption><\/figure><\/p>/im', '<figure><p><img $1></p><figcaption>$2</figcaption></figure>', $content );
					break;

				case 'trl':
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<figure><\s*img\s*(.+?)><figcaption>(.+?)<\/figcaption><\/figure>\n<p><\/a><\/p>/im', '<p><a $1>' . "\n" . '<figure>' . "\n" . '<img $2>' . "\n" . '<figcaption>$3</figcaption>' . "\n" . '</figure>' . "\n" . '</a></p>', $content );
					$content = preg_replace( '/<p>\n<p>([\s\S]*?)<\/p>(|\n)<\/p>/im', '<p>$1</p>', $content );
					$content = preg_replace( '/<\s*(em|strong)\s*><\/\s*(em|strong)\s*>/im', '', $content );
					$content = preg_replace( '/<p><\s*a\s*(.+?)><\/p>\n<p> <\/a><\/p>\n/im', '', $content );
					$content = preg_replace( '/<div class= "m_ad(.+?)>\n/im', '', $content );
					break;

				case 'isn':
					$content = preg_replace( '/^<p><\s*a\s*(.+?)><\/p>\n<p><\s*img\s*(.+?)><\/p>\n<p><\/a><\/p>/im', '<p><a $1><img $2></a></p>', $content );
					$content = preg_replace( '/<p>\n<p>(.+?)<\/p>\n<\/p>/im', '<p>$1</p>', $content );
					break;
			}

			return (string) $content;
		}

		/**
		 * キャプション適正化一括処理（config制御）
		 *
		 * @param string  $content
		 * @param string  $isp
		 * @param array   $cfg
		 * @param WP_Post $post
		 * @return string
		 */
		private static function normalize_captions_lnr( $content, $isp, $cfg, $post ) {
			// ISPがlnr以外、またはフラグ無効なら何もしない
			if ( $isp !== 'lnr' || empty( $cfg['caption_normalize'] ) ) {
				return (string) $content;
			}

			$content = (string) $content;
			$suppress_duplicate_image_caption = ( '1' === (string) get_option( 'cuerda_lnr_suppress_duplicate_image_caption', '' ) );

			// figcaption 終了直前の <br> を除去（改行・空白込みも対象）
			$content = preg_replace( '/<br\s*\/?>\s*(?=<\/figcaption>)/i', '', $content );

			$normalize_caption_text = static function ( $caption ) {
				$caption = wp_strip_all_tags( (string) $caption, true );
				$caption = wp_specialchars_decode( $caption, ENT_QUOTES );
				return trim( preg_replace( '/\s+/u', ' ', (string) $caption ) );
			};

			/**
			 * <img> 属性文字列と <figcaption> 内容から、
			 * <p><img ... data-caption="...">CAPTION</p> を生成する。
			 *
			 * ルール:
			 * - alt="" / data-caption="" は削除
			 * - data-caption が既にあれば保持（上書きしない）
			 * - data-caption が無い場合:
			 *   - alt が非空なら alt を data-caption にコピー
			 *   - それも無ければ figcaption テキストを data-caption に採用（フォールバック）
			 * - figcaption テキストは <p> 内（</img> の直後）へ残す
			 * - suppress_duplicate_image_caption が有効なら data-caption と同一の本文側キャプションは残さない
			 */
			$render_img_with_caption = static function ( $img_attrs, $figcaption_html ) use ( $suppress_duplicate_image_caption, $normalize_caption_text ) {
				$img_attrs = (string) $img_attrs;

				// figcaption をテキスト化（<br> はスペースに寄せてから）
				$figcaption_html = (string) $figcaption_html;
				$figcaption_html = preg_replace( '#<br\s*/?>#i', ' ', $figcaption_html );

				$caption_text      = $normalize_caption_text( $figcaption_html );
				$data_caption_text = '';

				// data-caption が無い場合のみ補完（ただしキャプションが空なら補完しない）
				$has_data_caption = (bool) preg_match( '/\bdata-caption="([^"]*)"/i', $img_attrs, $data_caption_match );
				if ( $has_data_caption ) {
					$data_caption_text = $normalize_caption_text( $data_caption_match[1] ?? '' );
				}

				if ( ! $has_data_caption && $caption_text !== '' ) {
					$alt_val = '';
					if ( preg_match( '/\balt="([^"]+)"/i', $img_attrs, $m ) ) {
						$alt_val = (string) $m[1];
					}

					// alt（非空）→ figcaption（非空）の順に data-caption を補完
					if ( $alt_val !== '' ) {
						$img_attrs .= ' data-caption="' . $alt_val . '"';
						$data_caption_text = $normalize_caption_text( $alt_val );
					} else {
						$img_attrs .= ' data-caption="' . esc_attr( $caption_text ) . '"';
						$data_caption_text = $caption_text;
					}
				}

				// <img ...> の属性部を整形（先頭に半角スペース1つ）
				$img_attrs = trim( $img_attrs );
				$img_attrs = ( $img_attrs === '' ) ? '' : ' ' . $img_attrs;

				// キャプション（テキスト）はエスケープして <p> 内に残す
				$caption_out = '';
				if ( $caption_text !== '' && ( ! $suppress_duplicate_image_caption || $caption_text !== $data_caption_text ) ) {
					$caption_out = esc_html( wp_specialchars_decode( $caption_text, ENT_QUOTES ) );
				}

				return '<p><img' . $img_attrs . '>' . $caption_out . '</p>';
			};

			// ---------------------------------------------------------------------
			// 改修：figure全体を一旦ブロックとして拾い、内部から img / figcaption を抽出して変換する
			// （<img> と <figcaption> の間に <p></p> 等が挟まっても確実に変換）
			// ---------------------------------------------------------------------
			$content = preg_replace_callback(
				'#<figure\b[^>]*>[\s\S]*?</figure>#i',
				static function ( $m ) use ( $render_img_with_caption ) {
					$figure = (string) $m[0];

					// 最初の img を抽出
					if ( ! preg_match( '#<img\b\s+([^>]*?)\s*/?>#i', $figure, $im ) ) {
						return $figure;
					}
					$img_attrs = isset( $im[1] ) ? (string) $im[1] : '';

					// figcaption を抽出（無い場合でも “画像だけ figure” は <p><img></p> にする）
					if ( ! preg_match( '#<figcaption\b[^>]*>([\s\S]*?)</figcaption>#i', $figure, $cm ) ) {
						return $render_img_with_caption( $img_attrs, '' );
					}
					$caption_html = isset( $cm[1] ) ? (string) $cm[1] : '';

					return $render_img_with_caption( $img_attrs, $caption_html );
				},
				$content
			);

			// 変更：<p><img ...></p><figcaption>...</figcaption> も同じ方針で統一
			$content = preg_replace_callback(
				'/<p>\s*<img\s+([^>]*?)(?:\s*\/?)>\s*<\/p>\s*<figcaption\b[^>]*>\s*(.*?)\s*<\/figcaption>/is',
				static function ( $m ) use ( $render_img_with_caption ) {
					$img_attrs = isset( $m[1] ) ? (string) $m[1] : '';
					$caption   = isset( $m[2] ) ? (string) $m[2] : '';
					return $render_img_with_caption( $img_attrs, $caption );
				},
				$content
			);

			// 空の data-caption / alt を除去（保険）
			$content = preg_replace( '/\s+(data-caption|alt)=""/im', '', $content );

			// alt はあるが data-caption が無い場合、alt を data-caption にコピー（保険）
			$content = preg_replace(
				'/<img([^>]*?)\balt="([^"]+)"(?![^>]*\bdata-caption="[^"]*")([^>]*)>/im',
				'<img$1alt="$2"$3 data-caption="$2">',
				$content
			);

			// figure 全体を除去（中身は残す）— 変換できない特殊ケースへのフォールバック
			$content = preg_replace(
				'/<\s*figure\s*>\R?([\s\S]*?)\R?<\s*\/figure\s*>/imsu',
				'$1',
				$content
			);

			// 空の figcaption を除去
			$content = preg_replace(
				'/<\s*figcaption\s*><\s*\/figcaption\s*>\R?/imsu',
				'',
				$content
			);

			// 残存 figcaption を中身だけに（<br> は落としてテキスト化）
			$content = preg_replace_callback(
				'#<figcaption\b[^>]*>([\s\S]*?)</figcaption>#i',
				static function ( $m ) {
					$cap_html = isset( $m[1] ) ? (string) $m[1] : '';
					$cap_html = preg_replace( '#<br\s*/?>#i', ' ', $cap_html );
					$text     = wp_strip_all_tags( $cap_html, true );
					$text     = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
					return esc_html( wp_specialchars_decode( $text, ENT_QUOTES ) );
				},
				$content
			);

			// 広告など特定divの除去（元コード踏襲）
			$content = preg_replace(
				'/<div class= "m_ad(.+?)>\R/im',
				'',
				$content
			);

			// 空の em / strong を除去
			$content = preg_replace(
				'/<\s*(em|strong)\s*><\/\s*(em|strong)\s*>/im',
				'',
				$content
			);

			// <p> の二重入れ子修正
			$content = preg_replace(
				'/<p>\R<p>(.+?)<\/p>\R<\/p>/im',
				'<p>$1</p>',
				$content
			);

			// 保険：figure除去などで “裸の img” が単独行として残った場合は <p> で包む
			// - <img ...> や <img ...><br> の形を拾う
			$content = preg_replace(
				'/(^|\R)\h*<img\b([^>]*)>\h*(?:<br\s*\/?>\h*)?(?=\R|$)/imu',
				'$1<p><img$2></p>',
				$content
			);

			return (string) $content;
		}

		/**
		 * 図版・キャプション等の最終クリーニング
		 * - 空の data-caption / alt を削除
		 * - figcaption の無い/空の figure を整理
		 * - m_ad 広告 div を除去
		 * - <p><p> の二重ラップを修正
		 *
		 * content-config.php の 'figure_cleanup' => true で有効化
		 */
		private static function cleanup_figures( $content, $isp, $cfg, $post ) {
			$content = (string) $content;

			// 1) 空の data-caption / alt を除去
			$content = preg_replace( '/\s+(data-caption|alt)=""/im', '', $content );

			// 2) figure 内に alt/data-caption 無し & figcaption 空 → figure を除去
			$content = preg_replace(
				'/<figure>\s*(<p><img([^>]*)(?!(?:\s+)(?:alt|data-caption)\s*=\s*"[^"]*")[^>]*><\/p>)\s*(?:<figcaption>\s*<\/figcaption>)?\s*<\/figure>/is',
				'$1',
				$content
			);

			// 3) figure ブロック単位で精査
			$content = preg_replace_callback(
				'/<figure[^>]*>\s*(.*?)\s*<\/figure>/is',
				function ( $m ) {
					$inner = $m[1];

					// figure直下に <img> があればそのまま保持
					if ( preg_match( '/<img[^>]*>/is', $inner ) ) {
						return '<figure>' . $inner . '</figure>';
					}

					// figcaption 内にだけ画像がある場合 → figcaption の中身を採用
					if ( preg_match( '/<figcaption[^>]*>\s*(.*?)\s*<\/figcaption>/is', $inner, $cap ) ) {
						return (string) ( $cap[1] ?? '' );
					}

					// 画像が全く無ければ削除
					return '';
				},
				$content
			);

			// 4) <figure><figcaption>…</figcaption></figure> → 中身に置換
			$content = preg_replace(
				'/<figure>\s*<figcaption>\s*(.*?)\s*<\/figcaption>\s*<\/figure>/is',
				'$1',
				$content
			);

			// 5) data-caption 属性を完全除去
			if ( 'lnr' !== $isp ) {
				$content = preg_replace( '/\s+data-caption="[^"]*"/im', '', $content );
			}

			// 6) 広告ブロック <div class="...m_ad..."> を削除
			$content = preg_replace(
				'~<div\b[^>]*\bclass\s*=\s*["\'][^"\']*\bm_ad\b[^"\']*["\'][^>]*>.*?</div>~imsu',
				'',
				$content
			);

			// 7) 二重ラップ <p><p>…</p></p> を修正
			$content = preg_replace(
				'/<p>\s*<p>(.*?)<\/p>\s*<\/p>/ims',
				'<p>$1</p>',
				$content
			);

			return (string) $content;
		}

		/***********************************************************
		 * <script> タグ除去処理
		 ***********************************************************/
		private static function maybe_remove_script_tags( $html, $config ) {
			if ( empty( $config['remove_script'] ) ) {
				return $html;
			}
			// <script> ... </script> を完全削除
			$html = preg_replace( '#<script\b[^>]*>.*?</script>#is', '', (string) $html );
			return $html;
		}

		// HTMLにすでにブロック要素が含まれているなら段落化は不要
		private static function should_treat_as_plaintext( $html ) {
			$html = (string) $html;

			// SNS埋め込みトークンが残っている場合は、wpautop / 自前の段落化対象にしない
			// （トークン間に <br> や <p> が挿入されると、復元後に公式埋め込みが崩れる）
			if ( false !== strpos( $html, '[[CFT_EMBED_' ) ) {
				return false;
			}

			return ! preg_match(
				'~</?(?:p|div|blockquote|ul|ol|li|table|thead|tbody|tr|td|th|figure|figcaption|h[1-6]|pre'
				. '|iframe|embed|object|video|audio|picture|canvas|svg|source|track|script|noscript)\b~i',
				$html
			);
		}

		/**
		 * allowed-html（KSES）を ISP ごとに適用。def はスキップ。
		 *
		 * @param string       $html
		 * @param array|string $cfg_or_isp ['isp'=>'goo' ...] もしくは 'goo'
		 * @return string
		 */
		private static function maybe_apply_allowed_html( $html, $cfg_or_isp ) {
			$html = (string) $html;

			$isp = is_array( $cfg_or_isp )
				? sanitize_key( (string) ( $cfg_or_isp['isp'] ?? '' ) )
				: sanitize_key( (string) $cfg_or_isp );

			// def は既定でスキップ（フィルタで上書き可）
			$skip = (bool) apply_filters( 'cuerda_skip_allowed_html', ( 'def' === $isp ), $isp );
			if ( $skip ) {
				return $html;
			}

			$allowed_html   = self::resolve_allowed_html_map( $isp );
			$allowed_protos = wp_allowed_protocols();

			return wp_kses( $html, $allowed_html, $allowed_protos );
		}

		/**
		 * ISP ごとの allowed-html マップを解決。
		 * - クラス/関数/ファイル返り値/グローバル変数の順でフォールバック
		 *
		 * @param string $isp
		 * @return array
		 */
		private static function resolve_allowed_html_map( $isp ) {
			// 1) クラス（存在すれば）
			if ( class_exists( 'Cuerda_Allowed_Html' ) && method_exists( 'Cuerda_Allowed_Html', 'get_allowed_tags' ) ) {
				$map = Cuerda_Allowed_Html::get_allowed_tags( $isp );
				if ( is_array( $map ) ) {
					return $map;
				}
			}

			// 2) 関数（存在すれば）
			if ( function_exists( 'cuerda_get_allowed_html' ) ) {
				$map = cuerda_get_allowed_html( $isp );
				if ( is_array( $map ) ) {
					return $map;
				}
			}

			// 3) ファイル（includes/rss/allowed-html.php を想定）
			$file = trailingslashit( dirname( __DIR__ ) ) . 'allowed-html.php'; // content/ の親が rss
			if ( file_exists( $file ) ) {
				$map = include $file; // 配列を return する場合に対応
				if ( is_array( $map ) ) {
					// 返り値が ISP=>allowed 配列のとき
					if ( isset( $map[ $isp ] ) && is_array( $map[ $isp ] ) ) {
						return $map[ $isp ];
					}
				}

				// 読み込みで関数/クラスが定義されたパターンにも対応
				if ( function_exists( 'cuerda_get_allowed_html' ) ) {
					$map = cuerda_get_allowed_html( $isp );
					if ( is_array( $map ) ) {
						return $map;
					}
				}
				if ( class_exists( 'Cuerda_Allowed_Html' ) && method_exists( 'Cuerda_Allowed_Html', 'get_allowed_tags' ) ) {
					$map = Cuerda_Allowed_Html::get_allowed_tags( $isp );
					if ( is_array( $map ) ) {
						return $map;
					}
				}

				// グローバル変数で提供されるパターン
				if ( isset( $GLOBALS['cuerda_allowed_html'] )
					&& is_array( $GLOBALS['cuerda_allowed_html'] )
					&& isset( $GLOBALS['cuerda_allowed_html'][ $isp ] )
					&& is_array( $GLOBALS['cuerda_allowed_html'][ $isp ] )
				) {
					return $GLOBALS['cuerda_allowed_html'][ $isp ];
				}
			}

			// 4) 最後の砦：WordPress 既定（post コンテキスト）
			return (array) wp_kses_allowed_html( 'post' );
		}

		/**
		 * LDN 最終整形: 「・…<br>」の連続行を <p>・…</p> に昇格させる
		 */
		private static function ldn_force_bulleted_paragraphs( $html ) {
			$html = (string) $html;

			// <br> の表記ゆれを正規化
			$html = preg_replace( '/<br\s*\/?>/i', '<br>', $html );

			// 「行頭(または直前が >)の ・...<br> 」→ <p>・...</p>
			// 2パスかけて置換漏れを潰す
			for ( $i = 0; $i < 2; $i++ ) {
				$html = preg_replace(
					'/(^|>)[\s　]*・(.*?)<br>(?=\s*(?:<|$))/imu',
					'$1<p>・$2</p>',
					$html
				);
			}
			return $html;
		}

		/**
		 * TRL 最終整形: <dt>用語</dt><dd>説明</dd> を <p>用語<br>説明</p> に畳む
		 * すでに dl が外され「<p>用語</p>\n説明<br>」の形でも吸収します。
		 */
		private static function trl_collapse_dt_dd_pairs( $html ) {
			$html = (string) $html;

			// <br> を正規化
			$html = preg_replace( '/<br\s*\/?>/i', '<br>', $html );

			// パターン1: <dt>…</dt><dd>…</dd> を直接畳む（dl が残っている場合にも対応）
			$html = preg_replace_callback(
				'/<dl[^>]*>(.*?)<\/dl>/is',
				static function ( $m ) {
					$inner = $m[1];
					$out   = '';

					if ( preg_match_all( '/<dt[^>]*>(.*?)<\/dt>\s*<dd[^>]*>(.*?)<\/dd>/is', $inner, $mm, PREG_SET_ORDER ) ) {
						foreach ( $mm as $pair ) {
							$dt   = trim( $pair[1] );
							$dd   = trim( $pair[2] );
							$out .= '<p>' . $dt . '<br>' . $dd . '</p>';
						}
						return $out;
					}
					// 該当なしならそのまま
					return $m[0];
				},
				$html
			);

			// パターン2: 既に dl が剥がされ <p>用語</p> の直後に「説明<br>」がある形を畳む
			// 2パスで取りこぼしを潰す
			for ( $i = 0; $i < 2; $i++ ) {
				$html = preg_replace(
					'/<p>\s*(.*?)\s*<\/p>\s*([^<][^<]*?)<br>(?=\s*(?:<|$))/isu',
					'<p>$1<br>$2</p>',
					$html
				);
			}

			return $html;
		}
	} // phpcs:enable Squiz.Commenting.ClassComment, Squiz.Commenting.FunctionComment, Squiz.Commenting.VariableComment, Generic.Commenting.DocComment, WordPress.NamingConventions.ValidVariableName
}
