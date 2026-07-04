<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Cuerda_Loader
 * - Cuerda_ プレフィックスのクラスを PSR-4 風にオートロード
 * - \Cuerda\ 名前空間クラスもサポート
 * - helpers 等の関数ファイルを一括読み込み
 * - 既存の命名規則（class-*.php, ハイフン区切り）に対応
 */
final class Cuerda_Loader {

	/**
	 * 先読みが必要なクラスファイル（循環回避用）.
	 *
	 * @var array
	 */
	private static $preload_class_files = array(
		'includes/helpers/class-options-helper.php', // Cuerda_Options_Helper
		'includes/admin/class-post-ctrl.php',        // Cuerda_Post_Ctrl（投稿画面サイドバーの配信コントロール）
		'includes/rss/class-feed-cache-invalidator.php',
		'includes/ynf/class-ynf-publisher.php',
		'includes/rss/helpers/ynf-metadata.php',
	);

	/**
	 * 一括で読む関数ファイル（存在するものだけ）.
	 *
	 * @var array
	 */
	private static $function_files = array(
		'includes/content/content-embeds.php',
		'includes/helpers/functions-utils.php',
		'includes/helpers/functions-license.php',
		'includes/helpers/functions-crypto.php',
	);

	/**
	 * クラス名の一部による探索ディレクトリ規則（上から優先）.
	 *
	 * @var array
	 */
	private static $dir_rules = array(
		array(
			'contains' => '_Content_',
			'dir'      => 'includes/rss/content/',
		),
		array(
			'contains' => '_Feed_',
			'dir'      => 'includes/rss/',
		),
		array(
			'contains' => '_Admin_',
			'dir'      => 'includes/admin/',
		),
		array(
			'contains' => '_Helper',
			'dir'      => 'includes/helpers/',
		),
		array(
			'contains' => '_Options_',
			'dir'      => 'includes/helpers/',
		),
		array(
			'contains' => 'Cuerda_',
			'dir'      => 'includes/',
		), // フォールバック
	);

	/**
	 * 特殊ケースのクラス名と相対パスの対応表.
	 *
	 * @var array
	 */
	private static $classmap = array(
		// 'Cuerda_Something_Special' => 'includes/special/class-something-special.php',
	);

	/**
	 * ローダーを初期化する.
	 *
	 * @return void
	 */
	public static function init(): void {
		// 1) 先読みクラス（循環回避）
		foreach ( self::$preload_class_files as $rel ) {
			self::safe_require( $rel );
		}

		// 2) 関数ファイル
		foreach ( self::$function_files as $rel ) {
			self::safe_require( $rel );
		}

		// 3) オートローダ登録
		// PHP 8.4+ は $throw が無視されるため、引数個数を切り替え
		if ( defined( 'PHP_VERSION_ID' ) && PHP_VERSION_ID >= 80400 ) {
			// signature: spl_autoload_register(callable $fn, bool $prepend = false)
			spl_autoload_register( array( __CLASS__, 'autoload_prefixed' ), true );   // prepend=true
			spl_autoload_register( array( __CLASS__, 'autoload_namespaced' ), true ); // prepend=true
		} else {
			// signature: spl_autoload_register(callable $fn, bool $throw = true, bool $prepend = false)
			spl_autoload_register( array( __CLASS__, 'autoload_prefixed' ), true, true );   // throw=true, prepend=true
			spl_autoload_register( array( __CLASS__, 'autoload_namespaced' ), true, true ); // throw=true, prepend=true
		}
	}

	/**
	 * Cuerda_ プレフィックス用オートローダ.
	 *
	 * @param string $class 読み込み対象のクラス名.
	 * @return void
	 */
	private static function autoload_prefixed( string $class ): void {
		if ( strpos( $class, 'Cuerda_' ) !== 0 ) {
			return;
		}
		// classmap があれば優先
		if ( isset( self::$classmap[ $class ] ) && self::safe_require( self::$classmap[ $class ] ) ) {
			return;
		}
		$file = self::class_to_filename( $class ); // class-feed-item-renderer.php 等
		// 規則に基づき探索
		foreach ( self::$dir_rules as $rule ) {
			if ( strpos( $class, $rule['contains'] ) !== false ) {
				if ( self::safe_require( $rule['dir'] . $file ) ) {
					return;
				}
			}
		}
		// 最後のフォールバック
		self::safe_require( 'includes/' . $file );
	}

	/**
	 * \Cuerda\ 名前空間用オートローダ（class-kebab.php 規約）.
	 *
	 * @param string $class 読み込み対象のクラス名.
	 * @return void
	 */
	private static function autoload_namespaced( string $class ): void {
		if ( strpos( $class, 'Cuerda\\' ) !== 0 ) {
			return;
		}
		$trimmed = substr( $class, strlen( 'Cuerda\\' ) );     // Foo\Bar → Foo\Bar
		$kebab   = strtolower( str_replace( '\\', '-', $trimmed ) ); // foo-bar
		$file    = 'class-' . $kebab . '.php';

		$dirs = array(
			'includes/helpers/',
			'includes/rss/content/',
			'includes/rss/',
			'includes/admin/',
			'includes/',
		);
		foreach ( $dirs as $dir ) {
			if ( self::safe_require( $dir . $file ) ) {
				return;
			}
		}
	}

	/**
	 * Cuerda_ クラス名を class-*.php 形式へ変換する.
	 *
	 * @param string $class 変換対象のクラス名.
	 * @return string
	 */
	private static function class_to_filename( string $class ): string {
		$trimmed = preg_replace( '/^Cuerda_/', '', $class );
		$kebab   = strtolower( str_replace( '_', '-', $trimmed ) );
		return 'class-' . $kebab . '.php';
	}

	/**
	 * 存在確認つきで安全に require_once する.
	 *
	 * @param string $relative_path プラグインルートからの相対パス.
	 * @return bool
	 */
	private static function safe_require( string $relative_path ): bool {
		if ( ! defined( 'CUERDA_PLUGIN_DIR' ) ) {
			// プラグインのルート定数が未定義なら、loader の位置から解決
			$base = dirname( __DIR__ ); // /includes の1つ上 = プラグインルート想定
			$path = rtrim( $base, '/\\' ) . '/' . ltrim( $relative_path, '/' );
		} else {
			$path = rtrim( CUERDA_PLUGIN_DIR, '/\\' ) . '/' . ltrim( $relative_path, '/' );
		}
		if ( file_exists( $path ) ) {
			require_once $path;
			return true;
		}
		// 必要ならログ
		// error_log('[Cuerda Loader] File not found: ' . $relative_path);
		return false;
	}
}

// --- CLI (WP-CLI only) -------------------------------------------------
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/cli/class-cli-validators.php';
}

// --- YNF Publisher bootstrap ----------------------------------------------
add_action( 'init', array( 'Cuerda_YNF_Publisher', 'init' ) );
