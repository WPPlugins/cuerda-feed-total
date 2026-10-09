<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages final XML snapshot cache for feed output.
 *
 * This skeleton is intentionally not wired into the feed generation route yet.
 */
class Cuerda_Feed_Cache_Manager {

	/**
	 * Cache option version suffix.
	 *
	 * @var string
	 */
	private const VERSION = 'v2';

	/**
	 * GNF cache option version suffix.
	 *
	 * @var string
	 */
	private const GNF_VERSION = 'v4';

	/**
	 * Short lock TTL in seconds.
	 *
	 * @var int
	 */
	private const LOCK_TTL = 30;

	/**
	 * Check whether the ISP can use this cache manager.
	 *
	 * @param string $isp Target ISP key.
	 * @return bool
	 */
	public static function is_cacheable_isp( $isp ) {
		return in_array( self::normalize_scope( $isp ), self::cache_scopes(), true );
	}

	/**
	 * Build the cache scope for an ISP and optional request variant.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $variant GNF variant.
	 * @return string Cache scope, or an empty string for unsupported ISPs.
	 */
	public static function get_cache_scope( $isp, $variant = 'default' ) {
		$isp = self::normalize_isp( $isp );
		if ( 'lnr' === $isp ) {
			return 'lnr';
		}
		if ( 'gnf' !== $isp ) {
			return '';
		}

		$variant = sanitize_key( (string) $variant );
		if ( ! in_array( $variant, array( 'default', 'ggn', 'gnp', 'gst' ), true ) ) {
			$variant = 'default';
		}

		return 'gnf_' . $variant;
	}

	/**
	 * Get a cached XML snapshot.
	 *
	 * @param string $isp Target ISP key.
	 * @return string|false XML snapshot, or false when unavailable.
	 */
	public static function get_snapshot( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) || self::is_dirty( $isp ) ) {
			return false;
		}

		$xml = get_option( self::option_name( $isp, 'xml' ), '' );
		if ( ! self::is_valid_xml_snapshot( $xml ) ) {
			return false;
		}

		return $xml;
	}

	/**
	 * Get the last valid XML snapshot without checking the dirty flag.
	 *
	 * @param string $isp Target ISP key.
	 * @return string|false XML snapshot, or false when unavailable.
	 */
	public static function get_stale_snapshot( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		$xml = get_option( self::option_name( $isp, 'xml' ), '' );
		if ( ! self::is_valid_xml_snapshot( $xml ) ) {
			return false;
		}

		return $xml;
	}

	/**
	 * Save a final XML snapshot and metadata.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $xml Final RSS XML.
	 * @param array  $meta Optional metadata to persist with the snapshot.
	 * @return bool True on success.
	 */
	public static function save_snapshot( $isp, $xml, array $meta = array() ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) || ! self::is_valid_xml_snapshot( $xml ) ) {
			return false;
		}

		$xml_saved = self::save_option_no_autoload( self::option_name( $isp, 'xml' ), $xml );
		if ( ! $xml_saved ) {
			return false;
		}

		$meta_saved = self::save_option_no_autoload(
			self::option_name( $isp, 'meta' ),
			self::build_snapshot_meta( $isp, $xml, $meta )
		);

		if ( ! $meta_saved ) {
			return false;
		}

		self::clear_dirty( $isp );
		return true;
	}

	/**
	 * Get cache metadata.
	 *
	 * @param string $isp Target ISP key.
	 * @return array|false Metadata array, or false for unsupported ISP.
	 */
	public static function get_meta( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		$meta = get_option( self::option_name( $isp, 'meta' ), array() );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Mark a feed snapshot as dirty.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $reason Optional dirty reason for diagnostics.
	 * @return bool True when the dirty flag was stored.
	 */
	public static function mark_dirty( $isp, $reason = '' ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		$reason = is_scalar( $reason ) ? sanitize_text_field( (string) $reason ) : '';
		$dirty = array(
			'dirty'   => true,
			'reason'  => $reason,
			'dirty_at' => self::now_gmt(),
		);

		$stored = self::save_option_no_autoload( self::option_name( $isp, 'dirty' ), $dirty );
		if ( $stored ) {
			self::update_meta_dirty_state( $isp, true, $reason, $dirty['dirty_at'] );
		}

		return $stored;
	}

	/**
	 * Clear the dirty flag.
	 *
	 * @param string $isp Target ISP key.
	 * @return bool True for supported ISP.
	 */
	public static function clear_dirty( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		delete_option( self::option_name( $isp, 'dirty' ) );
		self::update_meta_dirty_state( $isp, false, '', '' );

		return true;
	}

	/**
	 * Check whether the snapshot is marked dirty.
	 *
	 * @param string $isp Target ISP key.
	 * @return bool
	 */
	public static function is_dirty( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		$dirty = get_option( self::option_name( $isp, 'dirty' ), array() );
		if ( is_array( $dirty ) ) {
			return ! empty( $dirty['dirty'] );
		}

		return (bool) $dirty;
	}

	/**
	 * Acquire a short generation lock.
	 *
	 * @param string $isp Target ISP key.
	 * @return string|false Lock token, or false when unavailable.
	 */
	public static function acquire_lock( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		$lock_key = self::transient_name( $isp, 'lock' );
		if ( false !== get_transient( $lock_key ) ) {
			return false;
		}

		$token = self::build_lock_token();
		$lock  = array(
			'token'       => $token,
			'acquired_at' => self::now_gmt(),
		);

		if ( ! set_transient( $lock_key, $lock, self::LOCK_TTL ) ) {
			return false;
		}

		return $token;
	}

	/**
	 * Release a generation lock.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $token Lock token returned by acquire_lock().
	 * @return bool True when the matching lock was released.
	 */
	public static function release_lock( $isp, $token ) {
		$isp   = self::normalize_isp( $isp );
		$token = is_scalar( $token ) ? (string) $token : '';

		if ( ! self::is_cacheable_isp( $isp ) || '' === $token ) {
			return false;
		}

		$lock_key = self::transient_name( $isp, 'lock' );
		$lock     = get_transient( $lock_key );
		if ( ! is_array( $lock ) || empty( $lock['token'] ) || ! hash_equals( (string) $lock['token'], $token ) ) {
			return false;
		}

		delete_transient( $lock_key );
		return true;
	}

	/**
	 * Delete all snapshot cache state for a supported ISP.
	 *
	 * @param string $isp Target ISP key.
	 * @return bool True for supported ISP.
	 */
	public static function delete_cache( $isp ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		delete_option( self::option_name( $isp, 'xml' ) );
		delete_option( self::option_name( $isp, 'meta' ) );
		delete_option( self::option_name( $isp, 'dirty' ) );
		delete_transient( self::transient_name( $isp, 'lock' ) );

		return true;
	}

	/**
	 * Normalize an ISP key.
	 *
	 * @param mixed $isp Raw ISP value.
	 * @return string
	 */
	private static function normalize_isp( $isp ) {
		return sanitize_key( is_scalar( $isp ) ? (string) $isp : '' );
	}

	/**
	 * Normalize an ISP or explicit variant scope.
	 *
	 * @param mixed $scope Raw cache scope.
	 * @return string
	 */
	private static function normalize_scope( $scope ) {
		$scope = self::normalize_isp( $scope );
		return 'gnf' === $scope ? 'gnf_default' : $scope;
	}

	/**
	 * Get all supported cache scopes.
	 *
	 * @return string[]
	 */
	private static function cache_scopes() {
		return array( 'lnr', 'gnf_default', 'gnf_ggn', 'gnf_gnp', 'gnf_gst' );
	}

	/**
	 * Get the cache version for an ISP scope.
	 *
	 * @param string $isp Target ISP key.
	 * @return string
	 */
	private static function cache_version( $isp ) {
		return 0 === strpos( self::normalize_scope( $isp ), 'gnf_' ) ? self::GNF_VERSION : self::VERSION;
	}

	/**
	 * Build a cache option name.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $slot Cache slot.
	 * @return string
	 */
	private static function option_name( $isp, $slot ) {
		return sprintf(
			'cuerda_feed_cache_%s_%s_%s',
			self::normalize_scope( $isp ),
			sanitize_key( (string) $slot ),
			self::cache_version( $isp )
		);
	}

	/**
	 * Build a cache transient name.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $slot Cache slot.
	 * @return string
	 */
	private static function transient_name( $isp, $slot ) {
		return self::option_name( $isp, $slot );
	}

	/**
	 * Save an option without autoloading it.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value Option value.
	 * @return bool True when the value is stored or already current.
	 */
	private static function save_option_no_autoload( $option, $value ) {
		$existing = get_option( $option, null );
		if ( null === $existing && add_option( $option, $value, '', false ) ) {
			return true;
		}

		if ( update_option( $option, $value, false ) ) {
			return true;
		}

		return get_option( $option, null ) === $value;
	}

	/**
	 * Validate that the value looks like a final RSS/XML snapshot.
	 *
	 * @param mixed $xml Raw XML value.
	 * @return bool
	 */
	private static function is_valid_xml_snapshot( $xml ) {
		if ( ! is_string( $xml ) || '' === trim( $xml ) ) {
			return false;
		}

		return (bool) preg_match( '/<rss(?:\s|>)/i', $xml )
			&& (bool) preg_match( '/<\/rss>/i', $xml );
	}

	/**
	 * Build metadata for a saved snapshot.
	 *
	 * @param string $isp Target ISP key.
	 * @param string $xml XML snapshot.
	 * @param array  $meta Caller-provided metadata.
	 * @return array
	 */
	private static function build_snapshot_meta( $isp, $xml, array $meta ) {
		$previous = self::get_meta( $isp );
		$now      = self::now_gmt();

		$internal = array(
			'isp'            => self::normalize_isp( $isp ),
			'cache_key'      => self::option_name( $isp, 'xml' ),
			'version'        => self::cache_version( $isp ),
			'plugin_version' => defined( 'CUERDA_FEED_TOTAL_VERSION' ) ? CUERDA_FEED_TOTAL_VERSION : '',
			'created_at'     => isset( $previous['created_at'] ) ? (string) $previous['created_at'] : $now,
			'updated_at'     => $now,
			'xml_bytes'      => strlen( $xml ),
			'dirty'         => false,
			'dirty_reason'  => '',
			'dirty_at'      => '',
		);

		return array_merge( $meta, $internal );
	}

	/**
	 * Mirror dirty state into metadata when metadata already exists.
	 *
	 * @param string $isp Target ISP key.
	 * @param bool   $dirty Dirty flag.
	 * @param string $reason Dirty reason.
	 * @param string $dirty_at Dirty timestamp.
	 * @return void
	 */
	private static function update_meta_dirty_state( $isp, $dirty, $reason, $dirty_at ) {
		$meta = self::get_meta( $isp );
		if ( ! is_array( $meta ) || empty( $meta ) ) {
			return;
		}

		$meta['dirty']        = (bool) $dirty;
		$meta['dirty_reason'] = (string) $reason;
		$meta['dirty_at']     = (string) $dirty_at;

		self::save_option_no_autoload( self::option_name( $isp, 'meta' ), $meta );
	}

	/**
	 * Build a lock token.
	 *
	 * @return string
	 */
	private static function build_lock_token() {
		if ( function_exists( 'wp_generate_uuid4' ) ) {
			return wp_generate_uuid4();
		}

		return md5( uniqid( 'cuerda_feed_cache_', true ) );
	}

	/**
	 * Current GMT timestamp string.
	 *
	 * @return string
	 */
	private static function now_gmt() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
