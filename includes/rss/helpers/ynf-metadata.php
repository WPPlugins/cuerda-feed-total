<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
/**
 * Helper: Render <MetaData> block for YJNewsFeed (YNF).
 *
 * Drop-in file. Include it from your renderer and call cuerda_render_ynf_metadata().
 *
 * @package CuerdaFeedTotal
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound

if ( ! function_exists( 'cuerda_render_ynf_metadata' ) ) :
	/**
	 * Render the <MetaData> section (3.x) for YJNewsFeed.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args {
	 *     Optional. Context arguments.
	 *
	 *     @type string      $indent                     Base indentation (defaults to two tabs).
	 *     @type string      $isp                        ISP key. Defaults to 'ynf'.
	 *     @type string      $channel_title              Channel title fallback for Author.
	 *     @type string      $cf_creator_key             Post meta key for custom author (e.g., 'cf_creator').
	 *     @type string      $subject_code_option_prefix Option prefix for category → subject mapping. Default 'cuerda_ynf_category_'.
	 *     @type string|int  $priority                   Priority number. Default from option 'cuerda_ynf_priority' or 1.
	 *     @type string      $article_type               ArticleType. Default from option 'cuerda_ynf_articletype' or 'news'.
	 *     @type array|null  $related_area               ['country_code' => 'JP', 'jpn_area_code' => '13101'] to force output.
	 * }
	 * @return string XML string.
	 */
	function cuerda_render_ynf_metadata( $post_id, $args = array() ) {
		$defaults = array(
			'indent'                     => "\t\t",
			'isp'                        => 'ynf',
			'channel_title'              => '',
			'cf_creator_key'             => get_option( 'cuerda_ynf_cf_creator', '' ),
			'subject_code_option_prefix' => 'cuerda_ynf_category_',
			'priority'                   => get_option( 'cuerda_ynf_priority', '1' ),
			'article_type'               => get_option( 'cuerda_ynf_articletype', 'news' ),
			'related_area'               => null,
		);
		$args     = wp_parse_args( $args, $defaults );

		$tab1 = (string) $args['indent'];
		$tab2 = $tab1 . "\t";
		$tab3 = $tab2 . "\t";
		$tab4 = $tab3 . "\t";

		// Resolve Author.
		$author_name = '';
		$cf_key      = (string) $args['cf_creator_key'];
		if ( $cf_key ) {
			$meta_author = get_post_meta( $post_id, $cf_key, true );
			if ( ! empty( $meta_author ) ) {
				$author_name = sanitize_text_field( $meta_author );
			}
		}
		if ( '' === $author_name && ! empty( $args['channel_title'] ) ) {
			$author_name = (string) $args['channel_title'];
		}
		if ( '' === $author_name ) {
			$author_id   = (int) get_post_field( 'post_author', $post_id );
			$author_name = get_the_author_meta( 'display_name', $author_id );
		}
		$author_name = is_string( $author_name ) ? $author_name : '';

		/**
		 * Filter the Author text used in <Author>.
		 *
		 * @param string $author_name Author display text.
		 * @param int    $post_id     Post ID.
		 */
		$author_name = apply_filters( 'cuerda/ynf/author_name', $author_name, $post_id );

		// Resolve ArticleType & Priority.
		$article_type = (string) $args['article_type'];
		$article_type = apply_filters( 'cuerda/ynf/article_type', $article_type, $post_id );

		$priority = (int) $args['priority'];
		$priority = (int) apply_filters( 'cuerda/ynf/priority', $priority, $post_id );

		// SubjectCode mapping from first category.
		list( $subject_code, $old_cid ) = cuerda_ynf_resolve_subject_code_pair( $post_id, (string) $args['subject_code_option_prefix'] );
		$subject_code                   = apply_filters( 'cuerda/ynf/subject_code', $subject_code, $post_id );

		// RelatedArea: allow injection via filter or $args; fallback to detector if available.
		$related_area = null;
		if ( is_array( $args['related_area'] ) ) {
			$related_area = $args['related_area'];
		} else {
			/**
			 * Filter to provide RelatedArea codes.
			 *
			 * Expected shape: ['country_code' => 'JP', 'jpn_area_code' => '13101']
			 *
			 * @param array|null $related_area Null or associative array.
			 * @param int        $post_id      Post ID.
			 */
			$related_area = apply_filters( 'cuerda/ynf/related_area', null, $post_id );

			// Optional fallback to detector if the project provides a function.
			if ( null === $related_area && function_exists( 'cuerda_detect_related_area' ) ) {
				// Expected to return same shape as above.
				$related_area = cuerda_detect_related_area( $post_id );
			}
		}
		if ( is_array( $related_area ) ) {
			$country_code = ! empty( $related_area['country_code'] ) ? strtoupper( (string) $related_area['country_code'] ) : '';
			$jpn_code     = ! empty( $related_area['jpn_area_code'] ) ? (string) $related_area['jpn_area_code'] : '';
			$related_area = array(
				'country_code'  => preg_replace( '/[^A-Z]/', '', $country_code ),
				'jpn_area_code' => preg_replace( '/[^0-9]/', '', $jpn_code ),
			);
		}

		$xml  = $tab1 . "<MetaData>\n";
		$xml .= $tab2 . '<ArticleType>' . esc_html( $article_type ) . "</ArticleType>\n";
		$xml .= $tab2 . '<MediaFormat>text</MediaFormat>' . "\n";
		$xml .= $tab2 . '<Author>' . cuerda_xml_cdata_fallback( $author_name ) . "</Author>\n";
		$xml .= $tab2 . '<Priority>' . ( $priority > 0 ? $priority : 1 ) . "</Priority>\n";

		if ( $subject_code !== '' ) {
			$xml .= $tab2 . "<SubjectCode>\n";
			$xml .= $tab3 . '<Code>' . esc_html( $subject_code ) . "</Code>\n";
			$xml .= $tab2 . "</SubjectCode>\n";
		}

		if ( is_array( $related_area ) && ( $related_area['country_code'] || $related_area['jpn_area_code'] ) ) {
			$xml .= $tab2 . "<RelatedArea>\n";
			// if ( $related_area['country_code'] ) {
			// $xml .= $tab3 . '<CountryCode>' . esc_html( $related_area['country_code'] ) . "</CountryCode>\n";
			// }
			if ( $related_area['jpn_area_code'] ) {
				$xml .= $tab3 . '<JpnAreaCode>' . esc_html( $related_area['jpn_area_code'] ) . "</JpnAreaCode>\n";
			}
			$xml .= $tab2 . "</RelatedArea>\n";
		} else {
			// $xml .= $tab2 . "<!-- RelatedArea does not exist -->\n";
		}

		// Property items.
		$items = array();
		if ( $old_cid !== '' ) {
			$items[] = array(
				'PropertyName' => 'amanda',
				'Key'          => 'old_cid',
				'Value'        => $old_cid,
			);
		}

		/**
		 * Filter to provide/extend Property <Item> list.
		 *
		 * @param array $items   Array of items, each: ['PropertyName' => '...', 'Key' => '...', 'Value' => '...'].
		 * @param int   $post_id Post ID.
		 */
		$items = apply_filters( 'cuerda/ynf/property_items', $items, $post_id );
		$items = is_array( $items ) ? $items : array();

		$items_xml = '';
		foreach ( $items as $it ) {
			$pname = isset( $it['PropertyName'] ) ? sanitize_key( $it['PropertyName'] ) : '';
			$pkey  = isset( $it['Key'] ) ? sanitize_key( $it['Key'] ) : '';
			$pval  = isset( $it['Value'] ) ? (string) $it['Value'] : '';

			if ( '' === $pname || '' === $pkey ) {
				continue;
			}

			$items_xml .= $tab3 . "<Item>\n";
			$items_xml .= $tab4 . '<PropertyName>' . esc_html( $pname ) . "</PropertyName>\n";
			$items_xml .= $tab4 . '<Key>' . esc_html( $pkey ) . "</Key>\n";
			$items_xml .= $tab4 . '<Value>' . esc_html( $pval ) . "</Value>\n";
			$items_xml .= $tab3 . "</Item>\n";
		}

		if ( '' !== $items_xml ) {
			$xml .= $tab2 . "<Property>\n" . $items_xml . $tab2 . "</Property>\n";
		}

		$xml .= $tab1 . "</MetaData>\n";

		return $xml;
	}
endif;

if ( ! function_exists( 'cuerda_ynf_resolve_subject_code_pair' ) ) :
	/**
	 * Resolve SubjectCode and old_cid pair from the first category via options.
	 *
	 * Option format example for term 123:
	 *   option_name = 'cuerda_ynf_category_123'
	 *   option_value = 'SUBJECT_CODE,OLD_CID'
	 *
	 * @param int    $post_id Post ID.
	 * @param string $prefix Option name prefix.
	 * @return array [$subject_code, $old_cid]
	 */
	function cuerda_ynf_resolve_subject_code_pair( $post_id, $prefix = 'cuerda_ynf_category_' ) {
		$subject_code = '';
		$old_cid      = '';

		$cats = get_the_category( $post_id );
		if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) {
			$term = $cats[0];
			if ( isset( $term->term_id ) ) {
				$option_name = $prefix . (int) $term->term_id;
				$opt         = get_option( $option_name, '' );
				if ( is_string( $opt ) && false !== strpos( $opt, ',' ) ) {
					$parts        = explode( ',', $opt );
					$subject_code = sanitize_text_field( trim( $parts[0] ) );
					if ( isset( $parts[1] ) ) {
						$old_cid = sanitize_text_field( trim( $parts[1] ) );
					}
				} elseif ( is_string( $opt ) && '' !== $opt ) {
					$subject_code = sanitize_text_field( trim( $opt ) );
				}
			}
		}
		return array( $subject_code, $old_cid );
	}
endif;

if ( ! function_exists( 'cuerda_xml_cdata_fallback' ) ) :
	/**
	 * Safe CDATA fallback if project helper doesn't exist.
	 *
	 * @param string $text Text to wrap.
	 * @return string
	 */
	function cuerda_xml_cdata_fallback( $text ) {
		if ( function_exists( 'cuerda_xml_cdata' ) ) {
			return cuerda_xml_cdata( $text );
		}
		$text = (string) $text;
		// Prevent closing the CDATA section.
		$text = str_replace( ']]>', ']]]]><![CDATA[>', $text );
		return '<![CDATA[' . $text . ']]>';
	}
endif;

if ( ! function_exists( 'cuerda_detect_related_area' ) ) :
	/**
	 * Detect RelatedArea for YNF MetaData based on post content.
	 *
	 * Uses the same CSV (area_code.csv) and matching logic as render_area_city().
	 * Returns:
	 *   ['country_code' => 'JP', 'jpn_area_code' => 'xxxxx']
	 * or null when not detected.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	function cuerda_detect_related_area( $post_id ) {

		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return null;
		}

		// 対象ステータス（必要なら将来的に拡張）。
		$allowed_statuses = array( 'publish' );
		$status           = get_post_status( $post );
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			return null;
		}

		// YNF 向けエリア出力オプション（他 ISP と同じポリシーで ON のときだけ判定）。
		if ( class_exists( 'Cuerda_Options_Helper' ) ) {
			$area_city_option = Cuerda_Options_Helper::opt( 'cuerda_ynf_area_city', 0 );
			if ( ! $area_city_option ) {
				return null;
			}
		}

		$post_content = get_post_field( 'post_content', $post_id );
		if ( '' === $post_content ) {
			return null;
		}

		// CSV パス（includes/rss/data/area_code.csv）。
		$csv_path = dirname( plugin_dir_path( __FILE__ ) ) . '/data/area_code.csv';

		if ( ! is_readable( $csv_path ) ) {
			return null;
		}

		// The path is fixed to a bundled read-only file; no filesystem credentials are required.
		$csv_content = file_get_contents( $csv_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $csv_content ) {
			return null;
		}

		$lines   = array_map(
			static function ( $line ) {
				return str_getcsv( $line, ',', '"', '' );
			},
			explode( "\n", $csv_content )
		);
		$headers = array_shift( $lines );
		if ( empty( $headers ) || ! is_array( $headers ) ) {
			return null;
		}

		$matches = array();

		foreach ( $lines as $line ) {
			if ( ! is_array( $line ) || count( $line ) < count( $headers ) ) {
				continue;
			}
			$row_data = array_combine( $headers, $line );
			if ( false === $row_data ) {
				continue;
			}

			$area_name = $row_data['地域名'] ?? '';
			if ( '' === $area_name ) {
				continue;
			}

			// Ver4 の render_area_city() と同じパターン：(?<!東) + 地域名
			$pattern = '/(?<!東)' . preg_quote( $area_name, '/' ) . '/u';
			if ( preg_match_all( $pattern, $post_content, $matches_all, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $matches_all[0] as $match_info ) {
					$matches[] = array(
						'pref_code' => $row_data['都道府県コード'] ?? '',
						'city_code' => $row_data['地域コード'] ?? '',
						'position'  => $match_info[1],
					);
				}
			}
		}

		if ( empty( $matches ) ) {
			return null;
		}

		// 出現位置が早いものを優先。
		usort(
			$matches,
			static function ( $a, $b ) {
				$pos_a = isset( $a['position'] ) ? (int) $a['position'] : PHP_INT_MAX;
				$pos_b = isset( $b['position'] ) ? (int) $b['position'] : PHP_INT_MAX;
				if ( $pos_a === $pos_b ) {
					return 0;
				}
				return ( $pos_a < $pos_b ) ? -1 : 1;
			}
		);

		$first = $matches[0];
		$city  = isset( $first['city_code'] ) ? (string) $first['city_code'] : '';

		if ( '' === $city ) {
			return null;
		}

		// YNF MetaData 側で数値以外は削られるので、一応ここでも数字以外は除去。
		$city = preg_replace( '/[^0-9]/', '', $city );
		if ( '' === $city ) {
			return null;
		}

		return array(
			'country_code'  => 'JP',
			'jpn_area_code' => $city,
		);
	}
endif;

// phpcs:enable
