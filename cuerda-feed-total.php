<?php
/**
 * Plugin Name:       Cuerda-Feed-total
 * Plugin URI:        https://cuerda.org/
 * Description:       This is an RSS feed plugin for external distribution of media content.
 * Version:           4.0.41
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Kimiya Watabe / cuerda
 * Author URI:        https://business.s317.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cuerda-feed-total
 * Domain Path:       /languages
 *
 * @package Cuerda_Feed_Total
 */

defined( 'ABSPATH' ) || exit;

// -----------------------------------------------------------------------------
// Constants
// -----------------------------------------------------------------------------
if ( ! defined( 'CUERDA_FEED_TOTAL_VERSION' ) ) {
	define( 'CUERDA_FEED_TOTAL_VERSION', '4.0.41' );
}
if ( ! defined( 'CUERDA_FEED_TOTAL_FILE' ) ) {
	define( 'CUERDA_FEED_TOTAL_FILE', __FILE__ );
}
if ( ! defined( 'CUERDA_FEED_TOTAL_BASENAME' ) ) {
	define( 'CUERDA_FEED_TOTAL_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'CUERDA_FEED_TOTAL_DIR' ) ) {
	define( 'CUERDA_FEED_TOTAL_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'CUERDA_FEED_TOTAL_URL' ) ) {
	define( 'CUERDA_FEED_TOTAL_URL', plugin_dir_url( __FILE__ ) );
}

// -----------------------------------------------------------------------------
// Action links (Settings)
// -----------------------------------------------------------------------------
if ( ! function_exists( 'cuerda_feed_add_settings_link' ) ) {
	/**
	 * Add a Settings link to the plugin action links.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array Modified plugin action links.
	 */
	function cuerda_feed_add_settings_link( $links ) {
		$url           = admin_url( 'admin.php?page=cuerda-feed-total' );
		$settings_link = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'cuerda-feed-total' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}
add_filter( 'plugin_action_links_' . CUERDA_FEED_TOTAL_BASENAME, 'cuerda_feed_add_settings_link' );

// -----------------------------------------------------------------------------
// Safe includes（欠落時は管理者に通知して静かに停止）
// -----------------------------------------------------------------------------
$cuerda_admin_file  = CUERDA_FEED_TOTAL_DIR . 'includes/admin/class-admin.php';
$cuerda_loader_file = CUERDA_FEED_TOTAL_DIR . 'includes/loader.php';
$cuerda_init_file   = CUERDA_FEED_TOTAL_DIR . 'includes/init.php';

$cuerda_missing = array();
if ( ! is_readable( $cuerda_admin_file ) ) {
	$cuerda_missing[] = 'includes/admin/class-admin.php'; }
if ( ! is_readable( $cuerda_loader_file ) ) {
	$cuerda_missing[] = 'includes/loader.php'; }
if ( ! is_readable( $cuerda_init_file ) ) {
	$cuerda_missing[] = 'includes/init.php'; }

if ( ! empty( $cuerda_missing ) ) {
	add_action(
		'admin_notices',
		static function () use ( $cuerda_missing ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>'
			. esc_html__( 'Cuerda-Feed-total is not installed correctly. Missing files:', 'cuerda-feed-total' )
			. ' ' . esc_html( implode( ', ', $cuerda_missing ) )
			. '</p></div>';
		}
	);
	return;
}

// 管理画面
require_once $cuerda_admin_file;

// RSS 関連（依存関係は loader.php に集約）
require_once $cuerda_loader_file;
if ( class_exists( 'Cuerda_Loader' ) ) {
	Cuerda_Loader::init();
} else {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>'
			. esc_html__( 'Cuerda_Loader class not found. Please verify includes/loader.php.', 'cuerda-feed-total' )
			. '</p></div>';
		}
	);
	return;
}

// フィードの初期化
require_once $cuerda_init_file;
if ( function_exists( 'cuerda_feed_total_init' ) ) {
	cuerda_feed_total_init();
} else {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p>'
			. esc_html__( 'Initialization function cuerda_feed_total_init() not found in includes/init.php.', 'cuerda-feed-total' )
			. '</p></div>';
		}
	);
}

// -----------------------------------------------------------------------------
// Activation / Deactivation（任意：存在すれば委譲）
// -----------------------------------------------------------------------------
if ( ! function_exists( 'cuerda_feed_total_activate' ) ) {
	/**
	 * Run plugin activation routine.
	 *
	 * @param bool $network_wide Whether the plugin is network activated.
	 * @return void
	 */
	function cuerda_feed_total_activate( $network_wide = false ): void {
		// 追加の環境チェックなどを入れる場合はここ（WPバージョンなど）
		if ( class_exists( 'Cuerda_Installer' ) && method_exists( 'Cuerda_Installer', 'activate' ) ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			Cuerda_Installer::activate();
		}
		Cuerda_Feed_API::activate( $network_wide );
	}
}
if ( ! function_exists( 'cuerda_feed_total_deactivate' ) ) {
	/**
	 * Run plugin deactivation routine.
	 *
	 * @param bool $network_wide Whether the plugin is network deactivated.
	 * @return void
	 */
	function cuerda_feed_total_deactivate( $network_wide = false ): void {
		Cuerda_Feed_API::deactivate( $network_wide );
		if ( class_exists( 'Cuerda_Installer' ) && method_exists( 'Cuerda_Installer', 'deactivate' ) ) {
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			Cuerda_Installer::deactivate();
		}
	}
}
register_activation_hook( CUERDA_FEED_TOTAL_FILE, 'cuerda_feed_total_activate' );
register_deactivation_hook( CUERDA_FEED_TOTAL_FILE, 'cuerda_feed_total_deactivate' );
