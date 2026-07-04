<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base renderer for RSS feed generation.
 */
class Cuerda_Total_Feed_Generator_Base {

	/**
	 * Target ISP key.
	 *
	 * @var string
	 */
	protected $isp;

	/**
	 * Feed rendering configuration.
	 *
	 * @var array
	 */
	protected $config;

	/**
	 * Initialize the feed generator.
	 *
	 * @param string $isp Target ISP key.
	 * @param array  $config Feed rendering configuration.
	 * @return void
	 */
	public function __construct( $isp, $config ) {
		$this->isp    = $isp;
		$this->config = $config;
	}

	/**
	 * Generate the RSS feed output.
	 *
	 * @return void
	 */
	public function generate() {
		echo '<?xml version="1.0" encoding="utf-8" ?>' . "\n";

		// RSS 開始タグと名前空間
		echo '<rss version="2.0"';
		if ( ! empty( $this->config['namespaces'] ) ) {
			echo "\n";
			foreach ( $this->config['namespaces'] as $prefix => $uri ) {
				echo ' xmlns:' . esc_attr( $prefix ) . '="' . esc_attr( $uri ) . '"' . "\n";
			}
		}
		if ( ! empty( $this->config['version'] ) ) {
			foreach ( $this->config['version'] as $prefix => $version ) {
				echo ' ' . esc_attr( $prefix ) . '="' . esc_attr( $version ) . '"' . "\n";
			}
		}
		echo ">\n";

		// channel 出力
		require_once plugin_dir_path( __FILE__ ) . 'class-feed-channel-renderer.php';
		Cuerda_Feed_Channel_Renderer::render( $this->isp, $this->config );

		// adminモードコメント（任意）
		require_once plugin_dir_path( __DIR__ ) . 'functions-admin-debug.php';
		if ( function_exists( 'cuerda_output_admin_debug_comment' ) ) {
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			cuerda_output_admin_debug_comment( $this->isp, $request_uri );
		}

		$this->send_generation_log();

		if ( ! empty( $this->config['use_publish_delta'] ) && function_exists( 'cuerda_mark_total_delta_run_consumed_now' ) ) {
			cuerda_mark_total_delta_run_consumed_now();
		}
	}

	/**
	 * Send the generation usage log.
	 *
	 * @return void
	 */
	protected function send_generation_log() {
		if ( get_option( 'cuerda_total_optout_log' ) === '1' ) {
			return;
		}
		static $already_sent = false;
		if ( $already_sent ) {
			return;
		}
		$already_sent = true;

		$rate_limit_key = 'cuerda_feed_log_last_sent';
		if ( get_transient( $rate_limit_key ) ) {
			return;
		}
		set_transient( $rate_limit_key, true, 1 );

		$server    = isset( $_SERVER['SERVER_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ) ) : '';
		$ua        = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : 'No_USER_AGENT';
		$ip        = isset( $_SERVER['REMOTE_ADDR'] ) ? filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ) : '';
		$request   = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$url_param = $request;

		$version   = defined( 'CUERDA_FEED_TOTAL_VERSION' ) ? CUERDA_FEED_TOTAL_VERSION : 'unknown';
		$feed_to   = $this->isp . ' ';
		$admin     = ( strpos( $url_param, 'admin=true' ) !== false ) ? ' by Admin' : '';
		$useragent = $feed_to . 'cuerda-feed-log Ver.' . $version . $admin;
		$referer   = $ip . ' - ' . $ua;

		$url = 'https://cuerda.org/feed/user/' . rawurlencode( $server ) . '/authentication/feed_cuerda_log.php';

		$args = array(
			'method'     => 'GET',
			'user-agent' => $useragent,
			'headers'    => array( 'Referer' => $referer ),
			'sslverify'  => false,
			'timeout'    => 3,
		);

		wp_remote_get( $url, $args );
	}
}
