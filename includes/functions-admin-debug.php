<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * リクエスト（GET）における「フラグ」判定の共通化
 * - ?key                  -> true（空文字は true 扱い）
 * - ?key=1/true/on/yes    -> true
 * - それ以外／未指定      -> false
 *
 * @param string $key クエリキー名.
 * @return bool
 */
function cuerda_request_flag( $key ) {
	// superglobal を直接参照せずに GET パラメータを取得（WPCS対応）
	if ( ! filter_has_var( INPUT_GET, $key ) ) {
		return false;
	}
	$raw = filter_input( INPUT_GET, $key, FILTER_UNSAFE_RAW, FILTER_REQUIRE_SCALAR );
	if ( null === $raw ) {
		return false;
	}
	$raw = sanitize_text_field( (string) $raw );

	// ?key のみ（空文字）は true
	if ( $raw === '' ) {
		return true;
	}

	$val = strtolower( trim( $raw ) );
	return in_array( $val, array( '1', 'true', 'on', 'yes' ), true );
}

/**
 * ログ送信のオプトアウト状態を返す
 *
 * @return bool true なら送信を抑止
 */
function cuerda_is_log_optout() {
	$optout_log = (string) get_option( 'cuerda_total_optout_log', '0' );
	return ( $optout_log === '1' );
}

/**
 * 管理用デバッグ情報をコメント出力する
 *
 * @param string $isp         ISP識別子（例: 'goo', 'ynf').
 * @param string $request_uri リクエストURI（任意）.
 */
function cuerda_output_admin_debug_comment( $isp, $request_uri ) {
	// 未設定時は '0' を既定値に（opt-outしない）
	$optout_admin = (string) get_option( 'cuerda_total_optout_admininfo', '0' );
	if ( $optout_admin === '1' ) {
		return;
	}

	// admin フラグ必須（ログイン有無は不問）
	if ( ! cuerda_request_flag( 'admin' ) ) {
		return;
	}

	echo "<!-- cuerda admin info begin \n\n";
	cuerda_output_admin_version_info();
	cuerda_output_admin_request_info( $isp, $request_uri );
	cuerda_output_admin_category_list();
	cuerda_output_admin_tag_list();
	cuerda_output_admin_options( $isp );
	cuerda_output_isp_details( $isp );
	cuerda_output_admin_memory_usage();
	echo " cuerda admin info end -->\n";
}

/** 利用バージョン */
function cuerda_output_admin_version_info() {
	$version = defined( 'CUERDA_FEED_TOTAL_VERSION' ) ? CUERDA_FEED_TOTAL_VERSION : 'unknown';
	echo 'Version: ' . esc_html( $version ) . "\n";
}

/**
 * リクエスト概要.
 *
 * @param string $isp         ISP識別子.
 * @param string $request_uri リクエストURI.
 * @return void
 */
function cuerda_output_admin_request_info( $isp, $request_uri ) {
	echo 'ISP: ' . esc_html( strtolower( (string) $isp ) ) . "\n";
	echo 'Request-URI: ' . esc_html( (string) $request_uri ) . "\n";
}

/** カテゴリ一覧 */
function cuerda_output_admin_category_list() {
	$cat_raw = filter_input( INPUT_GET, 'cat', FILTER_UNSAFE_RAW, FILTER_REQUIRE_SCALAR );
	if ( null === $cat_raw ) {
		echo "&cat=true\n"; // ヒントのみ表示
		return;
	}

	$cat_str = sanitize_text_field( (string) $cat_raw );
	$cat_on  = filter_var( $cat_str, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	if ( ! $cat_on ) {
		echo "&cat=true\n"; // false 指定時もヒントのみ
		return;
	}

	echo "\n[Categories]\n";
	$categories = get_categories(
		array(
			'orderby'    => 'count',
			'order'      => 'DESC',
			'hide_empty' => false,
		)
	);
	foreach ( $categories as $cat ) {
		echo esc_url( get_category_link( $cat->term_id ) ) . "\t=>\t" . esc_html( $cat->name ) . "\t(term_id=" . intval( $cat->term_id ) . ")\n";
	}
}

/** タグ一覧 */
function cuerda_output_admin_tag_list() {
	$tag_raw = filter_input( INPUT_GET, 'tag', FILTER_UNSAFE_RAW, FILTER_REQUIRE_SCALAR );
	if ( null === $tag_raw ) {
		echo "&tag=true\n"; // ヒントのみ表示
		return;
	}

	$tag_str = sanitize_text_field( (string) $tag_raw );
	$tag_on  = filter_var( $tag_str, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
	if ( ! $tag_on ) {
		echo "&tag=true\n"; // false 指定時もヒントのみ
		return;
	}

	echo "\n[Tags]\n";
	$tags = get_tags(
		array(
			'orderby'    => 'count',
			'order'      => 'DESC',
			'hide_empty' => false,
		)
	);
	foreach ( $tags as $tag ) {
		echo esc_url( get_tag_link( $tag->term_id ) ) . "\t=>\t" . esc_html( $tag->name ) . "\t(term_id=" . intval( $tag->term_id ) . ")\n";
	}
}

/**
 * 基本設定のオプション状態出力.
 *
 * @param string $isp ISP識別子.
 * @return void
 */
function cuerda_output_admin_options( $isp ) {
	echo "\n[admin_Options]\n";

	$keys = array(
		'cuerda_total_post_status',
		'cuerda_total_post_type',
		'cuerda_total_post_ctrl',
		'cuerda_total_link_override',
		'cuerda_total_rel_urlpass',
		'cuerda_total_optout_log',
		'cuerda_total_optout_admininfo',
	);

	foreach ( $keys as $key ) {
		if ( 'cuerda_total_optout_log' === $key || 'cuerda_total_optout_admininfo' === $key ) {
			$val = get_option( $key, '0' );
		} else {
			$val = get_option( $key );
		}
		echo esc_html( $key ) . ' => ' . esc_html( maybe_serialize( $val ) ) . "\n";
	}

	// ISPごとの選択状態
	$choice_array = get_option( 'cuerda_total_choice', array() );
	if ( is_array( $choice_array ) ) {
		foreach ( $choice_array as $isp_code => $flag ) {
			echo esc_html( "cuerda_total_choice_{$isp_code}" ) . ' => ' . esc_html( (string) $flag ) . "\n";
		}
	}
}

/**
 * ISP関連オプション出力.
 *
 * @param string $isp ISP識別子.
 * @return void
 */
function cuerda_output_isp_details( $isp ) {
	echo "\n[ISP: " . esc_html( strtolower( (string) $isp ) ) . " Details]\n";

	$prefix      = 'cuerda_' . strtolower( (string) $isp ) . '_';
	$all_options = wp_load_alloptions();

	$matched = array();
	foreach ( $all_options as $option_name => $option_value ) {
		if ( 0 === strpos( $option_name, $prefix ) ) {
			$option_value = maybe_unserialize( $option_value );
			if ( '' !== $option_value && null !== $option_value ) {
				$matched[ $option_name ] = $option_value;
			}
		}
	}

	if ( ! empty( $matched ) ) {
		ksort( $matched, SORT_STRING );
		$max_len = max( array_map( 'strlen', array_keys( $matched ) ) );

		foreach ( $matched as $name => $val ) {
			$padding = str_repeat( ' ', max( 0, $max_len - strlen( $name ) ) );
			if ( is_array( $val ) ) {
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					echo esc_html( $name ) . esc_html( $padding ) . ' => ' . esc_html( wp_json_encode( $val ) ) . "\n";
				}
			} else {
				echo esc_html( $name ) . esc_html( $padding ) . ' => ' . esc_html( (string) $val ) . "\n";
			}
		}
	} else {
		echo 'No options found for ISP: ' . esc_html( strtolower( (string) $isp ) ) . "\n";
	}
}

/** メモリ使用量の出力 */
function cuerda_output_admin_memory_usage() {
	echo "\n[memory_usage]\n";
	$current = round( memory_get_usage() / 1024 / 1024, 2 );
	$peak    = round( memory_get_peak_usage() / 1024 / 1024, 2 );
	echo 'mem_usage                 => ' . esc_html( $current . 'MB' ) . "\n";
	echo 'peak_mem_usage            => ' . esc_html( $peak . 'MB' ) . "\n\n";
}
