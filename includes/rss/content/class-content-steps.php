<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Steps' ) ) {
	/**
	 * 後で個別の処理手順（正規化、置換、リンク方針など）を足していくための雛形
	 * いまは使いません（Pipeline から呼ばない）
	 */
	class Cuerda_Content_Steps {

		/** 例: 最低限のトリミング（未使用）
		 *
		 * Basic trim (unused).
		 *
		 * @param string $html Raw HTML.
		 * @return string
		 */
		public static function trim_basic( $html ) {
			return is_string( $html ) ? trim( $html ) : '';
		}

		/**
		 * Ver3 互換の table 変換（inline / block）
		 * - content-config['table_transform'] が false のときは明示スキップ
		 * - それ以外は、strategy が指定されていれば従い、無ければ option (cuerda_{isp}_table_inline) に従う
		 * - delimiter は content-config['table_transform']['delimiter'] > option(cuerda_{isp}_table_inline_delimiter)
		 * - thead/tbody/tfoot を安全に剥がし、caption を h3 に変換
		 * Ver3-compatible table transform (inline / block).
		 *
		 * @param string       $html        Raw HTML.
		 * @param string       $isp         ISP key.
		 * @param array        $content_cfg Content config.
		 * @param WP_Post|null $post        Post object.
		 * @return string
		 */
		public static function transform_tables_v3( $html, $isp, $content_cfg = array(), $post = null ) {
			$content = (string) $html;

			// 1) 有効/無効の判定（完全 opt-in）
			$tt                = array();
			$enabled_by_config = false;
			if ( array_key_exists( 'table_transform', (array) $content_cfg ) ) {
				$tt = $content_cfg['table_transform'];
				// 明示 false -> 変換しない
				if ( false === $tt ) {
					return $content; }
				// 配列で enabled===true または strategy 指定があれば「有効」
				if ( is_array( $tt ) ) {
					if ( ! empty( $tt['enabled'] ) ) {
						$enabled_by_config = true; }
					if ( ! $enabled_by_config && isset( $tt['strategy'] ) ) {
						$enabled_by_config = true; }
				}
			}

			$enabled = false;
			if ( $enabled_by_config ) {
				$enabled = true;
			} else {
				// config で有効化されていなければ option を見る（1 のときのみ有効）
				$opt_inline = (int) Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_table_inline', 0 );
				if ( 1 === $opt_inline ) {
					$enabled = true; }
			}

			// 有効化されていなければ一切触らない（caption/thead/tbody/tfoot も保持）
			if ( ! $enabled ) {
				return $content; }

			// 2) strategy 決定（config > option(1=inline/0=block)）
			$strategy = null;
			if ( is_array( $tt ) && isset( $tt['strategy'] ) ) {
				$strategy = ( 'inline' === strtolower( (string) $tt['strategy'] ) ) ? 'inline' : 'block';
			} else {
				$opt_inline = (int) Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_table_inline', 0 );
				$strategy   = ( 1 === $opt_inline ) ? 'inline' : 'block';
			}

			// 3) delimiter 決定（config > option）
			$delimiter = '';
			if ( is_array( $tt ) && array_key_exists( 'delimiter', $tt ) ) {
				$delimiter = (string) $tt['delimiter'];
			} else {
				$delimiter = (string) Cuerda_Options_Helper::opt( 'cuerda_' . $isp . '_table_inline_delimiter', '' );
			}

			// 4) ここから変換実施（有効時のみ）
			// caption→h3
			$content = preg_replace( '/<\s*caption\s*>/imsu', '<h3>', $content );
			$content = preg_replace( '/<\s*\/\s*caption\s*>/imsu', '</h3>', $content );

			// thead/tbody/tfoot は剥がす（開閉・属性対応）
			$content = preg_replace( '/<\s*\/?\s*thead\b[^>]*>/imsu', '', $content );
			$content = preg_replace( '/<\s*\/?\s*tbody\b[^>]*>/imsu', '', $content );
			$content = preg_replace( '/<\s*\/?\s*tfoot\b[^>]*>/imsu', '', $content );

			if ( 'inline' === $strategy ) {
				// <tr> ↔ <p>
				$content = preg_replace( '/<\s*tr\b[^>]*>/imsu', '<p>', $content );
				$content = preg_replace( '/<\s*\/\s*tr\s*>/imsu', "</p>\n", $content );

				// <th> ↔ <strong>
				$content = preg_replace( '/<\s*th\b[^>]*>/imsu', '<strong>', $content );
				$content = preg_replace( '/<\s*\/\s*th\s*>/imsu', '</strong>', $content );

				// </td>…<td> を delimiter へ
				if ( '' !== $delimiter ) {
					$content = preg_replace( '/<\s*\/\s*td\s*>\s*<\s*td\b[^>]*>/imsu', $delimiter, $content );
					$content = preg_replace( '/<\s*\/\s*strong\s*>\s*<\s*td\b[^>]*>/imsu', '</strong>' . $delimiter, $content );
				} else {
					$content = preg_replace( '/<\s*\/\s*td\s*>\s*<\s*td\b[^>]*>/imsu', '', $content );
					$content = preg_replace( '/<\s*\/\s*strong\s*>\s*<\s*td\b[^>]*>/imsu', '</strong>', $content );
				}

				// <td> は中身だけ残す
				$content = preg_replace( '/<\s*td\b[^>]*>/imsu', '', $content );
				$content = preg_replace( '/<\s*\/\s*td\s*>/imsu', '', $content );

				// <table> は剥がす
				$content = preg_replace( '/<\s*\/?\s*table\b[^>]*>/imsu', '', $content );

			} else {
				// block 展開：tr は除去、th/td を <p> へ
				$content = preg_replace( '/<\s*tr\b[^>]*>/imsu', '', $content );
				$content = preg_replace( '/<\s*\/\s*tr\s*>/imsu', '', $content );

				$content = preg_replace( '/<\s*th\b[^>]*>/imsu', '<p><strong>', $content );
				$content = preg_replace( '/<\s*\/\s*th\s*>/imsu', '</strong></p>', $content );

				$content = preg_replace( '/<\s*td\b[^>]*>/imsu', '<p>', $content );
				$content = preg_replace( '/<\s*\/\s*td\s*>/imsu', '</p>', $content );

				$content = preg_replace( '/<\s*\/?\s*table\b[^>]*>/imsu', '', $content );
			}

			// 空段落整理
			$content = preg_replace( '/<p>\s*<\/p>/imsu', '', $content );

			return $content;
		}
	}
}
