<?php
/**
 * Uninstall handler for Cuerda-Feed-total.
 *
 * 本ファイルはアンインストール時のみ実行されます。
 * 削除は極力コアAPIを使用し、やむを得ない列挙のみ最小限の直接クエリ＋ピンポイント ignore を用います。
 *
 * @package Cuerda_Feed_Total
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

/** 削除対象とするブランド接頭辞（ホワイトリスト） */
$cuerda_isp_list        = array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' );
$cuerda_extra_roots     = array(
	'total',
	'feed_cache',
	'ynf',
	'yjt',
	'goo',
	'dcm',
	'spb',
	'snf',
	'gnf',
	'lnr',
	'ldn',
	'isn',
	'ant',
	'trl',
	'license',
	'mapping',
	'options',
	'debug',
	'result',
);
$cuerda_allowed_roots   = array_map(
	static function ( $s ) {
		return preg_quote( $s, '~' ); },
	array_merge( $cuerda_isp_list, $cuerda_extra_roots )
);
$cuerda_allowed_pattern = '~^cuerda_(?:' . implode( '|', $cuerda_allowed_roots ) . ')(?:_.+)?$~';

/**
 * 単一ブログの掃除
 */
$cuerda_cleanup_blog = static function () use ( $wpdb, $cuerda_allowed_pattern ) {
	wp_clear_scheduled_hook( 'cuerda_license_refresh_event' );
	delete_transient( 'cuerda_license_refresh_lock_v1' );

	// 1) postmeta … コアAPIでキー単位削除（DirectQueryなし）
	$meta_keys = array(
		'_cuerda_revision_status',
		'_cuerda_old_rev',
		'_cuerda_old_modified',
		'_cuerda_total_has_publish',
		'_cuerda_total_touched_ts',
	);
	foreach ( $meta_keys as $mk ) {
		delete_post_meta_by_key( $mk );
	}

	// 2) options … 'cuerda_' 始まりを列挙 → 自ブランドのみ delete_option()
	$like_cuerda = $wpdb->esc_like( 'cuerda_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$option_names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$like_cuerda
		)
	);
	if ( ! empty( $option_names ) ) {
		foreach ( $option_names as $name ) {
			if ( preg_match( $cuerda_allowed_pattern, $name ) ) {
				delete_option( $name );
			}
		}
	}

	// 3) 一般トランジェント（ブログ単位）
	$like_tr = $wpdb->esc_like( '_transient_cuerda_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$transient_rows = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
			$like_tr
		)
	);
	if ( ! empty( $transient_rows ) ) {
		foreach ( $transient_rows as $opt_name ) {
			$transient_key = substr( $opt_name, strlen( '_transient_' ) ); // 'cuerda_xxx'
			if ( preg_match( $cuerda_allowed_pattern, $transient_key ) ) {
				delete_transient( $transient_key );
			}
		}
	}

	// 4) サイトトランジェント（ネットワーク全体）
	if ( is_multisite() ) {
		$like_network_tr = $wpdb->esc_like( '_site_transient_cuerda_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$network_rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
				$like_network_tr
			)
		);
		if ( ! empty( $network_rows ) ) {
			foreach ( $network_rows as $meta_key ) {
				$transient_key = substr( $meta_key, strlen( '_site_transient_' ) ); // 'cuerda_xxx'
				if ( preg_match( $cuerda_allowed_pattern, $transient_key ) ) {
					delete_site_transient( $transient_key );
				}
			}
		}
	}
};

// 実行（マルチサイト考慮）
if ( is_multisite() ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$cuerda_blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" );
	if ( ! empty( $cuerda_blog_ids ) ) {
		foreach ( $cuerda_blog_ids as $blog_id ) {
			switch_to_blog( (int) $blog_id );
			$cuerda_cleanup_blog();
			restore_current_blog();
		}
	}
} else {
	$cuerda_cleanup_blog();
}
