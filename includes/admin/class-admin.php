<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

// 必要なファイルを読み込む
require_once plugin_dir_path( __FILE__ ) . '../functions-license.php';             // ライセンス確認関数
require_once plugin_dir_path( __FILE__ ) . '../functions-utils.php';               // ユーティリティ関数
require_once plugin_dir_path( __FILE__ ) . '../functions-cache.php';               // 一覧キャッシュ関数
require_once plugin_dir_path( __FILE__ ) . '../functions-admin.php';               // オプション定義関数
require_once plugin_dir_path( __FILE__ ) . '../functions-sanitization.php';        // サニタイズ関連
require_once plugin_dir_path( __FILE__ ) . '../functions-transition-ledger.php';   // 投稿ステータズ変遷管理関数
require_once plugin_dir_path( __FILE__ ) . 'class-admin-license.php';              // ライセンス表示関数
require_once plugin_dir_path( __FILE__ ) . 'class-api.php';                        // 外部API通信
require_once plugin_dir_path( __FILE__ ) . 'class-admin-settings.php';             // 基本設定
require_once plugin_dir_path( __FILE__ ) . 'class-admin-distribution.php';         // 配信設定
require_once plugin_dir_path( __FILE__ ) . 'class-admin-options.php';              // 配信オプション
require_once plugin_dir_path( __FILE__ ) . 'class-admin-mapping.php';              // カテゴリ・タグマッピング

/**
 * Boots the plugin's admin integration.
 */
class Cuerda_Feed_Admin {

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( 'Cuerda_Feed_Admin', 'enqueue_admin_assets' ) );
		add_action( 'admin_menu', array( $this, 'register_menus' ) );

		// 投稿タイプ（投稿/固定ページ/カスタム投稿タイプ/メディア）の最後、かつ「外観」の上に配置する。
		// 他プラグインのメニューが間にあっても良いが、投稿タイプ群の中に紛れないようにする。
		add_action( 'admin_menu', array( $this, 'reposition_main_menu' ), 999 );

		add_action( 'admin_init', array( 'Cuerda_Feed_Admin_Settings', 'register_settings' ) );
		add_action( 'admin_post_cuerda_license_manual_refresh', array( 'Cuerda_Feed_Admin_License', 'handle_manual_refresh' ) );
	}

	/**
	 * 専用エンキュー
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook ) {
		// Cuerda Feed Total プラグインの管理画面でのみスクリプトとスタイルを読み込む
		if ( strpos( $hook, 'cuerda-feed' ) !== false ) {
			// CSS のエンキュー
			wp_enqueue_style(
				'cuerda-admin-css',
				plugin_dir_url( __FILE__ ) . '../../assets/css/cuerda-admin.css',
				array(),
				'1.0.0'
			);
			// JS のエンキュー
			wp_enqueue_script(
				'cuerda-admin-js',
				plugin_dir_url( __FILE__ ) . '../../assets/js/cuerda-admin.js',
				array( 'jquery' ), // jQuery に依存
				'1.0.0',
				true // フッターで読み込む
			);
		}
	}

	/**
	 * 管理画面メニューを登録
	 */
	public function register_menus() {

		static $registered = false;
		if ( $registered ) {
			return;
		}
		$registered = true;

		// 念のため同スラッグを掃除（万一の二重登録・移動ミス対策）
		remove_menu_page( 'cuerda-feed-total' );

		add_menu_page(
			__( 'Cuerda Feed Settings', 'cuerda-feed-total' ),
			__( 'Cuerda Feed', 'cuerda-feed-total' ),
			'manage_options',
			'cuerda-feed-total',
			array( 'Cuerda_Feed_Admin_Settings', 'display_main_page' ),
			'dashicons-rss',
			81 // ここは仮。下の reposition_main_menu() で最終配置を決める
		);

		add_submenu_page(
			'cuerda-feed-total',
			__( 'License Management', 'cuerda-feed-total' ),
			__( 'License', 'cuerda-feed-total' ),
			'manage_options',
			'cuerda-feed-license',
			array( 'Cuerda_Feed_Admin_License', 'display_license_page' )
		);

		add_submenu_page(
			'cuerda-feed-total',
			__( 'General Settings', 'cuerda-feed-total' ),
			__( 'General Settings', 'cuerda-feed-total' ),
			'manage_options',
			'cuerda-feed-total-settings',
			array( 'Cuerda_Feed_Admin_Settings', 'display_settings_page' )
		);

		// 配信設定メニューを登録
		Cuerda_Feed_Admin_Distribution::register_distribution_menus();
	}

	/**
	 * メインメニューの表示位置を調整する。
	 *
	 * 目標:
	 * - 投稿タイプ（投稿/固定ページ/カスタム投稿タイプ/メディア）系メニューの「最後」
	 * - WordPress 標準の「外観 (themes.php)」の上
	 *
	 * ※ 他プラグインのメニューが間に存在しても問題ないため、
	 *    「外観」の直前の空きスロットを優先しつつ、
	 *    投稿タイプの最後より下になるように配置する。
	 */
	public function reposition_main_menu() {
		global $menu;

		if ( ! is_array( $menu ) ) {
			return;
		}

		$my_slug = 'cuerda-feed-total';
		$my_pos  = null;
		$my_item = null;

		foreach ( $menu as $pos => $item ) {
			if ( isset( $item[2] ) && $my_slug === $item[2] ) {
				$my_pos  = (int) $pos;
				$my_item = $item;
				break;
			}
		}

		if ( null === $my_pos || empty( $my_item ) ) {
			return;
		}

		// 「外観」の位置（見つからない場合は WordPress 既定の 60 を仮置き）
		$appearance_pos = 60;
		foreach ( $menu as $pos => $item ) {
			if ( isset( $item[2] ) && 'themes.php' === $item[2] ) {
				$appearance_pos = (int) $pos;
				break;
			}
		}

		// 投稿タイプ系メニューの「最後」を探す（投稿/固定ページ/カスタム投稿タイプ/メディア）
		$last_content_pos = 0;
		foreach ( $menu as $pos => $item ) {
			$slug = $item[2] ?? '';
			if ( ! is_string( $slug ) ) {
				continue;
			}

			// 投稿/固定ページ/カスタム投稿タイプ
			$is_post_type_menu = ( 'edit.php' === $slug ) || ( 0 === strpos( $slug, 'edit.php?post_type=' ) );
			// メディア（添付ファイル）
			$is_media_menu = ( 'upload.php' === $slug );

			if ( $is_post_type_menu || $is_media_menu ) {
				$last_content_pos = max( $last_content_pos, (int) $pos );
			}
		}

		$min_pos = (int) $last_content_pos + 1;
		$max_pos = (int) $appearance_pos - 1;

		// すでに条件を満たしていれば何もしない
		if ( $my_pos >= $min_pos && $my_pos <= $max_pos ) {
			return;
		}

		// 挿入先を決定（「外観」直前の空きを優先し、投稿タイプ最後より下に置く）
		$target_pos = null;

		if ( $max_pos >= $min_pos ) {
			for ( $p = $max_pos; $p >= $min_pos; $p-- ) {
				if ( ! isset( $menu[ $p ] ) ) {
					$target_pos = $p;
					break;
				}
			}
		}

		// 空きが見つからない、または範囲が成立しない場合は、投稿タイプ最後の直後の空きを探す
		if ( null === $target_pos ) {
			$target_pos = $min_pos;
			while ( isset( $menu[ $target_pos ] ) ) {
				++$target_pos;
			}
		}

		if ( $my_pos === (int) $target_pos ) {
			return;
		}

		unset( $menu[ $my_pos ] );
		$menu[ (int) $target_pos ] = $my_item;
		ksort( $menu );
	}
}

// クラスのインスタンス化
new Cuerda_Feed_Admin();
