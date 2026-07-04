<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Pipeline' ) ) {
	/**
	 * 後で Steps を順番につないでワンパス変換するための雛形
	 * いまは使いません（Renderer から直接 Processor を呼ぶ）
	 */
	class Cuerda_Content_Pipeline {

		/**
		 * 例: 将来ここで Steps をつないで実行
		 *
		 * @param mixed   $html Source HTML value.
		 * @param string  $isp Target ISP key.
		 * @param array   $cfg Content pipeline configuration.
		 * @param WP_Post $post Source post object.
		 * @return string Processed HTML.
		 */
		public static function run( $html, $isp, $cfg = array(), $post = null ) {
			// 将来:
			// $html = Cuerda_Content_Steps::trim_basic($html);
			return is_string( $html ) ? $html : '';
		}
	}
}
