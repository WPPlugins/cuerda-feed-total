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
	if ( ! is_string( $raw ) ) {
		return false;
	}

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
 * Output public support diagnostics.
 *
 * @param string $isp Public distribution target code.
 * @return void
 */
function cuerda_output_admin_debug_comment( $isp ) {
	$optout = get_option( 'cuerda_total_optout_admininfo', '0' );
	if ( ! in_array( $optout, array( '0', '', 0, false ), true ) || ! cuerda_request_flag( 'admin' ) ) {
		return;
	}

	// Use the actual related-link caps. Zero denotes a target without that setting.
	$related_limits = array(
		'def' => 0,
		'ynf' => 5,
		'yjt' => 5,
		'goo' => 3,
		'dcm' => 3,
		'spb' => 5,
		'snf' => 2,
		'gnf' => 3,
		'lnr' => 5,
		'ldn' => 3,
		'isn' => 3,
		'ant' => 0,
		'trl' => 3,
	);
	$isp            = is_string( $isp ) && isset( $related_limits[ $isp ] ) ? $isp : 'unknown';
	$version        = defined( 'CUERDA_FEED_TOTAL_VERSION' ) ? CUERDA_FEED_TOTAL_VERSION : '';
	if ( ! is_string( $version ) || ! preg_match( '/\A[0-9]+\.[0-9]+\.[0-9]+\z/', $version ) ) {
		$version = 'unknown';
	}

	echo "<!-- cuerda admin info begin \n\n";
	echo 'Version: ' . esc_html( $version ) . "\n";
	echo 'ISP: ' . esc_html( $isp ) . "\n";
	if ( isset( $related_limits[ $isp ] ) ) {
		cuerda_output_public_admin_settings( $isp, $related_limits[ $isp ] );
	}
	echo " cuerda admin info end -->\n";
}

/**
 * Render only the approved settings for a validated public distribution target.
 *
 * @param string $isp Public distribution target code.
 * @param int    $related_limit Maximum related links, or zero for unsupported targets.
 * @return void
 */
function cuerda_output_public_admin_settings( $isp, $related_limit ) {
	$prefix = 'cuerda_' . $isp . '_';
	$flags  = array( 'cuerda_total_post_ctrl', $prefix . 'strip_shortcodes' );
	if ( 'def' !== $isp ) {
		$flags[] = $prefix . 'icatch';
	}
	if ( 'ynf' === $isp ) {
		$flags[] = 'cuerda_ynf_output_summary';
		$flags[] = 'cuerda_ynf_multi_paragraph_images';
	}

	foreach ( $flags as $key ) {
		$value = get_option( $key, '' );
		if ( in_array( $value, array( '1', 1, true ), true ) ) {
			printf( "%s: enabled\n", esc_html( $key ) );
		} elseif ( in_array( $value, array( '', '0', 0, false ), true ) ) {
			printf( "%s: disabled\n", esc_html( $key ) );
		}
	}

	if ( 'ynf' !== $isp ) {
		cuerda_output_public_admin_count( $prefix . 'posts_per_page', 1, 100 );
	}
	if ( $related_limit > 0 ) {
		cuerda_output_public_admin_count( $prefix . 'rel_count', 0, $related_limit );
	}

	$source_key = $prefix . 'content_source';
	$source     = get_option( $source_key, 'post_content' );
	if ( '' === $source ) {
		$source = 'post_content';
	}
	if ( in_array( $source, array( 'post_content', 'theme_template' ), true ) ) {
		printf( "%s: %s\n", esc_html( $source_key ), esc_html( $source ) );
	}
}

/**
 * Render a bounded setting or its default marker. Values outside the public format are omitted.
 *
 * @param string $key Approved option name.
 * @param int    $min Smallest allowed value.
 * @param int    $max Largest allowed value.
 * @return void
 */
function cuerda_output_public_admin_count( $key, $min, $max ) {
	$value = get_option( $key, '' );
	if ( '' === $value ) {
		printf( "%s: default\n", esc_html( $key ) );
		return;
	}

	if ( ! is_int( $value ) && ( ! is_string( $value ) || ! preg_match( '/\A(?:0|[1-9][0-9]{0,2})\z/', $value ) ) ) {
		return;
	}

	$count = (int) $value;
	if ( $count >= $min && $count <= $max ) {
		printf( "%s: %d\n", esc_html( $key ), $count );
	}
}
