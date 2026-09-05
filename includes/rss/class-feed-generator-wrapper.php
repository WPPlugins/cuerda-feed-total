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
	 * @throws \Throwable When feed generation fails during cached MISS rendering.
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

		$cacheable = ! self::is_cache_bypass_request()
			&& self::load_cache_manager()
			&& \Cuerda_Feed_Cache_Manager::is_cacheable_isp( $this->isp );
		$variant   = 'gnf' === $this->isp ? Cuerda_Feed_Request_Context::get_gnf_variant() : '';
		$scope     = $cacheable ? \Cuerda_Feed_Cache_Manager::get_cache_scope( $this->isp, $variant ) : '';
		$lock      = false;
		if ( $cacheable ) {
			$snapshot = \Cuerda_Feed_Cache_Manager::get_snapshot( $scope );
			if ( false !== $snapshot ) {
				self::send_cache_headers( 'HIT', $this->isp, $variant );
				echo $snapshot; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cached XML was generated internally by the feed renderer.
				return;
			}

			$lock = \Cuerda_Feed_Cache_Manager::acquire_lock( $scope );
			if ( false === $lock ) {
				$stale = \Cuerda_Feed_Cache_Manager::get_stale_snapshot( $scope );
				if ( false !== $stale ) {
					self::send_cache_headers( 'STALE', $this->isp, $variant );
					echo $stale; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Cached XML was generated internally by the feed renderer.
					return;
				}
			}
		}

		// Fallback: Base generator (echoes XML)
		require_once __DIR__ . '/class-feed-generator-base.php';
		$generator = new \Cuerda_Total_Feed_Generator_Base( $this->isp, $this->config );
		if ( $cacheable ) {
			Cuerda_Content_Template::reset_execution_error();
		}

		if ( $cacheable && false !== $lock ) {
			self::send_cache_headers( 'MISS', $this->isp, $variant );
			ob_start();
			try {
				$generator->generate();
				$xml = ob_get_clean();
				if ( ! Cuerda_Content_Template::has_execution_error() ) {
					\Cuerda_Feed_Cache_Manager::save_snapshot( $scope, $xml );
				}
				echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML was generated internally by the feed renderer.
			} catch ( \Throwable $e ) {
				$partial = ob_get_clean();
				if ( is_string( $partial ) && '' !== $partial ) {
					echo $partial; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Partial XML was generated internally before the renderer failed.
				}
				throw $e;
			} finally {
				\Cuerda_Feed_Cache_Manager::release_lock( $scope, $lock );
			}
			return;
		}

		if ( $cacheable ) {
			self::send_cache_headers( 'MISS', $this->isp, $variant );
		}

		$generator->generate();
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
