<?php
/**
 * Persist post distribution choices and initialize newly inserted posts.
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Post control persistence shared by the editors and the REST API. */
final class Cuerda_Post_Ctrl_Storage {

	/**
	 * New posts observed in this request, never inferred from missing meta.
	 *
	 * @var array
	 */
	private static $new_posts = array();
	/**
	 * Actual inserts in progress, opened before WordPress writes meta_input.
	 * Zero is replaced with the new post ID by wp_insert_post.
	 *
	 * @var int[]
	 */
	private static $insert_scopes = array();
	/**
	 * Initial effective values for external meta changes during an insert.
	 *
	 * @var array
	 */
	private static $deferred_meta = array();
	/**
	 * Validated REST choices, keyed by request object identity.
	 *
	 * @var array
	 */
	private static $requests = array();
	/**
	 * Persistence errors returned at the REST response boundary.
	 *
	 * @var array
	 */
	private static $rest_errors = array();
	/**
	 * Newly inserted REST posts awaiting their final initialization result.
	 *
	 * @var array
	 */
	private static $rest_posts = array();
	/**
	 * Post IDs whose meta is being written as one operation.
	 *
	 * @var array
	 */
	private static $writing = array();
	/**
	 * Effective values before external metadata writes.
	 *
	 * @var array
	 */
	private static $before = array();
	/**
	 * Newly published posts awaiting initialization.
	 *
	 * @var array
	 */
	private static $publish = array();
	/**
	 * Whether the standard importer is running.
	 *
	 * @var bool
	 */
	private static $importing = false;
	/**
	 * Registered REST post types.
	 *
	 * @var array
	 */
	private static $rest_types = array();

	/** Register hooks independently of the editor panel's visibility. */
	public static function init() {
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'begin_insert_scope' ), PHP_INT_MAX, 2 );
		add_action( 'wp_insert_post', array( __CLASS__, 'capture_new_post' ), 1, 3 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'initialize_post' ), 10, 3 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'finish_insert_scope' ), PHP_INT_MAX, 3 );
		add_action( 'shutdown', array( __CLASS__, 'finish_abandoned_scopes' ), 0 );
		add_action( 'init', array( __CLASS__, 'register_rest_hooks' ), 100 );
		add_action( 'registered_post_type', array( __CLASS__, 'register_rest_hooks' ) );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'finish_rest' ), 10, 3 );
		add_action( 'import_start', array( __CLASS__, 'start_import' ) );
		add_action( 'import_end', array( __CLASS__, 'end_import' ) );
		foreach ( array( 'add', 'update', 'delete' ) as $operation ) {
			add_filter( $operation . '_post_metadata', array( __CLASS__, 'before_meta' ), 10, 5 );
		}
		foreach ( array( 'added', 'updated', 'deleted' ) as $operation ) {
			add_action( $operation . '_post_meta', array( __CLASS__, 'after_meta' ), 20, 4 );
		}
	}

	/** Mark the standard WXR import scope. */
	public static function start_import() {
		self::$importing = true;
	}

	/** End the import scope without initializing imported posts. */
	public static function end_import() {
		self::$importing = false;
	}

	/**
	 * Check whether initialization is disabled for an import.
	 *
	 * @return bool
	 */
	private static function is_importing() {
		return self::$importing || ( defined( 'WP_IMPORTING' ) && WP_IMPORTING );
	}

	/**
	 * Check the configured content post types.
	 *
	 * @param WP_Post $post Post object.
	 * @return bool
	 */
	private static function is_target( $post ) {
		return $post instanceof WP_Post && 'revision' !== $post->post_type
			&& in_array( $post->post_type, cuerda_get_total_post_types_option(), true );
	}

	/** Register REST hooks for configured, REST-capable post types. */
	public static function register_rest_hooks() {
		foreach ( cuerda_get_total_post_types_option() as $type ) {
			$object = get_post_type_object( $type );
			if ( ! $object || ! $object->show_in_rest || ! post_type_supports( $type, 'custom-fields' ) || isset( self::$rest_types[ $type ] ) ) {
				continue;
			}
			self::$rest_types[ $type ] = true;
			add_filter( 'rest_pre_insert_' . $type, array( __CLASS__, 'prepare_rest' ), 10, 2 );
			add_action( 'rest_after_insert_' . $type, array( __CLASS__, 'save_rest' ), 999, 3 );
		}
	}

	/**
	 * Validate before any post write and take ownership of only Cuerda's keys.
	 * Core continues to validate and save every unrelated meta field.
	 *
	 * @param stdClass|WP_Error $prepared Prepared post.
	 * @param WP_REST_Request   $request REST request.
	 * @return stdClass|WP_Error
	 */
	public static function prepare_rest( $prepared, $request ) {
		// An earlier failed dispatch must not leak choices to a reused request object.
		unset( self::$requests[ spl_object_id( $request ) ], self::$rest_errors[ spl_object_id( $request ) ] );
		if ( is_wp_error( $prepared ) || 1 !== (int) get_option( 'cuerda_total_post_ctrl', 0 ) ) {
			return $prepared;
		}
		$meta = $request->get_param( 'meta' );
		if ( ! is_array( $meta ) ) {
			return $prepared;
		}
		$raw   = json_decode( $request->get_body(), true );
		$raw   = isset( $raw['meta'] ) && is_array( $raw['meta'] ) ? $raw['meta'] : $meta;
		$flags = array();
		$skip  = ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || '1' === $request->get_header( 'X-Cuerda-Post-Ctrl-Preview' );
		foreach ( cuerda_get_enabled_isps() as $isp ) {
			$key = '_cuerda_post_exclude_' . $isp;
			if ( ! array_key_exists( $key, $meta ) ) {
				continue;
			}
			if ( ! array_key_exists( $key, $raw ) || ! is_bool( $raw[ $key ] ) ) {
				return new WP_Error( 'cuerda_invalid_post_control', __( 'Distribution choices must be true or false.', 'cuerda-feed-total' ), array( 'status' => 400 ) );
			}
			if ( ! $skip ) {
				if ( $request['id'] && ! current_user_can( 'edit_post_meta', (int) $request['id'], $key ) ) {
					return new WP_Error( 'rest_cannot_update', __( 'You cannot change this distribution choice.', 'cuerda-feed-total' ), array( 'status' => 403 ) );
				}
				$flags[ $isp ] = $raw[ $key ];
			}
			unset( $meta[ $key ] );
		}
		$request->set_param( 'meta', $meta );
		self::$requests[ spl_object_id( $request ) ] = $flags;
		return $prepared;
	}

	/**
	 * Persist only validated, explicitly supplied choices after core saving.
	 *
	 * @param WP_Post         $post Saved post.
	 * @param WP_REST_Request $request Request.
	 * @param bool            $creating Whether the post was inserted.
	 */
	public static function save_rest( $post, $request, $creating ) {
		$id    = spl_object_id( $request );
		$flags = self::$requests[ $id ] ?? array();
		unset( self::$requests[ $id ] );
		if ( ! self::is_target( $post ) ) {
			return;
		}
		// Creation has a real post ID now, so respect per-post meta capabilities too.
		foreach ( $flags as $isp => $excluded ) {
			if ( ! current_user_can( 'edit_post_meta', $post->ID, '_cuerda_post_exclude_' . $isp ) ) {
				self::$rest_errors[ $id ] = new WP_Error( 'rest_cannot_update', __( 'You cannot change this distribution choice.', 'cuerda-feed-total' ), array( 'status' => 403 ) );
				unset( self::$new_posts[ $post->ID ], self::$publish[ $post->ID ] );
				return;
			}
		}
		if ( $creating && isset( self::$new_posts[ $post->ID ] ) ) {
			self::$rest_posts[ $post->ID ] = $id;
			self::$new_posts[ $post->ID ] = array_replace( self::$new_posts[ $post->ID ], $flags );
			return; // Initial choices and defaults are committed together.
		}
		if ( ! self::write( $post->ID, $flags ) ) {
			self::$rest_errors[ $id ] = self::save_error();
		}
	}

	/**
	 * Return persistence failures instead of reporting a successful REST save.
	 *
	 * @param mixed           $response Controller result.
	 * @param array           $handler REST handler.
	 * @param WP_REST_Request $request Request.
	 * @return mixed
	 */
	public static function finish_rest( $response, $handler, $request ) {
		$id = spl_object_id( $request );
		if ( isset( self::$rest_errors[ $id ] ) ) {
			$response = self::$rest_errors[ $id ];
		}
		unset( self::$requests[ $id ], self::$rest_errors[ $id ] );
		foreach ( self::$rest_posts as $post_id => $request_id ) {
			if ( $id === $request_id ) {
				unset( self::$rest_posts[ $post_id ] );
			}
		}
		return $response;
	}

	/**
	 * Build the shared persistence error.
	 *
	 * @return WP_Error
	 */
	private static function save_error() {
		return new WP_Error( 'cuerda_post_control_save_failed', __( 'The distribution choices could not be saved.', 'cuerda-feed-total' ), array( 'status' => 500 ) );
	}

	/**
	 * Begin a real insert path before core saves meta_input. WordPress 5.8 does
	 * not pass the later-added $update argument to this filter.
	 *
	 * @param array $data Prepared post data.
	 * @param array $postarr Sanitized post arguments.
	 * @return array Unmodified post data.
	 */
	public static function begin_insert_scope( $data, $postarr ) {
		if ( empty( $postarr['ID'] ) && isset( $data['post_type'] )
			&& 'revision' !== $data['post_type']
			&& in_array( $data['post_type'], cuerda_get_total_post_types_option(), true ) ) {
			self::$insert_scopes[] = 0;
		}
		return $data;
	}

	/** Flush net changes made to existing posts during a nested insert. */
	private static function flush_deferred_meta() {
		$deferred            = self::$deferred_meta;
		self::$deferred_meta = array();
		foreach ( $deferred as $post_id => $keys ) {
			foreach ( $keys as $key => $old ) {
				$new = '1' === (string) get_post_meta( $post_id, $key, true );
				if ( $old !== $new ) {
					self::notify( $post_id, substr( $key, strlen( '_cuerda_post_exclude_' ) ), $new );
				}
			}
		}
	}

	/**
	 * Close the actual insert after defaults and other after-insert callbacks.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post Created post.
	 * @param bool    $update Whether this was an update.
	 */
	public static function finish_insert_scope( $post_id, $post, $update ) {
		if ( $update ) {
			return;
		}
		$position = array_search( (int) $post_id, self::$insert_scopes, true );
		if ( false !== $position ) {
			unset( self::$deferred_meta[ $post_id ], self::$insert_scopes[ $position ] );
			self::$insert_scopes = array_values( self::$insert_scopes );
			if ( empty( self::$insert_scopes ) ) {
				self::flush_deferred_meta();
			}
		}
		if ( '1' === get_post_meta( $post_id, '_cuerda_post_ctrl_initialized', true ) && isset( self::$publish[ $post_id ] ) ) {
			unset( self::$publish[ $post_id ] );
			if ( 'publish' === $post->post_status && ! cuerda_is_post_excluded_for_isp( $post_id, 'ynf' ) ) {
				Cuerda_YNF_Publisher::maybe_handle_transition( 'publish', 'auto-draft', $post );
			}
		}
	}

	/** Release any scope abandoned by a failed insert or a caller omitting after hooks. */
	public static function finish_abandoned_scopes() {
		foreach ( self::$insert_scopes as $post_id ) {
			unset( self::$deferred_meta[ $post_id ] );
		}
		self::$insert_scopes = array();
		self::flush_deferred_meta();
	}

	/**
	 * Snapshot defaults only for an actual INSERT, including a new auto-draft.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post Post.
	 * @param bool    $update Whether this is an update.
	 */
	public static function capture_new_post( $post_id, $post, $update ) {
		if ( ! $update && self::is_target( $post ) ) {
			for ( $index = count( self::$insert_scopes ) - 1; $index >= 0; --$index ) {
				if ( 0 === self::$insert_scopes[ $index ] ) {
					self::$insert_scopes[ $index ] = (int) $post_id;
					break;
				}
			}
		}
		if ( $update || ! self::is_target( $post ) || self::is_importing()
			|| wp_is_post_autosave( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			return;
		}
		$flags = array();
		foreach ( cuerda_get_enabled_isps() as $isp ) {
			$key           = '_cuerda_post_exclude_' . $isp;
			$flags[ $isp ] = metadata_exists( 'post', $post_id, $key )
				? '1' === (string) get_post_meta( $post_id, $key, true )
				: '1' === get_option( 'cuerda_' . $isp . '_post_exclude_default', '0' );
		}
		self::$new_posts[ $post_id ] = $flags;
	}

	/**
	 * Commit defaults after REST/meta_input values have been accounted for.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post Post.
	 * @param bool    $update Whether this is an update.
	 */
	public static function initialize_post( $post_id, $post, $update ) {
		if ( $update || ! array_key_exists( $post_id, self::$new_posts ) ) {
			return;
		}
		$flags = self::$new_posts[ $post_id ];
		unset( self::$new_posts[ $post_id ] );
		if ( '1' !== get_post_meta( $post_id, '_cuerda_post_ctrl_initialized', true ) ) {
			if ( ! self::write( $post_id, $flags, false ) ) {
				if ( isset( self::$rest_posts[ $post_id ] ) ) {
					self::$rest_errors[ self::$rest_posts[ $post_id ] ] = self::save_error();
				}
				return; // Do not mark a partially failed initialization as complete.
			}
			update_post_meta( $post_id, '_cuerda_post_ctrl_initialized', '1' );
		}
		if ( '1' !== get_post_meta( $post_id, '_cuerda_post_ctrl_initialized', true ) && isset( self::$rest_posts[ $post_id ] ) ) {
			self::$rest_errors[ self::$rest_posts[ $post_id ] ] = self::save_error();
		}
	}

	/**
	 * Defer only the new -> publish event, never an existing unmarked post.
	 *
	 * @param WP_Post $post Post.
	 * @return bool Whether publishing was deferred.
	 */
	public static function defer_new_publish( $post ) {
		if ( ! self::is_target( $post ) || self::is_importing() ) {
			return false;
		}
		self::$publish[ $post->ID ] = true;
		return true;
	}

	/**
	 * Persist an entire set before dispatching any effective changes.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $flags ISP => boolean choices.
	 * @param bool  $notify Whether these are user changes rather than initialization.
	 * @return bool Whether every value was persisted.
	 */
	public static function write( $post_id, array $flags, $notify = true ) {
		$changes                   = array();
		$success                   = true;
		self::$writing[ $post_id ] = true;
		try {
			foreach ( $flags as $isp => $excluded ) {
				$key = '_cuerda_post_exclude_' . $isp;
				$old = '1' === (string) get_post_meta( $post_id, $key, true );
				if ( $excluded ) {
					update_post_meta( $post_id, $key, '1' );
				} elseif ( metadata_exists( 'post', $post_id, $key ) ) {
					delete_post_meta( $post_id, $key );
				}
				$new = '1' === (string) get_post_meta( $post_id, $key, true );
				if ( $new !== $excluded || ( ! $excluded && metadata_exists( 'post', $post_id, $key ) ) ) {
					$success = false;
				}
				if ( $old !== $new ) {
					$changes[ $isp ] = $new;
				}
			}
		} finally {
			unset( self::$writing[ $post_id ] );
		}
		if ( $notify ) {
			foreach ( $changes as $isp => $excluded ) {
				self::notify( $post_id, $isp, $excluded );
			}
		}
		return $success;
	}

	/**
	 * Notify consumers once, with final meta and intact publisher history.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $isp ISP slug.
	 * @param bool   $excluded Effective exclusion.
	 */
	private static function notify( $post_id, $isp, $excluded ) {
		cuerda_mark_revision_status_for_post_ctrl( $post_id, $isp, $excluded );
		if ( 'ynf' === $isp ) {
			Cuerda_YNF_Publisher::unschedule_debounced( $post_id );
			do_action( 'cuerda_ynf_run_on_exclude_toggle', $post_id );
		}
	}

	/**
	 * Remember the effective state for direct CLI/metadata API changes.
	 *
	 * @param mixed  $check Metadata short circuit.
	 * @param int    $post_id Post ID.
	 * @param string $key Meta key.
	 * @param mixed  $value Incoming value.
	 * @param mixed  $previous Previous value or operation flag.
	 * @return mixed Unmodified short circuit value.
	 */
	public static function before_meta( $check, $post_id, $key, $value, $previous = null ) {
		if ( 0 === strpos( $key, '_cuerda_post_exclude_' ) && ! isset( self::$writing[ $post_id ] ) ) {
			self::$before[ $post_id ][ $key ] = '1' === (string) get_post_meta( $post_id, $key, true );
		}
		return $check;
	}

	/**
	 * Dispatch direct meta changes only when the effective boolean changed.
	 *
	 * @param mixed  $meta_id Meta ID or IDs.
	 * @param int    $post_id Post ID.
	 * @param string $key Meta key.
	 * @param mixed  $value Stored or removed value.
	 */
	public static function after_meta( $meta_id, $post_id, $key, $value ) {
		if ( isset( self::$writing[ $post_id ] ) || ! isset( self::$before[ $post_id ] ) || ! array_key_exists( $key, self::$before[ $post_id ] ) ) {
			return;
		}
		$old = self::$before[ $post_id ][ $key ];
		unset( self::$before[ $post_id ][ $key ] );
		$new = '1' === (string) get_post_meta( $post_id, $key, true );
		$isp = substr( $key, strlen( '_cuerda_post_exclude_' ) );
		if ( $old !== $new && self::is_target( get_post( $post_id ) ) && isset( cuerda_get_distribution_options()[ $isp ] )
			&& ! ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
			if ( ! empty( self::$insert_scopes ) ) {
				if ( isset( self::$new_posts[ $post_id ] ) && array_key_exists( $isp, self::$new_posts[ $post_id ] ) ) {
					self::$new_posts[ $post_id ][ $isp ] = $new;
				}
				if ( ! isset( self::$deferred_meta[ $post_id ] ) || ! array_key_exists( $key, self::$deferred_meta[ $post_id ] ) ) {
					self::$deferred_meta[ $post_id ][ $key ] = $old;
				}
			} else {
				self::notify( $post_id, $isp, $new );
			}
		}
	}
}

Cuerda_Post_Ctrl_Storage::init();
