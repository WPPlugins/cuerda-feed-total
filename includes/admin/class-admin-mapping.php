<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers mapping-related admin settings.
 */
class Cuerda_Feed_Admin_Mapping {
	/**
	 * Registers YNF category mapping settings.
	 *
	 * @return void
	 */
	public static function register_settings() {
		if ( get_option( 'cuerda_total_choice' )['ynf'] === '1' ) {
			$categories = get_categories(
				array(
					'orderby'    => 'count',
					'order'      => 'DESC',
					'hide_empty' => false,
				)
			);
			foreach ( $categories as $category ) {
				$option_name = 'cuerda_ynf_category_' . $category->term_id;
				register_setting( 'cuerda_feed_settings_ynf', $option_name, 'sanitize_text_field' );
			}
		}
	}

	/**
	 * Returns category mapping option definitions.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_category_mapping_options() {
		return cuerda_get_category_mapping_options(); // 共通関数を利用
	}
}
