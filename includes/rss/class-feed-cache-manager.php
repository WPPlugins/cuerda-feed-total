<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages final XML snapshot cache for feed output.
 */
class Cuerda_Feed_Cache_Manager {

	/**
	 * Cache option version suffix.
	 *
	 * @var string
	 */
	private const VERSION = 'v3';

	/**
	 * GNF cache option version suffix.
	 *
	 * @var string
	 */
	private const GNF_VERSION = 'v5';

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

	private const GENERATION_KEY = 'cuerda_feed_cache_generation_v1';

	/**
	 * Read the site generation directly, independent of persistent object caches.
	 *
	 * @return string|null Active generation, or null on storage failure.
	 */
	public static function generation() {
		$current = self::read_generation();
		if ( null === $current && self::write_generation( false ) ) {
			$current = self::read_generation();
		}
		return $current;
	}

	/**
	 * Atomically replace the site's generation.
	 *
	 * @return bool
	 */
	public static function invalidate_generation() {
		return self::write_generation( true );
	}

	/**
	 * Read the generation without creating a row.
	 *
	 * @return string|null
	 */
	public static function read_generation() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The Options API can return a prior generation from object cache.
		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::GENERATION_KEY ) );
	}

	/**
	 * Initialise or atomically replace the generation row.
	 *
	 * @param bool $replace When false, retain a row created by a concurrent reader.
	 * @return bool
	 */
	private static function write_generation( $replace ) {
		global $wpdb;
		$token = wp_generate_uuid4();
		if ( $replace ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic upsert on the generation row.
			return false !== $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = %s", self::GENERATION_KEY, $token, $token ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Initialise without replacing a concurrent invalidation.
		return false !== $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::GENERATION_KEY, $token ) );
	}

	/**
	 * Get a current, clean XML snapshot.
	 *
	 * @param string      $isp Cache scope.
	 * @param string|null $generation Request generation, or null to read it.
	 * @return string|false
	 */
	public static function get_snapshot( $isp, $generation = null ) {
		return self::is_dirty( $isp ) ? false : self::get_stale_snapshot( $isp, $generation );
	}

	/**
	 * Read a snapshot even when marked dirty, provided its generation is current.
	 *
	 * @param string      $isp Cache scope.
	 * @param string|null $generation Request generation, or null to read it.
	 * @return string|false
	 */
	public static function get_stale_snapshot( $isp, $generation = null ) {
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}
		$generation = $generation ?? self::generation();
		$snapshot   = get_option( self::option_name( $isp, 'xml' ), false );
		if ( null === $generation || ! is_array( $snapshot ) || ( $snapshot['generation'] ?? null ) !== $generation || ! self::is_valid_xml_snapshot( $snapshot['xml'] ?? null ) ) {
			return false;
		}
		return self::read_generation() === $generation ? $snapshot['xml'] : false;
	}

	/**
	 * Store the XML and its generation together, conditional on the current generation.
	 *
	 * @param string $isp Cache scope.
	 * @param string $xml Final RSS XML.
	 * @param string $generation Generation captured before rendering.
	 * @param string $lease Lease held by this generator.
	 * @return bool
	 */
	public static function save_snapshot( $isp, $xml, $generation, $lease ) {
		global $wpdb;
		if ( ! self::is_cacheable_isp( $isp ) || ! is_string( $generation ) || ! is_string( $lease ) || '' === $lease || ! self::is_valid_xml_snapshot( $xml ) ) {
			return false;
		}
		$key     = self::option_name( $isp, 'xml' );
		$payload = maybe_serialize(
			array(
				'generation' => $generation,
				'xml'        => $xml,
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The generation predicate and snapshot write belong to the same SQL statement.
		$written = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload)
				SELECT %s, %s, 'no' FROM {$wpdb->options}
				WHERE option_name = %s AND option_value = %s
				AND EXISTS (SELECT 1 FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s)
				ON DUPLICATE KEY UPDATE option_value = %s",
				$key,
				$payload,
				self::GENERATION_KEY,
				$generation,
				self::option_name( $isp, 'lock' ),
				$lease,
				$payload
			)
		);
		if ( false === $written || self::read_generation() !== $generation || ! self::owns_lock( $isp, $lease ) ) {
			return false;
		}

		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		self::save_option_no_autoload( self::option_name( $isp, 'meta' ), self::build_snapshot_meta( $isp, $xml, array() ) );
		self::clear_dirty( $isp );
		return self::read_generation() === $generation;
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
	 * @param bool   $invalidate Whether to invalidate the site generation in addition to marking dirty.
	 * @return bool True when the dirty flag was stored.
	 */
	public static function mark_dirty( $isp, $reason = '', $invalidate = true ) {
		$isp = self::normalize_isp( $isp );
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		if ( $invalidate && ! self::invalidate_generation() ) {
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
		global $wpdb;
		if ( ! self::is_cacheable_isp( $isp ) ) {
			return false;
		}

		$now   = time();
		$token = ( $now + self::LOCK_TTL ) . ':' . wp_generate_uuid4();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Concurrent generators must claim the lease atomically.
		$acquired = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')
				ON DUPLICATE KEY UPDATE option_value = IF(CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) <= %d, %s, option_value)",
				self::option_name( $isp, 'lock' ),
				$token,
				$now,
				$token
			)
		);

		return $acquired && self::owns_lock( $isp, $token ) ? $token : false;
	}

	/**
	 * Check lease ownership without cached option reads.
	 *
	 * @param string $isp Cache scope.
	 * @param string $token Lease token.
	 * @return bool
	 */
	private static function owns_lock( $isp, $token ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Check the authoritative lease row.
		return $token === $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::option_name( $isp, 'lock' ) ) );
	}

	/**
	 * Release the lease only if this generator still owns it.
	 *
	 * @param string $isp Cache scope.
	 * @param string $token Lease token returned by acquire_lock().
	 * @return bool
	 */
	public static function release_lock( $isp, $token ) {
		global $wpdb;
		if ( ! self::is_cacheable_isp( $isp ) || ! is_string( $token ) || '' === $token ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A generator must not delete a replacement lease.
		return 1 === $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::option_name( $isp, 'lock' ), $token )
		);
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

		if ( ! self::invalidate_generation() ) {
			return false;
		}

		delete_option( self::option_name( $isp, 'xml' ) );
		delete_option( self::option_name( $isp, 'meta' ) );
		delete_option( self::option_name( $isp, 'dirty' ) );
		delete_option( self::option_name( $isp, 'lock' ) );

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
	 * Current GMT timestamp string.
	 *
	 * @return string
	 */
	private static function now_gmt() {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
