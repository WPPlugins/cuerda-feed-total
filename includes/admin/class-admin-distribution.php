<?php
/**
 * 管理画面オプションの定義
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * Registers and renders feed distribution admin pages.
 */
class Cuerda_Feed_Admin_Distribution {

	/**
	 * 配信設定メニューを登録
	 *
	 * 重要：
	 * - ここでは「ページを開けること」を最優先し、外部通信結果でメニュー登録を揺らさない。
	 * - 利用可否（accept/ライセンス等）の判定は、ページ表示側でメッセージとして扱う。
	 */
	public static function register_distribution_menus() {
		$selected_options = get_option( 'cuerda_total_choice', array() );
		if ( ! is_array( $selected_options ) ) {
			$selected_options = array();
		}

		$all_options = cuerda_get_distribution_options();
		if ( ! is_array( $all_options ) ) {
			$all_options = array();
		}

		$menu_targets = array();

		foreach ( $selected_options as $isp => $val ) {
			if ( (string) $val !== '1' ) {
				continue;
			}
			$isp_key = sanitize_key( $isp );
			if ( '' === $isp_key ) {
				continue;
			}
			if ( ! isset( $all_options[ $isp_key ] ) ) {
				continue;
			}
			$menu_targets[] = $isp_key;
		}

		foreach ( array_unique( $menu_targets ) as $isp ) {
			$menu_title = $all_options[ $isp ]['name'] ?? strtoupper( $isp );
			/* translators: %s: Distribution (feed) name, e.g., "LINE NEWS". */
			$menu_page_title = sprintf( __( 'Manage %s Feed', 'cuerda-feed-total' ), $menu_title );

			add_submenu_page(
				'cuerda-feed-total',
				esc_html( $menu_page_title ),
				esc_html( $menu_title ),
				'manage_options',
				'cuerda-feed-total-' . $isp,
				array( 'Cuerda_Feed_Admin_Distribution', 'display_distribution_page' )
			);
		}
	}

	/**
	 * Displays the selected distribution settings page.
	 *
	 * @return void
	 */
	public static function display_distribution_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- safe usage: only sanitizing read-only query param
		if ( isset( $_GET['page'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
			$page_raw  = wp_unslash( $_GET['page'] );
			$page_safe = sanitize_text_field( $page_raw );

			// オプション設定
			$options = cuerda_get_admin_option_definitions(); // ← 別関数で定義
			if ( strpos( $page_safe, 'cuerda-feed-total-' ) === 0 ) {
				$code = str_replace( 'cuerda-feed-total-', '', $page_safe );
			} else {
				wp_die( esc_html__( 'Invalid page slug.', 'cuerda-feed-total' ) );
			}
		} else {
			wp_die( esc_html__( 'Missing page parameter.', 'cuerda-feed-total' ) );
		}

		echo '<div class="wrap cuerda">';
		$feed_title = cuerda_get_distribution_options()[ $code ]['name'] ?? ucfirst( $code );
		/* translators: This is the heading for the feed settings page. %s represents the feed title. */
		echo '<h1>' . esc_html( sprintf( __( 'Feed Settings for %s', 'cuerda-feed-total' ), $feed_title ) ) . '</h1>';
		cuerda_render_feed_button( $code );

		// スタイル出力（インライン）
		echo '<style>';
		echo '.ac-box label:after { color: #fff; content: "' . esc_html__( 'View category ID list', 'cuerda-feed-total' ) . '"; }';
		echo '.ac-box input:checked ~ label::after { color: #fff; content: "' . esc_html__( 'Close category ID list', 'cuerda-feed-total' ) . '"; }';
		echo '.ac-box-tag label:after { color: #fff; content: "' . esc_html__( 'View tag ID list', 'cuerda-feed-total' ) . '"; }';
		echo '.ac-box-tag input:checked ~ label::after { color: #fff; content: "' . esc_html__( 'Close tag ID list', 'cuerda-feed-total' ) . '"; }';
		echo '.ac-box-author label:after { color: #fff; content: "' . esc_html__( 'View author ID list', 'cuerda-feed-total' ) . '"; }';
		echo '.ac-box-author input:checked ~ label::after { color: #fff; content: "' . esc_html__( 'Close author ID list', 'cuerda-feed-total' ) . '"; }';
		echo '</style>';

		// フォーム開始
		echo '<form method="post" action="options.php">';
		wp_nonce_field( 'cuerda_feed_settings_' . esc_attr( $code ) ); // nonce 出力
		settings_fields( 'cuerda_feed_settings_' . esc_attr( $code ) );
		do_settings_sections( 'cuerda-feed-total-' . esc_attr( $code ) );
		echo '<table class="form-table"><tbody>';

		// ループでオプションを登録
		foreach ( $options as $option_suffix => $option_settings ) {
			$distribution_targets = cuerda_get_distribution_targets( $option_suffix );
			if ( empty( $distribution_targets ) || ! in_array( $code, $distribution_targets, true ) ) {
				continue;
			}
			$general_settings = cuerda_get_general_settings( $code );

			switch ( $option_settings['type'] ) {
				case 'text':
					Cuerda_Feed_Admin_Options::render_text_field(
						$code,
						$option_suffix,
						$general_settings,
						$option_settings['use_ac_box'] ?? false,
						$option_settings['list_type'] ?? 'category'
					);
					break;
				case 'info':
					Cuerda_Feed_Admin_Options::render_info_field( $code, $option_suffix, $general_settings );
					break;
				case 'cf_rel':
					Cuerda_Feed_Admin_Options::render_cf_rel_field( $code, $option_suffix, $general_settings );
					break;
				case 'url':
					Cuerda_Feed_Admin_Options::render_url_field( $code, $option_suffix, $general_settings );
					break;
				case 'number':
					Cuerda_Feed_Admin_Options::render_number_field( $code, $option_suffix, $general_settings );
					break;
				case 'checkbox':
					Cuerda_Feed_Admin_Options::render_checkbox_field( $code, $option_suffix, $general_settings );
					break;
				case 'radio':
					Cuerda_Feed_Admin_Options::render_radio_field( $code, $option_suffix, $general_settings );
					break;
				case 'heading_select':
					Cuerda_Feed_Admin_Options::render_heading_select_field( $code, $option_suffix, $general_settings );
					break;
				case 'content_source':
					Cuerda_Feed_Admin_Options::render_content_source_field( $code, $option_suffix, $general_settings );
					break;
				case 'textarea':
					Cuerda_Feed_Admin_Options::render_textarea_field( $code, $option_suffix, $general_settings );
					break;
				case 'textarea_allow_script':
					Cuerda_Feed_Admin_Options::render_textarea_field( $code, $option_suffix, $general_settings );
					break;
				case 'mapping':
					Cuerda_Feed_Admin_Options::render_mapping_field( $code, $option_suffix );
					break;
				case 'password':
					Cuerda_Feed_Admin_Options::render_password_field( $code, $option_suffix, $general_settings );
					break;
			}
		}

		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		echo '</div>';
	}
}
