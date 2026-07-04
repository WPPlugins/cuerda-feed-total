<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * 軽量キャッシュ付きのオプション取得ヘルパー。
 * - get_option() の結果をリクエスト中でキャッシュ
 * - updated_option / added_option / deleted_option でピンポイント無効化
 * - 型変換ユーティリティを同居（bool/int/CSV配列）
 */
final class Cuerda_Options_Helper {

	/**
	 * リクエスト中のオプションキャッシュ.
	 *
	 * @var array<string,mixed>
	 */
	private static $cache = array();

	/**
	 * フック登録済みかどうかのフラグ.
	 *
	 * @var bool
	 */
	private static $hooks_ready = false;

	/**
	 * 基本取得（キャッシュあり）
	 *
	 * @param string $name オプション名.
	 * @param mixed  $default 未設定時の既定値.
	 * @return mixed
	 */
	public static function opt( $name, $default = '' ) {
		self::ensure_hooks();
		if ( array_key_exists( $name, self::$cache ) ) {
			return self::$cache[ $name ];
		}
		$val                  = get_option( $name, $default );
		self::$cache[ $name ] = $val;
		return $val;
	}

	/**
	 * 文字列として取得（null/配列も安全に文字列化）
	 *
	 * @param string $name オプション名.
	 * @param mixed  $default 未設定時の既定値.
	 * @return string
	 */
	public static function str( $name, $default = '' ) {
		$v = self::opt( $name, $default );
		return is_string( $v ) ? $v : ( is_scalar( $v ) ? (string) $v : $default );
	}

	/**
	 * 真偽値として取得（"1","true","on","yes" も true）
	 *
	 * @param string $name オプション名.
	 * @param bool   $default 未設定時の既定値.
	 * @return bool
	 */
	public static function bool( $name, $default = false ) {
		$v = self::opt( $name, $default );
		if ( is_bool( $v ) ) {
			return $v;
		}
		if ( is_numeric( $v ) ) {
			return ( (int) $v ) === 1;
		}
		if ( is_string( $v ) ) {
			$norm = strtolower( trim( $v ) );
			return in_array( $norm, array( '1', 'true', 'on', 'yes' ), true );
		}
		return (bool) $default;
	}

	/**
	 * 数値（整数）としてオプション取得.
	 * 未設定/空/非数値は $default を返却.
	 *
	 * @param string $key オプション名.
	 * @param int    $default 未設定時の既定値.
	 * @return int
	 */
	public static function int( $key, $default = 0 ) {
		$val = get_option( $key, null );

		if ( $val === null || $val === '' ) {
			return (int) $default;
		}
		if ( is_bool( $val ) ) {
			return $val ? 1 : 0;
		}
		if ( is_numeric( $val ) ) {
			return (int) $val;
		}
		// 文字列の場合の最低限の数値抽出（負号考慮）
		$filtered = filter_var( $val, FILTER_SANITIZE_NUMBER_INT );
		return is_numeric( $filtered ) ? (int) $filtered : (int) $default;
	}

	/**
	 * CSVを配列で取得（"1, 2 ,3" → [1,2,3] or 文字列配列）
	 *
	 * @param string $name オプション名.
	 * @param mixed  $default 未設定時の既定値.
	 * @param bool   $as_ints 数値にキャストするか.
	 * @return array<int|string>
	 */
	public static function csv_array( $name, $default = '', $as_ints = true ) {
		$v = self::str( $name, $default );
		if ( $v === '' ) {
			return array();
		}
		$parts = array_map( 'trim', explode( ',', $v ) );
		$parts = array_filter(
			$parts,
			static function ( $x ) {
				return $x !== '';
			}
		);
		if ( $as_ints ) {
			$parts = array_map(
				static function ( $x ) {
					return (int) $x;
				},
				$parts
			);
		}
		return array_values( array_unique( $parts ) );
	}

	/**
	 * メタキーの軽いサニタイズ（英数,_,- のみ許可）
	 *
	 * @param string $key サニタイズ対象のメタキー.
	 * @return string
	 */
	public static function sanitize_meta_key_light( $key ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );
	}

	/**
	 * 個別キーのキャッシュを明示的に削除
	 *
	 * @param string $name 削除対象のオプション名.
	 * @return void
	 */
	public static function drop( $name ) {
		unset( self::$cache[ $name ] );
	}

	/**
	 * 全キャッシュをクリア
	 */
	public static function flush_all() {
		self::$cache = array();
	}

	/**
	 * 更新イベントにフックして、該当キーのみキャッシュ無効化
	 */
	private static function ensure_hooks() {
		if ( self::$hooks_ready ) {
			return;
		}
		self::$hooks_ready = true;

		add_action( 'updated_option', array( __CLASS__, 'on_updated_option' ), 10, 3 );
		add_action( 'added_option', array( __CLASS__, 'on_added_option' ), 10, 2 );
		add_action( 'deleted_option', array( __CLASS__, 'on_deleted_option' ), 10, 1 );
	}

	/**
	 * 更新されたオプションのキャッシュを破棄する.
	 *
	 * @param string $option 更新されたオプション名.
	 * @param mixed  $old 更新前の値.
	 * @param mixed  $new 更新後の値.
	 * @return void
	 */
	public static function on_updated_option( $option, $old, $new ) {
		self::drop( $option );
	}

	/**
	 * 追加されたオプションのキャッシュを破棄する.
	 *
	 * @param string $option 追加されたオプション名.
	 * @param mixed  $value 追加された値.
	 * @return void
	 */
	public static function on_added_option( $option, $value ) {
		self::drop( $option );
	}

	/**
	 * 削除されたオプションのキャッシュを破棄する.
	 *
	 * @param string $option 削除されたオプション名.
	 * @return void
	 */
	public static function on_deleted_option( $option ) {
		self::drop( $option );
	}
}
