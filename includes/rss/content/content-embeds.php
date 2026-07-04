<?php
/**
 * Content Embeds helper
 * - 各種埋め込み（YouTube 等）の断片HTMLを生成する小さなユーティリティ
 * - RSS の CDATA に入れる前提なので、URLの & はエンコードしない
 *
 * @package Cuerda_Feed_Total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Embeds' ) ) {

	/**
	 * Builds embedded content fragments.
	 */
	class Cuerda_Content_Embeds {

		/**
		 * YouTube の埋め込み iframe を生成
		 * - 受け取り: <iframe ...> / watch?v= / youtu.be / embed/ / 生ID
		 * - 元URLのクエリ (?si=...) を保持し、後ろに既定パラメータを付与
		 * - 失敗時は '' を返す
		 *
		 * @param string $raw カスタムフィールドの生値.
		 * @return string <iframe ...></iframe> or ''
		 */
		public static function build_youtube_iframe_from_cf( $raw ) {
			$raw = (string) $raw;
			if ( $raw === '' ) {
				return '';
			}

			// src 抽出（<iframe ...> でもURLだけでもOK）
			if ( preg_match( '/<iframe\b[^>]*\ssrc\s*=\s*(["\'])([^"\']+)\1/i', $raw, $m ) ) {
				$src = $m[2];
			} else {
				$src = trim( wp_strip_all_tags( $raw ) );
			}
			if ( $src === '' ) {
				return '';
			}

			// videoId と元クエリ
			$video_id = '';
			$orig_q   = '';

			// a) /embed/VIDEOID
			if ( preg_match( '~/(?:embed)/([A-Za-z0-9_\-]{6,})~', $src, $m ) ) {
				$video_id = $m[1];
				$orig_q   = (string) ( wp_parse_url( $src, PHP_URL_QUERY ) ?? '' );
			} elseif ( preg_match( '~youtu\.be/([A-Za-z0-9_\-]{6,})~', $src, $m ) ) {
				// b) youtu.be/VIDEOID
				$video_id = $m[1];
				$orig_q   = (string) ( wp_parse_url( $src, PHP_URL_QUERY ) ?? '' );
			} elseif ( preg_match( '~[?&]v=([A-Za-z0-9_\-]{6,})~', $src, $m ) ) {
				// c) watch?v=VIDEOID
				$video_id = $m[1];
				$orig_q   = (string) ( wp_parse_url( $src, PHP_URL_QUERY ) ?? '' );
			} elseif ( preg_match( '~^[A-Za-z0-9_\-]{6,}$~', $src ) ) {
				// d) 生ID（必要なら）
				$video_id = $src;
			}

			if ( $video_id === '' ) {
				return '';
			}

			// 既定パラメータ（Ver3 準拠）
			$default_q = 'autoplay=0&controls=1&disablekb=0&enablejsapi=0&fs=0&iv_load_policy=3&loop=0&rel=0';

			// 元のクエリを保持 → 後ろに既定を & で連結（? は1回だけ）
			$query = ( $orig_q !== '' ) ? ( $orig_q . '&' . $default_q ) : $default_q;

			// 最終URL（CDATA なので & をそのまま）
			$embed = 'https://www.youtube.com/embed/' . rawurlencode( $video_id ) . '?' . $query;

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return '<iframe src="' . $embed . '"></iframe>';
		}
	}
}
