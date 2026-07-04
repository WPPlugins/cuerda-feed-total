<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Builds optimized feed queries for each ISP.
 */
class Cuerda_Feed_Query_Builder {
	/**
	 * 許可タームのみを持つ投稿ID（subset 判定）
	 *
	 * @param string $taxonomy Target taxonomy key.
	 * @param int[]  $allowed Allowed term IDs.
	 * @param array  $args Base query arguments.
	 * @return int[] Matching post IDs.
	 */
	private static function resolve_strict_post_ids_for_tax( $taxonomy, array $allowed, array $args ): array {
		global $wpdb;
		$taxonomy = sanitize_key( (string) $taxonomy );
		$allowed  = array_map( 'intval', array_filter( $allowed, 'is_numeric' ) );
		if ( $taxonomy === '' || empty( $allowed ) ) {
			return array();
		}

		$post_type   = isset( $args['post_type'] ) ? (array) $args['post_type'] : array( 'post' );
		$post_status = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );

		$cache_key = 'cuerda_strict_' . md5( serialize( array( $taxonomy, $allowed, $post_type, $post_status ) ) );
		$cached    = wp_cache_get( $cache_key, 'cuerda_feed' );
		if ( false !== $cached ) {
			return (array) $cached;
		}

		$pt_placeholders = implode( ',', array_fill( 0, count( $post_type ), '%s' ) );
		$ps_placeholders = implode( ',', array_fill( 0, count( $post_status ), '%s' ) );
		$al_placeholders = implode( ',', array_fill( 0, count( $allowed ), '%d' ) );

		$sql = "
			SELECT p.ID
			FROM {$wpdb->posts} AS p
			INNER JOIN {$wpdb->term_relationships} AS tr ON tr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy}    AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
			WHERE p.post_type IN ({$pt_placeholders})
			  AND p.post_status IN ({$ps_placeholders})
			GROUP BY p.ID
			HAVING COUNT(DISTINCT tt.term_id) >= 1
			   AND COUNT(DISTINCT CASE WHEN tt.term_id IN ({$al_placeholders}) THEN tt.term_id END) = COUNT(DISTINCT tt.term_id)
		";

		$params = array_merge( array( $taxonomy ), array_map( 'strval', $post_type ), array_map( 'strval', $post_status ), $allowed );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic placeholder lists are safely constructed */
				$sql,
				...$params
			)
		);

		$ids = array_map( 'intval', (array) $ids );
		wp_cache_set( $cache_key, $ids, 'cuerda_feed', 300 );
		return $ids;
	}

	/**
	 * 指定タームのいずれかを持つ投稿ID（NOT IN のための候補集合）
	 *
	 * @param string $taxonomy Target taxonomy key.
	 * @param int[]  $terms Term IDs to match.
	 * @param array  $args Base query arguments.
	 * @return int[] Matching post IDs.
	 */
	private static function resolve_posts_having_terms( $taxonomy, array $terms, array $args ): array {
		global $wpdb;
		$taxonomy = sanitize_key( (string) $taxonomy );
		$terms    = array_map( 'intval', array_filter( $terms, 'is_numeric' ) );
		if ( $taxonomy === '' || empty( $terms ) ) {
			return array();
		}

		$post_type   = isset( $args['post_type'] ) ? (array) $args['post_type'] : array( 'post' );
		$post_status = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );

		$cache_key = 'cuerda_notin_' . md5( serialize( array( $taxonomy, $terms, $post_type, $post_status ) ) );
		$cached    = wp_cache_get( $cache_key, 'cuerda_feed' );
		if ( false !== $cached ) {
			return (array) $cached;
		}

		$pt_placeholders = implode( ',', array_fill( 0, count( $post_type ), '%s' ) );
		$ps_placeholders = implode( ',', array_fill( 0, count( $post_status ), '%s' ) );
		$tm_placeholders = implode( ',', array_fill( 0, count( $terms ), '%d' ) );

		$sql = "
			SELECT DISTINCT p.ID
			FROM {$wpdb->posts} AS p
			INNER JOIN {$wpdb->term_relationships} AS tr ON tr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy}    AS tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = %s
			WHERE p.post_type IN ({$pt_placeholders})
			  AND p.post_status IN ({$ps_placeholders})
			  AND tt.term_id IN ({$tm_placeholders})
		";

		$params = array_merge( array( $taxonomy ), array_map( 'strval', $post_type ), array_map( 'strval', $post_status ), $terms );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				/* phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- dynamic placeholder lists are safely constructed */
				$sql,
				...$params
			)
		);

		$ids = array_map( 'intval', (array) $ids );
		wp_cache_set( $cache_key, $ids, 'cuerda_feed', 300 );
		return $ids;
	}

	/**
	 * 連結・ログ出力時に安全にスカラー化する
	 *
	 * @param mixed  $v Value to normalize.
	 * @param string $sep Separator used when flattening arrays.
	 * @return string Scalarized value.
	 */
	private static function scalarize( $v, $sep = ',' ) {
		if ( is_array( $v ) ) {
			$flat = array();
			$it   = new RecursiveIteratorIterator( new RecursiveArrayIterator( $v ) );
			foreach ( $it as $x ) {
				$flat[] = (string) $x; }
			return implode( $sep, $flat );
		}
		if ( is_bool( $v ) ) {
			return $v ? '1' : '0';
		}
		if ( is_object( $v ) ) {
			return json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		return (string) $v;
	}

	/**
	 * Converts a CSV value into an integer array.
	 *
	 * @param mixed $csv Source CSV value.
	 * @return int[] Parsed integer values.
	 */
	private static function csv_to_int_array( $csv ) {
		$csv = is_array( $csv ) ? implode( ',', $csv ) : (string) $csv;
		if ( $csv === '' ) {
			return array();
		}
		$parts = preg_split( '/\s*,\s*/', $csv, -1, PREG_SPLIT_NO_EMPTY );
		return array_values(
			array_filter(
				array_map( 'intval', $parts ),
				static function ( $v ) {
					return $v !== 0;
				}
			)
		);
	}

	/**
	 * Converts a CSV value into a string array.
	 *
	 * @param mixed $csv Source CSV value.
	 * @return string[] Parsed string values.
	 */
	private static function csv_to_string_array( $csv ) {
		$csv = is_array( $csv ) ? implode( ',', $csv ) : (string) $csv;
		if ( $csv === '' ) {
			return array();
		}
		$parts = preg_split( '/\s*,\s*/', $csv, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_map( 'strval', $parts ) );
	}

	/**
	 * Gets an option and normalizes it as integer IDs.
	 *
	 * @param string $key Option key.
	 * @param mixed  $default Default value.
	 * @return int[] Normalized ID list.
	 */
	private static function get_ids_option( $key, $default = '' ) {
		return self::csv_to_int_array( Cuerda_Options_Helper::opt( $key, $default ) );
	}

	/**
	 * Gets an option and normalizes it as a boolean.
	 *
	 * @param string $key Option key.
	 * @param bool   $default Default value.
	 * @return bool Normalized boolean flag.
	 */
	private static function get_bool_option( $key, $default = false ) {
		$raw = Cuerda_Options_Helper::opt( $key, $default ? '1' : '0' );
		if ( is_array( $raw ) ) {
			// どの値が来ても「1, true, '1'」以外は false 扱い
			return in_array( '1', array_map( 'strval', $raw ), true );
		}
		return in_array( (string) $raw, array( '1', 'true', 'on' ), true );
	}

	/**
	 * Applies author include and exclude filters.
	 *
	 * @param array  $args Query args to update.
	 * @param string $isp_key Target ISP key.
	 * @return void
	 */
	private static function apply_author_filter( &$args, $isp_key ) {
		$author__in    = self::get_ids_option( "cuerda_{$isp_key}_author__in", '' );
		$author_in_csv = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_author", '' );
		if ( empty( $author__in ) && $author_in_csv !== '' ) {
			$author__in = self::csv_to_int_array( $author_in_csv );
		}
		$author__not_in = self::get_ids_option( "cuerda_{$isp_key}_author__not_in", '' );
		if ( ! empty( $author__in ) ) {
			$args['author__in'] = $author__in;
		}
		if ( ! empty( $author__not_in ) ) {
			$args['author__not_in'] = $author__not_in;
		}
	}

	/**
	 * Applies post include and exclude filters.
	 *
	 * @param array  $args Query args to update.
	 * @param string $isp_key Target ISP key.
	 * @return void
	 */
	private static function apply_post_filter( &$args, $isp_key ) {
		$post__in = self::get_ids_option( "cuerda_{$isp_key}_post__in", '' );
		if ( function_exists( 'cuerda_get_distribution_option_ids' ) ) {
			$post__not_in = cuerda_get_distribution_option_ids( $isp_key, 'post__not_in' );
		} else {
			$post__not_in = self::get_ids_option( "cuerda_{$isp_key}_exclude_posts", '' );
			if ( empty( $post__not_in ) ) {
				$post__not_in = self::get_ids_option( "cuerda_{$isp_key}_post__not_in", '' );
			}
		}

		if ( ! empty( $post__in ) ) {
			// 明示指定は許可
			$args['post__in'] = array_values( array_unique( array_map( 'intval', $post__in ) ) );
		}

		// WPVIP: post__not_in は最終クエリに入れない（後段の最適化で diff へ変換）
		if ( ! empty( $post__not_in ) ) {
			$args['_cuerda_post__not_in'] = array_values( array_unique( array_map( 'intval', $post__not_in ) ) );
		}
	}

	/**
	 * Adds publish-delta constraints to the query args.
	 *
	 * @param array $args Query args.
	 * @return array Updated query args.
	 */
	private static function apply_publish_delta_filters( $args ) {
		// 1) 最終実行時刻（GMT）
		$last_run_ts = function_exists( 'cuerda_get_total_last_delta_run_ts' )
			? (string) cuerda_get_total_last_delta_run_ts()
			: '0';

		// 2) post_status は “広め” を許可（publish 関与 or 取り下げ直後 を meta_query で絞る）
		$wanted_status = array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' );
		if ( isset( $args['post_status'] ) ) {
			$cur                 = (array) $args['post_status'];
			$args['post_status'] = array_values( array_unique( array_merge( $cur, $wanted_status ) ) );
		} else {
			$args['post_status'] = $wanted_status;
		}

		// 3) 既存 meta_query と AND マージ（relation を維持）
		$existing = array();
		$relation = 'AND';
		if ( isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ) {
			$existing = $args['meta_query'];
			if ( isset( $existing['relation'] ) ) {
				$rel      = strtoupper( (string) $existing['relation'] );
				$relation = ( $rel === 'OR' ) ? 'OR' : 'AND';
				unset( $existing['relation'] );
			}
		}
		$meta = array( 'relation' => $relation );

		// 既存句を引き継ぐ
		foreach ( $existing as $clause ) {
			if ( is_array( $clause ) ) {
				$meta[] = $clause;
			}
		}

		// 4) “最終実行以降に触れた”
		$meta[] = array(
			'key'     => '_cuerda_total_touched_ts',
			'value'   => $last_run_ts,
			'compare' => '>=', // 直後の境界も拾う（必要に応じて '>' に変更可）
			'type'    => 'NUMERIC',
		);

		// 5) “公開中” または “取り下げ直後(demoted)” のどちらか
		$meta[] = array(
			'relation' => 'OR',
			array(
				'key'     => '_cuerda_total_has_publish',
				'value'   => '1',
				'compare' => '=',
			),
			array(
				'key'     => '_cuerda_total_demoted',
				'value'   => '1',
				'compare' => '=',
			),
		);

		// 可能な軽量化フラグを付与（ページング不要のRSS）
		if ( ! isset( $args['no_found_rows'] ) ) {
			$args['no_found_rows'] = true;
		}
		if ( ! isset( $args['update_post_term_cache'] ) ) {
			$args['update_post_term_cache'] = false;
		}
		if ( ! isset( $args['ignore_sticky_posts'] ) ) {
			$args['ignore_sticky_posts'] = true;
		}

		// 既存の meta 句を合成済みの $meta を反映
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 固定meta_key＋短いスカラー値＋NUMERIC比較で必要十分。専用テーブル化は過剰のため意図的に許容。
		$args['meta_query'] = $meta;

			return $args;
	}

		/**
		 * Applies publish-delta constraints only when enabled.
		 *
		 * @param array  $args Query args.
		 * @param string $isp_key Target ISP key.
		 * @return array Updated query args.
		 */
	private static function maybe_apply_publish_delta_filters( array $args, string $isp_key ): array {
		if ( ! self::should_apply_publish_delta_filters( $isp_key, $args ) ) {
			return $args;
		}
		return self::apply_publish_delta_filters( $args );
	}

		/**
		 * Checks whether publish-delta constraints should be enabled.
		 *
		 * @param string $isp_key Target ISP key.
		 * @param array  $args Current query args.
		 * @return bool True when publish-delta mode should be used.
		 */
	private static function should_apply_publish_delta_filters( string $isp_key, array $args ): bool {
		$requested = false;

		// ?delta=1 / ?delta
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Feed endpoint is read-only; delta flag only toggles query mode.
		$delta_raw = isset( $_GET['delta'] ) ? sanitize_text_field( wp_unslash( $_GET['delta'] ) ) : null;
		if ( null !== $delta_raw ) {
			$delta_raw = strtolower( (string) $delta_raw );
			$requested = ( $delta_raw === '' || $delta_raw === '1' || $delta_raw === 'true' || $delta_raw === 'yes' );
		}

		// ?cuerda_delta=1 (internal use)
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Feed endpoint is read-only; delta flag only toggles query mode.
		$cuerda_delta_raw = isset( $_GET['cuerda_delta'] ) ? sanitize_text_field( wp_unslash( $_GET['cuerda_delta'] ) ) : null;
		if ( null !== $cuerda_delta_raw ) {
			$cuerda_delta_raw = strtolower( (string) $cuerda_delta_raw );
			$requested        = $requested || ( $cuerda_delta_raw === '' || $cuerda_delta_raw === '1' || $cuerda_delta_raw === 'true' || $cuerda_delta_raw === 'yes' );
		}

		/**
		 * Filters whether the feed query should run in "publish delta" mode.
		 *
		 * Default is false for backwards compatibility (Ver3 → Ver4 upgrades).
		 *
		 * @param bool   $requested Whether delta mode is requested via query params.
		 * @param string $isp_key   ISP key.
		 * @param array  $args      WP_Query args (current stage).
			*/
		return (bool) apply_filters( 'cuerda_total_enable_publish_delta', $requested, $isp_key, $args );
	}

		/**
		 * Optimizes internal filter placeholders into final query args.
		 *
		 * @param array $args Query args.
		 * @return array Optimized query args.
		 */
	private static function optimize_filters( array $args ): array {

		// 1) _cuerda_tax_query を ID セットへ解決 → post__in に畳み込み
		if ( ! empty( $args['_cuerda_tax_query'] ) ) {

			$ids_via_tax = self::resolve_tax_query_ids( $args );

			if ( empty( $ids_via_tax ) ) {
				$args['post__in'] = array( 0 ); // 強制的に空ヒット
			} else {
				if ( ! empty( $args['post__in'] ) ) {
					$args['post__in'] = array_values(
						array_intersect(
							array_map( 'intval', $args['post__in'] ),
							array_map( 'intval', $ids_via_tax )
						)
					);
					if ( empty( $args['post__in'] ) ) {
						$args['post__in'] = array( 0 );
					}
				} else {
					$args['post__in'] = array_values( array_map( 'intval', $ids_via_tax ) );
				}
			}

			unset( $args['_cuerda_tax_query'] );
		}

		// 2) post__not_in を最終クエリから外す（diff で post__in に畳み込み）
		if ( ! empty( $args['_cuerda_post__not_in'] ) ) {
			$exclude_ids = array_map( 'intval', $args['_cuerda_post__not_in'] );

			if ( ! empty( $args['post__in'] ) ) {
				$args['post__in'] = array_values(
					array_diff(
						array_map( 'intval', $args['post__in'] ),
						$exclude_ids
					)
				);
				if ( empty( $args['post__in'] ) ) {
					$args['post__in'] = array( 0 );
				}
			} else {
				// まだ post__in がない場合は軽量プレスキャン → 差し引き
				$pre_scan  = array(
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'ignore_sticky_posts'    => true,
					'has_password'           => false,
					'post_type'              => $args['post_type'] ?? 'post',
					'post_status'            => $args['post_status'] ?? array( 'publish' ),
					'posts_per_page'         => 500,
					'orderby'                => 'date',
					'order'                  => 'DESC',
				);
				$candidate = get_posts( $pre_scan );
				if ( empty( $candidate ) ) {
					$args['post__in'] = array( 0 );
				} else {
					$args['post__in'] = array_values(
						array_diff(
							array_map( 'intval', $candidate ),
							$exclude_ids
						)
					);
					if ( empty( $args['post__in'] ) ) {
						$args['post__in'] = array( 0 );
					}
				}
			}

			unset( $args['_cuerda_post__not_in'] );
		}

		// 3) post__in 利用時の軽量化フラグ
		if ( ! empty( $args['post__in'] ) ) {
			$args['ignore_sticky_posts']    = true;
			$args['no_found_rows']          = true;
			$args['update_post_meta_cache'] = $args['update_post_meta_cache'] ?? false;
			$args['update_post_term_cache'] = $args['update_post_term_cache'] ?? false;
		}

		return $args;
	}

		/**
		 * Resolves deferred tax query blocks into matching post IDs.
		 *
		 * @param array $args Query args.
		 * @return int[] Matching post IDs.
		 */
	private static function resolve_tax_query_ids( array $args ): array {
		global $wpdb;

		$blocks = $args['_cuerda_tax_query'] ?? array();
		if ( empty( $blocks ) ) {
			return array();
		}

		$post_type   = isset( $args['post_type'] ) ? (array) $args['post_type'] : array( 'post' );
		$post_status = isset( $args['post_status'] ) ? (array) $args['post_status'] : array( 'publish' );

		$all_sets = array();

		foreach ( $blocks as $taxq ) {

			$relation = strtoupper( $taxq['relation'] ?? 'AND' );
			unset( $taxq['relation'] );

			$clause_sets = array();

			foreach ( $taxq as $clause ) {
				$taxonomy = isset( $clause['taxonomy'] ) ? sanitize_key( $clause['taxonomy'] ) : '';
				$terms    = isset( $clause['terms'] ) ? (array) $clause['terms'] : array();
				$field    = isset( $clause['field'] ) ? $clause['field'] : 'term_id';

				if ( $taxonomy === '' || empty( $terms ) ) {
					return array();
				}

				// 1) term_taxonomy_id を取得（slug / term_id 両対応）+ キャッシュ
				if ( $field === 'slug' ) {
					$terms_sanitized = array_map( 'sanitize_title', $terms );

					if ( empty( $terms_sanitized ) ) {
						return array();
					}

					$cache_key = 'cft_ttids_slug_' . md5( $taxonomy . '|' . implode( ',', $terms_sanitized ) );
					$tt_ids    = wp_cache_get( $cache_key, 'cuerda_feed' );

					if ( false === $tt_ids ) {
						global $wpdb;

						$params = array_merge( array( $taxonomy ), $terms_sanitized );

						$tt_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
							$wpdb->prepare(
								'SELECT tt.term_taxonomy_id
								 FROM ' . $wpdb->term_taxonomy . ' AS tt
								 INNER JOIN ' . $wpdb->terms . ' AS t ON t.term_id = tt.term_id
								 WHERE tt.taxonomy = %s
								   AND t.slug IN (' . implode( ',', array_fill( 0, count( $terms_sanitized ), '%s' ) ) . ')',
								$params
							)
						);

						$tt_ids = array_map( 'intval', (array) $tt_ids );
						wp_cache_set( $cache_key, $tt_ids, 'cuerda_feed', HOUR_IN_SECONDS );
					}
				} else {
					// field === 'term_id'（WP 既定）想定
					$terms_int = array_map( 'intval', $terms );

					if ( empty( $terms_int ) ) {
						return array();
					}

					$cache_key = 'cft_ttids_id_' . md5( $taxonomy . '|' . implode( ',', $terms_int ) );
					$tt_ids    = wp_cache_get( $cache_key, 'cuerda_feed' );

					if ( false === $tt_ids ) {
						global $wpdb;

						$params = array_merge( array( $taxonomy ), $terms_int );

						$tt_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
							$wpdb->prepare(
								'SELECT tt.term_taxonomy_id
								 FROM ' . $wpdb->term_taxonomy . ' AS tt
								 WHERE tt.taxonomy = %s
								   AND tt.term_id IN (' . implode( ',', array_fill( 0, count( $terms_int ), '%d' ) ) . ')',
								$params
							)
						);

						$tt_ids = array_map( 'intval', (array) $tt_ids );
						wp_cache_set( $cache_key, $tt_ids, 'cuerda_feed', HOUR_IN_SECONDS );
					}
				}

				if ( empty( $tt_ids ) ) {
					return array();
				}

				// 2) term_relationships から post IDs（キャッシュ）
				$tt_ids_int = array_map( 'intval', $tt_ids );
				if ( empty( $tt_ids_int ) ) {
					return array();
				}

				$cache_key = 'cft_posts_from_tt_' . md5( implode( ',', $tt_ids_int ) );
				$post_ids  = wp_cache_get( $cache_key, 'cuerda_feed' );

				if ( false === $post_ids ) {
					global $wpdb;

					$params = $tt_ids_int;

					$post_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
						$wpdb->prepare(
							'SELECT tr.object_id
							 FROM ' . $wpdb->term_relationships . ' AS tr
							 WHERE tr.term_taxonomy_id IN (' . implode( ',', array_fill( 0, count( $tt_ids_int ), '%d' ) ) . ')',
							$params
						)
					);

					$post_ids = array_map( 'intval', (array) $post_ids );
					$post_ids = array_values( array_unique( $post_ids ) );
					wp_cache_set( $cache_key, $post_ids, 'cuerda_feed', HOUR_IN_SECONDS );
				}

				$clause_sets[] = array_map( 'intval', $post_ids );
			}

			// 3) 各セットを AND 結合
			if ( empty( $clause_sets ) ) {
				return array();
			}
			$and_ids = array_shift( $clause_sets );
			foreach ( $clause_sets as $set ) {
				$and_ids = array_values( array_intersect( $and_ids, $set ) );
				if ( empty( $and_ids ) ) {
					break;
				}
			}

			$all_sets[] = $and_ids;
		}

		if ( empty( $all_sets ) ) {
			return array();
		}
		$ids = array_shift( $all_sets );
		foreach ( $all_sets as $set ) {
			$ids = array_values( array_intersect( $ids, $set ) );
			if ( empty( $ids ) ) {
				break;
			}
		}

		if ( empty( $ids ) ) {
			return array();
		}

		// 4) post_type / post_status で最終フィルタ（LIMIT 500、キャッシュ）
		$ids_int      = array_map( 'intval', $ids );
		$types_sanit  = array_map( 'sanitize_key', (array) $post_type );
		$status_sanit = array_map( 'sanitize_key', (array) $post_status );

		if ( empty( $ids_int ) || empty( $types_sanit ) || empty( $status_sanit ) ) {
			return array();
		}

		$cache_key    = 'cft_filter_posts_' . md5(
			implode( ',', $ids_int ) . '|' . implode( ',', $types_sanit ) . '|' . implode( ',', $status_sanit )
		);
		$filtered_ids = wp_cache_get( $cache_key, 'cuerda_feed' );

		if ( false === $filtered_ids ) {
			global $wpdb;

			$params = array_merge( $ids_int, $types_sanit, $status_sanit );

			$filtered_ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->prepare(
					'SELECT p.ID
					 FROM ' . $wpdb->posts . ' AS p
					 WHERE p.ID IN (' . implode( ',', array_fill( 0, count( $ids_int ), '%d' ) ) . ')
					   AND p.post_type IN (' . implode( ',', array_fill( 0, count( $types_sanit ), '%s' ) ) . ')
					   AND p.post_status IN (' . implode( ',', array_fill( 0, count( $status_sanit ), '%s' ) ) . ')
					 ORDER BY p.post_date_gmt DESC
					 LIMIT 500',
					$params
				)
			);

			$filtered_ids = array_map( 'intval', (array) $filtered_ids );
			wp_cache_set( $cache_key, $filtered_ids, 'cuerda_feed', MINUTE_IN_SECONDS * 10 );
		}

		return array_map( 'intval', $filtered_ids );
	}


		/**
		 * Applies taxonomy-based include and exclude filters.
		 *
		 * @param array  $args Query args to update.
		 * @param string $isp_key Target ISP key.
		 * @return void
		 */
	private static function apply_tax_query( &$args, $isp_key ) {
		$cat__in     = self::get_ids_option( "cuerda_{$isp_key}_category__in", '' );
		$cat__not_in = self::get_ids_option( "cuerda_{$isp_key}_category__not_in", '' );
		$tag__in     = self::get_ids_option( "cuerda_{$isp_key}_tag__in", '' );
		$tag__not_in = self::get_ids_option( "cuerda_{$isp_key}_tag__not_in", '' );

		// --- Gunosy 専用: サービス別の除外タグ（ggn / gnp / gst）をマージ ---
		// Ver3 と同様、tag__in が指定されている場合は tag__not_in 系は使わない。
		if ( 'gnf' === $isp_key && empty( $tag__in ) ) {
			$service_tag__not_in = self::get_gnf_service_specific_tag_not_in( $isp_key );
			if ( ! empty( $service_tag__not_in ) ) {
				if ( empty( $tag__not_in ) ) {
					$tag__not_in = $service_tag__not_in;
				} else {
					$tag__not_in = array_merge( (array) $tag__not_in, $service_tag__not_in );
				}
			}
		}

		$cat__in     = ! empty( $cat__in ) ? array_map( 'intval', (array) $cat__in ) : array();
		$cat__not_in = ! empty( $cat__not_in ) ? array_map( 'intval', (array) $cat__not_in ) : array();
		$tag__in     = ! empty( $tag__in ) ? array_map( 'intval', (array) $tag__in ) : array();
		$tag__not_in = ! empty( $tag__not_in ) ? array_map( 'intval', (array) $tag__not_in ) : array();

		// --- category__in / tag__in は各 taxonomy 内では OR、taxonomy 間では AND ---
		$strict_sets = array();
		if ( ! empty( $cat__in ) ) {
			$strict_sets[] = self::resolve_posts_having_terms( 'category', $cat__in, $args );
		}
		if ( ! empty( $tag__in ) ) {
			$strict_sets[] = self::resolve_posts_having_terms( 'post_tag', $tag__in, $args );
		}
		if ( ! empty( $strict_sets ) ) {
			$ids = array_shift( $strict_sets );
			foreach ( $strict_sets as $set ) {
				$ids = array_values( array_intersect( $ids, $set ) );
			}
			if ( empty( $ids ) ) {
				// 積集合が空なら「該当なし」
				$args['post__in'] = array( 0 );
			} else {
				if ( isset( $args['post__in'] ) && is_array( $args['post__in'] ) && ! empty( $args['post__in'] ) ) {
					$args['post__in'] = array_values(
						array_intersect(
							array_map( 'intval', $args['post__in'] ),
							$ids
						)
					);
				} else {
					$args['post__in'] = $ids;
				}
			}
		}

		// --- category__not_in / tag__not_in から除外対象 ID を求める ---
		$exclude_ids = array();
		if ( ! empty( $cat__not_in ) ) {
			$_ids = self::resolve_posts_having_terms( 'category', $cat__not_in, $args );
			if ( ! empty( $_ids ) ) {
				$exclude_ids = array_merge( $exclude_ids, $_ids );
			}
		}
		if ( ! empty( $tag__not_in ) ) {
			$_ids = self::resolve_posts_having_terms( 'post_tag', $tag__not_in, $args );
			if ( ! empty( $_ids ) ) {
				$exclude_ids = array_merge( $exclude_ids, $_ids );
			}
		}

		if ( ! empty( $exclude_ids ) ) {
			$exclude_ids = array_values( array_unique( array_map( 'intval', $exclude_ids ) ) );

			// 既に _cuerda_post__not_in があればマージ
			if ( isset( $args['_cuerda_post__not_in'] ) && is_array( $args['_cuerda_post__not_in'] ) ) {
				$args['_cuerda_post__not_in'] = array_values(
					array_unique(
						array_merge(
							array_map( 'intval', $args['_cuerda_post__not_in'] ),
							$exclude_ids
						)
					)
				);
			} else {
				$args['_cuerda_post__not_in'] = $exclude_ids;
			}
		}
	}

	/**
	 * Gunosy サービス別（ggn / gnp / gst）の tag__not_in を取得。
	 *
	 * @param string $isp_key ISP key, usually 'gnf'.
	 * @return int[] 追加で除外するタグ ID の配列。
	 */
	private static function get_gnf_service_specific_tag_not_in( $isp_key ) {
		$service = self::detect_gnf_service_variant();
		if ( '' === $service ) {
			return array();
		}

		$option_key = '';
		if ( 'ggn' === $service ) {
			$option_key = "cuerda_{$isp_key}_tag__not_in_ggn";
		} elseif ( 'gnp' === $service ) {
			$option_key = "cuerda_{$isp_key}_tag__not_in_gnp";
		} elseif ( 'gst' === $service ) {
			$option_key = "cuerda_{$isp_key}_tag__not_in_gst";
		}

		if ( '' === $option_key ) {
			return array();
		}

		$ids = self::get_ids_option( $option_key, '' );
		if ( empty( $ids ) ) {
			return array();
		}

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * どの Gunosy サービスからのアクセスかを判定する。
	 *
	 * Ver3 と同様、
	 *   - 本番では HTTP_USER_AGENT を優先
	 *   - 手動テスト用に ?ggn / ?gnp / ?gst のクエリパラメータも利用
	 *
	 * @return string 'ggn' | 'gnp' | 'gst' | '' （判定不能時は空文字）
	 */
	private static function detect_gnf_service_variant() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- フィードは読み取り専用エンドポイント。
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- フィードは読み取り専用エンドポイント。
		$has_ggn = isset( $_GET['ggn'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- フィードは読み取り専用エンドポイント。
		$has_gnp = isset( $_GET['gnp'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- フィードは読み取り専用エンドポイント。
		$has_gst = isset( $_GET['gst'] );

		if ( $has_ggn || false !== strpos( $ua, 'Gunosy/1.0' ) ) {
			return 'ggn';
		}

		if ( $has_gnp || false !== strpos( $ua, 'Gunosy-Newspass/1.0' ) ) {
			return 'gnp';
		}

		if ( $has_gst || false !== strpos( $ua, 'Gunosy-Servicetoday/1.0' ) ) {
			return 'gst';
		}

		return '';
	}

		/**
		 * Builds the final WP_Query instance for an ISP feed.
		 *
		 * @param string|string[] $isp_code ISP code or first-item list.
		 * @return WP_Query Built query object.
		 */
	public static function build( $isp_code ) {
		// --- Normalize ISP key defensively ---
		if ( is_array( $isp_code ) ) {
			$first   = reset( $isp_code );
			$isp_key = sanitize_key( is_scalar( $first ) ? (string) $first : '' );
		} else {
			$isp_key = sanitize_key( (string) $isp_code );
		}

		$settings = cuerda_get_general_settings( $isp_key );

		$post_type_raw = Cuerda_Options_Helper::opt( 'cuerda_total_post_type', $settings['post_type_default_value'] ?? 'post' );
		if ( is_array( $post_type_raw ) ) {
			$post_type = array_values( array_filter( array_map( 'strval', $post_type_raw ) ) );
		} else {
			$post_type = array_filter( array_map( 'trim', explode( ',', (string) $post_type_raw ) ) );
		}
		if ( empty( $post_type ) ) {
			$post_type = array( 'post' ); }

		// === Ver3と同じ既定の post_status ロジック（trlのみ publish、他は6ステータス） ===
		$default_status_csv = ( $isp_key === 'trl' )
		? 'publish'
		: 'publish,future,draft,private,pending,trash';

		// Helper経由で取得。空文字が入っている場合は既定にフォールバック
		$post_status_option_raw = Cuerda_Options_Helper::opt( 'cuerda_total_post_status', $default_status_csv );
		$post_status_csv        = ( is_string( $post_status_option_raw ) && trim( $post_status_option_raw ) !== '' )
		? (string) $post_status_option_raw
		: $default_status_csv;

		// CSV→配列 正規化＋sanitize_key
		$post_status = array_values(
			array_filter(
				array_map(
					static function ( $s ) {
						return sanitize_key( trim( (string) $s ) ); },
					explode( ',', $post_status_csv )
				)
			)
		);

		if ( in_array( $isp_key, array( 'def', 'trl' ), true ) ) {
			$post_status = array( 'publish' );
		}

		// 最終的に WP_Query に渡す
		$args['post_status'] = $post_status;

		$posts_per_page_raw = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_posts_per_page", '' );
		$posts_per_page     = ( trim( (string) $posts_per_page_raw ) === '' || $posts_per_page_raw === null )
		? (int) ( $settings['posts_per_page_default_value'] ?? 100 )
		: max( 1, (int) $posts_per_page_raw );

		$order = strtoupper( Cuerda_Options_Helper::str( "cuerda_{$isp_key}_order", 'DESC' ) );
		$order = in_array( $order, array( 'ASC', 'DESC' ), true ) ? $order : 'DESC';

		$orderby_raw = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_orderby", 'date' );
		$orderby     = is_array( $orderby_raw )
		? array_map( 'strval', $orderby_raw )
		: ( strpos( (string) $orderby_raw, ',' ) !== false
			? self::csv_to_string_array( $orderby_raw )
			: (string) $orderby_raw );

		$author__in    = self::get_ids_option( "cuerda_{$isp_key}_author__in", '' );
		$author_in_csv = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_author", '' );
		if ( empty( $author__in ) && $author_in_csv !== '' ) {
			$author__in = self::csv_to_int_array( $author_in_csv );
		}
		$author__not_in = self::get_ids_option( "cuerda_{$isp_key}_author__not_in", '' );

		$offset_raw = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_offset", '' );
		$offset     = ( trim( (string) $offset_raw ) === '' || $offset_raw === null ) ? 0 : max( 0, (int) $offset_raw );

		$args = array(
			'post_type'           => $post_type,
			'post_status'         => $post_status,
			'posts_per_page'      => $posts_per_page,
			'ignore_sticky_posts' => true,
			'has_password'        => false,
			'order'               => $order,
			'orderby'             => $orderby,
			'offset'              => $offset,
			'no_found_rows'       => true,
		// 'fields' => 'ids', // ← WP_Query オブジェクトを返すため除外（have_posts() を使えるようにする）

		);

		// author & post フィルタ
		self::apply_author_filter( $args, $isp_key );
		self::apply_post_filter( $args, $isp_key );

		// date_query 実装
		$unit_opt = strtolower( Cuerda_Options_Helper::str( "cuerda_{$isp_key}_after_unit", 'days' ) );

		$unit_map = array(
			'minutes' => 60,
			'minute'  => 60,
			'min'     => 60,
			'm'       => 60,
			'hours'   => 3600,
			'hour'    => 3600,
			'h'       => 3600,
			'days'    => 86400,
			'day'     => 86400,
			'd'       => 86400,
		);
		$unit_sec = $unit_map[ $unit_opt ] ?? 86400;

		// オプションが「空」の場合は general settings のデフォルト値を使う
		$after_modified_raw = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_after_modified", null );
		$after_date_raw     = Cuerda_Options_Helper::opt( "cuerda_{$isp_key}_after_date", null );

		if ( is_array( $after_modified_raw ) ) {
			$after_modified_raw = reset( $after_modified_raw );
		}
		if ( is_array( $after_date_raw ) ) {
			$after_date_raw = reset( $after_date_raw );
		}

		$after_modified_val = ( null === $after_modified_raw || '' === trim( (string) $after_modified_raw ) )
		? (int) ( $settings['after_modified_default_value'] ?? 0 )
		: (int) $after_modified_raw;

		$after_date_val = ( null === $after_date_raw || '' === trim( (string) $after_date_raw ) )
		? (int) ( $settings['after_date_default_value'] ?? 0 )
		: (int) $after_date_raw;

		// 念のため（負数を無効化）
		$after_modified_val = max( 0, $after_modified_val );
		$after_date_val     = max( 0, $after_date_val );

		$date_query = array();
		if ( $after_modified_val > 0 ) {
			$date_query[] = array(
				'column'    => 'post_modified_gmt',
				'after'     => sprintf( '%d seconds ago', (int) $after_modified_val * $unit_sec ),
				'inclusive' => true,
			);
		}
		if ( $after_date_val > 0 ) {
			$date_query[] = array(
				'column'    => 'post_date_gmt',
				'after'     => sprintf( '%d seconds ago', (int) $after_date_val * $unit_sec ),
				'inclusive' => true,
			);
		}
		// date_query のデフォルト relation は AND なので、両方指定がある場合は OR へ変更する。
		if ( ! empty( $date_query ) ) {
			if ( count( $date_query ) >= 2 ) {
				$args['date_query'] = array_merge( array( 'relation' => 'OR' ), $date_query );
			} else {
				$args['date_query'] = $date_query;
			}
		}

		// tax_query
		self::apply_tax_query( $args, $isp_key );

		// --- [Post Ctrl Exclude] 除外ONでも「既配信」は削除電文のため候補に含める ---
		$exclude_key = '_cuerda_post_exclude_' . sanitize_key( (string) $isp_key );
		if ( ! isset( $args['meta_query'] ) || ! is_array( $args['meta_query'] ) ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 初期化行。以降で必須条件をAND/OR付与。IDsのみ+no_found_rows等で軽量化済み
			$args['meta_query'] = array();
		}
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- 必須条件。IDsのみ・no_found_rows等で負荷抑制済み
		$args['meta_query'][] = array(
			'relation' => 'OR',
			// 通常: 除外メタが無い／1以外
			array(
				'key'     => $exclude_key,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => $exclude_key,
				'value'   => '1',
				'compare' => '!=',
			),
			// 例外: 除外ONでも「既配信」は候補に含める（削除電文出力のため）
			array(
				'relation' => 'AND',
				array(
					'key'     => $exclude_key,
					'value'   => '1',
					'compare' => '=',
				),
				array(
					'key'     => '_cuerda_total_has_publish',
					'value'   => '1',
					'compare' => '=',
				),
			),
		);
		// --- [/Post Ctrl Exclude] ---

		// if (defined('WP_DEBUG') && WP_DEBUG) {
		// error_log('[CFTL QB] isp=' . self::scalarize($isp_key));
		// error_log('[CFTL QB] post_type=' . self::scalarize($post_type));
		// error_log('[CFTL QB] post_status=' . self::scalarize($post_status));
		// error_log('[CFTL QB] posts_per_page=' . self::scalarize($posts_per_page));
		// error_log('[CFTL QB] order=' . self::scalarize($order));
		// error_log('[CFTL QB] orderby=' . self::scalarize($orderby));
		// error_log('[CFTL QB] author__in=' . self::scalarize($author__in));
		// error_log('[CFTL QB] category__in=' . self::scalarize($category__in));
		// error_log('[CFTL QB] category__not_in=' . self::scalarize($category__not_in));
		// error_log('[CFTL QB] tag__in=' . self::scalarize($tag__in));
		// error_log('[CFTL QB] tag__not_in=' . self::scalarize($tag__not_in));
		// error_log('[CFTL QB] post__not_in=' . self::scalarize($post__not_in));
		// }

		$args = self::optimize_filters( $args );
		$args = self::maybe_apply_publish_delta_filters( $args, $isp_key );
		// Performance: 結果件数計算と不要キャッシュを抑制
		if ( ! isset( $args['no_found_rows'] ) ) {
			$args['no_found_rows'] = true; }
		if ( ! isset( $args['update_post_term_cache'] ) ) {
			$args['update_post_term_cache'] = false; }
		if ( ! isset( $args['update_post_meta_cache'] ) ) {
			$args['update_post_meta_cache'] = false; }
		return new \WP_Query( $args );
	}
}
