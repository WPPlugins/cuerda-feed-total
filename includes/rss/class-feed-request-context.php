<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves request-specific feed context shared by query and cache handling.
 */
final class Cuerda_Feed_Request_Context {

	/**
	 * Detect the GNF service variant for the current request.
	 *
	 * @return string ggn, gnp, gst, or default when the service is unknown.
	 */
	public static function get_gnf_variant() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only feed request.
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// Keep the existing precedence: ggn, then gnp, then gst; each query flag is checked with its matching UA.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only feed request.
		if ( isset( $_GET['ggn'] ) || false !== strpos( $ua, 'Gunosy/1.0' ) ) {
			return 'ggn';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only feed request.
		if ( isset( $_GET['gnp'] ) || false !== strpos( $ua, 'Gunosy-Newspass/1.0' ) ) {
			return 'gnp';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only feed request.
		if ( isset( $_GET['gst'] ) || false !== strpos( $ua, 'Gunosy-Servicetoday/1.0' ) ) {
			return 'gst';
		}

		return 'default';
	}
}
