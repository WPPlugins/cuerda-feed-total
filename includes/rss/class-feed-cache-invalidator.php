<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers initial dirty hooks for the feed snapshot cache.
 */
final class Cuerda_Feed_Cache_Invalidator {

	/**
	 * Whether hooks have already been registered.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Register dirty hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}
		self::$initialized = true;

		add_action( 'pre_post_update', array( __CLASS__, 'before_post_update' ), 10, 2 );
		add_action( 'post_updated', array( __CLASS__, 'after_post_update' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_before_delete_post' ), 10, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition_post_status' ), 20, 3 );
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 30, 3 );
		add_action( 'trashed_post', array( __CLASS__, 'on_trashed_post' ), 10, 1 );
		add_action( 'untrashed_post', array( __CLASS__, 'on_untrashed_post' ), 10, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_before_delete_post' ), 10, 2 );

		add_action( 'added_post_meta', array( __CLASS__, 'on_added_post_meta' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_updated_post_meta' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_deleted_post_meta' ), 10, 4 );

		add_action( 'set_object_terms', array( __CLASS__, 'on_set_object_terms' ), 10, 6 );

		add_action( 'updated_option', array( __CLASS__, 'on_updated_option' ), 10, 3 );
		add_action( 'added_option', array( __CLASS__, 'on_added_option' ), 10, 2 );
		add_action( 'deleted_option', array( __CLASS__, 'on_deleted_option' ), 10, 1 );
	}

	/**
	 * Invalidate before a change to a post's public eligibility.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data New post data.
	 * @return void
	 */
	public static function before_post_update( $post_id, $data ) {
		$before = get_post( $post_id );
		if ( self::is_target_post( $before ) && self::visibility_changed( $before, $data ) ) {
			self::mark_all_dirty( 'pre_post_update' );
		}
	}

	/**
	 * Invalidate after a visibility change, including departure from a feed post type.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $after Updated post.
	 * @param WP_Post $before Previous post.
	 * @return void
	 */
	public static function after_post_update( $post_id, $after, $before ) {
		if ( ( self::is_target_post( $before ) || self::is_target_post( $after ) ) && self::visibility_changed( $before, $after->to_array() ) ) {
			self::mark_all_dirty( 'post_updated' );
		}
	}

	/**
	 * Identify updates that can revoke public visibility.
	 *
	 * @param WP_Post $before Previous values.
	 * @param array   $data Updated values.
	 * @return bool
	 */
	private static function visibility_changed( $before, $data ) {
		foreach ( array( 'post_status', 'post_type', 'post_date', 'post_date_gmt', 'post_password' ) as $field ) {
			if ( isset( $data[ $field ] ) && $data[ $field ] !== $before->$field ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Mark the LNR feed cache dirty after relevant status transitions.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post Post object.
	 * @return void
	 */
	public static function on_transition_post_status( $new_status, $old_status, $post ) {
		if ( ! ( $post instanceof WP_Post ) || (string) $new_status === (string) $old_status ) {
			return;
		}
		if ( ! self::is_target_post( $post ) ) {
			return;
		}
		if ( ! self::is_relevant_status( $new_status ) && ! self::is_relevant_status( $old_status ) ) {
			return;
		}

		self::mark_all_dirty( 'transition_post_status:' . sanitize_key( (string) $post->post_type ) );
	}

	/**
	 * Mark the LNR feed cache dirty after saving a relevant post.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post Post object.
	 * @param bool    $update Whether this is an existing post update.
	 * @return void
	 */
	public static function on_save_post( $post_id, $post, $update ) {
		unset( $update );

		if ( (int) $post_id <= 0 ) {
			return;
		}
		if ( ! ( $post instanceof WP_Post ) ) {
			$post = get_post( (int) $post_id );
		}
		if ( ! self::is_target_post( $post ) ) {
			return;
		}

		self::mark_all_dirty( 'save_post:' . sanitize_key( (string) $post->post_type ) );
	}

	/**
	 * Mark the LNR feed cache dirty when a post is moved to trash.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_trashed_post( $post_id ) {
		self::mark_dirty_for_post_id( $post_id, 'trashed_post' );
	}

	/**
	 * Mark the LNR feed cache dirty when a post is restored from trash.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function on_untrashed_post( $post_id ) {
		self::mark_dirty_for_post_id( $post_id, 'untrashed_post' );
	}

	/**
	 * Mark the LNR feed cache dirty before a post is permanently deleted.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post Post object when available.
	 * @return void
	 */
	public static function on_before_delete_post( $post_id, $post = null ) {
		if ( ! ( $post instanceof WP_Post ) ) {
			$post = get_post( (int) $post_id );
		}
		if ( ! self::is_target_post( $post ) ) {
			return;
		}

		self::mark_all_dirty( 'before_delete_post:' . sanitize_key( (string) $post->post_type ) );
	}

	/**
	 * Mark the LNR feed cache dirty when relevant post meta is added.
	 *
	 * @param int    $meta_id Meta row ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $_meta_value Meta value.
	 * @return void
	 */
	public static function on_added_post_meta( $meta_id, $object_id, $meta_key, $_meta_value ) {
		unset( $meta_id, $_meta_value );
		self::mark_dirty_for_post_meta( $object_id, $meta_key, 'added_post_meta' );
	}

	/**
	 * Mark the LNR feed cache dirty when relevant post meta is updated.
	 *
	 * @param int    $meta_id Meta row ID.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $_meta_value Meta value.
	 * @return void
	 */
	public static function on_updated_post_meta( $meta_id, $object_id, $meta_key, $_meta_value ) {
		unset( $meta_id, $_meta_value );
		self::mark_dirty_for_post_meta( $object_id, $meta_key, 'updated_post_meta' );
	}

	/**
	 * Mark the LNR feed cache dirty when relevant post meta is deleted.
	 *
	 * @param int[]  $meta_ids Deleted meta row IDs.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $_meta_value Deleted meta value.
	 * @return void
	 */
	public static function on_deleted_post_meta( $meta_ids, $object_id, $meta_key, $_meta_value ) {
		unset( $meta_ids, $_meta_value );
		self::mark_dirty_for_post_meta( $object_id, $meta_key, 'deleted_post_meta' );
	}

	/**
	 * Mark the LNR feed cache dirty when relevant term relationships change.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $terms Term IDs, names, or slugs.
	 * @param array  $tt_ids Term taxonomy IDs.
	 * @param string $taxonomy Taxonomy slug.
	 * @param bool   $append Whether terms are appended.
	 * @param array  $old_tt_ids Old term taxonomy IDs.
	 * @return void
	 */
	public static function on_set_object_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ) {
		unset( $terms, $tt_ids, $append, $old_tt_ids );
		self::mark_dirty_for_object_terms( $object_id, $taxonomy, 'set_object_terms' );
	}

	/**
	 * Mark the LNR feed cache dirty when a relevant option is updated.
	 *
	 * @param string $option Option name.
	 * @param mixed  $old_value Previous option value.
	 * @param mixed  $new_value New option value.
	 * @return void
	 */
	public static function on_updated_option( $option, $old_value, $new_value ) {
		unset( $old_value, $new_value );
		self::mark_dirty_for_option( $option, 'updated_option' );
	}

	/**
	 * Mark the LNR feed cache dirty when a relevant option is added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value Option value.
	 * @return void
	 */
	public static function on_added_option( $option, $value ) {
		unset( $value );
		self::mark_dirty_for_option( $option, 'added_option' );
	}

	/**
	 * Mark the LNR feed cache dirty when a relevant option is deleted.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public static function on_deleted_option( $option ) {
		self::mark_dirty_for_option( $option, 'deleted_option' );
	}

	/**
	 * Mark dirty for a post ID and hook name.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $hook_name Hook name.
	 * @return void
	 */
	private static function mark_dirty_for_post_id( $post_id, $hook_name ) {
		$post = get_post( (int) $post_id );
		if ( ! self::is_target_post( $post ) ) {
			return;
		}

		self::mark_all_dirty( sanitize_key( (string) $hook_name ) . ':' . sanitize_key( (string) $post->post_type ) );
	}

	/**
	 * Mark dirty for a relevant post meta key.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $meta_key Meta key.
	 * @param string $hook_name Hook name.
	 * @return void
	 */
	private static function mark_dirty_for_post_meta( $post_id, $meta_key, $hook_name ) {
		$post_id  = (int) $post_id;
		$meta_key = is_scalar( $meta_key ) ? trim( (string) $meta_key ) : '';
		if ( $post_id <= 0 || '' === $meta_key ) {
			return;
		}
		if ( self::is_excluded_meta_key( $meta_key ) ) {
			return;
		}
		$post = get_post( $post_id );
		if ( ! self::is_target_post( $post ) ) {
			return;
		}

		$reason = sanitize_key( (string) $hook_name ) . ':' . sanitize_key( $meta_key );
		if ( self::uses_theme_content_template( 'lnr' ) || self::is_relevant_meta_key( $meta_key, 'lnr' ) ) {
			self::mark_lnr_dirty( $reason );
		}
		if ( self::uses_theme_content_template( 'gnf' ) || self::is_relevant_meta_key( $meta_key, 'gnf' ) ) {
			self::mark_gnf_dirty( $reason );
		}
	}

	/**
	 * Mark dirty for relevant term relationship changes.
	 *
	 * @param int    $object_id Object ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @param string $hook_name Hook name.
	 * @return void
	 */
	private static function mark_dirty_for_object_terms( $object_id, $taxonomy, $hook_name ) {
		$object_id = (int) $object_id;
		$taxonomy  = sanitize_key( (string) $taxonomy );
		if ( $object_id <= 0 || '' === $taxonomy ) {
			return;
		}
		$post = get_post( $object_id );
		if ( ! self::is_target_post( $post ) ) {
			return;
		}

		$reason = sanitize_key( (string) $hook_name ) . ':' . $taxonomy;
		if ( self::uses_theme_content_template( 'lnr' ) || self::is_relevant_taxonomy( $taxonomy ) ) {
			self::mark_lnr_dirty( $reason );
		}
		if ( self::uses_theme_content_template( 'gnf' ) || self::is_relevant_taxonomy( $taxonomy ) ) {
			self::mark_gnf_dirty( $reason );
		}
	}

	/**
	 * Mark dirty for a relevant option name.
	 *
	 * @param string $option Option name.
	 * @param string $hook_name Hook name.
	 * @return void
	 */
	private static function mark_dirty_for_option( $option, $hook_name ) {
		$option = sanitize_key( (string) $option );
		$reason = sanitize_key( (string) $hook_name ) . ':' . $option;
		if ( 'cuerda_total_last_delta_run_ts' === $option ) {
			// Feed generation writes this internal cursor. It does not change post visibility.
			return;
		}
		if ( 0 === strpos( $option, 'cuerda_total_' ) || in_array( $option, array( 'timezone_string', 'gmt_offset' ), true ) ) {
			self::mark_all_dirty( $reason );
		} elseif ( 0 === strpos( $option, 'cuerda_lnr_' ) ) {
			self::mark_lnr_dirty( $reason );
		} elseif ( 0 === strpos( $option, 'cuerda_gnf_' ) ) {
			self::mark_gnf_dirty( $reason );
		}
	}

	/**
	 * Check whether the post can affect the LNR feed.
	 *
	 * @param mixed $post Post object.
	 * @return bool
	 */
	private static function is_target_post( $post ) {
		if ( ! ( $post instanceof WP_Post ) ) {
			return false;
		}

		$post_id = (int) $post->ID;
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return false;
		}

		return in_array( sanitize_key( (string) $post->post_type ), self::target_post_types(), true );
	}

	/**
	 * Get target post types from the total feed option.
	 *
	 * @return string[]
	 */
	private static function target_post_types() {
		if ( function_exists( 'cuerda_get_total_post_types_option' ) ) {
			$raw = cuerda_get_total_post_types_option();
		} else {
			$raw = get_option( 'cuerda_total_post_type', 'post' );
			$raw = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		}

		$post_types = array_values(
			array_filter(
				array_map(
					static function ( $post_type ) {
						return sanitize_key( (string) $post_type );
					},
					(array) $raw
				)
			)
		);

		return ! empty( $post_types ) ? $post_types : array( 'post' );
	}

	/**
	 * Check whether the status can affect feed output or delete items.
	 *
	 * @param string $status Post status.
	 * @return bool
	 */
	private static function is_relevant_status( $status ) {
		return in_array(
			sanitize_key( (string) $status ),
			array( 'publish', 'draft', 'private', 'trash', 'future', 'pending' ),
			true
		);
	}

	/**
	 * Check whether a taxonomy can affect LNR related links.
	 *
	 * @param string $taxonomy Taxonomy slug.
	 * @return bool
	 */
	private static function is_relevant_taxonomy( $taxonomy ) {
		return in_array( sanitize_key( (string) $taxonomy ), self::relevant_taxonomies(), true );
	}

	/**
	 * Get taxonomy slugs that can affect LNR feed output.
	 *
	 * @return string[]
	 */
	private static function relevant_taxonomies() {
		return array(
			'category',
			'post_tag',
		);
	}

	/**
	 * Check whether a meta key must never dirty the feed cache.
	 *
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	private static function is_excluded_meta_key( $meta_key ) {
		return in_array(
			(string) $meta_key,
			array( 'cuerda_revision_status', '_cuerda_revision_status', '_edit_lock', '_edit_last' ),
			true
		);
	}

	/**
	 * Check whether an ISP uses the theme content template.
	 *
	 * @param string $isp Target ISP key.
	 * @return bool
	 */
	private static function uses_theme_content_template( $isp ) {
		$isp   = sanitize_key( (string) $isp );
		$value = get_option( 'cuerda_' . $isp . '_content_source', 'post_content' );
		if ( function_exists( 'cuerda_sanitize_content_source' ) ) {
			$value = cuerda_sanitize_content_source( $value );
		}

		return 'theme_template' === $value;
	}

	/**
	 * Check whether a meta key is known to affect an ISP feed output.
	 *
	 * @param string $meta_key Meta key.
	 * @param string $isp Target ISP key.
	 * @return bool
	 */
	private static function is_relevant_meta_key( $meta_key, $isp ) {
		return in_array( (string) $meta_key, self::relevant_meta_keys( $isp ), true );
	}

	/**
	 * Get the whitelisted post meta keys that can affect an ISP feed.
	 *
	 * @param string $isp Target ISP key.
	 * @return string[]
	 */
	private static function relevant_meta_keys( $isp ) {
		$isp  = sanitize_key( (string) $isp );
		$keys = array(
			'_thumbnail_id',
			'_cuerda_post_exclude_' . $isp,
		);

		foreach ( self::configured_meta_key_options( $isp ) as $option_name ) {
			$value = get_option( $option_name, '' );
			if ( is_array( $value ) ) {
				$value = reset( $value );
			}
			if ( is_scalar( $value ) ) {
				$value = trim( (string) $value );
				if ( '' !== $value && ! self::is_excluded_meta_key( $value ) ) {
					$keys[] = $value;
				}
			}
		}

		return array_values( array_unique( $keys ) );
	}

	/**
	 * Get option names whose values are post meta keys used by an ISP output.
	 *
	 * @param string $isp Target ISP key.
	 * @return string[]
	 */
	private static function configured_meta_key_options( $isp ) {
		$isp = sanitize_key( (string) $isp );
		return array(
			'cuerda_total_cf_youtube',
			'cuerda_' . $isp . '_cf_tailoutput',
			'cuerda_' . $isp . '_cf_creator',
			'cuerda_' . $isp . '_cf_creator_url',
		);
	}

	/**
	 * Mark both cacheable feeds dirty.
	 *
	 * @param string $reason Dirty reason.
	 * @return void
	 */
	private static function mark_all_dirty( $reason ) {
		self::load_cache_manager();
		if ( class_exists( 'Cuerda_Feed_Cache_Manager' ) && Cuerda_Feed_Cache_Manager::invalidate_generation() ) {
			self::mark_lnr_dirty( $reason, false );
			self::mark_gnf_dirty( $reason, false );
		}
	}

	/**
	 * Mark the LNR feed cache dirty.
	 *
	 * @param string $reason Dirty reason.
	 * @param bool   $invalidate Whether to advance the site generation.
	 * @return void
	 */
	private static function mark_lnr_dirty( $reason, $invalidate = true ) {
		self::load_cache_manager();
		if ( class_exists( 'Cuerda_Feed_Cache_Manager' ) ) {
			Cuerda_Feed_Cache_Manager::mark_dirty( 'lnr', $reason, $invalidate );
		}
	}

	/**
	 * Mark every GNF variant dirty.
	 *
	 * @param string $reason Dirty reason.
	 * @param bool   $invalidate Whether to advance the site generation.
	 * @return void
	 */
	private static function mark_gnf_dirty( $reason, $invalidate = true ) {
		self::load_cache_manager();
		if ( ! class_exists( 'Cuerda_Feed_Cache_Manager' ) ) {
			return;
		}

		if ( $invalidate && ! Cuerda_Feed_Cache_Manager::invalidate_generation() ) {
			return;
		}

		foreach ( array( 'default', 'ggn', 'gnp', 'gst' ) as $variant ) {
			$scope = Cuerda_Feed_Cache_Manager::get_cache_scope( 'gnf', $variant );
			Cuerda_Feed_Cache_Manager::mark_dirty( $scope, $reason, false );
		}
	}

	/** Load the cache manager when needed. */
	private static function load_cache_manager() {
		if ( ! class_exists( 'Cuerda_Feed_Cache_Manager' ) ) {
			$file = __DIR__ . '/class-feed-cache-manager.php';
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	}
}

Cuerda_Feed_Cache_Invalidator::init();
