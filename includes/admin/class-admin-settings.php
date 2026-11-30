<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * Registers and renders top-level admin settings pages.
 */
class Cuerda_Feed_Admin_Settings {

	/**
	 * Registers the plugin's general settings.
	 *
	 * @return void
	 */
	public static function register_settings() {
		// 基本設定のオプションを登録
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_choice', 'cuerda_sanitize_distribution_options' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_post_status', 'sanitize_text_field' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_post_type', 'sanitize_text_field' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_post_ctrl', 'cuerda_sanitize_checkbox' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_cf_youtube', 'sanitize_text_field' );
		Cuerda_Feed_Admin_Options::register_url_setting( 'cuerda_feed_settings_total', 'cuerda_total_link_override' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_rel_urlpass', 'sanitize_text_field' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_optout_log', 'cuerda_sanitize_checkbox' );
		register_setting( 'cuerda_feed_settings_total', 'cuerda_total_optout_admininfo', 'cuerda_sanitize_checkbox' );

		// 配信オプションの追加設定を登録
		if ( class_exists( 'Cuerda_Feed_Admin_Options' ) && method_exists( 'Cuerda_Feed_Admin_Options', 'register_additional_options' ) ) {
			Cuerda_Feed_Admin_Options::register_additional_options();
		}
	}

	/**
	 * Displays the plugin overview page.
	 *
	 * @return void
	 */
	public static function display_main_page() {
		echo '<div class="wrap cuerda main_page">';
		echo '<h1>' . esc_html__( 'About Cuerda-Feed-total', 'cuerda-feed-total' ) . '</h1>';
		cuerda_display_license_status_notice();

		echo '<p>' . esc_html__(
			'This plugin automatically generates RSS feeds that comply with the specifications required by external news portal sites when distributing WordPress content. By automating distribution, it helps reduce distribution costs and improve content quality.',
			'cuerda-feed-total'
		) . '</p>';

		echo '<p>' . esc_html__(
			'Cuerda-Feed-total plugin is subscription-based, but all features can be used free of charge for a limited time until payment procedures are completed.',
			'cuerda-feed-total'
		) . '</p>';

		echo '<p>' . esc_html__(
			'Please carefully consider whether to use the Cuerda-Feed-total plugin after going through the following steps.',
			'cuerda-feed-total'
		) . '</p>';

		echo '<h2><span class="head">1</span>' . esc_html__(
			'Have you obtained approval from the distribution partner for content integration?',
			'cuerda-feed-total'
		) . '</h2>';
		echo '<p>' . esc_html__(
			'In many cases, distribution partners will review whether your content complies with quality and regulation requirements. If no issues are found, the partner will agree to conclude a distribution contract with you.',
			'cuerda-feed-total'
		) . '</p>';

		echo '<h2><span class="head">2</span>' . esc_html__(
			'Apply to use the Cuerda-Feed-total plugin.',
			'cuerda-feed-total'
		) . '</h2>';
		echo '<p>' . esc_html__(
			'Once distribution is agreed, the next step is to verify whether RSS feed integration with the partner is possible. To try the test RSS feed, please submit your application via the trial application form (free).',
			'cuerda-feed-total'
		) . '</p>';
		echo '<p>→ <a href="' . esc_url( 'https://cuerda.org/trial_form/' ) . '">' . esc_html__(
			'Cuerda-Feed-total Trial Application Form (free) (external site)',
			'cuerda-feed-total'
		) . '</a></p>';

		echo '<h2><span class="head">3</span>' . esc_html__(
			'Check the license status of the Cuerda-Feed-total plugin.',
			'cuerda-feed-total'
		) . '</h2>';
		echo '<p>' . esc_html__(
			'After submitting your application, a license will usually be issued within three days and you can use the plugin for free until the end of the following month. First, check on the license page whether the distribution targets you want to use are available. If not, please contact us using the inquiry form.',
			'cuerda-feed-total'
		) . '</p>';
		echo '<p>→ <a href="' . esc_url( admin_url( 'admin.php?page=cuerda-feed-license' ) ) . '">' . esc_html__(
			'License Page',
			'cuerda-feed-total'
		) . '</a></p>';
		echo '<p>→ <a href="' . esc_url( 'https://cuerda.org/support/' ) . '">' . esc_html__(
			'Inquiry Form (external site)',
			'cuerda-feed-total'
		) . '</a></p>';

		echo '<h2><span class="head">4</span>' . esc_html__(
			'Configure the Cuerda-Feed-total plugin.',
			'cuerda-feed-total'
		) . '</h2>';
		echo '<p>' . esc_html__(
			'From "Basic Settings" → "Select distribution targets to use", check the desired targets and save. Then additional target-specific setting menus will appear. If you are unsure about the basic or target-specific settings, please request free support through the inquiry form.',
			'cuerda-feed-total'
		) . '</p>';
		echo '<p>→ <a href="' . esc_url( admin_url( 'admin.php?page=cuerda-feed-total-settings' ) ) . '">' . esc_html__(
			'Basic Settings',
			'cuerda-feed-total'
		) . '</a></p>';
		echo '<p>→ <a href="' . esc_url( 'https://cuerda.org/support/' ) . '">' . esc_html__(
			'Inquiry Form (external site)',
			'cuerda-feed-total'
		) . '</a></p>';

		echo '<h2><span class="head">5</span>' . esc_html__(
			'Have you decided the distribution start date?',
			'cuerda-feed-total'
		) . '</h2>';
		echo '<p>' . esc_html__(
			'When the free license validity period of the Cuerda-Feed-total plugin is less than one month, you will receive an email from Cuerda with guidance on purchasing a paid subscription. If you wish to continue using the plugin after the free period ends, please submit your application via the paid subscription application form (monthly).',
			'cuerda-feed-total'
		) . '</p>';
		echo '<p>→ <a href="' . esc_url( 'https://cuerda.org/paid_form/' ) . '">' . esc_html__(
			'Paid Subscription Application Form (monthly) (external site)',
			'cuerda-feed-total'
		) . '</a></p>';

		echo '</div>';
	}

	/**
	 * Displays the general settings page.
	 *
	 * @return void
	 */
	public static function display_settings_page() {

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
			check_admin_referer( 'cuerda_feed_settings' );
		}

		if ( isset( $_GET['settings-updated'] ) && filter_var( wp_unslash( $_GET['settings-updated'] ), FILTER_VALIDATE_BOOLEAN ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'cuerda-feed-total' ) . '</p></div>';
		}

		echo '<div class="wrap cuerda">';
		echo '<h1>' . esc_html__( 'General Settings', 'cuerda-feed-total' ) . '</h1>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'cuerda_feed_settings_total' );
		do_settings_sections( 'cuerda-feed-total-settings' );
		echo '<table class="form-table"><tbody>';

		// 配信先の選択を表示
		self::display_distribution_targets();

		$options          = cuerda_get_admin_basic_option_definitions();
		$general_settings = cuerda_get_general_settings( 'total' ); // 共通コードで total を使用

		foreach ( $options as $option_suffix => $option_settings ) {
			switch ( $option_settings['type'] ) {
				case 'text':
					Cuerda_Feed_Admin_Options::render_text_field( 'total', $option_suffix, $general_settings );
					break;
				case 'checkbox':
					Cuerda_Feed_Admin_Options::render_checkbox_field( 'total', $option_suffix, $general_settings );
					break;
			}
		}

		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		echo '</div>';
	}

	/**
	 * 「配信先の選択 (Select Distribution Targets)」を表示
	 */
	private static function display_distribution_targets() {
		$remote_data = Cuerda_Feed_API::fetch_controller_data();
		$status      = $remote_data['status'] ?? 'default';
		$code        = $remote_data['code'] ?? 0;
		$body        = $remote_data['body'] ?? array();
		$selected    = get_option( 'cuerda_total_choice', array() );
		$all_isps    = cuerda_get_distribution_options();
		$always_isp  = cuerda_get_always_enabled_isp_list();

		echo '<tr><th>' . esc_html__( 'Select Distribution Targets', 'cuerda-feed-total' ) . '</th><td>';

		// 1. controller.json に display が含まれていて配列か？
		if ( isset( $body['display'] ) && is_array( $body['display'] ) ) {
			foreach ( $body['display'] as $entry ) {
				$isp    = $entry['isp'] ?? '';
				$accept = $entry['accept'] ?? '0';
				if ( $accept === '1' || in_array( $isp, $always_isp, true ) ) {
					if ( ! isset( $all_isps[ $isp ] ) ) {
						continue;
					}
					$checked = ! empty( $selected[ $isp ] ) && $selected[ $isp ] === '1' ? 'checked' : '';
					echo '<label><input type="checkbox" name="cuerda_total_choice[' . esc_attr( $isp ) . ']" value="1" ' . esc_attr( $checked ) . '> ' . esc_html( $all_isps[ $isp ]['name'] ?? ucfirst( $isp ) ) . '</label><br>';
				}
			}
		} elseif ( in_array( $status, array( 'invalid', 'firewall' ), true ) ) {
			// 2. display がない、または通信異常（403, 500, FW等）の場合 fallback
			foreach ( $always_isp as $isp ) {
				if ( ! isset( $all_isps[ $isp ] ) ) {
					continue;
				}
				$checked = ! empty( $selected[ $isp ] ) && $selected[ $isp ] === '1' ? 'checked' : '';
				echo '<label><input type="checkbox" name="cuerda_total_choice[' . esc_attr( $isp ) . ']" value="1" ' . esc_attr( $checked ) . '> ' . esc_html( $all_isps[ $isp ]['name'] ?? ucfirst( $isp ) ) . '</label><br>';
			}
		} elseif ( $status === 'default' || $code >= 500 ) {
			// 通信失敗・サーバーエラー時 fallback 表示（ユーザーの判断で全ISPを選択可能）
			// 500エラー等クエルダサーバー側起因の障害時は、すべて Licensed 扱いにする（fail-safe）
			foreach ( array_keys( $all_isps ) as $isp ) {
				$checked = ! empty( $selected[ $isp ] ) && $selected[ $isp ] === '1' ? 'checked' : '';
				echo '<label><input type="checkbox" name="cuerda_total_choice[' . esc_attr( $isp ) . ']" value="1" ' . esc_attr( $checked ) . '> ' . esc_html( $all_isps[ $isp ]['name'] ?? ucfirst( $isp ) ) . '</label><br>';
			}
		} else {
			// それ以外の不明なステータスでも安全側に倒す
			foreach ( $always_isp as $isp ) {
				if ( ! isset( $all_isps[ $isp ] ) ) {
					continue;
				}
				$checked = ! empty( $selected[ $isp ] ) && $selected[ $isp ] === '1' ? 'checked' : '';
				echo '<label><input type="checkbox" name="cuerda_total_choice[' . esc_attr( $isp ) . ']" value="1" ' . esc_attr( $checked ) . '> ' . esc_html( $all_isps[ $isp ]['name'] ?? ucfirst( $isp ) ) . '</label><br>';
			}
		}

		echo '</td><td>' . esc_html__( 'Check the boxes and click "Save Changes" to enable RSS feed settings for the selected distribution targets.', 'cuerda-feed-total' ) . '</td></tr>';
	}

		/**
		 * Displays the placeholder license page.
		 *
		 * @return void
		 */
	public static function display_license_page() {
		echo '<div class="wrap cuerda"><h1>' . esc_html__( 'License', 'cuerda-feed-total' ) . '</h1>';
		echo '<p>' . esc_html__( 'Enter your license details here.', 'cuerda-feed-total' ) . '</p></div>';
	}
}
