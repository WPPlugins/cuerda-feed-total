<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Crypto helpers for sensitive options (e.g., FTP password).
 * Format: enc:v1:<iv_b64>:<cipher_b64>:<hmac_b64> (AES-256-CBC + HMAC-SHA256)
 */

if ( ! defined( 'CUERDA_CRYPTO_ALGO' ) ) {
	define( 'CUERDA_CRYPTO_ALGO', 'aes-256-cbc' );
}

/** 内部キー導出（サイト固有、環境ごとに異なる） */
function cuerda_crypto_key(): string {
	$base = ( defined( 'SECURE_AUTH_KEY' ) ? SECURE_AUTH_KEY : '' )
		. '|' . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : '' )
		. '|' . ABSPATH;
	return hash( 'sha256', $base, true ); // 32 bytes
}

/**
 * Encrypt a plaintext string into enc:v1 format.
 *
 * @param string $plain 暗号化する平文文字列.
 * @return string
 */
function cuerda_encrypt_value( string $plain ): string {
	if ( $plain === '' ) {
		return ''; }
	$algo  = CUERDA_CRYPTO_ALGO;
	$ivlen = openssl_cipher_iv_length( $algo );
	$iv    = random_bytes( $ivlen );
	$key   = cuerda_crypto_key();

	$cipher = openssl_encrypt( $plain, $algo, $key, OPENSSL_RAW_DATA, $iv );
	if ( $cipher === false ) {
		return ''; }

	$hmac = hash_hmac( 'sha256', $iv . $cipher, $key, true );
	return 'enc:v1:' . base64_encode( $iv ) . ':' . base64_encode( $cipher ) . ':' . base64_encode( $hmac );
}

/**
 * Decrypt an enc:v1 ciphertext string.
 *
 * @param string $ciphertext 復号対象の暗号文.
 * @return string
 */
function cuerda_decrypt_value( string $ciphertext ): string {
	if ( $ciphertext === '' ) {
		return ''; }
	if ( strpos( $ciphertext, 'enc:v1:' ) !== 0 ) {
		// 既存の（非対応の）形式 or 平文はそのまま返す
		return $ciphertext;
	}
	$parts = explode( ':', $ciphertext, 5 ); // enc, v1, iv, data, hmac
	if ( count( $parts ) < 5 ) {
		return ''; }
	list( , , $b64iv, $b64dat, $b64hmac ) = $parts;

	$iv   = base64_decode( $b64iv, true );
	$data = base64_decode( $b64dat, true );
	$hmac = base64_decode( $b64hmac, true );

	if ( $iv === false || $data === false || $hmac === false ) {
		return ''; }

	$key  = cuerda_crypto_key();
	$calc = hash_hmac( 'sha256', $iv . $data, $key, true );
	if ( ! hash_equals( $hmac, $calc ) ) {
		return ''; }

	$algo  = CUERDA_CRYPTO_ALGO;
	$plain = openssl_decrypt( $data, $algo, $key, OPENSSL_RAW_DATA, $iv );
	return (string) $plain;
}
