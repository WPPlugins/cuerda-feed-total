<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * 配信先の選択肢をサニタイズ
 *
 * @param array $input 配信先設定の入力値.
 * @return array
 */
function cuerda_sanitize_distribution_options( $input ) {
	if ( ! is_array( $input ) ) {
		return array();
	}
	$valid_options = array_keys( cuerda_get_distribution_options() );
	$sanitized     = array();
	foreach ( $valid_options as $key ) {
		$sanitized[ $key ] = ( ! empty( $input[ $key ] ) && $input[ $key ] === '1' ) ? '1' : '0';
	}
	return $sanitized;
}

/**
 * テキスト入力のサニタイズ
 *
 * @param string $input サニタイズ対象の文字列.
 * @return string
 */
function cuerda_sanitize_text( $input ) {
	return sanitize_text_field( $input );
}

/**
 * FTPホスト名入力のサニタイズ
 *
 * @param string $input FTP サーバーのホスト名.
 * @return string
 */
function cuerda_sanitize_ftp_server( $input ) {
	return filter_var( $input, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME ) ? $input : '';
}

/**
 * テキストエリアのサニタイズ
 *
 * @param string $input サニタイズ対象のテキストエリア文字列.
 * @return string
 */
function cuerda_sanitize_textarea( $input ) {
	return sanitize_textarea_field( $input );
}

/**
 * テキストエリア入力をサニタイズ（scriptタグ + 一部属性を許可）
 *
 * @param string $input ユーザー入力.
 * @return string
 */
function cuerda_sanitize_textarea_allow_script( $input ) {
	if ( ! is_string( $input ) ) {
		$input = '';
	}

	$allowed_html = array(
		'script' => array(
			'src'         => true,
			'async'       => true,
			'defer'       => true,
			'type'        => true,
			'crossorigin' => true,
			'nonce'       => true,
			'id'          => true,
		),
	);

	// 管理者のみ許可（任意、セキュリティ強化のため）
	if ( current_user_can( 'manage_options' ) ) {
		return wp_kses( $input, $allowed_html );
	}

	// 管理者以外は制限（テキストのみ保存）
	return sanitize_textarea_field( $input );
}

/**
 * 正規表現削除用オプションをサニタイズ.
 * HTML タグや記号をそのまま保持したいので、sanitize_text_field() は使わない。
 *
 * @param string $input ユーザー入力.
 * @return string
 */
function cuerda_sanitize_regex_delete( $input ) {
	if ( ! is_string( $input ) ) {
		return '';
	}

	// 改行は正規化（任意）
	$input = str_replace( array( "\r\n", "\r" ), "\n", $input );

	/**
	 * 重要：
	 * - すでに unslash 済みの文字列に wp_unslash() を当てると、
	 *   \b や \s の "\" が落ちて "b" "s" になる。
	 * - 逆に、slashed のまま保存すると "\b" が "\\b" で残る。
	 *
	 * そこで「slashed っぽい特徴がある場合のみ」unslash する。
	 */
	$looks_slashed =
		( false !== strpos( $input, '\\\\' ) ) || // 連続バックスラッシュ（例: \\b）
		( false !== strpos( $input, '\\"' ) ) || // \" を含む
		( false !== strpos( $input, "\\'" ) );    // \' を含む

	if ( $looks_slashed ) {
		$input = (string) wp_unslash( $input );
	}

	return trim( $input );
}

/**
 * 数値のサニタイズ（空なら空文字、数値なら intval）
 *
 * @param mixed $input 数値として扱う入力値.
 * @return int|string
 */
function cuerda_sanitize_number( $input ) {
	return ( $input === '' || $input === null ) ? '' : intval( $input );
}

/**
 * 配列のサニタイズ
 *
 * @param mixed $input サニタイズ対象の配列または値.
 * @return array
 */
function cuerda_sanitize_array( $input ) {
	if ( ! is_array( $input ) ) {
		return array();
	}
	return array_map( 'sanitize_text_field', $input );
}

/**
 * チェックボックスのサニタイズ
 *
 * @param mixed $input チェックボックスの入力値.
 * @return string
 */
function cuerda_sanitize_checkbox( $input ) {
	return $input === '1' ? '1' : '';
}

/**
 * ラジオボタンのサニタイズ
 *
 * @param string $input ラジオボタンの入力値.
 * @return string
 */
function cuerda_sanitize_radio( $input ) {
	$valid_values = array( 'straight', 'feature' );
	return in_array( $input, $valid_values, true ) ? $input : 'straight';
}

/**
 * Sanitize the initial post exclusion choice; missing/invalid means distribute.
 *
 * @param mixed $input Submitted value.
 * @return string
 */
function cuerda_sanitize_post_exclude_default( $input ) {
	return '1' === $input ? '1' : '0';
}

/**
 * Sanitize the RSS content source setting.
 *
 * @param mixed $input Submitted value.
 * @return string
 */
function cuerda_sanitize_content_source( $input ) {
	return in_array( $input, array( 'post_content', 'theme_template' ), true ) ? $input : 'post_content';
}

/**
 * URLのサニタイズ
 *
 * @param mixed $input URL の入力値.
 * @return string|null 空文字は設定解除、null は更新しない.
 */
function cuerda_sanitize_url( $input ) {
	if ( ! is_string( $input ) ) {
		return null;
	}

	$input = trim( $input );
	if ( '' === $input ) {
		return '';
	}

	$url = esc_url_raw( $input );
	return '' === $url ? null : $url;
}

/**
 * 数値のカンマ区切りリストのサニタイズ（カテゴリ・タグ・著者・除外投稿用）
 *
 * @param mixed $input 数値とカンマを含む入力値.
 * @return string
 */
function cuerda_sanitize_numeric_list( $input ) {
	return preg_replace( '/[^0-9,]/', '', $input );
}

/**
 * 配信カテゴリーのサニタイズ
 *
 * @param mixed $input 配信カテゴリーの入力値.
 * @return string
 */
function cuerda_sanitize_category( $input ) {
	return cuerda_sanitize_numeric_list( $input );
}

/**
 * 配信タグのサニタイズ
 *
 * @param mixed $input 配信タグの入力値.
 * @return string
 */
function cuerda_sanitize_tag( $input ) {
	return cuerda_sanitize_numeric_list( $input );
}

/**
 * 配信著者のサニタイズ
 *
 * @param mixed $input 配信著者の入力値.
 * @return string
 */
function cuerda_sanitize_author( $input ) {
	return cuerda_sanitize_numeric_list( $input );
}

/**
 * 配信から除外する投稿のサニタイズ
 *
 * @param mixed $input 除外投稿の入力値.
 * @return string
 */
function cuerda_sanitize_post_exclusion( $input ) {
	return cuerda_sanitize_numeric_list( $input );
}

/**
 * パスワードを暗号化して保存
 *
 * @param string $input 暗号化する平文パスワード.
 * @return string
 */
function cuerda_encrypt_password( $input ) {
	$val = (string) $input;
	if ( $val === '' ) {
		return ''; }
	// Prefer the new unified crypto helper if available.
	if ( function_exists( 'cuerda_encrypt_value' ) ) {
		return (string) cuerda_encrypt_value( $val );
	}
	// Fallback: legacy scheme (base64(openssl_encrypt(..., key=AUTH_KEY, iv=substr(AUTH_KEY,0,16)))).
	$key = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'default_secure_key';
	$iv  = substr( $key, 0, 16 );
	$enc = openssl_encrypt( $val, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
	return base64_encode( $enc );
}

/**
 * 保存された暗号化パスワードを復号化
 *
 * @param string $input 復号化する暗号化済みパスワード.
 * @return string
 */
function cuerda_decrypt_password( $input ) {
	$val = (string) $input;
	if ( $val === '' ) {
		return ''; }
	// New format: enc:v1:... handled by helper
	if ( strpos( $val, 'enc:v1:' ) === 0 && function_exists( 'cuerda_decrypt_value' ) ) {
		$out = (string) cuerda_decrypt_value( $val );
		return $out;
	}
	// Legacy format (fallback)
	$key = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'default_secure_key';
	$iv  = substr( $key, 0, 16 );
	$raw = base64_decode( $val, true );
	if ( $raw === false ) {
		return ''; }
	$out = openssl_decrypt( $raw, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv );
	return (string) $out;
}

/**
 * FTP パスワードの保存時に暗号化
 *
 * @param string $input 保存対象の平文パスワード.
 * @return string
 */
function cuerda_sanitize_password( $input ) {
	// DO NOT sanitize_text_field() here; keep original symbols.
	$plain = (string) wp_unslash( $input );
	// Always (re)encrypt on save; empty string is allowed (explicit clear).
	return cuerda_encrypt_password( $plain );
}
