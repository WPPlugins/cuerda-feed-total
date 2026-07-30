<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/admin/class-api.php';
Cuerda_Feed_API::init();

/**
 * Register custom feed endpoint and dispatcher on init.
 */
function cuerda_feed_total_init() {
	add_action(
		'do_feed_cuerda_total',
		function () {
			$base = plugin_dir_path( __FILE__ ); // /includes/

			// Feed 実行に必要な共通依存（admin で読み込んでいるもののうち、feed でも必要なもの）
			require_once $base . 'functions-cache.php';
			require_once $base . 'functions-sanitization.php';
			require_once $base . 'functions-utils.php';

			// API / license（functions-license が Cuerda_Feed_API を参照する可能性があるため先に読み込む）
			require_once $base . 'admin/class-api.php';
			require_once $base . 'functions-license.php';

			// RSS 本体
			require_once $base . 'rss/feed-config.php';
			require_once $base . 'rss/class-feed-dispatcher.php';

			\Cuerda_Total_Feed_Dispatcher::dispatch();
		}
	);
}

// Ensure the registration actually runs.
add_action( 'init', 'cuerda_feed_total_init', 9 );
