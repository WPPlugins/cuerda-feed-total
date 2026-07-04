<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Cuerda_Content_Config' ) ) {
	/**
	 * Loads and resolves content configuration.
	 */
	final class Cuerda_Content_Config {

		/**
		 * Cached content configuration.
		 *
		 * @var array<string, mixed>|null
		 */
		private static $cache = null;

		/**
		 * Loads the full content configuration map.
		 *
		 * @return array<string, mixed>
		 */
		private static function load_all() {
			if ( self::$cache !== null ) {
				return self::$cache;
			}
			$path   = plugin_dir_path( __FILE__ ) . 'content-config.php';
			$config = array();
			if ( file_exists( $path ) ) {
				// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
				$config = include $path;
			}
			self::$cache = is_array( $config ) ? $config : array();
			return self::$cache;
		}

		/**
		 * ISP設定を取得（global をベースに ISP 上書き）
		 * ※ ここには content_element は含めない方針
		 *
		 * @param string $isp Target ISP key.
		 * @return array<string, mixed>
		 */
		public static function get( $isp ) {
			$all     = self::load_all();
			$global  = isset( $all['global'] ) && is_array( $all['global'] ) ? $all['global'] : array();
			$per_isp = isset( $all[ $isp ] ) && is_array( $all[ $isp ] ) ? $all[ $isp ] : array();
			return array_replace_recursive( $global, $per_isp );
		}
	}
}
