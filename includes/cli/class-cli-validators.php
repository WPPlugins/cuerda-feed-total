<?php
/**
 * CLI validators for Cuerda-Feed-total
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {

	/**
	 * WP-CLI 用の検証コマンド群.
	 */
	final class Cuerda_CLI_Validators {

		/**
		 * Validate cuerda_total feeds as XML and check for illegal chars.
		 *
		 * ## OPTIONS
		 *
		 * [--isps=<csv>]
		 * : Comma-separated ISP keys. Default: def,ynf,yjt,goo,snf,gnf,lnr,ldn,isn,ant,trl
		 *
		 * [--timeout=<sec>]
		 * : HTTP timeout seconds. Default: 15
		 *
		 * [--path=<path>]
		 * : (WP-CLI共通) WordPress path
		 *
		 * ## EXAMPLES
		 *     wp cuerda validate-feed
		 *     wp cuerda validate-feed --isps=ynf,yjt,goo --timeout=20
		 *
		 * @param array $args Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @return void
		 * @when after_wp_load
		 */
		public function validate_feed( $args, $assoc_args ) {
			$default_isps = 'def,ynf,yjt,goo,snf,gnf,lnr,ldn,isn,ant,trl';

			$isps_csv = isset( $assoc_args['isps'] ) ? (string) $assoc_args['isps'] : $default_isps;
			$isps     = array_values( array_filter( array_map( 'sanitize_key', explode( ',', $isps_csv ) ) ) );
			if ( empty( $isps ) ) {
				WP_CLI::error( 'No ISP specified.' );
			}

			$timeout = isset( $assoc_args['timeout'] ) ? max( 5, (int) $assoc_args['timeout'] ) : 15;

			$base = home_url( '/' );
			$ok   = 0;
			$ng   = 0;

			foreach ( $isps as $isp ) {
				$url = add_query_arg( 'feed', 'cuerda_total', $base ) . '&' . rawurlencode( $isp );

				$response = wp_remote_get(
					$url,
					array(
						'timeout'     => $timeout,
						'redirection' => 3,
						'user-agent'  => 'Cuerda-Validator/1.0 (+WP-CLI)',
					)
				);

				$code = (int) wp_remote_retrieve_response_code( $response );
				if ( 200 !== $code ) {
					++$ng;
					WP_CLI::warning( sprintf( '%s : HTTP %d', $isp, $code ) );
					continue;
				}

				$body = (string) wp_remote_retrieve_body( $response );
				$errs = $this->validate_xml_string( $body );

				if ( empty( $errs ) ) {
					++$ok;
					WP_CLI::success( sprintf( '%s : OK (XML well-formed)', $isp ) );
				} else {
					++$ng;
					WP_CLI::warning( sprintf( '%s : %d issue(s) found', $isp, count( $errs ) ) );
					foreach ( $errs as $e ) {
						WP_CLI::line( '  - ' . $e );
					}
				}
			}

			WP_CLI::line( sprintf( 'Summary: OK=%d, NG=%d', $ok, $ng ) );
			if ( $ng > 0 ) {
				WP_CLI::halt( 1 );
			}
		}

		/**
		 * Dump YNF RelatedLink block for a post, and validate minimal well-formedness.
		 *
		 * ## OPTIONS
		 * --post_id=<id>
		 * : WP post ID to inspect.
		 *
		 * ## EXAMPLES
		 * wp cuerda ynf-related --post_id=123
		 *
		 * @param array $args Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @return void
		 * @when after_wp_load
		 */
		public function ynf_related( $args, $assoc_args ) {
			$post_id = isset( $assoc_args['post_id'] ) ? (int) $assoc_args['post_id'] : 0;
			if ( $post_id <= 0 ) {
				WP_CLI::error( 'Specify --post_id=<id>' );
			}
			if ( ! class_exists( 'Cuerda_Feed_Generator_Ynf' ) ) {
				WP_CLI::error( 'YNF generator class not found.' );
			}

			ob_start();
			\Cuerda_Feed_Generator_Ynf::ynf_debug_render_related_links( $post_id );
			$block = (string) ob_get_clean();

			if ( trim( $block ) === '' ) {
				WP_CLI::warning( 'No RelatedLink output (empty).' );
				return;
			}

			// 最小構文チェック用にダミールートを被せる
			$xml  = "<R>{$block}</R>";
			$errs = $this->validate_xml_string( $xml );

			if ( empty( $errs ) ) {
				WP_CLI::success( "OK: RelatedLink block well-formed for post {$post_id}" );
				WP_CLI::line( $block );
			} else {
				WP_CLI::warning( "Issues found for post {$post_id}:" );
				foreach ( $errs as $e ) {
					WP_CLI::line( '  - ' . $e ); }
				WP_CLI::line( $block );
				WP_CLI::halt( 1 );
			}
		}

		/**
		 * Scan latest posts and validate YNF <RelatedLink> rules.
		 *
		 * ## OPTIONS
		 * [--limit=<n>]
		 * : Number of posts to scan. Default: 50
		 *
		 * [--post_type=<csv>]
		 * : Comma separated post types. Default: from cuerda_total_post_type option (fallback 'post')
		 *
		 * [--verbose]
		 * : Show OK posts too.
		 *
		 * ## EXAMPLES
		 * wp cuerda ynf-scan --limit=100 --verbose
		 *
		 * @param array $args Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @return void
		 * @when after_wp_load
		 */
		public function ynf_scan( $args, $assoc_args ) {
			$limit     = isset( $assoc_args['limit'] ) ? max( 1, (int) $assoc_args['limit'] ) : 50;
			$verbose   = isset( $assoc_args['verbose'] );
			$post_type = array();

			// post_type 取得（オプション or 関数 or fallback）
			if ( isset( $assoc_args['post_type'] ) ) {
				$post_type = array_values( array_filter( array_map( 'sanitize_key', explode( ',', (string) $assoc_args['post_type'] ) ) ) );
			}
			if ( empty( $post_type ) && function_exists( 'cuerda_get_total_post_types_option' ) ) {
				$post_type = (array) cuerda_get_total_post_types_option();
			}
			if ( empty( $post_type ) ) {
				$post_type = array( 'post' );
			}

			if ( ! class_exists( 'Cuerda_Feed_Generator_Ynf' ) ) {
				WP_CLI::error( 'YNF generator class not found.' );
			}

			$max_pc_opt = (int) get_option( 'cuerda_ynf_rel_count', 5 );
			$max_pc     = max( 0, min( 5, $max_pc_opt ) ); // 0..5
			$max_total  = 6;

			$q = new \WP_Query(
				array(
					'post_type'              => $post_type,
					'post_status'            => 'publish',
					'posts_per_page'         => $limit,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'ignore_sticky_posts'    => true,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);

			$total = 0;
			$ok    = 0;
			$ng    = 0;

			if ( $q->have_posts() ) {
				while ( $q->have_posts() ) {
					$q->the_post();
					$post_id = (int) get_the_ID();
					++$total;

					// 生成（<RelatedLink>だけ）
					ob_start();
					\Cuerda_Feed_Generator_Ynf::ynf_debug_render_related_links( $post_id );
					$block = (string) ob_get_clean();
					$block = trim( $block );

					if ( $block === '' ) {
						if ( $verbose ) {
							WP_CLI::line( "Post {$post_id}: (empty RelatedLink) — OK" );
						}
						++$ok;
						continue;
					}

					$xml  = "<R>{$block}</R>";
					$prev = libxml_use_internal_errors( true );
					$root = simplexml_load_string( $xml );
					$lib  = libxml_get_errors();
					libxml_clear_errors();
					libxml_use_internal_errors( $prev );

					if ( ! $root ) {
						++$ng;
						WP_CLI::warning( "Post {$post_id}: XML parse error" );
						foreach ( $lib as $e ) {
							WP_CLI::line( '  - ' . trim( $e->message ) ); }
						WP_CLI::line( $block );
						continue;
					}

					$links = $root->xpath( '//Link' );
					if ( false === $links ) {
						$links = array();
					}
					$cnt_total = count( $links );
					$cnt_photo = 0;
					$cnt_pc    = 0;

					$ids  = array();
					$urls = array();
					$self = untrailingslashit( (string) get_permalink( $post_id ) );

					foreach ( $links as $i => $lnk ) {
						$idx  = $i + 1;
						$attr = $lnk->attributes();
						$id   = isset( $attr['Id'] ) ? (int) $attr['Id'] : 0;
						$type = isset( $attr['Type'] ) ? (string) $attr['Type'] : '';

						$url_nodes = $lnk->xpath( './Url' );
						$url       = isset( $url_nodes[0] ) ? (string) $url_nodes[0] : '';
						$norm  = untrailingslashit( $url );

						// 集計
						if ( strtolower( $type ) === 'photo' ) {
							++$cnt_photo; }
						if ( strtolower( $type ) === 'pc' ) {
							++$cnt_pc;    }

						// チェック：Id 範囲 & 重複
						if ( $id < 1 || $id > 15 ) {
							WP_CLI::line( "  - Link#{$idx}: Id out of range (1..15): {$id}" );
							++$ng;
						}
						if ( in_array( $id, $ids, true ) ) {
							WP_CLI::line( "  - Link#{$idx}: duplicate Id: {$id}" );
							++$ng;
						}
						$ids[] = $id;

						// URL自己参照禁止 / 重複禁止（通知のみ）
						if ( $norm !== '' && $norm === $self ) {
							WP_CLI::line( "  - Link#{$idx}: Url points to self" );
							++$ng;
						}
						if ( $norm !== '' && in_array( $norm, $urls, true ) ) {
							WP_CLI::line( "  - Link#{$idx}: duplicate Url: {$norm}" );
							++$ng;
						}
						if ( $norm !== '' ) {
							$urls[] = $norm; }
					}

					// ルール検証
					if ( $cnt_total > 6 ) {
						WP_CLI::line( "  - Total links > 6 ({$cnt_total})" );
						++$ng;
					}
					if ( $cnt_pc > $max_pc ) {
						WP_CLI::line( "  - pc links > max_pc({$max_pc}) ({$cnt_pc})" );
						++$ng;
					}
					if ( $cnt_photo > 1 ) {
						WP_CLI::line( "  - photo links > 1 ({$cnt_photo})" );
						++$ng;
					}
					// photo があるなら先頭で Id=1
					if ( $cnt_photo === 1 ) {
						$first = isset( $links[0] ) ? $links[0] : null;
						if ( $first ) {
							$fattr = $first->attributes();
							$ftype = isset( $fattr['Type'] ) ? (string) $fattr['Type'] : '';
							$fid   = isset( $fattr['Id'] ) ? (int) $fattr['Id'] : 0;
							if ( strtolower( $ftype ) !== 'photo' ) {
								WP_CLI::line( '  - photo exists but first Link Type != photo' );
								++$ng;
							}
							if ( $fid !== 1 ) {
								WP_CLI::line( "  - photo exists but first Link Id != 1 (got {$fid})" );
								++$ng;
							}
						}
					}

					if ( $ng === 0 ) {
						if ( $verbose ) {
							WP_CLI::success( "Post {$post_id}: OK" );
						}
					} else {
						WP_CLI::warning( "Post {$post_id}: issue(s) detected" );
					}
				}
				wp_reset_postdata();
			}

			WP_CLI::line( sprintf( 'YNF scan summary: checked=%d, OK=%d, NG=%d (max_pc=%d, max_total=6)', $total, $total - $ng, $ng, $max_pc ) );
			if ( $ng > 0 ) {
				WP_CLI::halt( 1 );
			}
		}

		/**
		 * Toggle post delivery exclusion meta for given ISP(s).
		 *
		 * ## OPTIONS
		 * --post_id=<id>
		 * : Target post ID.
		 *
		 * --isp=<csv|all>
		 * : ISP keys CSV (e.g. ynf,goo) or "all" for enabled ones in cuerda_total_choice.
		 *
		 * --set=<0|1>
		 * : 1 to exclude (set meta), 0 to include (delete meta).
		 *
		 * ## EXAMPLES
		 *   # YNF を除外
		 *   wp cuerda post-ctrl --post_id=225 --isp=ynf --set=1
		 *
		 *   # YNF/Goo を除外解除
		 *   wp cuerda post-ctrl --post_id=225 --isp=ynf,goo --set=0
		 *
		 *   # 設定で有効な全ISPを除外
		 *   wp cuerda post-ctrl --post_id=225 --isp=all --set=1
		 *
		 * @param array $args Positional arguments.
		 * @param array $assoc_args Associative arguments.
		 * @return void
		 * @when after_wp_load
		 */
		public function post_ctrl( $args, $assoc_args ) {
			$post_id = isset( $assoc_args['post_id'] ) ? (int) $assoc_args['post_id'] : 0;
			$set     = isset( $assoc_args['set'] ) ? (string) $assoc_args['set'] : '';
			$isp_arg = isset( $assoc_args['isp'] ) ? (string) $assoc_args['isp'] : '';

			if ( $post_id <= 0 ) {
				WP_CLI::error( 'Specify --post_id=<id>' );
			}
			if ( $set !== '0' && $set !== '1' ) {
				WP_CLI::error( 'Specify --set=0 or --set=1' );
			}
			if ( $isp_arg === '' ) {
				WP_CLI::error( 'Specify --isp=<csv|all>' );
			}

			// ISP 解決
			$isps = array();
			if ( strtolower( $isp_arg ) === 'all' ) {
				$choice = get_option( 'cuerda_total_choice', array() );
				if ( is_array( $choice ) ) {
					foreach ( $choice as $k => $v ) {
						if ( (string) $v === '1' ) {
							$isps[] = sanitize_key( (string) $k ); }
					}
				}
			} else {
				foreach ( explode( ',', $isp_arg ) as $k ) {
					$k = sanitize_key( (string) $k );
					if ( $k !== '' ) {
						$isps[] = $k; }
				}
			}
			$isps = array_values( array_unique( $isps ) );
			if ( empty( $isps ) ) {
				WP_CLI::error( 'No ISP resolved.' );
			}

			$changed = 0;
			foreach ( $isps as $isp ) {
				$key = '_cuerda_post_exclude_' . $isp;
				if ( $set === '1' ) {
					update_post_meta( $post_id, $key, '1' );
				} else {
					delete_post_meta( $post_id, $key ); // 0 ではなく削除（クエリ側の NOT EXISTS 前提）
				}
				++$changed;
			}

			WP_CLI::success( sprintf( 'Updated %d key(s) for post %d.', $changed, $post_id ) );
		}

		/**
		 * Validate XML string: well-formed & illegal char check.
		 *
		 * @param string $xml XML string to validate.
		 * @return array Validation errors.
		 */
		private function validate_xml_string( $xml ) {
			$errors = array();

			// Basic: disallow ASCII control chars except TAB(0x09), LF(0x0A), CR(0x0D)
			if ( preg_match( '/[\\x00-\\x08\\x0B\\x0C\\x0E-\\x1F\\x7F]/', $xml ) ) {
				$errors[] = 'Contains disallowed ASCII control characters.';
			}

			// Quick spot for stray "]]>" outside of CDATA boundaries — optional heuristics
			if ( substr_count( $xml, ']]>' ) !== substr_count( $xml, '<![CDATA[' ) ) {
				$errors[] = 'Mismatched CDATA open/close count.';
			}

			// Well-formed check
			$prev = libxml_use_internal_errors( true );
			$_    = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NOERROR | LIBXML_NOWARNING );
			$lib  = libxml_get_errors();
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );

			if ( ! $_ ) {
				foreach ( $lib as $e ) {
					$errors[] = trim( $e->message );
				}
				if ( empty( $lib ) ) {
					$errors[] = 'simplexml_load_string failed (unknown error).';
				}
			}

			return $errors;
		}
	}

	// Register subcommands explicitly (more reliable across environments)
	$cuerda___cuerda_cli = new Cuerda_CLI_Validators();
	WP_CLI::add_command( 'cuerda validate-feed', array( $cuerda___cuerda_cli, 'validate_feed' ) );
	WP_CLI::add_command( 'cuerda ynf-related', array( $cuerda___cuerda_cli, 'ynf_related' ) );
	WP_CLI::add_command( 'cuerda ynf-scan', array( $cuerda___cuerda_cli, 'ynf_scan' ) );
	WP_CLI::add_command( 'cuerda post-ctrl', array( $cuerda___cuerda_cli, 'post_ctrl' ) );

}
