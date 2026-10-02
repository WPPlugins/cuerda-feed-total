<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Locates and executes the fixed RSS content template.
 */
final class Cuerda_Content_Template {

	/** Fixed template path relative to a theme root. */
	const RELATIVE_PATH = 'cuerda-feed/content.php';

	/**
	 * Whether a template threw during this request.
	 *
	 * @var bool
	 */
	private static $execution_error = false;

	/**
	 * Locate the template without executing it.
	 *
	 * @return array Structured template information.
	 */
	public static function locate() {
		$stylesheet_dir = untrailingslashit( (string) get_stylesheet_directory() );
		$template_dir   = untrailingslashit( (string) get_template_directory() );
		$is_child       = '' !== $stylesheet_dir && $stylesheet_dir !== $template_dir;
		$candidates     = array();

		if ( '' !== $stylesheet_dir ) {
			$candidates[] = array(
				'path'       => $stylesheet_dir . '/' . self::RELATIVE_PATH,
				'theme_type' => $is_child ? 'child' : 'parent',
				'theme_name' => self::theme_name( $is_child ? get_stylesheet() : get_template() ),
			);
		}
		if ( '' !== $template_dir && $template_dir !== $stylesheet_dir ) {
			$candidates[] = array(
				'path'       => $template_dir . '/' . self::RELATIVE_PATH,
				'theme_type' => 'parent',
				'theme_name' => self::theme_name( get_template() ),
			);
		}

		foreach ( $candidates as $candidate ) {
			if ( is_file( $candidate['path'] ) && is_readable( $candidate['path'] ) ) {
				return array_merge( array( 'status' => 'found' ), $candidate );
			}
		}

		return array(
			'status'     => 'missing',
			'path'       => '',
			'theme_type' => '',
			'theme_name' => self::theme_name( get_stylesheet() ),
		);
	}

	/**
	 * Execute the selected template in the supplied post context.
	 *
	 * @param WP_Post $post Target post.
	 * @param string  $isp Distribution key exposed to the template as $cft_isp.
	 * @return array Structured execution result.
	 */
	public static function render( $post, $isp = '' ) {
		$template = self::locate();
		if ( 'missing' === $template['status'] ) {
			return array_merge( $template, array( 'content' => '' ) );
		}
		if ( ! ( $post instanceof WP_Post ) ) {
			return array_merge(
				$template,
				array(
					'status'  => 'error',
					'content' => '',
				)
			);
		}

		$global_names = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );
		$globals      = array();
		foreach ( $global_names as $name ) {
			$globals[ $name ] = array(
				'exists' => array_key_exists( $name, $GLOBALS ),
				'value'  => array_key_exists( $name, $GLOBALS ) ? $GLOBALS[ $name ] : null,
			);
		}

		$buffer_level = ob_get_level();
		$content      = '';
		$status       = 'success';

		try {
			// setup_postdata() does not assign the global post itself.
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $post );
			ob_start();
			self::execute_template( $post, sanitize_key( (string) $isp ), $template['path'] );
			while ( ob_get_level() > $buffer_level ) {
				$chunk   = ob_get_clean();
				$content = (string) $chunk . $content;
			}
		} catch ( Throwable $throwable ) {
			unset( $throwable );
			$status                = 'error';
			$content               = '';
			self::$execution_error = true;
		} finally {
			while ( ob_get_level() > $buffer_level ) {
				ob_end_clean();
			}
			foreach ( $globals as $name => $backup ) {
				if ( $backup['exists'] ) {
					$GLOBALS[ $name ] = $backup['value']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore only fixed WordPress globals; no custom global is created.
				} else {
					unset( $GLOBALS[ $name ] );
				}
			}
		}

		return array_merge(
			$template,
			array(
				'status'  => $status,
				'content' => $content,
			)
		);
	}

	/**
	 * Include a template in an isolated local scope.
	 *
	 * The third argument is intentionally accessed via func_get_arg() so the
	 * include scope exposes only $post and $cft_isp as named local variables.
	 *
	 * @param WP_Post $post Target post exposed to the template.
	 * @param string  $cft_isp Sanitized distribution key exposed to the template.
	 * @return void
	 */
	private static function execute_template( $post, $cft_isp ) {
		// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingCustomConstant, WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath -- The absolute fixed-path candidate was validated by locate().
		include func_get_arg( 2 );
	}

	/** Reset the request-local execution error state. */
	public static function reset_execution_error() {
		self::$execution_error = false;
	}

	/**
	 * Check whether a template threw during this request.
	 *
	 * @return bool Whether a template threw during this request.
	 */
	public static function has_execution_error() {
		return self::$execution_error;
	}

	/**
	 * Resolve a display name for a theme stylesheet slug.
	 *
	 * @param string $stylesheet Theme stylesheet slug.
	 * @return string
	 */
	private static function theme_name( $stylesheet ) {
		$theme = wp_get_theme( (string) $stylesheet );
		return $theme->exists() ? (string) $theme->get( 'Name' ) : (string) $stylesheet;
	}
}
