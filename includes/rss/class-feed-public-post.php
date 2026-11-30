<?php
/**
 * Public visibility checks for feed article selection.
 *
 * @package Cuerda_Feed_Total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Recheck authoritative post visibility at the rendering boundary. */
final class Cuerda_Feed_Public_Post {

	private const NONPUBLIC_STATUSES = array( 'draft', 'private', 'future', 'pending', 'auto-draft', 'trash', 'inherit' );

	/**
	 * Keep only post types that can appear on the public site.
	 *
	 * @param string[] $types Configured post types.
	 * @return string[]
	 */
	public static function types( array $types ) {
		return array_values( array_filter( $types, 'is_post_type_viewable' ) );
	}

	/**
	 * Keep only explicitly configured public statuses.
	 *
	 * @param string[] $statuses Configured post statuses.
	 * @return string[]
	 */
	public static function statuses( array $statuses ) {
		return array_values( array_filter( array_diff( $statuses, self::NONPUBLIC_STATUSES ), 'is_post_status_viewable' ) );
	}

	/**
	 * Constrain an article query before WordPress applies its default query values.
	 *
	 * @param array $args Article query.
	 * @return array
	 */
	public static function constrain( array $args ) {
		$args['post_type']    = self::types( (array) $args['post_type'] );
		$args['post_status']  = self::statuses( (array) $args['post_status'] );
		$args['has_password'] = false;
		if ( ! $args['post_type'] || ! $args['post_status'] ) {
			$args['post__in'] = array( 0 );
		}

		// An old row with no GMT date still gets checked against its local date when read.
		$published_before   = array(
			'column'    => 'post_date_gmt',
			'before'    => gmdate( 'Y-m-d H:i:s' ),
			'inclusive' => true,
		);
		$args['date_query'] = empty( $args['date_query'] )
			? array( $published_before )
			: array( $args['date_query'], $published_before );

		return $args;
	}

	/**
	 * Advance a query to the next post that still meets the public conditions.
	 *
	 * @param WP_Query $query Article query.
	 * @return WP_Post|null
	 */
	public static function advance( WP_Query $query ) {
		while ( $query->have_posts() ) {
			$index = $query->current_post + 1;
			$post  = self::read( $query->posts[ $index ], $query->query );
			if ( ! $post ) {
				$query->next_post();
				continue;
			}
			$query->posts[ $index ] = $post;
			$query->the_post();

			return $post;
		}

		return null;
	}

	/**
	 * Fetch current public post data before rendering, even after a cached query.
	 *
	 * @param int|WP_Post $candidate Queried post or ID.
	 * @param array       $query_args Query constraints for post type and status.
	 * @return WP_Post|null
	 */
	public static function read( $candidate, array $query_args ) {
		global $wpdb;

		$id = $candidate instanceof WP_Post ? $candidate->ID : (int) $candidate;
		if ( $id <= 0 ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A persistent object cache may contain revoked post visibility.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $id ) );
		if ( ! $row
			|| '' !== $row->post_password
			|| ! in_array( $row->post_type, (array) $query_args['post_type'], true )
			|| ! in_array( $row->post_status, (array) $query_args['post_status'], true )
			|| in_array( $row->post_status, self::NONPUBLIC_STATUSES, true )
			|| ! is_post_type_viewable( $row->post_type )
			|| ! is_post_status_viewable( $row->post_status ) ) {
			return null;
		}

		$post = new WP_Post( $row );
		if ( empty( $post->post_date_gmt ) || '0000-00-00 00:00:00' === $post->post_date_gmt ) {
			// Older imports may have a usable local date even if GMT is missing.
			$date = get_post_datetime( $post, 'date', 'local' );
			$raw  = $post->post_date;
		} else {
			$date = get_post_datetime( $post, 'date', 'gmt' );
			$raw  = $post->post_date_gmt;
			if ( $date ) {
				$date = $date->setTimezone( new DateTimeZone( 'UTC' ) );
			}
		}

		return $date && $date->format( 'Y-m-d H:i:s' ) === $raw && $date->getTimestamp() <= time() ? $post : null;
	}
}
