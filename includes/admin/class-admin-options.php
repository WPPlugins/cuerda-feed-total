<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * Registers and renders admin option fields.
 */
class Cuerda_Feed_Admin_Options {

	/**
	 * Register a URL setting and keep its old value on missing or rejected input.
	 *
	 * @param string $group Settings group.
	 * @param string $option_name Option name.
	 * @return void
	 */
	public static function register_url_setting( $group, $option_name ) {
		register_setting( $group, $option_name, 'cuerda_sanitize_url' );
		add_filter(
			"pre_update_option_{$option_name}",
			static function ( $value, $old_value ) {
				return null === $value ? $old_value : $value;
			},
			10,
			2
		);
	}

	/**
	 * Registers additional feed option settings.
	 *
	 * @return void
	 */
	public static function register_additional_options() {
		$targets = cuerda_get_distribution_targets_all(); // 全オプションのISP対応情報

		$codes              = array( 'def', 'ynf', 'yjt', 'snf', 'gnf', 'lnr', 'goo', 'dcm', 'spb', 'ldn', 'isn', 'ant', 'trl' );
		$option_definitions = cuerda_get_admin_option_definitions(); // 全オプション定義

		foreach ( $codes as $code ) {
			foreach ( $option_definitions as $option_suffix => $option_settings ) {
				// オプションの配信対象ISPを取得
				$distribution_targets = $targets[ $option_suffix ] ?? array();
				// このISPが対象に含まれている場合のみ登録
				if ( in_array( $code, $distribution_targets, true ) ) {
					$option_name = 'cuerda_' . $code . '_' . $option_suffix;

					// サニタイズコールバックを決定（例: typeごとに振り分け）
					$sanitize_callback = self::get_sanitize_callback( $option_suffix, $option_settings['type'] ?? null );

					// オプション登録
					if ( 'cuerda_sanitize_url' === $sanitize_callback ) {
						self::register_url_setting( 'cuerda_feed_settings_' . $code, $option_name );
					} elseif ( $sanitize_callback ) {
						register_setting( 'cuerda_feed_settings_' . $code, $option_name, $sanitize_callback );
					}
				}
			}
		}

		// カテゴリマッピング等動的登録は現状維持
		$categories = get_categories(
			array(
				'orderby'    => 'count',
				'order'      => 'DESC',
				'hide_empty' => false,
			)
		);
		foreach ( array( 'ynf', 'gnf', 'spb' ) as $category_code ) {
			foreach ( $categories as $category ) {
				$option_name = "cuerda_{$category_code}_category_" . $category->term_id;
				register_setting( "cuerda_feed_settings_{$category_code}", $option_name, 'sanitize_text_field' );
			}
		}
	}

	/**
	 * Returns the sanitize callback for an option definition.
	 *
	 * @param string      $option_suffix Option suffix.
	 * @param string|null $type Option field type.
	 * @return string Sanitize callback name.
	 */
	private static function get_sanitize_callback( $option_suffix, $type ) {
		// オプション名ごとに特別なサニタイズ関数を指定
		$custom_map = array(
			'post_exclude_default'      => 'cuerda_sanitize_post_exclude_default',
			'content_source'            => 'cuerda_sanitize_content_source',
			'multi_paragraph_images'    => 'cuerda_ynf_sanitize_multi_paragraph_images',
			'paragraph_heading'         => 'cuerda_ynf_sanitize_paragraph_heading',
			'ftp_password'              => 'cuerda_sanitize_password',
			'ldap_pass'                 => 'cuerda_sanitize_password',
			'ftp_server'                => 'cuerda_sanitize_ftp_server',
			'regular_expression_delete' => 'cuerda_sanitize_regex_delete',
			'exclude_posts'             => 'cuerda_sanitize_post_exclusion',
		);

		if ( isset( $custom_map[ $option_suffix ] ) ) {
			return $custom_map[ $option_suffix ];
		}

		// オプションtypeごとに決定
		switch ( $type ) {
			case 'text':
				return 'cuerda_sanitize_text';
			case 'number':
				return 'cuerda_sanitize_number';
			case 'checkbox':
				return 'cuerda_sanitize_checkbox';
			case 'radio':
				return 'cuerda_sanitize_radio';
			case 'textarea':
				return 'cuerda_sanitize_textarea';
			case 'textarea_allow_script':
				return 'cuerda_sanitize_textarea_allow_script';
			case 'password':
				return 'cuerda_sanitize_password';
			case 'url':
				return 'cuerda_sanitize_url';
			case 'mapping':
				return 'sanitize_text_field'; // 動的カテゴリ用は別途
			default:
				return 'cuerda_sanitize_text'; // デフォルト
		}
	}

	/**
	 * Renders an informational field row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @return void
	 */
	public static function render_info_field( $code, $option_suffix, $general_settings ) {
		// 配列にキーが存在するかチェックし、なければデフォルト値を適用
		$label         = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1         = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2         = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3         = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		$default_value = $general_settings[ $option_suffix . '_default_value' ] ?? '';
		echo '<tr valign="top" style="border:none">';
		echo '<td colspan="3" class="info" style="padding:0 10px"><p>' . wp_kses_post( $info1 ) . wp_kses_post( $default_value ) . wp_kses_post( $info2 ) . '<br>' . wp_kses_post( $info3 ) . '</p></td>';
		echo '</tr>';
	}

	/**
	 * Renders a related custom-field text input row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @return void
	 */
	public static function render_cf_rel_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value = get_option( $option_name, '' );
		// 配列にキーが存在するかチェックし、なければデフォルト値を適用
		$label         = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1         = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2         = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3         = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		$unit          = $general_settings[ $option_suffix . '_default_unit' ] ?? '';
		$default_value = $general_settings[ $option_suffix . '_default_value' ] ?? '';
		echo '<tr valign="top" style="border:none">';
		echo '<th style="text-align:right;padding:0 10px 0 0"><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td style="padding:0 0 20px 0"><input type="text" id="' . esc_attr( $option_name ) . '" name="' . esc_attr( $option_name ) . '" value="' . esc_attr( $saved_value ) . '" class="regular-text" /> ' . esc_html( $unit ) . '</td>';
		echo '<td class="info" style="padding:0"></td>';
		echo '</tr>';
	}

	/**
	 * Renders a numeric field row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @return void
	 */
	public static function render_number_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value = get_option( $option_name, '' );
		// 配列にキーが存在するかチェックし、なければデフォルト値を適用
		$label         = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1         = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2         = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3         = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		$unit          = $general_settings[ $option_suffix . '_default_unit' ] ?? '';
		$default_value = $general_settings[ $option_suffix . '_default_value' ] ?? '';
		$min           = $general_settings[ $option_suffix . '_default_min' ] ?? 0;
		$max           = $general_settings[ $option_suffix . '_default_max' ] ?? 100;
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td><input type="number" min="' . esc_attr( $min ) . '" max="' . esc_attr( $max ) . '" id="' . esc_attr( $option_name ) . '" name="' . esc_attr( $option_name ) . '" value="' . esc_attr( $saved_value ) . '" class="small-text" /> ' . esc_html( $unit ) . '</td>';
		echo '<td class="info"><p>' . wp_kses_post( $info1 ) . wp_kses_post( $default_value ) . wp_kses_post( $info2 ) . wp_kses_post( $info3 ) . '</p></td>';
		echo '</tr>';
	}

	/**
	 * Renders a text input field row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @param bool   $use_ac_box Whether to show the accordion helper.
	 * @param string $list_type List type key.
	 * @return void
	 */
	public static function render_text_field( $code, $option_suffix, $general_settings, $use_ac_box = false, $list_type = 'category' ) {
		$settings_suffix = 'exclude_posts' === $option_suffix ? 'post__not_in' : $option_suffix;
		$option_name     = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value     = get_option( $option_name, null );
		if ( 'exclude_posts' === $option_suffix && null === $saved_value ) {
			$saved_value = get_option( 'cuerda_' . esc_attr( $code ) . '_post__not_in', '' );
		}
		if ( null === $saved_value ) {
			$saved_value = '';
		}
		// 配列にキーが存在するかチェックし、なければデフォルト値を適用
		$label         = $general_settings[ $settings_suffix . '_default_label' ] ?? '';
		$info1         = $general_settings[ $settings_suffix . '_default_info1' ] ?? '';
		$info2         = $general_settings[ $settings_suffix . '_default_info2' ] ?? '';
		$info3         = $general_settings[ $settings_suffix . '_default_info3' ] ?? '';
		$unit          = $general_settings[ $settings_suffix . '_default_unit' ] ?? '';
		$default_value = $general_settings[ $settings_suffix . '_default_value' ] ?? '';
		$placeholder   = $general_settings[ $settings_suffix . '_default_placeholder' ] ?? '';
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td><input type="text" id="' . esc_attr( $option_name ) . '" name="' . esc_attr( $option_name ) . '" value="' . esc_attr( $saved_value ) . '" class="regular-text" placeholder="' . esc_attr( $placeholder ) . '" /> ' . esc_html( $unit ) . '</td>';

		echo '<td class="info"><p>' . wp_kses_post( $info1 ) . wp_kses_post( $default_value ) . wp_kses_post( $info2 ) . '<br>' . wp_kses_post( $info3 ) . '</p>';
		// ac-box が必要な場合のみ表示
		if ( $use_ac_box && ! empty( $list_type ) ) {
			echo '<div class="ac-box ac-box-' . esc_attr( $list_type ) . '">';
			echo '<input id="ac-' . esc_attr( $code ) . '-' . esc_attr( $option_suffix ) . '" name="accordion-' . esc_attr( $code ) . '-' . esc_attr( $option_suffix ) . '" type="checkbox" />';
			echo '<label for="ac-' . esc_attr( $code ) . '-' . esc_attr( $option_suffix ) . '"></label>';
			echo '<div class="ac-small">';
			echo '<p class="id_list">';
			// リストの種類に応じて取得するデータを変更
			switch ( $list_type ) {
				case 'tag':
					$items = cuerda_get_cached_tags();
					foreach ( $items as $item ) {
						echo esc_html( $item->name ) . ' (' . esc_html__( 'ID=', 'cuerda-feed-total' ) . esc_html( $item->term_id ) . ') | ';
					}
					break;
				case 'author':
					$items = cuerda_get_cached_authors();
					foreach ( $items as $item ) {
						echo esc_html( $item->display_name ) . ' (' . esc_html__( 'ID=', 'cuerda-feed-total' ) . esc_html( $item->ID ) . ') | ';
					}
					break;
				case 'category':
				default:
					$items = cuerda_get_cached_categories();
					foreach ( $items as $item ) {
						echo esc_html( $item->name ) . ' (' . esc_html__( 'ID=', 'cuerda-feed-total' ) . esc_html( $item->term_id ) . ') | ';
					}
					break;
			}
			echo '</p>';
			echo '</div>';
			echo '</div>';
		}
		echo '</td>';
		echo '</tr>';
	}

	/**
	 * Renders a URL field row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @return void
	 */
	public static function render_url_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value = get_option( $option_name, '' );
		// 配列にキーが存在するかチェックし、なければデフォルト値を適用
		$label         = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1         = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2         = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3         = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		$default_value = $general_settings[ $option_suffix . '_default_value' ] ?? '';
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td><input type="url" id="' . esc_attr( $option_name ) . '" name="' . esc_attr( $option_name ) . '" value="' . esc_url( $saved_value ) . '" class="regular-text" /></td>';
		echo '<td class="info"><p>' . wp_kses_post( $info1 ) . wp_kses_post( $default_value ) . wp_kses_post( $info2 ) . '<br>' . wp_kses_post( $info3 ) . '</p></td>';
		echo '</tr>';
	}

	/**
	 * Renders a checkbox field row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @return void
	 */
	public static function render_checkbox_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value = get_option( $option_name, '0' );
		$label       = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1       = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2       = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3       = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		$unit        = $general_settings[ $option_suffix . '_default_unit' ] ?? '';
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td><label><input name="' . esc_attr( $option_name ) . '" id="' . esc_attr( $option_name ) . '" type="checkbox" value="1" ' . checked( '1', $saved_value, false ) . '> ' . esc_html( $unit ) . '</label></td>';
		echo '<td class="info"><p>' . esc_html( $info1 ) . '<br>' . esc_html( $info2 ) . '<br>' . esc_html( $info3 ) . '</p></td>';
		echo '</tr>';
		// FTP配信結果を表示する処理
		// if ($option_suffix === 'ftp_put') {
		// echo '<tr valign="top">';
		// echo '<th>' . esc_html__('Latest FTP Upload Result', 'cuerda-feed-total') . '</th>';
		// echo '<td colspan="2"><p>';
		// if ($saved_value == '1') {
		// $result_info = maybe_unserialize(get_option('cuerda_ynf_result_info', []));
		// if (!empty($result_info) && is_array($result_info)) {
		// $latest_entry = end($result_info); // 最新のエントリを取得
		// if (!empty($latest_entry['message'])) {
		// `wp_kses_post()` を使い安全に HTML を出力
		// echo wp_kses_post($latest_entry['message']);
		// } else {
		// echo esc_html__('No upload results available.', 'cuerda-feed-total');
		// }
		// } else {
		// echo esc_html__('No upload results available.', 'cuerda-feed-total');
		// }
		// } else {
		// echo esc_html__('FTP upload is currently disabled.', 'cuerda-feed-total');
		// }
		// echo '</p></td>';
		// echo '</tr>';
		// }
	}

	/**
	 * Renders a radio field row.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings Option settings.
	 * @return void
	 */
	public static function render_radio_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value = get_option( $option_name, in_array( $option_suffix, array( 'post_exclude_default', 'multi_paragraph_images' ), true ) ? '0' : '' );
		$label       = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1       = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2       = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$options     = $general_settings[ $option_suffix . '_options' ] ?? array();
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td>';
		foreach ( $options as $value => $text ) {
			echo '<label><input name="' . esc_attr( $option_name ) . '" type="radio" value="' . esc_attr( $value ) . '" ' . checked( $value, $saved_value, false ) . '> ' . esc_html( $text ) . '</label><br>';
		}
		echo '</td>';
		echo '<td class="info"><p>' . esc_html( $info1 ) . '<br>' . esc_html( $info2 ) . '</p></td>';
		echo '</tr>';
	}

	/** Render the YNF heading selector. */
	public static function render_heading_select_field( $code, $option_suffix, $general_settings ) {
		$name  = 'cuerda_' . $code . '_' . $option_suffix;
		$value = cuerda_ynf_sanitize_paragraph_heading( get_option( $name, 'h2' ) );
		echo '<tr><th><label for="' . esc_attr( $name ) . '">' . esc_html( $general_settings[ $option_suffix . '_default_label' ] ?? '' ) . '</label></th><td><select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $heading ) {
			echo '<option value="' . esc_attr( $heading ) . '" ' . selected( $value, $heading, false ) . '>' . esc_html( $heading ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	/**
	 * Render the dedicated content source selector and saved template status.
	 *
	 * @param string $code Distribution code.
	 * @param string $option_suffix Option suffix.
	 * @param array  $general_settings General settings.
	 * @return void
	 */
	public static function render_content_source_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . sanitize_key( (string) $code ) . '_' . $option_suffix;
		$saved_value = cuerda_sanitize_content_source( get_option( $option_name, 'post_content' ) );
		$label       = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1       = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2       = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3       = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		$template_path_label = $general_settings[ $option_suffix . '_default_path_label' ] ?? '';
		$template_path       = $general_settings[ $option_suffix . '_default_path' ] ?? '';
		$options     = $general_settings[ $option_suffix . '_options' ] ?? array();

		echo '<tr valign="top">';
		echo '<th><label>' . esc_html( $label ) . '</label></th><td>';
		foreach ( $options as $value => $text ) {
			echo '<label><input name="' . esc_attr( $option_name ) . '" type="radio" value="' . esc_attr( $value ) . '" ' . checked( $value, $saved_value, false ) . '> ' . esc_html( $text ) . '</label><br>';
		}
		if ( 'theme_template' === $saved_value ) {
			$template = Cuerda_Content_Template::locate();
			echo '<p class="description">';
			if ( 'found' === $template['status'] ) {
				$message = 'child' === $template['theme_type']
					? __( 'Using the child theme template.', 'cuerda-feed-total' )
					: __( 'Using the parent theme template.', 'cuerda-feed-total' );
				echo esc_html( $message ) . '<br>';
				echo esc_html__( 'Theme:', 'cuerda-feed-total' ) . ' ' . esc_html( $template['theme_name'] ) . '<br>';
				echo esc_html__( 'Path:', 'cuerda-feed-total' ) . ' <code>' . esc_html( $template['path'] ) . '</code>';
			} else {
				echo esc_html__( 'The template was not found; the WordPress post content will be used.', 'cuerda-feed-total' ) . '<br>';
				echo esc_html__( 'Theme:', 'cuerda-feed-total' ) . ' ' . esc_html( $template['theme_name'] );
			}
			echo '</p>';
		}
		echo '</td><td class="info">';
		echo '<p>' . esc_html( $info1 ) . '</p>';
		echo '<p>' . esc_html( $info2 ) . '</p>';
		echo '<p>' . esc_html( $template_path_label ) . ' <code>' . esc_html( $template_path ) . '</code></p>';
		echo '<p>' . esc_html( $info3 ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * テキストエリア系オプションのテンプレート
	 *
	 * @param string $code 配信先コード.
	 * @param string $option_suffix オプションのサフィックス.
	 * @param array  $general_settings 設定情報.
	 * @return void
	 */
	public static function render_textarea_field( $code, $option_suffix, $general_settings ) {
		$option_name = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$saved_value = get_option( $option_name, '' );
		// 配列にキーが存在するかチェックし、なければデフォルト値を適用
		$label = $general_settings[ $option_suffix . '_default_label' ] ?? '';
		$info1 = $general_settings[ $option_suffix . '_default_info1' ] ?? '';
		$info2 = $general_settings[ $option_suffix . '_default_info2' ] ?? '';
		$info3 = $general_settings[ $option_suffix . '_default_info3' ] ?? '';
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $label ) . '</label></th>';
		echo '<td><textarea id="' . esc_attr( $option_name ) . '" name="' . esc_attr( $option_name ) . '" class="large-text code" rows="5">' . esc_textarea( $saved_value ) . '</textarea></td>';
		echo '<td class="info"><p>' . wp_kses_post( $info1 ) . '<br>' . wp_kses_post( $info2 ) . '<br>' . wp_kses_post( $info3 ) . '</p></td>';
		echo '</tr>';
	}

	/**
	 * パスワード系オプションのテンプレート
	 *
	 * @param string $code 配信先コード.
	 * @param string $option_suffix オプションのサフィックス.
	 * @param array  $general_settings 設定情報.
	 * @return void
	 */
	public static function render_password_field( $code, $option_suffix, $general_settings ) {
		$option_name     = 'cuerda_' . esc_attr( $code ) . '_' . $option_suffix;
		$encrypted_value = get_option( $option_name, '' ); // 暗号化された値を取得
		$decrypted_value = cuerda_decrypt_password( $encrypted_value ); // 復号化
		// プレースホルダー（オプション）
		$placeholder = $general_settings[ $option_suffix . '_default_placeholder' ] ?? '';
		echo '<tr valign="top">';
		echo '<th><label for="' . esc_attr( $option_name ) . '">' . esc_html( $general_settings[ $option_suffix . '_default_label' ] ?? '' ) . '</label></th>';
		echo '<td><div id="fieldPassword">';
		echo '<input type="password" class="regular-text" id="' . esc_attr( $option_name ) . '" name="' . esc_attr( $option_name ) . '" value="' . esc_attr( $decrypted_value ) . '" placeholder="' . esc_attr( $placeholder ) . '" />';
		echo '<span id="buttonEye_' . esc_attr( $option_suffix ) . '" class="dashicons dashicons-visibility" onclick="pushHideButton_' . esc_attr( $option_suffix ) . '()"></span>';
		echo '</div></td>';
		echo '<td class="info"><p>' . esc_html( $general_settings[ $option_suffix . '_default_info1' ] ?? '' ) . '</p></td>';
		echo '</tr>';
	}

	/**
	 * Renders the category mapping field table.
	 *
	 * @param string $code Distribution code.
	 * @param string $category_type Category mapping type.
	 * @return void
	 */
	public static function render_mapping_field( $code, $category_type = 'ynf_category' ) {
		// 配信先に適用されるカテゴリーマッピングかチェック
		if ( ! in_array( $code, cuerda_get_distribution_targets( $category_type ) ) ) {
			return;
		}
		// カテゴリーのマッピングリスト取得
		$category_label = __( 'Map Categories', 'cuerda-feed-total' );
		echo '<tr><th>' . esc_html( $category_label ) . '</th><td colspan="2">';
		echo '<table class="cat_map"><tbody>';
		$categories               = get_categories(
			array(
				'orderby'    => 'count',
				'order'      => 'DESC',
				'hide_empty' => false,
			)
		);
		$category_mapping_options = array();
		switch ( $category_type ) {
			case 'ynf_category':
				$category_mapping_options = cuerda_get_category_mapping_options();
				break;
			case 'gnf_category':
				$category_mapping_options = cuerda_get_gnf_category_mapping_options();
				break;
			case 'spb_category':
				$category_mapping_options = cuerda_get_spb_category_mapping_options();
				break;
			default:
				$category_mapping_options = array();
		}
		foreach ( $categories as $category ) {
			$option_name    = 'cuerda_' . esc_attr( $category_type ) . '_' . $category->term_id;
			$selected_value = get_option( $option_name, '' );
			echo '<tr>';
			echo '<th>' . esc_html( $category->name ) . ' (' . esc_html( $category->count ) . ')</th>';
			echo '<td class="sep2">⇒</td>';
			echo '<td>';
			echo '<select name="' . esc_attr( $option_name ) . '">';
			echo '<option value="">' . esc_html__( 'Select Category', 'cuerda-feed-total' ) . '</option>';
			foreach ( $category_mapping_options as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '" ' . selected( $value, $selected_value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
			echo '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</td></tr>';
	}
}
