<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * Feed generator selection wrapper for each ISP.
 */
class Cuerda_Total_Feed_Generator_Wrapper {

	/**
	 * Target ISP key.
	 *
	 * @var string
	 */
	protected $isp;

	/**
	 * Feed configuration for the selected ISP.
	 *
	 * @var array
	 */
	protected $config;

	/**
	 * Generation captured before returning an RSS response.
	 *
	 * @var string|null
	 */
	private $generation;

	/**
	 * Check the response again at the public output boundary.
	 *
	 * @return bool
	 */
	public function is_response_current() {
		return null === $this->generation || Cuerda_Feed_Cache_Manager::read_generation() === $this->generation;
	}

	/**
	 * Initialize the wrapper with the target ISP.
	 *
	 * @param string $isp Target ISP key.
	 * @return void
	 */
	public function __construct( $isp ) {
		$this->isp  = sanitize_key( (string) $isp );
		$config_map = include __DIR__ . '/feed-config.php';
		if ( ! isset( $config_map[ $this->isp ] ) ) {
			// Echo a minimal RSS stub instead of wp_die to avoid 500.
			echo self::minimal_stub( 'Unsupported ISP: ' . $this->isp ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		$this->config = $config_map[ $this->isp ];
	}

	/**
	 * Generate the feed using the resolved generator.
	 *
	 * @return void
	 * @throws RuntimeException If generation or a current snapshot is unavailable.
	 */
	public function generate() {
		// Lazy-load license helper
		if ( ! function_exists( 'cuerda_check_license_status' ) ) {
			require_once dirname( __DIR__ ) . '/functions-license.php';
		}

		$status = cuerda_check_license_status( $this->isp );

		// License invalid => output minimal RSS (no header here; dispatcher sends headers)
		if ( $status !== 'valid' ) {
			echo self::minimal_stub( 'License invalid for ISP: ' . $this->isp ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}

		// Custom generator class (e.g., YNF)
		$custom = isset( $this->config['custom_generator'] ) ? (string) $this->config['custom_generator'] : '';
		if ( $custom !== '' ) {
			if ( ! class_exists( $custom ) ) {
				$map = array( 'Cuerda_Feed_Generator_YNF' => __DIR__ . '/class-feed-generator-ynf.php' );
				if ( isset( $map[ $custom ] ) && file_exists( $map[ $custom ] ) ) {
					require_once $map[ $custom ];
				}
			}
			if ( class_exists( $custom ) ) {
				( new $custom( $this->isp, $this->config ) )->generate();
				return;
			}
		}

		if ( ! self::load_cache_manager() ) {
			throw new RuntimeException( 'Feed generation storage is unavailable.' );
		}
		$this->generation = Cuerda_Feed_Cache_Manager::generation();
		if ( null === $this->generation ) {
			throw new RuntimeException( 'Feed generation is unavailable.' );
		}

		require_once __DIR__ . '/class-feed-generator-base.php';
		$generator = new Cuerda_Total_Feed_Generator_Base( $this->isp, $this->config );
		if ( self::is_cache_bypass_request() || ! Cuerda_Feed_Cache_Manager::is_cacheable_isp( $this->isp ) ) {
			$generator->generate();
			return;
		}

		$variant  = 'gnf' === $this->isp ? Cuerda_Feed_Request_Context::get_gnf_variant() : '';
		$scope    = Cuerda_Feed_Cache_Manager::get_cache_scope( $this->isp, $variant );
		$snapshot = Cuerda_Feed_Cache_Manager::get_snapshot( $scope, $this->generation );
		if ( false !== $snapshot ) {
			self::send_cache_headers( 'HIT', $this->isp, $variant );
			echo $snapshot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Previously generated RSS.
			return;
		}

		$lock = Cuerda_Feed_Cache_Manager::acquire_lock( $scope );
		if ( false === $lock ) {
			$this->output_stale_snapshot( $scope, $variant );
			return;
		}

		try {
			Cuerda_Content_Template::reset_execution_error();
			ob_start();
			try {
				$generator->generate();
				$xml = ob_get_contents();
			} finally {
				ob_end_clean();
			}
			if ( Cuerda_Content_Template::has_execution_error() || ! Cuerda_Feed_Cache_Manager::save_snapshot( $scope, $xml, $this->generation, $lock ) ) {
				$this->output_stale_snapshot( $scope, $variant );
				return;
			}
			self::send_cache_headers( 'MISS', $this->isp, $variant );
			echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Generated RSS.
		} finally {
			Cuerda_Feed_Cache_Manager::release_lock( $scope, $lock );
		}
	}

	/**
	 * Serve stale content only within the same valid generation.
	 *
	 * @param string $scope Cache scope.
	 * @param string $variant GNF variant.
	 * @return void
	 * @throws RuntimeException If no current-generation snapshot is available.
	 */
	private function output_stale_snapshot( $scope, $variant ) {
		$stale = Cuerda_Feed_Cache_Manager::get_stale_snapshot( $scope, $this->generation );
		if ( false === $stale ) {
			throw new RuntimeException( 'No current feed snapshot is available.' );
		}
		self::send_cache_headers( 'STALE', $this->isp, $variant );
		echo $stale; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Previously generated RSS.
	}

	/**
	 * Lazy-load the feed cache manager.
	 *
	 * @return bool True when the cache manager class is available.
	 */
	protected static function load_cache_manager() {
		if ( ! class_exists( 'Cuerda_Feed_Cache_Manager' ) ) {
			$file = __DIR__ . '/class-feed-cache-manager.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}

		return class_exists( 'Cuerda_Feed_Cache_Manager' );
	}

	/**
	 * Check whether the current request should bypass feed snapshot cache.
	 *
	 * @return bool True when a debug or variant query parameter is present.
	 */
	protected static function is_cache_bypass_request() {
		$bypass_keys = array( 'admin', 'delta', 'debug', 'cuerda_debug' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public feed request; only query parameter names are inspected.
		$query_keys = isset( $_GET ) ? array_keys( wp_unslash( $_GET ) ) : array();
		foreach ( $query_keys as $query_key ) {
			if ( in_array( sanitize_key( (string) $query_key ), $bypass_keys, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Send diagnostic cache headers when headers are still mutable.
	 *
	 * @param string $status Cache status label.
	 * @param string $isp Target ISP key.
	 * @param string $variant Optional GNF service variant.
	 * @return void
	 */
	protected static function send_cache_headers( $status, $isp, $variant = '' ) {
		if ( headers_sent() ) {
			return;
		}

		$status = strtoupper( (string) $status );
		if ( ! in_array( $status, array( 'HIT', 'MISS', 'STALE' ), true ) ) {
			return;
		}

		header( 'X-Cuerda-Feed-Cache: ' . $status );
		header( 'X-Cuerda-Feed-Cache-Isp: ' . sanitize_key( (string) $isp ) );
		if ( 'gnf' === sanitize_key( (string) $isp ) ) {
			header( 'X-Cuerda-Feed-Cache-Variant: ' . sanitize_key( (string) $variant ) );
		}
	}

	/**
	 * Build a minimal RSS stub message.
	 *
	 * @param string $message Message to include in the feed.
	 * @return string
	 */
	protected static function minimal_stub( $message ) {
		$site = get_bloginfo( 'name' );
		$link = home_url( '/' );
		$nowr = date_i18n( 'r', time(), false );

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<rss version="2.0">' . "\n";
		$xml .= "\t<channel>\n";
		$xml .= "\t\t<title><![CDATA[" . esc_html( $site ) . " / cuerda_total]]></title>\n";
		$xml .= "\t\t<link>" . esc_url( $link ) . "</link>\n";
		$xml .= "\t\t<description><![CDATA[" . esc_html( $message ) . "]]></description>\n";
		$xml .= "\t\t<lastBuildDate>" . esc_html( $nowr ) . "</lastBuildDate>\n";
		$xml .= "\t</channel>\n";
		$xml .= '</rss>' . "\n";

		return $xml;
	}
}
