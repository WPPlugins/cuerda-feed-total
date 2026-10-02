<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * Internal meta key constant for per-ISP revision status JSON.
 * Use this constant everywhere instead of hard-coding the key string.
 */
if ( ! defined( 'CUERDA_META_REVISION_STATUS' ) ) {
	define( 'CUERDA_META_REVISION_STATUS', 'cuerda_revision_status' );
}

if ( ! function_exists( 'cuerda_get_revision_status' ) ) :
	/**
	 * Get revision status JSON from the unified key, with fallback to the legacy underscored key.
	 *
	 * @param int $post_id Post ID.
	 * @return string JSON string or empty string.
	 */
	function cuerda_get_revision_status( $post_id ) {
		$post_id = (int) $post_id;

		// Unified key (no underscore)
		$value = get_post_meta( $post_id, CUERDA_META_REVISION_STATUS, true );
		if ( $value !== '' && $value !== null ) {
			return (string) $value;
		}

		// Legacy fallback (previous dev key)
		$legacy = get_post_meta( $post_id, '_cuerda_revision_status', true );
		return (string) $legacy;
	}
endif;

if ( ! function_exists( 'cuerda_update_revision_status' ) ) :
	/**
	 * Update revision status JSON to the unified key and remove the legacy underscored key.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $json    JSON string.
	 * @return void
	 */
	function cuerda_update_revision_status( $post_id, $json ) {
		$post_id = (int) $post_id;

		update_post_meta( $post_id, CUERDA_META_REVISION_STATUS, (string) $json );

		// Remove legacy key to converge.
		delete_post_meta( $post_id, '_cuerda_revision_status' );
	}
endif;

/**
 * Hide internal meta keys (new & legacy) from the editor's "Custom Fields" UI.
 *
 * @param bool   $protected Whether the meta key is considered protected.
 * @param string $meta_key  Meta key.
 * @param string $meta_type Object type (e.g. 'post').
 * @return bool
 */
function cuerda_hide_internal_meta_keys( $protected, $meta_key, $meta_type ) {
	// 既に保護扱いならそのまま。
	if ( $protected ) {
		return true;
	}

	$internal = array(
		'cuerda_revision_status',
		'_cuerda_revision_status',
	);

	return in_array( (string) $meta_key, $internal, true ) ? true : false;
}
add_filter( 'is_protected_meta', 'cuerda_hide_internal_meta_keys', 10, 3 );

/**
 * Register internal meta to be hidden from REST and disallow edit via REST.
 */
add_action(
	'init',
	function () {
		$key = defined( 'CUERDA_META_REVISION_STATUS' ) ? CUERDA_META_REVISION_STATUS : '_cuerda_revision_status';

		// すべての公開投稿タイプで登録（post 以外の CPT を使う将来拡張にも備える）
		$post_types = get_post_types( array( 'public' => true ), 'names' );

		foreach ( $post_types as $ptype ) {
			// WP 5.0+ で利用可
			if ( function_exists( 'register_post_meta' ) ) {
				register_post_meta(
					$ptype,
					$key,
					array(
						'type'          => 'string',
						'single'        => true,
						'show_in_rest'  => false,           // RESTに出さない
						'auth_callback' => '__return_false', // RESTから更新不可
					)
				);
			} else {
				// 古いWP向けの後方互換（ほぼ不要だが保険）
				register_meta(
					'post',
					$key,
					array(
						'type'         => 'string',
						'single'       => true,
						'show_in_rest' => false,
					)
				);
			}
		}
	},
	9
); // 他プラグインより少し早めに

if ( ! function_exists( 'cuerda_maybe_migrate_rev_status_once' ) ) :
	/**
	 * One-time migration: rename legacy meta key to underscored key.
	 * Runs only once in admin by a privileged user.
	 *
	 * - SELECT/UPDATE は $wpdb->postmeta を直接参照（可変テーブル名の補間を避ける）
	 * - 読み取り系の直接クエリは PHPCS の意図を説明してピンポイントで ignore
	 *
	 * @return void
	 */
	function cuerda_maybe_migrate_rev_status_once() {
		// 管理画面かつ設定変更できるユーザーでのみ実行（負荷と権限の両面で安全策）
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Bulk migration is disabled by default. We migrate lazily per post on update.
		update_option( 'cuerda_rev_status_migrated', 1, false );
		return;

		// 既に移行済みなら終了（オートロード不要）
		if ( (int) get_option( 'cuerda_rev_status_migrated', 0 ) === 1 ) {
			return;
		}

		global $wpdb;

		// 存在チェック（SELECT は prepare をインラインで）
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_legacy = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
				'cuerda_revision_status'
			)
		);

		if ( $has_legacy === 1 ) {
			// 一括リネーム（更新系はキャッシュ無意味なので NoCaching も抑止）
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s",
					defined( 'CUERDA_META_REVISION_STATUS' ) ? CUERDA_META_REVISION_STATUS : '_cuerda_revision_status',
					'cuerda_revision_status'
				)
			);
		}

		// フラグを立てて再実行を防止（オートロード不要）
		update_option( 'cuerda_rev_status_migrated', 1, false );
	}
	add_action( 'admin_init', 'cuerda_maybe_migrate_rev_status_once', 9 );
endif;

/**
各オプション適用配信先リスト
 */
function cuerda_get_distribution_targets_all() {
	static $targets = null;
	if ( $targets === null ) {
		$targets = array(
			'post_exclude_default'      => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'title'                     => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'blogdescription'           => array( 'def', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'after_date'                => array( 'def', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'after_modified'            => array( 'def', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'expire'                    => array( 'lnr', 'ant' ),
			'posts_per_page'            => array( 'def', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'category__absolute'        => array( 'goo', 'dcm' ),
			'category__in'              => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'category__not_in'          => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'tag__in'                   => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'tag__not_in'               => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'tag__not_in_ggn'           => array( 'gnf' ),
			'tag__not_in_gnp'           => array( 'gnf' ),
			'tag__not_in_gst'           => array( 'gnf' ),
			'author__in'                => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'author__not_in'            => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'exclude_posts'             => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'ttl'                       => array( 'spb', 'snf', 'gnf' ),
			'rel_count'                 => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'rel_newpost_count'         => array( 'lnr' ),
			'rel_tag'                   => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'rel__not_tag'              => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'strip_shortcodes'          => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'image'                     => array( 'lnr' ),
			'icatch'                    => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'video'                     => array( 'goo', 'snf', 'lnr' ),
			'exclude_imgauthor'         => array( 'lnr' ),
			'suppress_duplicate_image_caption' => array( 'lnr' ),
			'add_icatch'                => array( 'trl', 'gnf', 'snf' ),
			'hide_icatch_caption'       => array( 'trl', 'gnf', 'snf' ),
			'hide_icatch_credit'        => array( 'trl', 'gnf', 'snf' ),
			'enclosure_alt'             => array( 'ynf', 'yjt', 'goo', 'gnf', 'ldn', 'isn', 'trl' ),
			'cf_creator'                => array( 'ynf', 'yjt', 'goo', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_creator_url'            => array( 'trl' ),
			'cf_tailoutput'             => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'content_source'            => array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'alink'                     => array( 'goo', 'lnr', 'trl', 'snf', 'gnf' ),
			'atag'                      => array( 'trl' ),
			'table'                     => array( 'yjt', 'dcm', 'spb', 'gnf', 'lnr', 'trl' ),
			'text_html'                 => array( 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'regular_expression_delete' => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'analytics'                 => array( 'snf', 'gnf' ),
			'analytics_gn'              => array( 'gnf' ),
			'analytics_st'              => array( 'gnf' ),
			'area_city'                 => array( 'ynf', 'goo', 'spb', 'lnr' ),
			'copyright'                 => array( 'goo', 'dcm', 'spb', 'gnf', 'ant' ),
			'logo'                      => array( 'snf', 'gnf' ),
			'wide_logo'                 => array( 'gnf' ),
			'darkmodelogo'              => array( 'snf' ),
			'rel_ad'                    => array( 'snf' ),
			'rel_link1'                 => array( 'snf' ),
			'rel_title1'                => array( 'snf' ),
			'rel_thumbnail1'            => array( 'snf' ),
			'rel_advertiser1'           => array( 'snf' ),
			'rel_link2'                 => array( 'snf' ),
			'rel_title2'                => array( 'snf' ),
			'rel_thumbnail2'            => array( 'snf' ),
			'rel_advertiser2'           => array( 'snf' ),
			'sentence_delete'           => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' ),
			'table_inline'              => array( 'yjt', 'gnf', 'trl' ),
			'table_inline_delimiter'    => array( 'yjt', 'gnf', 'trl' ),
			'thumbnail'                 => array( 'snf' ),
			'articletype'               => array( 'ynf' ),
			'output_summary'            => array( 'ynf' ),
			'multi_paragraph_images'    => array( 'ynf' ),
			'paragraph_heading'         => array( 'ynf' ),
			'ftp_put'                   => array( 'ynf' ),
			'ftp_server'                => array( 'ynf' ),
			'ftp_user_name'             => array( 'ynf' ),
			'ftp_password'              => array( 'ynf' ),
			'ftp_remote_dir'            => array( 'ynf' ),
			'id'                        => array( 'ynf' ),
			'ldap_user'                 => array( 'ynf' ),
			'ldap_pass'                 => array( 'ynf' ),
			'ynf_category'              => array( 'ynf' ),
			'rel_photo'                 => array( 'ynf' ),
			'rel_photo_url'             => array( 'ynf' ),
			'cf_rel_photo_title'        => array( 'ynf' ),
			'cf_rel_photo_url'          => array( 'ynf' ),
			'rel_cf_use'                => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_info'               => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_1_title'            => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_1_url'              => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_2_title'            => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_2_url'              => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_3_title'            => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_3_url'              => array( 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'gnf', 'lnr', 'ldn', 'isn', 'trl' ),
			'cf_rel_4_title'            => array( 'ynf', 'yjt', 'goo', 'spb', 'lnr' ),
			'cf_rel_4_url'              => array( 'ynf', 'yjt', 'goo', 'spb', 'lnr' ),
			'cf_rel_5_title'            => array( 'ynf', 'yjt', 'goo', 'spb', 'lnr' ),
			'cf_rel_5_url'              => array( 'ynf', 'yjt', 'goo', 'spb', 'lnr' ),
			'gnf_category'              => array( 'gnf' ),
			'spb_category'              => array( 'spb' ),
		);
	}
	return $targets;
}

	/**
	 * 設定項目に対応する配信先一覧を取得する.
	 *
	 * @param string $option 設定項目のキー.
	 * @return array
	 */
function cuerda_get_distribution_targets( $option ) {
	$targets = cuerda_get_distribution_targets_all();
	return $targets[ $option ] ?? array();
}

/**
 * Sanitize the opt-in YNF article mode.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function cuerda_ynf_sanitize_multi_paragraph_images( $value ) {
	return '1' === (string) $value ? '1' : '0';
}

/**
 * Restrict YNF paragraph boundaries to one HTML heading level.
 *
 * @param mixed $value Submitted value.
 * @return string
 */
function cuerda_ynf_sanitize_paragraph_heading( $value ) {
	return in_array( $value, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ? $value : 'h2';
}

	/**
	 * 一般的な設定値を取得する.
	 *
	 * @param string $code 設定対象の ISP コード.
	 * @return array
	 */
function cuerda_get_general_settings( $code ) {
	$settings = array(

		// ***************************
		// 基本設定
		// ***************************

		// 投稿ステータス設定
		'post_status_default_label'               => __( 'Post Statuses to Include', 'cuerda-feed-total' ),
		'post_status_default_info1'               => __( 'If left blank, the default is "publish,draft,private,pending,trash" (Published, Draft, Private, Pending Review, Trash). Normally, this does not need to be changed. However, if you have customized your site by modifying or adding post statuses, set the corresponding values here. For multiple statuses, separate them with commas.', 'cuerda-feed-total' ),
		'post_status_default_info2'               => '',
		'post_status_default_info3'               => __( 'Example => publish,draft,private,pending,trash,future', 'cuerda-feed-total' ),
		'post_status_default_unit'                => '',
		'post_status_default_value'               => '',

		// 投稿タイプ設定
		'post_type_default_label'                 => __( 'Post Types to Include', 'cuerda-feed-total' ),
		'post_type_default_info1'                 => __( 'If left blank, the default is "post". Normally, this does not need to be changed. However, if you have customized your site by modifying or adding post types, set the corresponding values here. For multiple post types, separate them with commas.', 'cuerda-feed-total' ),
		'post_type_default_info2'                 => '',
		'post_type_default_info3'                 => __( 'Example => post,page,custom', 'cuerda-feed-total' ),
		'post_type_default_unit'                  => '',
		'post_type_default_value'                 => '',

		// 投稿画面に配信可否チェック
		// 投稿画面に配信可否チェック
		// チェックすると投稿画面に配信コントロールが表示され、配信先毎に配信する・しないを選択できます。
		// 表示する
		'post_ctrl_default_label'                 => __( 'Show distribution controls in the post editor', 'cuerda-feed-total' ),
		'post_ctrl_default_info1'                 => __( 'When checked, a distribution control panel appears in the post editor sidebar, allowing you to enable or disable distribution for each destination.', 'cuerda-feed-total' ),
		'post_ctrl_default_unit'                  => __( 'Show', 'cuerda-feed-total' ),

		'post_exclude_default_default_label'      => __( 'Default distribution for new posts', 'cuerda-feed-total' ),
		'post_exclude_default_default_info1'      => __( 'This setting is applied only once when a new post is created. Existing posts and drafts are not affected.', 'cuerda-feed-total' ),
		'post_exclude_default_default_info2'      => __( 'Even when distribution is enabled by default, other distribution conditions such as categories still apply.', 'cuerda-feed-total' ),
		'post_exclude_default_options'            => array(
			'0' => __( 'Distribute by default', 'cuerda-feed-total' ),
			'1' => __( 'Do not distribute by default', 'cuerda-feed-total' ),
		),

		// YouTube 用のカスタムフィールド名
		'cf_youtube_default_label'                => __( 'Custom field name for YouTube', 'cuerda-feed-total' ),
		'cf_youtube_default_info1'                => __( 'If you specify a YouTube embed in a custom field on the post edit screen, set that custom field’s name here. If the custom field contains either an embed tag or a video embed URL, the YouTube video will be embedded at the beginning of the content for distribution.', 'cuerda-feed-total' ),
		'cf_youtube_default_info2'                => __( '* If the embed tag is written directly in the post content, it will be distributed regardless of this setting.', 'cuerda-feed-total' ),
		'cf_youtube_default_info3'                => '',
		'cf_youtube_default_unit'                 => '',
		'cf_youtube_default_value'                => '',

		// channel/link 設定
		'link_override_default_label'             => __( 'Site URL', 'cuerda-feed-total' ),
		'link_override_default_info1'             => __( 'You usually don\'t need to set anything. Specify this explicitly only if the channel/link element is not output correctly.', 'cuerda-feed-total' ),
		'link_override_default_info2'             => '',
		'link_override_default_info3'             => '',
		'link_override_default_unit'              => '',
		'link_override_default_value'             => '',

		// 関連記事リンクパス設定
		'rel_urlpass_default_label'               => __( 'Related Articles Link Path', 'cuerda-feed-total' ),
		'rel_urlpass_default_info1'               => __( 'Normally, no settings are required. You can change the destination of related article links as follows:<br>▽ Example of a normal article page URL<br>https://sample.com/article/123<br>▽ Example of a modified URL (insert a special directory [front] before the article ID)<br>https://sample.com/article/front/', 'cuerda-feed-total' ),
		'rel_urlpass_default_info2'               => '',
		'rel_urlpass_default_info3'               => '',
		'rel_urlpass_default_unit'                => '',
		'rel_urlpass_default_value'               => '',

		// RSSアクセスログの送信を無効にする
		'optout_log_default_label'                => __( 'Disable RSS Access Log Transmission', 'cuerda-feed-total' ),
		'optout_log_default_info1'                => __( 'Check this box if you do not want the plugin to send access logs (IP address, browser) when an RSS feed is generated.', 'cuerda-feed-total' ),

		// RSSフィードのデバッグ情報の送信を無効にする
		'optout_admininfo_default_label'          => __( 'Disable Debug Info in RSS Feed', 'cuerda-feed-total' ),
		'optout_admininfo_default_info1'          => __( 'Check this box if you do not want admin debugging info (settings output) to appear in the feed when ?admin=true is used.', 'cuerda-feed-total' ),

		// ***************************
		// ispごとの設定
		// ***************************

		// このサイトの名称
		'title_default_label'                     => __( 'This Site Name', 'cuerda-feed-total' ),
		'title_default_info1'                     => __( 'If left blank, the default site title ', 'cuerda-feed-total' ),
		'title_default_info2'                     => __( ' will be used. If you want to use a different name in the RSS feed, enter it here.', 'cuerda-feed-total' ),
		'title_default_info3'                     => '',
		'title_default_unit'                      => '',
		'title_default_value'                     => esc_html( get_bloginfo( 'name' ) ),

		// このサイトのキャッチフレーズ
		'blogdescription_default_label'           => __( 'This Site Tagline', 'cuerda-feed-total' ),
		'blogdescription_default_info1'           => __( 'If left blank, the default site tagline ', 'cuerda-feed-total' ),
		'blogdescription_default_info2'           => __( ' will be used. If you want to use a different tagline in the RSS feed, enter it here.', 'cuerda-feed-total' ),
		'blogdescription_default_info3'           => '',
		'blogdescription_default_unit'            => '',
		'blogdescription_default_value'           => esc_html( get_bloginfo( 'description' ) ),

		// フィード掲載する投稿の公開日
		'after_date_default_label'                => __( 'Number of days for feed inclusion', 'cuerda-feed-total' ),
		'after_date_default_info1'                => __( 'If left blank, the default is ', 'cuerda-feed-total' ),
		'after_date_default_info2'                => __( ' days. Only posts published within this time frame will be included in the feed.', 'cuerda-feed-total' ),
		'after_date_default_info3'                => '',
		'after_date_default_unit'                 => __( 'days ago', 'cuerda-feed-total' ),
		'after_date_default_value'                => 7,
		'after_date_default_min'                  => 0,
		'after_date_default_max'                  => 30,

		// フィード掲載する投稿の更新日
		'after_modified_default_label'            => __( 'Number of days for feed updates inclusion', 'cuerda-feed-total' ),
		'after_modified_default_info1'            => __( 'If left blank, the default is ', 'cuerda-feed-total' ),
		'after_modified_default_info2'            => __( ' days. Only posts updated within this time frame will be included in the feed.', 'cuerda-feed-total' ),
		'after_date_default_info3'                => '',
		'after_modified_default_unit'             => __( 'days ago', 'cuerda-feed-total' ),
		'after_modified_default_value'            => 5,
		'after_modified_default_min'              => 0,
		'after_modified_default_max'              => 180,

		// フィード掲載する最大投稿件数
		'posts_per_page_default_label'            => __( 'Maximum number of posts in feed', 'cuerda-feed-total' ),
		'posts_per_page_default_info1'            => __( 'If left blank, the default is a maximum of ', 'cuerda-feed-total' ),
		'posts_per_page_default_info2'            => __( ' posts included in the feed.', 'cuerda-feed-total' ),
		'posts_per_page_default_info3'            => __( 'This is usually set based on the number of new and updated posts per day. A higher number of posts in the feed may increase server load.', 'cuerda-feed-total' ),
		'posts_per_page_default_unit'             => __( 'posts', 'cuerda-feed-total' ),
		'posts_per_page_default_value'            => 100,
		'posts_per_page_default_min'              => 0,
		'posts_per_page_default_max'              => 100,

		// 記事の有効期限
		'expire_default_label'                    => __( 'Expiration Period for Article on Destination', 'cuerda-feed-total' ),
		'expire_default_info1'                    => __( "If left blank, the default is unlimited. Specify a number of days between 1 and 365 from the article's publication date. Articles that exceed the expiration period will be regularly removed from the destination.", 'cuerda-feed-total' ),
		'expire_default_info2'                    => '',
		'expire_default_info3'                    => '',
		'expire_default_unit'                     => __( ' days', 'cuerda-feed-total' ),
		'expire_default_value'                    => '',
		'expire_default_min'                      => 1,
		'expire_default_max'                      => 365,

		// 先頭に指定するカテゴリ名
		'category__absolute_default_label'        => __( 'Primary Category Name', 'cuerda-feed-total' ),
		'category__absolute_default_info1'        => __( 'The specified category name will be used as the primary category for distribution. Normally, this does not need to be set. However, if the distribution service requires a specific category name to be placed at the beginning, enter it here.', 'cuerda-feed-total' ),
		'category__absolute_default_info2'        => '',
		'category__absolute_default_info3'        => __( 'Example: Entertainment', 'cuerda-feed-total' ),
		'category__absolute_default_unit'         => '',
		'category__absolute_default_value'        => '',

		// 配信するカテゴリー
		'category__in_default_label'              => __( 'Categories to Include in Distribution', 'cuerda-feed-total' ),
		'category__in_default_info1'              => __( 'If left blank, all categories will be included for distribution. Use category IDs separated by commas to specify which categories should be included.', 'cuerda-feed-total' ),
		'category__in_default_info2'              => '',
		'category__in_default_info3'              => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'category__in_default_unit'               => '',
		'category__in_default_value'              => '',

		// 配信から除外するカテゴリー
		'category__not_in_default_label'          => __( 'Categories to Exclude from Distribution', 'cuerda-feed-total' ),
		'category__not_in_default_info1'          => __( 'If left blank, all categories will be included for distribution. Use category IDs separated by commas to specify which categories should be excluded.', 'cuerda-feed-total' ),
		'category__not_in_default_info2'          => '',
		'category__not_in_default_info3'          => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'category__not_in_default_unit'           => '',
		'category__not_in_default_value'          => '',

		// 配信するタグ
		'tag__in_default_label'                   => __( 'Tags to Include in Distribution', 'cuerda-feed-total' ),
		'tag__in_default_info1'                   => __( 'If left blank, all tags will be included for distribution. Use tag IDs separated by commas to specify which tags should be included.', 'cuerda-feed-total' ),
		'tag__in_default_info2'                   => '',
		'tag__in_default_info3'                   => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'tag__in_default_unit'                    => '',
		'tag__in_default_value'                   => '',

		// 配信から除外するタグ
		'tag__not_in_default_label'               => __( 'Tags to Exclude from Distribution', 'cuerda-feed-total' ),
		'tag__not_in_default_info1'               => __( 'If left blank, all tags will be included for distribution. Use tag IDs separated by commas to specify which tags should be excluded.', 'cuerda-feed-total' ),
		'tag__not_in_default_info2'               => '',
		'tag__not_in_default_info3'               => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'tag__not_in_default_unit'                => '',
		'tag__not_in_default_value'               => '',

		// グノシー配信のみ除外するタグ
		'tag__not_in_ggn_default_label'           => __( 'Tags to exclude for Gunosy distribution only', 'cuerda-feed-total' ),
		'tag__not_in_ggn_default_info1'           => __( 'Enter the IDs of tags to be excluded from Gunosy distribution only, separated by commas.', 'cuerda-feed-total' ),
		'tag__not_in_ggn_default_info2'           => '',
		'tag__not_in_ggn_default_info3'           => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'tag__not_in_ggn_default_unit'            => '',
		'tag__not_in_ggn_default_value'           => '',

		// ニュースライト配信のみ除外するタグ
		'tag__not_in_gnp_default_label'           => __( 'Tags to exclude for News Lite distribution only', 'cuerda-feed-total' ),
		'tag__not_in_gnp_default_info1'           => __( 'Enter the IDs of tags to be excluded from News Lite distribution only, separated by commas.', 'cuerda-feed-total' ),
		'tag__not_in_gnp_default_info2'           => '',
		'tag__not_in_gnp_default_info3'           => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'tag__not_in_gnp_default_unit'            => '',
		'tag__not_in_gnp_default_value'           => '',

		// auサービスToday配信のみ除外するタグ
		'tag__not_in_gst_default_label'           => __( 'Tags to exclude for au Service Today distribution only', 'cuerda-feed-total' ),
		'tag__not_in_gst_default_info1'           => __( 'Enter the IDs of tags to be excluded from au Service Today distribution only, separated by commas.', 'cuerda-feed-total' ),
		'tag__not_in_gst_default_info2'           => '',
		'tag__not_in_gst_default_info3'           => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'tag__not_in_gst_default_unit'            => '',
		'tag__not_in_gst_default_value'           => '',

		// 関連リンクから除外するタグ
		'rel__not_tag_default_label'              => __( 'Tags to Exclude from Related Links', 'cuerda-feed-total' ),
		'rel__not_tag_default_info1'              => __( 'If no setting is configured, posts with all tags are eligible as related links. If you want to exclude posts with specific tags from related links, specify the IDs of the tags to exclude, separated by commas, using the tag information below.', 'cuerda-feed-total' ),
		'rel__not_tag_default_info2'              => '',
		'rel__not_tag_default_info3'              => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'rel__not_tag_default_unit'               => '',
		'rel__not_tag_default_value'              => '',

		// 配信する著者
		'author__in_default_label'                => __( 'Authors to Include in Distribution', 'cuerda-feed-total' ),
		'author__in_default_info1'                => __( 'Specify author IDs separated by commas to include posts from specific authors in the distribution. If left blank, all authors are included.', 'cuerda-feed-total' ),
		'author__in_default_info2'                => '',
		'author__in_default_info3'                => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'author__in_default_unit'                 => '',
		'author__in_default_value'                => '',

		// 配信から除外する著者
		'author__not_in_default_label'            => __( 'Authors to Exclude from Distribution', 'cuerda-feed-total' ),
		'author__not_in_default_info1'            => __( 'Specify author IDs separated by commas to exclude posts from specific authors in the distribution. If left blank, all authors are included.', 'cuerda-feed-total' ),
		'author__not_in_default_info2'            => '',
		'author__not_in_default_info3'            => __( 'Example: 1,2,3', 'cuerda-feed-total' ),
		'author__not_in_default_unit'             => '',
		'author__not_in_default_value'            => '',

		// 配信から除外する投稿
		'post__not_in_default_label'              => __( 'Posts to Exclude from Distribution', 'cuerda-feed-total' ),
		'post__not_in_default_info1'              => __( 'Specify post IDs separated by commas to exclude specific posts from distribution. Example: 1,2,3', 'cuerda-feed-total' ),
		'post__not_in_default_info2'              => '',
		'post__not_in_default_info3'              => __( 'Even if a post is excluded from distribution, it will not be removed from the distribution service. To remove a post from the service, set it to draft or private and wait for the service to process the removal.', 'cuerda-feed-total' ),
		'post__not_in_default_unit'               => '',
		'post__not_in_default_value'              => '',

		// ttl
		'ttl_default_label'                       => __( 'Feed Crawl Frequency', 'cuerda-feed-total' ),
		'ttl_default_info1'                       => __( 'This defines the maximum delay before edits or deletions of published content are reflected on the distribution side. For breaking news or time-sensitive updates, a shorter interval is recommended, though it may increase server load. Specify the value in minutes.If left blank, the default value of ', 'cuerda-feed-total' ),
		'ttl_default_info2'                       => __( ' minutes will be used.', 'cuerda-feed-total' ),
		'ttl_default_info3'                       => '',
		'ttl_default_unit'                        => __( 'minutes', 'cuerda-feed-total' ),
		'ttl_default_value'                       => '',
		'ttl_default_min'                         => 1,
		'ttl_default_max'                         => 60,

		// 関連リンク最大本数 / 外部リンク情報最大本数 / 広告の代替関連記事リンク最大本数
		'rel_count_default_label'                 => __( 'Maximum number of related links', 'cuerda-feed-total' ),
		'rel_count_default_info1'                 => __( 'Specify the maximum number of related article links per article (0-2). If not specified, up to 2 links will be output by default.', 'cuerda-feed-total' ),
		'rel_count_default_info2'                 => '',
		'rel_count_default_info3'                 => '',
		'rel_count_default_unit'                  => __( 'posts', 'cuerda-feed-total' ),
		'rel_count_default_value'                 => '',
		'rel_count_default_min'                   => 0,
		'rel_count_default_max'                   => 2,

		// 外部リンクに新着投稿を含める件数
		'rel_newpost_count_default_label'         => __( 'Include latest posts in external links', 'cuerda-feed-total' ),
		'rel_newpost_count_default_info1'         => __( 'If a number is specified, that many latest posts will be output, regardless of category or tag.', 'cuerda-feed-total' ),
		'rel_newpost_count_default_info2'         => '',
		'rel_newpost_count_default_info3'         => '',
		'rel_newpost_count_default_unit'          => __( 'posts', 'cuerda-feed-total' ),
		'rel_newpost_count_default_value'         => '',
		'rel_newpost_count_default_min'           => 1,
		'rel_newpost_count_default_max'           => 5,

		// 同一タグから関連リンクを出力する
		'rel_tag_default_label'                   => __( 'Related Link Output Method', 'cuerda-feed-total' ),
		'rel_tag_default_info1'                   => __( 'By default, related links are generated from the same category in descending order of date. Checking this option will generate related links from the same tag instead. If posts are consistently tagged, this can increase relevance and click-through rates.', 'cuerda-feed-total' ),
		'rel_tag_default_info2'                   => '',
		'rel_tag_default_info3'                   => '',
		'rel_tag_default_unit'                    => __( 'Use same tag', 'cuerda-feed-total' ),
		'rel_tag_default_value'                   => '',

		// 投稿に添付された画像メディアの配信
		'image_default_label'                     => __( 'Include Attached Images in Distribution', 'cuerda-feed-total' ),
		'image_default_info1'                     => __( 'Check this option to include images attached to posts in the distribution. If you have the rights to display images on external distribution services, it is recommended to enable this option.', 'cuerda-feed-total' ),
		'image_default_info2'                     => '',
		'image_default_info3'                     => '',
		'image_default_unit'                      => __( 'Enable if applicable', 'cuerda-feed-total' ),
		'image_default_value'                     => '',

		// アイキャッチに指定した画像メディアの配信
		'icatch_default_label'                    => __( 'Include Featured Image in Distribution', 'cuerda-feed-total' ),
		'icatch_default_info1'                    => __( 'Check this option to include the featured image attached to posts in the distribution. If you have the rights to display images on external distribution services, it is recommended to enable this option.', 'cuerda-feed-total' ),
		'icatch_default_info2'                    => '',
		'icatch_default_info3'                    => '',
		'icatch_default_unit'                     => __( 'Enable if applicable', 'cuerda-feed-total' ),
		'icatch_default_value'                    => '',

		// 本文冒頭にアイキャッチ画像を出力する
		'add_icatch_default_label'                => __( 'Display Featured Image at Beginning of Content', 'cuerda-feed-total' ),
		'add_icatch_default_info1'                => __( 'Check this option to place the featured image at the beginning of the content. Caption or source information will be automatically added.', 'cuerda-feed-total' ),
		'add_icatch_default_info2'                => '',
		'add_icatch_default_info3'                => '',
		'add_icatch_default_unit'                 => __( 'Enable if applicable', 'cuerda-feed-total' ),
		'add_icatch_default_value'                => '',

		// クレジットを非表示
		'hide_icatch_credit_default_label'        => __( 'Hide credit under featured image', 'cuerda-feed-total' ),
		'hide_icatch_credit_default_info1'        => __( 'If checked, the credit will not be displayed under the featured image at the beginning of the content.', 'cuerda-feed-total' ),
		'hide_icatch_credit_default_info2'        => '',
		'hide_icatch_credit_default_info3'        => '',
		'hide_icatch_credit_default_unit'         => '',
		'hide_icatch_credit_default_value'        => '',

		// キャプションを非表示
		'hide_icatch_caption_default_label'       => __( 'Hide caption under featured image', 'cuerda-feed-total' ),
		'hide_icatch_caption_default_info1'       => __( 'If checked, the caption will not be displayed under the featured image at the beginning of the content.', 'cuerda-feed-total' ),
		'hide_icatch_caption_default_info2'       => '',
		'hide_icatch_caption_default_info3'       => '',
		'hide_icatch_caption_default_unit'        => '',
		'hide_icatch_caption_default_value'       => '',

		// 画像のキャプション
		'enclosure_alt_default_label'             => __( 'Image Caption', 'cuerda-feed-total' ),
		'enclosure_alt_default_info1'             => __( 'By default, the media caption text is used for the image description. If checked, the image title will be used instead.', 'cuerda-feed-total' ),
		'enclosure_alt_default_info2'             => '',
		'enclosure_alt_default_info3'             => '',
		'enclosure_alt_default_unit'              => __( 'Use image title instead of caption', 'cuerda-feed-total' ),
		'enclosure_alt_default_value'             => '',
		'multi_paragraph_images_default_label' => __( 'Multiple paragraphs and images', 'cuerda-feed-total' ),
		'multi_paragraph_images_default_info1' => __( 'Enable heading-based paragraphs and body images for Yahoo! News.', 'cuerda-feed-total' ),
		'multi_paragraph_images_default_info2' => '',
		'multi_paragraph_images_options' => array(
			'0' => __( 'Do not use', 'cuerda-feed-total' ),
			'1' => __( 'Use', 'cuerda-feed-total' ),
		),
		'paragraph_heading_default_label' => __( 'Heading used to separate paragraphs', 'cuerda-feed-total' ),
		'paragraph_heading_default_info1' => __( 'Only the selected heading starts a new paragraph.', 'cuerda-feed-total' ),

		// 投稿に添付された動画メディアの配信
		'video_default_label'                     => __( 'Deliver attached video media from the post', 'cuerda-feed-total' ),
		'video_default_info1'                     => __( 'Check this box to enable delivery of video media associated with the post. It is recommended to check this if you have the rights to display videos on external distribution platforms.', 'cuerda-feed-total' ),
		'video_default_info2'                     => '',
		'video_default_info3'                     => '',
		'video_default_unit'                      => __( 'Enable if available', 'cuerda-feed-total' ),
		'video_default_value'                     => '',

		// item ごとの oa:imgAuthor を出力しない
		'exclude_imgauthor_default_label'         => __( 'Do not output oa:imgAuthor', 'cuerda-feed-total' ),
		'exclude_imgauthor_default_info1'         => __( 'Check this option to suppress the oa:imgAuthor tag in each item.', 'cuerda-feed-total' ),
		'exclude_imgauthor_default_info2'         => '',
		'exclude_imgauthor_default_info3'         => '',
		'exclude_imgauthor_default_unit'          => '',
		'exclude_imgauthor_default_value'         => '',

		'suppress_duplicate_image_caption_default_label' => __( 'Prevent duplicate image captions', 'cuerda-feed-total' ),
		'suppress_duplicate_image_caption_default_info1' => __( 'When checked, data-caption is prioritized and duplicate caption text is suppressed.', 'cuerda-feed-total' ),
		'suppress_duplicate_image_caption_default_info2' => '',
		'suppress_duplicate_image_caption_default_info3' => '',
		'suppress_duplicate_image_caption_default_unit'  => '',
		'suppress_duplicate_image_caption_default_value' => '',

		// 著作者表示用のカスタムフィールド名 OR 画像の出典元情報のカスタムフィールド名
		'cf_creator_default_label'                => __( 'Custom Field Name for Author Display', 'cuerda-feed-total' ),
		'cf_creator_default_info1'                => __( 'If a custom field is used to display the author in the post, enter its name here. The feed will use this value instead of the default post author.', 'cuerda-feed-total' ),
		'cf_creator_default_info2'                => __( 'If left blank, "This Site Name" will be displayed.', 'cuerda-feed-total' ),
		'cf_creator_default_info3'                => __( 'If "This Site Name" is also blank, the post author name will be displayed.', 'cuerda-feed-total' ),
		'cf_creator_default_unit'                 => '',
		'cf_creator_default_value'                => '',

		// 画像の出典元情報のURLカスタムフィールド名
		'cf_creator_url_default_label'            => __( 'Custom Field Name for Image Source URL', 'cuerda-feed-total' ),
		'cf_creator_url_default_info1'            => __( 'If "Include Featured Image in Distribution" is checked, you also need to specify the image source URL. If you have a custom field in the post editor that contains the image source URL, enter its name here. If left blank or if the custom field does not contain source information, the name of the distribution source will be used instead.', 'cuerda-feed-total' ),
		'cf_creator_url_default_info2'            => '',
		'cf_creator_url_default_info3'            => '',
		'cf_creator_url_default_unit'             => '',
		'cf_creator_url_default_value'            => '',

		// 投稿本文の末尾に出力するカスタムフィールド名
		'cf_tailoutput_default_label'             => __( 'Custom field name to append at the end of the post content', 'cuerda-feed-total' ),
		'cf_tailoutput_default_info1'             => __( 'If you want to append custom information (such as “Author bio”) at the end of the post content, enter the custom field name here.', 'cuerda-feed-total' ),
		'cf_tailoutput_default_info2'             => '',
		'cf_tailoutput_default_info3'             => '',
		'cf_tailoutput_default_unit'              => '',
		'cf_tailoutput_default_value'             => '',
		'content_source_default_label'             => __( 'Content generation method', 'cuerda-feed-total' ),
		'content_source_default_info1'             => __( 'Choose the source HTML used for the feed content body.', 'cuerda-feed-total' ),
		'content_source_default_info2'             => __( 'To use the theme RSS content template, create a directory named "cuerda-feed" in your active theme directory and place a file named "content.php" inside it.', 'cuerda-feed-total' ),
		'content_source_default_info3'             => __( 'When a child theme is active, the template in the child theme takes precedence.', 'cuerda-feed-total' ),
		'content_source_default_path_label'        => __( 'Template path:', 'cuerda-feed-total' ),
		'content_source_default_path'              => __( '/wp-content/themes/your-theme-directory/cuerda-feed/content.php', 'cuerda-feed-total' ),
		'content_source_options'                   => array(
			'post_content'  => __( 'Use the WordPress post content', 'cuerda-feed-total' ),
			'theme_template' => __( 'Use the theme RSS content template', 'cuerda-feed-total' ),
		),

		// a リンクを除去しアンカーテキストを残す
		'alink_default_label'                     => __( 'Remove &lt;a&gt; Links', 'cuerda-feed-total' ),
		'alink_default_info1'                     => __( 'If checked, &lt;a&gt; tags in the content will be converted to plain text.', 'cuerda-feed-total' ),
		'alink_default_info2'                     => '',
		'alink_default_info3'                     => '',
		'alink_default_unit'                      => __( 'Remove', 'cuerda-feed-total' ),
		'alink_default_value'                     => '',

		// a タグをアンカーテキストを含め除去する
		'atag_default_label'                      => __( 'Remove &lt;a&gt; tags', 'cuerda-feed-total' ),
		'atag_default_info1'                      => __( 'When checked, &lt;a&gt; start and end tags, along with the anchor text, will be removed from the content.', 'cuerda-feed-total' ),
		'atag_default_info2'                      => '',
		'atag_default_info3'                      => '',
		'atag_default_unit'                       => __( 'Remove', 'cuerda-feed-total' ),
		'atag_default_value'                      => '',

		// table タグを除去する
		'table_default_label'                     => __( 'Remove &lt;table&gt; tags', 'cuerda-feed-total' ),
		'table_default_info1'                     => __( 'When checked, &lt;table&gt; start and end tags, along with the anchor text, will be removed from the content.', 'cuerda-feed-total' ),
		'table_default_info2'                     => '',
		'table_default_info3'                     => '',
		'table_default_unit'                      => __( 'Remove', 'cuerda-feed-total' ),
		'table_default_value'                     => '',

		// 本文がプレーンテキストである
		'text_html_default_label'                 => __( 'Output content as plain text', 'cuerda-feed-total' ),
		'text_html_default_info1'                 => __( 'If checked, HTML tags in the content are stripped and only plain text is output in the RSS feed. Use this if the distribution target does not allow rich HTML.', 'cuerda-feed-total' ),
		'text_html_default_info2'                 => '',
		'text_html_default_info3'                 => '',
		'text_html_default_unit'                  => __( 'Enable', 'cuerda-feed-total' ),
		'text_html_default_value'                 => '',

		// ショートコードを削除する
		'strip_shortcodes_default_label'          => __( 'Remove shortcodes', 'cuerda-feed-total' ),
		'strip_shortcodes_default_info1'          => __( 'If checked, shortcodes in the post are not executed and will be removed from the content.', 'cuerda-feed-total' ),
		'strip_shortcodes_default_info2'          => '',
		'strip_shortcodes_default_info3'          => '',
		'strip_shortcodes_default_unit'           => __( 'Remove', 'cuerda-feed-total' ),
		'strip_shortcodes_default_value'          => '',

		// 連想配列に格納された特定の文字列を削除
		'sentence_delete_default_label'           => __( 'Specific Strings to Remove from Distributed Articles', 'cuerda-feed-total' ),
		'sentence_delete_default_info1'           => __( 'Normally, there is no need to configure this setting. If the distribution service requests the removal of certain strings, you can enter them in this form to automatically remove them from the article before distribution. If there are multiple strings to remove, separate them with commas.', 'cuerda-feed-total' ),
		'sentence_delete_default_info2'           => '',
		'sentence_delete_default_info3'           => __( '* Example: ＞＞Read more here＜＜, Previous page', 'cuerda-feed-total' ),
		'sentence_delete_default_unit'            => '',
		'sentence_delete_default_value'           => '',

		// 連想配列に格納された特定の正規表現を削除
		'regular_expression_delete_default_label' => __( 'Specific Regular Expressions to Remove from Distributed Articles', 'cuerda-feed-total' ),
		'regular_expression_delete_default_info1' => __( 'In most cases, there is no need to set anything here. If a distribution service requests removal of specific content, you can register the corresponding regular expression in this field, and it will be removed from the articles before distribution. If multiple regular expressions are needed, separate them with commas.', 'cuerda-feed-total' ),
		'regular_expression_delete_default_info2' => __( '* If you are unsure about the correct regular expression, please contact Cuerda for assistance.', 'cuerda-feed-total' ),
		'regular_expression_delete_default_info3' => '',
		'regular_expression_delete_default_unit'  => '',
		'regular_expression_delete_default_value' => '',

		// アクセス解析用コード
		'analytics_default_label'                 => __( 'Access Analytics Code', 'cuerda-feed-total' ),
		'analytics_default_info1'                 => __( 'You can use up to one analytics tag, such as Google Analytics.', 'cuerda-feed-total' ),
		'analytics_default_info2'                 => '',
		'analytics_default_info3'                 => '',

		// 「グノシー」用の記事のアクセス解析用コード
		'analytics_gn_default_label'              => __( 'Access Analytics Code for "Gunosy"', 'cuerda-feed-total' ),
		'analytics_gn_default_info1'              => __( 'You can use up to one analytics tag, such as Google Analytics.', 'cuerda-feed-total' ),
		'analytics_gn_default_info2'              => '',
		'analytics_gn_default_info3'              => '',

		// 「auサービスToday」用の記事のアクセス解析用コード
		'analytics_st_default_label'              => __( 'Access Analytics Code for "au Service Today"', 'cuerda-feed-total' ),
		'analytics_st_default_info1'              => __( 'You can use up to one analytics tag, such as Google Analytics.', 'cuerda-feed-total' ),
		'analytics_st_default_info2'              => '',
		'analytics_st_default_info3'              => '',

		// 標準地域コードの自動配信
		'area_city_default_label'                 => __( 'Automatic Distribution of Standard Area Codes', 'cuerda-feed-total' ),
		'area_city_default_info1'                 => __( 'It is recommended to enable this option. Information indicating prefectures and municipalities can be automatically distributed. Even if there is no operation to add tags for the 47 prefecture names, the content of the post body will be analyzed and automatically assigned, which may increase impressions on the distribution platform.', 'cuerda-feed-total' ),
		'area_city_default_info2'                 => __( 'Example: If the phrase "Shōdoshima Town, Shōzu District" appears in the body, the following information will be automatically output: prefecture = 37 (Kagawa Prefecture), city = 37324 (Shōdoshima Town, Shōzu District).', 'cuerda-feed-total' ),
		'area_city_default_info3'                 => '',
		'area_city_default_unit'                  => __( 'Distribute if possible', 'cuerda-feed-total' ),
		'area_city_default_value'                 => '',

		// 当該リソース提供者の copyright
		'copyright_default_label'                 => __( 'Copyright of the Resource Provider', 'cuerda-feed-total' ),
		'copyright_default_info1'                 => __( 'If not specified, copyright will not be output.', 'cuerda-feed-total' ),
		'copyright_default_info2'                 => '',
		'copyright_default_info3'                 => '',
		'copyright_default_unit'                  => '',
		'copyright_default_value'                 => '',

		// ロゴ画像のURL
		'logo_default_label'                      => '',
		'logo_default_info1'                      => '',
		'logo_default_info2'                      => '',
		'logo_default_info3'                      => '',
		'logo_default_unit'                       => '',
		'logo_default_value'                      => '',

		// サイトの横長のロゴ画像のURL
		'wide_logo_default_label'                 => __( 'Wide Logo Image URL for the Site', 'cuerda-feed-total' ),
		'wide_logo_default_info1'                 => __( 'Specify the logo image to be fixed at the top of the Gunosy page. The required image size is 44px in height, and the recommended width is between 100 and 550px.', 'cuerda-feed-total' ),
		'wide_logo_default_info2'                 => '',
		'wide_logo_default_info3'                 => '',
		'wide_logo_default_unit'                  => '',
		'wide_logo_default_value'                 => '',

		// ダークモードに対応したロゴ画像のURL
		'darkmodelogo_default_label'              => __( 'Dark Mode Compatible Logo Image URL', 'cuerda-feed-total' ),
		'darkmodelogo_default_info1'              => __( 'Specify the site logo image compatible with dark mode to be fixed at the top of the SmartView page. For details on image files, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360015778673">Specifying Site Logos / SmartNews Publisher Support Site</a>.', 'cuerda-feed-total' ),
		'darkmodelogo_default_info2'              => '',
		'darkmodelogo_default_info3'              => '',
		'darkmodelogo_default_unit'               => '',
		'darkmodelogo_default_value'              => '',

		// 広告の代替を自動表示
		'rel_ad_default_label'                    => __( 'Automatically Display Alternative Ads', 'cuerda-feed-total' ),
		'rel_ad_default_info1'                    => __( 'When checked, related article links will be displayed with higher priority than ads. Related article links are the latest articles in the same category as the currently displayed article.', 'cuerda-feed-total' ),
		'rel_ad_default_info2'                    => '',
		'rel_ad_default_info3'                    => '',
		'rel_ad_default_unit'                     => __( 'Prioritize related article links whenever possible', 'cuerda-feed-total' ),
		'rel_ad_default_value'                    => '',

		// 【広告1本目】リンクURL
		'rel_link1_default_label'                 => __( '[Ad 1] Link URL', 'cuerda-feed-total' ),
		'rel_link1_default_info1'                 => __( 'The article URL specified in "link" must belong to a domain managed by your company. For details on ad information, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360021466473">Inserting Sponsored Articles or In-house Ads Below Articles</a>.', 'cuerda-feed-total' ),
		'rel_link1_default_info2'                 => '',
		'rel_link1_default_info3'                 => '',
		'rel_link1_default_unit'                  => '',
		'rel_link1_default_value'                 => '',

		// 【広告1本目】記事タイトル
		'rel_title1_default_label'                => __( '[Ad 1] Article Title', 'cuerda-feed-total' ),
		'rel_title1_default_info1'                => __( 'For details on ad information, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360021466473">Inserting Sponsored Articles or In-house Ads Below Articles</a>.', 'cuerda-feed-total' ),
		'rel_title1_default_info2'                => '',
		'rel_title1_default_info3'                => '',
		'rel_title1_default_unit'                 => '',
		'rel_title1_default_value'                => '',

		// 【広告1本目】サムネイル画像 URL
		'rel_thumbnail1_default_label'            => __( '[Ad 1] Thumbnail Image URL', 'cuerda-feed-total' ),
		'rel_thumbnail1_default_info1'            => __( '*Not required<br>Recommended aspect ratio: 4:3, Recommended size: 320 x 240 px', 'cuerda-feed-total' ),
		'rel_thumbnail1_default_info2'            => '',
		'rel_thumbnail1_default_info3'            => '',
		'rel_thumbnail1_default_unit'             => '',
		'rel_thumbnail1_default_value'            => '',

		// 【広告1本目】広告主名
		'rel_advertiser1_default_label'           => __( '[Ad 1] Advertiser Name', 'cuerda-feed-total' ),
		'rel_advertiser1_default_info1'           => __( 'For details on ad information, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360021466473">Inserting Sponsored Articles or In-house Ads Below Articles</a>.', 'cuerda-feed-total' ),
		'rel_advertiser1_default_info2'           => '',
		'rel_advertiser1_default_info3'           => '',
		'rel_advertiser1_default_unit'            => '',
		'rel_advertiser1_default_value'           => '',

		// 【広告2本目】リンクURL
		'rel_link2_default_label'                 => __( '[Ad 2] Link URL', 'cuerda-feed-total' ),
		'rel_link2_default_info1'                 => __( 'The article URL specified in "link" must belong to a domain managed by your company. For details on ad information, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360021466473">Inserting Sponsored Articles or In-house Ads Below Articles</a>.', 'cuerda-feed-total' ),
		'rel_link2_default_info2'                 => '',
		'rel_link2_default_info3'                 => '',
		'rel_link2_default_unit'                  => '',
		'rel_link2_default_value'                 => '',

		// 【広告2本目】記事タイトル
		'rel_title2_default_label'                => __( '[Ad 2] Article Title', 'cuerda-feed-total' ),
		'rel_title2_default_info1'                => __( 'For details on ad information, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360021466473">Inserting Sponsored Articles or In-house Ads Below Articles</a>.', 'cuerda-feed-total' ),
		'rel_title2_default_info2'                => '',
		'rel_title2_default_info3'                => '',
		'rel_title2_default_unit'                 => '',
		'rel_title2_default_value'                => '',

		// 【広告2本目】サムネイル画像 URL
		'rel_thumbnail2_default_label'            => __( '[Ad 2] Thumbnail Image URL', 'cuerda-feed-total' ),
		'rel_thumbnail2_default_info1'            => __( '*Not required<br>Recommended aspect ratio: 4:3, Recommended size: 320 x 240 px', 'cuerda-feed-total' ),
		'rel_thumbnail2_default_info2'            => '',
		'rel_thumbnail2_default_info3'            => '',
		'rel_thumbnail2_default_unit'             => '',
		'rel_thumbnail2_default_value'            => '',

		// 【広告2本目】広告主名
		'rel_advertiser2_default_label'           => __( '[Ad 2] Advertiser Name', 'cuerda-feed-total' ),
		'rel_advertiser2_default_info1'           => __( 'For details on ad information, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360021466473">Inserting Sponsored Articles or In-house Ads Below Articles</a>.', 'cuerda-feed-total' ),
		'rel_advertiser2_default_info2'           => '',
		'rel_advertiser2_default_info3'           => '',
		'rel_advertiser2_default_unit'            => '',
		'rel_advertiser2_default_value'           => '',

		// table タグを p に置換しインライン可する
		'table_inline_default_label'              => __( 'Convert <table> Tags to Inline Elements', 'cuerda-feed-total' ),
		'table_inline_default_info1'              => __( 'If checked, each row within &lt;table&gt; tags in the content will be converted into a single inline row.', 'cuerda-feed-total' ),
		'table_inline_default_info2'              => '',
		'table_inline_default_info3'              => '',
		'table_inline_default_unit'               => __( 'Enable Inline Conversion', 'cuerda-feed-total' ),
		'table_inline_default_value'              => '',

		// table タグを p に置換しインライン可した時のデリミタ
		'table_inline_delimiter_default_label'    => __( 'Column Separator', 'cuerda-feed-total' ),
		'table_inline_delimiter_default_info1'    => __( 'Specify the delimiter used to separate columns when converting &lt;table&gt; tags into inline elements. Example: (":" or "|" etc.)', 'cuerda-feed-total' ),
		'table_inline_delimiter_default_info2'    => '',
		'table_inline_delimiter_default_info3'    => '',
		'table_inline_delimiter_default_unit'     => '',
		'table_inline_delimiter_default_value'    => '',

		// 代替画像のURL
		'thumbnail_default_label'                 => __( 'Alternative Image URL', 'cuerda-feed-total' ),
		'thumbnail_default_info1'                 => __( 'Specify the URL of an alternative image to be displayed in the article list on the distribution platform if no image is associated with the post. (Minimum size: 200×200px, Recommended: 400px or larger)', 'cuerda-feed-total' ),
		'thumbnail_default_info2'                 => '',
		'thumbnail_default_info3'                 => '',
		'thumbnail_default_unit'                  => '',
		'thumbnail_default_value'                 => '',

		// Yahoo!ニュース記事種別
		'articletype_default_label'               => __( 'Yahoo! News Article Type', 'cuerda-feed-total' ),
		'articletype_default_info1'               => __( 'If you are unsure about the article type, please check with the distribution service.', 'cuerda-feed-total' ),
		'articletype_default_info2'               => '',
		'articletype_options'                     => array(
			'straight' => __( 'Contracted as Text News', 'cuerda-feed-total' ),
			'feature'  => __( 'Contracted as Magazine News', 'cuerda-feed-total' ),
		),

		// 記事要約の出力（YNF: /YJNewsFeed/NewsLines/Summary）
		'output_summary_default_label'            => __( 'Output article summary', 'cuerda-feed-total' ),
		'output_summary_default_info1'            => __( 'If checked, a summary will be output in the Summary element for paid article submissions to Yahoo! News.', 'cuerda-feed-total' ),
		'output_summary_default_info2'            => '',
		'output_summary_default_info3'            => '',
		'output_summary_default_unit'             => __( 'Output', 'cuerda-feed-total' ),
		'output_summary_default_value'            => '',

		// 配信先 FTP サーバーへ記事・写真データをPUTする
		'ftp_put_default_label'                   => __( 'Upload to FTP Server', 'cuerda-feed-total' ),
		'ftp_put_default_info1'                   => __( 'If checked, articles and photos will be uploaded to the FTP server configured below.', 'cuerda-feed-total' ),
		'ftp_put_default_info2'                   => '',
		'ftp_put_default_info3'                   => '',
		'ftp_put_default_unit'                    => __( 'Enable FTP Upload', 'cuerda-feed-total' ),
		'ftp_put_default_value'                   => '',

		// FTP サーバーのホスト名
		'ftp_server_default_label'                => __( 'FTP Hostname', 'cuerda-feed-total' ),
		'ftp_server_default_info1'                => __( 'Please check with your distribution provider.', 'cuerda-feed-total' ),
		'ftp_server_default_info2'                => '',
		'ftp_server_default_info3'                => __( '* Example: v2ftp.castle.yahoofs.jp', 'cuerda-feed-total' ),
		'ftp_server_default_unit'                 => '',
		'ftp_server_default_value'                => '',
		'ftp_server_default_placeholder'          => __( 'e.g., v2ftp.castle.yahoofs.jp', 'cuerda-feed-total' ),

		// FTP サーバーのユーザー名
		'ftp_user_name_default_label'             => __( 'FTP Username', 'cuerda-feed-total' ),
		'ftp_user_name_default_info1'             => __( 'Please check with your distribution provider.', 'cuerda-feed-total' ),
		'ftp_user_name_default_info2'             => '',
		'ftp_user_name_default_info3'             => '',
		'ftp_user_name_default_unit'              => '',
		'ftp_user_name_default_value'             => '',

		// FTP サーバーのパスワード
		'ftp_password_default_label'              => __( 'FTP Password', 'cuerda-feed-total' ),
		'ftp_password_default_info1'              => __( 'Please check with your distribution provider.', 'cuerda-feed-total' ),
		'ftp_password_default_info2'              => '',
		'ftp_password_default_info3'              => '',
		'ftp_password_default_unit'               => '',
		'ftp_password_default_value'              => '',

		// FTP サーバーのリモートディレクトリ
		'ftp_remote_dir_default_label'            => __( 'FTP Remote Directory', 'cuerda-feed-total' ),
		'ftp_remote_dir_default_info1'            => __( 'Please check with your distribution provider.', 'cuerda-feed-total' ),
		'ftp_remote_dir_default_info2'            => '',
		'ftp_remote_dir_default_info3'            => __( '* Example setting (do not include a leading slash) → feed', 'cuerda-feed-total' ),
		'ftp_remote_dir_default_unit'             => '',
		'ftp_remote_dir_default_value'            => '',

		// Yahoo!ニュースの媒体コード
		'id_default_label'                        => __( 'Yahoo! News Media Code', 'cuerda-feed-total' ),
		'id_default_info1'                        => __( 'Please check with your distribution provider.', 'cuerda-feed-total' ),
		'id_default_info2'                        => '',
		'id_default_info3'                        => '',
		'id_default_unit'                         => '',
		'id_default_value'                        => '',

		// 関連写真リンクを配信する
		'rel_photo_default_label'                 => __( 'Deliver Related Photo Link', 'cuerda-feed-total' ),
		'rel_photo_default_info1'                 => __( 'If checked, a partner link labeled "Related Photo Link" related to the article can be delivered. The title and destination URL for the link are specified via custom fields.', 'cuerda-feed-total' ),
		'rel_photo_default_info2'                 => '',
		'rel_photo_default_info3'                 => '',
		'rel_photo_default_unit'                  => __( 'Deliver if possible', 'cuerda-feed-total' ),
		'rel_photo_default_value'                 => '',

		// 記事内のリンク画像の遷移先を関連写真リンクとする
		'rel_photo_url_default_label'             => __( 'Use Linked Image Destination as Related Photo Link', 'cuerda-feed-total' ),
		'rel_photo_url_default_info1'             => __( 'Even if the custom fields for the "Related Photo Link" title and destination URL are not set, if an <img> tag in the post is wrapped in an <a> link to a photo page, the link URL will be used as the destination of the "Related Photo Link".', 'cuerda-feed-total' ),
		'rel_photo_url_default_info2'             => '',
		'rel_photo_url_default_info3'             => '',
		'rel_photo_url_default_unit'              => __( 'Deliver if possible', 'cuerda-feed-total' ),
		'rel_photo_url_default_value'             => '',

		// 関連写真リンクのタイトルを指定するカスタムフィールド
		'cf_rel_photo_title_default_label'        => __( 'Custom Field for Related Photo Link Title', 'cuerda-feed-total' ),
		'cf_rel_photo_title_default_info1'        => __( 'This will be prioritized if a custom field for the related photo link is set in the post.<br>Example: Related photo link text', 'cuerda-feed-total' ),
		'cf_rel_photo_title_default_info2'        => '',
		'cf_rel_photo_title_default_info3'        => '',
		'cf_rel_photo_title_default_unit'         => '',
		'cf_rel_photo_title_default_value'        => '',

		// 関連写真リンクのURLを指定するカスタムフィールド
		'cf_rel_photo_url_default_label'          => __( 'Custom Field for Related Photo Link URL', 'cuerda-feed-total' ),
		'cf_rel_photo_url_default_info1'          => __( 'This will be prioritized if a custom field for the related photo link is set in the post.<br>Example: URL of the related photo page', 'cuerda-feed-total' ),
		'cf_rel_photo_url_default_info2'          => '',
		'cf_rel_photo_url_default_info3'          => '',
		'cf_rel_photo_url_default_unit'           => '',
		'cf_rel_photo_url_default_value'          => '',

		// 投稿のカスタムフィールドを関連リンクとする
		'rel_cf_use_default_label'                => __( 'Use custom fields in posts as related links', 'cuerda-feed-total' ),
		'rel_cf_use_default_info1'                => __( 'Normally, related links are generated automatically. When this is checked, related links specified in the post’s custom fields will be prioritized.', 'cuerda-feed-total' ),
		'rel_cf_use_default_info2'                => '',
		'rel_cf_use_default_info3'                => '',
		'rel_cf_use_default_unit'                 => __( 'Enable if available', 'cuerda-feed-total' ),
		'rel_cf_use_default_value'                => '',

		// 関連リンクにカスタムフィールドを用いる説明
		'cf_rel_info_default_label'               => __( 'Custom field names for related link titles', 'cuerda-feed-total' ),
		'cf_rel_info_default_info1'               => __( 'If "Use custom fields in posts as related links" is checked, enter the custom field names that store the title and URL of each related link.', 'cuerda-feed-total' ),
		'cf_rel_info_default_info2'               => '',
		'cf_rel_info_default_info3'               => '',
		'cf_rel_info_default_unit'                => '',
		'cf_rel_info_default_value'               => '',

		// 関連リンク1本目のタイトルを指定するカスタムフィールド名
		'cf_rel_1_title_default_label'            => __( 'Title of link 1', 'cuerda-feed-total' ),
		'cf_rel_1_title_default_info1'            => '',
		'cf_rel_1_title_default_info2'            => '',
		'cf_rel_1_title_default_info3'            => '',
		'cf_rel_1_title_default_unit'             => '',
		'cf_rel_1_title_default_value'            => '',

		// 関連リンク1本目のURLを指定するカスタムフィールド名
		'cf_rel_1_url_default_label'              => 'URL',
		'cf_rel_1_url_default_info1'              => '',
		'cf_rel_1_url_default_info2'              => '',
		'cf_rel_1_url_default_info3'              => '',
		'cf_rel_1_url_default_unit'               => '',
		'cf_rel_1_url_default_value'              => '',

		// 関連リンク2本目のタイトルを指定するカスタムフィールド名
		'cf_rel_2_title_default_label'            => __( 'Title of link 2', 'cuerda-feed-total' ),
		'cf_rel_2_title_default_info1'            => '',
		'cf_rel_2_title_default_info2'            => '',
		'cf_rel_2_title_default_info3'            => '',
		'cf_rel_2_title_default_unit'             => '',
		'cf_rel_2_title_default_value'            => '',

		// 関連リンク2本目のURLを指定するカスタムフィールド名
		'cf_rel_2_url_default_label'              => 'URL',
		'cf_rel_2_url_default_info1'              => '',
		'cf_rel_2_url_default_info2'              => '',
		'cf_rel_2_url_default_info3'              => '',
		'cf_rel_2_url_default_unit'               => '',
		'cf_rel_2_url_default_value'              => '',

		// 関連リンク3本目のタイトルを指定するカスタムフィールド名
		'cf_rel_3_title_default_label'            => __( 'Title of link 3', 'cuerda-feed-total' ),
		'cf_rel_3_title_default_info1'            => '',
		'cf_rel_3_title_default_info2'            => '',
		'cf_rel_3_title_default_info3'            => '',
		'cf_rel_3_title_default_unit'             => '',
		'cf_rel_3_title_default_value'            => '',

		// 関連リンク3本目のURLを指定するカスタムフィールド名
		'cf_rel_3_url_default_label'              => 'URL',
		'cf_rel_3_url_default_info1'              => '',
		'cf_rel_3_url_default_info2'              => '',
		'cf_rel_3_url_default_info3'              => '',
		'cf_rel_3_url_default_unit'               => '',
		'cf_rel_3_url_default_value'              => '',

		// 関連リンク4本目のタイトルを指定するカスタムフィールド名
		'cf_rel_4_title_default_label'            => __( 'Title of link 4', 'cuerda-feed-total' ),
		'cf_rel_4_title_default_info1'            => '',
		'cf_rel_4_title_default_info2'            => '',
		'cf_rel_4_title_default_info3'            => '',
		'cf_rel_4_title_default_unit'             => '',
		'cf_rel_4_title_default_value'            => '',

		// 関連リンク4本目のURLを指定するカスタムフィールド名
		'cf_rel_4_url_default_label'              => 'URL',
		'cf_rel_4_url_default_info1'              => '',
		'cf_rel_4_url_default_info2'              => '',
		'cf_rel_4_url_default_info3'              => '',
		'cf_rel_4_url_default_unit'               => '',
		'cf_rel_4_url_default_value'              => '',

		// 関連リンク5本目のタイトルを指定するカスタムフィールド名
		'cf_rel_5_title_default_label'            => __( 'Title of link 5', 'cuerda-feed-total' ),
		'cf_rel_5_title_default_info1'            => '',
		'cf_rel_5_title_default_info2'            => '',
		'cf_rel_5_title_default_info3'            => '',
		'cf_rel_5_title_default_unit'             => '',
		'cf_rel_5_title_default_value'            => '',

		// 関連リンク5本目のURLを指定するカスタムフィールド名
		'cf_rel_5_url_default_label'              => 'URL',
		'cf_rel_5_url_default_info1'              => '',
		'cf_rel_5_url_default_info2'              => '',
		'cf_rel_5_url_default_info3'              => '',
		'cf_rel_5_url_default_unit'               => '',
		'cf_rel_5_url_default_value'              => '',

		// RSSフィードのLDAPユーザー名
		'ldap_user_default_label'                 => __( 'Basic Authentication Username', 'cuerda-feed-total' ),
		'ldap_user_default_info1'                 => __( 'This setting is usually not required. If Basic Authentication is enabled in a development or testing environment, enter the username.', 'cuerda-feed-total' ),
		'ldap_user_default_info2'                 => '',
		'ldap_user_default_info3'                 => '',
		'ldap_user_default_unit'                  => '',
		'ldap_user_default_value'                 => '',

		// RSSフィードのLDAPパスワード
		'ldap_pass_default_label'                 => __( 'Basic Authentication Password', 'cuerda-feed-total' ),
		'ldap_pass_default_info1'                 => __( 'This setting is usually not required. If Basic Authentication is enabled in a development or testing environment, enter the password.', 'cuerda-feed-total' ),
		'ldap_pass_default_info2'                 => '',
		'ldap_pass_default_info3'                 => '',
		'ldap_pass_default_unit'                  => '',
		'ldap_pass_default_value'                 => '',
	);

	if ( in_array( $code, array( 'ynf' ) ) ) {
		$settings['rel_count_default_info1']  = __( 'Specify the maximum number of related links per article (0-5). Yahoo! News regulations allow up to 5 links, so if not specified, up to 5 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']    = 5;
		$settings['cf_creator_default_info1'] = __( 'If "Include Featured Image in Distribution" is enabled, you need to specify the image credit information.', 'cuerda-feed-total' );
		$settings['cf_creator_default_info2'] = __( 'Enter the name of the custom field used for credit information. If left blank, "This Site Name" will be displayed.', 'cuerda-feed-total' );

	} elseif ( in_array( $code, array( 'yjt' ) ) ) {
		$settings['after_date_default_value'] = 2;
		$settings['rel_count_default_info1']  = __( 'Specify the maximum number of related links per article (0-5). Yahoo! JAPAN Timeline regulations allow up to 5 links, so if not specified, up to 5 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']    = 5;

	} elseif ( in_array( $code, array( 'goo' ) ) ) {
		$settings['after_date_default_value'] = 2;
		$settings['rel_count_default_info1']  = __( 'Specify the maximum number of related links per article (0-5). dmenu News regulations allow up to 3 links, but goo News allows up to 5 links, so if not specified, up to 5 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_value']  = 5;
		$settings['rel_count_default_max']    = 5;

	} elseif ( in_array( $code, array( 'dcm' ) ) ) {
		$settings['after_date_default_value']     = 2;
		$settings['posts_per_page_default_value'] = 50;
		$settings['rel_count_default_info1']      = __( 'Specify the maximum number of related links per article (0-3). docomo media regulations allow up to 3 links, so if not specified, up to 3 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']        = 3;

	} elseif ( in_array( $code, array( 'spb' ) ) ) {
		$settings['ttl_default_value']            = 15;
		$settings['after_date_default_value']     = 2;
		$settings['posts_per_page_default_value'] = 50;
		$settings['rel_count_default_info1']      = __( 'Specify the maximum number of related links per article (0-5). If not specified, up to 5 links will be output by default.', 'cuerda-feed-total' );
		$settings['area_city_default_info2']      = '';
		$settings['rel_count_default_max']        = 5;
		$settings['area_city_default_info1']      = __( 'It is recommended to enable this option. Area and prefecture information can be automatically distributed. Even if there is no operation to add tags for the 47 prefecture names, the content of the post body will be analyzed and automatically assigned.', 'cuerda-feed-total' );

	} elseif ( in_array( $code, array( 'snf' ) ) ) {
		$settings['ttl_default_value']        = 5;
		$settings['after_date_default_value'] = 14;
		$settings['rel_count_default_label']  = __( 'Maximum number of alternative related article links', 'cuerda-feed-total' );
		$settings['rel_count_default_info1']  = __( 'Specify the maximum number of alternative related article links per article (0-2). If not specified, up to 2 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']    = 2;
		$settings['analytics_default_label']  = __( 'Access Analytics Code for "SmartView" Articles', 'cuerda-feed-total' );
		$settings['logo_default_label']       = __( 'Site Logo Image URL (Required)', 'cuerda-feed-total' );
		$settings['logo_default_info1']       = __( 'Specify the site logo image to be fixed at the top of the SmartView page. For details on image files, please refer to <a href="https://publishers.smartnews.com/hc/ja/articles/360015778673">Specifying Site Logos / SmartNews Publisher Support Site</a>.', 'cuerda-feed-total' );

	} elseif ( in_array( $code, array( 'gnf' ) ) ) {
		$settings['ttl_default_value']        = 15;
		$settings['after_date_default_value'] = 3;
		$settings['rel_count_default_info1']  = __( 'Specify the maximum number of related article links per article (0-3). If not specified, up to 3 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']    = 3;
		$settings['analytics_default_label']  = __( 'Access Analytics Code for "NewsPass" Articles', 'cuerda-feed-total' );
		$settings['logo_default_label']       = __( 'Square Logo Image URL for the Site (Required)', 'cuerda-feed-total' );
		$settings['logo_default_info1']       = __( 'Specify the site logo image to be fixed at the top of the Gunosy page. The recommended image size is 120×120px or larger.', 'cuerda-feed-total' );

	} elseif ( in_array( $code, array( 'lnr' ) ) ) {
		$settings['after_date_default_value']     = 2;
		$settings['posts_per_page_default_value'] = 30;
		$settings['rel_count_default_label']      = __( 'Maximum number of external link information', 'cuerda-feed-total' );
		$settings['rel_count_default_info1']      = __( 'Specify the maximum number of external link information per article (0-5). LINE NEWS regulations allow up to 5 links, so if not specified, up to 5 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']        = 5;
		$settings['cf_creator_default_label']     = __( 'Custom Field Name for Image Source Information', 'cuerda-feed-total' );
		$settings['cf_creator_default_info1']     = __( 'If "Include Attached Images in Distribution" is enabled, you can also define image source information.', 'cuerda-feed-total' );
		$settings['cf_creator_default_info2']     = __( 'Enter the name of the custom field used for source information. If left blank, "This Site Name" will be displayed.', 'cuerda-feed-total' );

	} elseif ( in_array( $code, array( 'ldn' ) ) ) {
		$settings['after_modified_default_value'] = 2;
		$settings['rel_count_default_info1']      = __( 'Specify the maximum number of related article links per article (0-3). If not specified, up to 3 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']        = 3;

	} elseif ( in_array( $code, array( 'isn' ) ) ) {
		$settings['after_modified_default_value'] = 2;
		$settings['rel_count_default_info1']      = __( 'Specify the maximum number of related article links per article (0-3). If not specified, up to 3 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']        = 3;

	} elseif ( in_array( $code, array( 'ant' ) ) ) {
		$settings['after_modified_default_value'] = 2;

	} elseif ( in_array( $code, array( 'trl' ) ) ) {
		$settings['after_modified_default_value'] = 2;
		$settings['posts_per_page_default_value'] = 30;
		$settings['rel_count_default_info1']      = __( 'Specify the maximum number of related article links per article (0-3). If not specified, up to 3 links will be output by default.', 'cuerda-feed-total' );
		$settings['rel_count_default_max']        = 3;
		$settings['cf_creator_default_label']     = __( 'Custom Field Name for Image Source Information', 'cuerda-feed-total' );
		$settings['cf_creator_default_info1']     = __( 'If "Include Featured Image in Distribution" is enabled, you need to specify the image source information.', 'cuerda-feed-total' );
		$settings['cf_creator_default_info2']     = __( 'Enter the name of the custom field used for source information. If left blank, "This Site Name" will be displayed.', 'cuerda-feed-total' );

	}
	return $settings;
}

if ( ! function_exists( 'cuerda_get_option_with_default' ) ) {
	/**
	 * Get the option value or fall back to the general settings default.
	 *
	 * @param string $key Option key.
	 * @param string $isp ISP code.
	 * @param string $default_key General settings array key.
	 * @return mixed Option value or default value.
	 */
	function cuerda_get_option_with_default( $key, $isp, $default_key ) {
		$value = get_option( $key, '' );
		if ( $value === '' && function_exists( 'cuerda_get_general_settings' ) ) {
			$settings = cuerda_get_general_settings( $isp );
			$value    = $settings[ $default_key ] ?? '';
		}
		return $value;
	}
}

/**
 * 配信先タイトル一覧を取得
 *
 * @return array
 */
function cuerda_get_distribution_options() {
	return array(
		'def' => array(
			'name' => __( 'RSS2.0', 'cuerda-feed-total' ),
		),
		'ynf' => array(
			'name' => __( 'Yahoo! News (JAPAN)', 'cuerda-feed-total' ),
		),
		'yjt' => array(
			'name' => __( 'Yahoo!JAPAN Timeline (JAPAN)', 'cuerda-feed-total' ),
		),
		'snf' => array(
			'name' => __( 'Smart News (JAPAN)', 'cuerda-feed-total' ),
		),
		'gnf' => array(
			'name' => __( 'Gnossy (JAPAN)', 'cuerda-feed-total' ),
		),
		'lnr' => array(
			'name' => __( 'LINE NEWS (JAPAN)', 'cuerda-feed-total' ),
		),
		'goo' => array(
			'name' => __( 'dmenu News (JAPAN)', 'cuerda-feed-total' ),
		),
		'dcm' => array(
			'name' => __( 'docomo media (JAPAN)', 'cuerda-feed-total' ),
		),
		'spb' => array(
			'name' => __( 'SPORTS BULL (JAPAN)', 'cuerda-feed-total' ),
		),
		'ldn' => array(
			'name' => __( 'Live Door News (JAPAN)', 'cuerda-feed-total' ),
		),
		'isn' => array(
			'name' => __( 'Infoseek News (JAPAN)', 'cuerda-feed-total' ),
		),
		'ant' => array(
			'name' => __( 'antenna* (JAPAN)', 'cuerda-feed-total' ),
		),
		'trl' => array(
			'name' => __( 'TRILL (JAPAN)', 'cuerda-feed-total' ),
		),
	);
}

/**
 * Yahoo! News (JAPAN) Category Mapping Options
 *
 * @return array
 */
function cuerda_get_category_mapping_options() {
	return array(
		'11000000,pol'     => __( 'Politics', 'cuerda-feed-total' ),
		'14000000,soci'    => __( 'Society', 'cuerda-feed-total' ),
		'14024000,peo'     => __( 'People', 'cuerda-feed-total' ),
		'04017000,bus_all' => __( 'Business (All)', 'cuerda-feed-total' ),
		'04008000,brf'     => __( 'Market', 'cuerda-feed-total' ),
		'04008026,biz'     => __( 'Stocks', 'cuerda-feed-total' ),
		'04016000,ind'     => __( 'Industry', 'cuerda-feed-total' ),
		'01022000,ent'     => __( 'Entertainment', 'cuerda-feed-total' ),
		'01011000,musi'    => __( 'Music', 'cuerda-feed-total' ),
		'01005000,movi'    => __( 'Movies', 'cuerda-feed-total' ),
		'10900000,game'    => __( 'Games', 'cuerda-feed-total' ),
		'01029000,asent'   => __( 'Asian Entertainment', 'cuerda-feed-total' ),
		'15000000,spo'     => __( 'Sports (All)', 'cuerda-feed-total' ),
		'15007000,base'    => __( 'Baseball', 'cuerda-feed-total' ),
		'15054000,socc'    => __( 'Soccer', 'cuerda-feed-total' ),
		'15901000,moto'    => __( 'Motorsports', 'cuerda-feed-total' ),
		'15030000,horse'   => __( 'Horse Racing', 'cuerda-feed-total' ),
		'15027000,golf'    => __( 'Golf', 'cuerda-feed-total' ),
		'15900000,fight'   => __( 'Fighting Sports', 'cuerda-feed-total' ),
		'13000000,sci'     => __( 'Science & IT', 'cuerda-feed-total' ),
		'13009000,sctch'   => __( 'Tech', 'cuerda-feed-total' ),
		'04003000,prod'    => __( 'Product', 'cuerda-feed-total' ),
		'91000000,int'     => __( 'International', 'cuerda-feed-total' ),
		'91000000,cn'      => __( 'China & Taiwan', 'cuerda-feed-total' ),
		'91000000,kr'      => __( 'Korea & North Korea', 'cuerda-feed-total' ),
		'91001000,asia'    => __( 'Asia & Oceania', 'cuerda-feed-total' ),
		'91002000,n_ame'   => __( 'North America', 'cuerda-feed-total' ),
		'91003000,s_ame'   => __( 'South America', 'cuerda-feed-total' ),
		'91004000,eurp'    => __( 'Europe', 'cuerda-feed-total' ),
		'91005000,m_est'   => __( 'Middle East & Africa', 'cuerda-feed-total' ),
		'10000000,life'    => __( 'Life', 'cuerda-feed-total' ),
		'07000000,hlth'    => __( 'Health', 'cuerda-feed-total' ),
		'06000000,env'     => __( 'Environment', 'cuerda-feed-total' ),
		'01000000,cul'     => __( 'Culture & Arts', 'cuerda-feed-total' ),
	);
}

/**
 * Gunosy & NewsPass Category Mapping Options
 *
 * @return array
 */
function cuerda_get_gnf_category_mapping_options() {
	return array(
		'politics'      => __( 'Politics', 'cuerda-feed-total' ),
		'economy'       => __( 'Economy', 'cuerda-feed-total' ),
		'society'       => __( 'Society', 'cuerda-feed-total' ),
		'international' => __( 'International', 'cuerda-feed-total' ),
		'technology'    => __( 'Technology', 'cuerda-feed-total' ),
		'sports'        => __( 'Sports', 'cuerda-feed-total' ),
		'entertainment' => __( 'Entertainment', 'cuerda-feed-total' ),
		'column'        => __( 'Column', 'cuerda-feed-total' ),
		'gourmet'       => __( 'Gourmet', 'cuerda-feed-total' ),
		'omoshiro'      => __( 'Interesting (Gunosy) / Trending (NewsPass)', 'cuerda-feed-total' ),
	);
}

/**
 * SPORTS BULL (JAPAN) Category Mapping Options
 *
 * @return array
 */
function cuerda_get_spb_category_mapping_options() {
	return array(
		'climbing'      => __( 'Climbing', 'cuerda-feed-total' ),
		'rugby'         => __( 'Rugby', 'cuerda-feed-total' ),
		'univas'        => __( 'UNIVAS', 'cuerda-feed-total' ),
		'esports'       => __( 'e-Sports', 'cuerda-feed-total' ),
		'instagram'     => __( 'Trending Posts', 'cuerda-feed-total' ),
		'haruko'        => __( 'Virtual Haruko Volleyball', 'cuerda-feed-total' ),
		'lifestyle'     => __( 'Lifestyle', 'cuerda-feed-total' ),
		'business'      => __( 'Sports Business', 'cuerda-feed-total' ),
		'swimming'      => __( 'Swimming', 'cuerda-feed-total' ),
		'dance'         => __( 'Dance', 'cuerda-feed-total' ),
		'etc'           => __( 'Other Sports', 'cuerda-feed-total' ),
		'baseballgate'  => __( 'BASEBALL GATE', 'cuerda-feed-total' ),
		'joshisoccer'   => __( 'High School Girls Soccer', 'cuerda-feed-total' ),
		'jsports'       => __( 'J SPORTS', 'cuerda-feed-total' ),
		'inhightv'      => __( 'Inter-High TV', 'cuerda-feed-total' ),
		'dazn'          => __( 'DAZN', 'cuerda-feed-total' ),
		'cat'           => __( 'COLLEGE ATHLETE TV', 'cuerda-feed-total' ),
		'athletics'     => __( 'Athletics', 'cuerda-feed-total' ),
		'pingpong'      => __( 'Table Tennis', 'cuerda-feed-total' ),
		'menicon'       => __( 'Menicon Cup', 'cuerda-feed-total' ),
		'volleyball'    => __( 'Volleyball', 'cuerda-feed-total' ),
		'harukoyell'    => __( 'Haruko Yell', 'cuerda-feed-total' ),
		'sailing'       => __( 'Sailing', 'cuerda-feed-total' ),
		'asiancup2023'  => __( 'AFC Asian Cup', 'cuerda-feed-total' ),
		'golfnetwork'   => __( 'GOLF NETWORK', 'cuerda-feed-total' ),
		'summary'       => __( 'Summary', 'cuerda-feed-total' ),
		'asics'         => __( 'ASICS', 'cuerda-feed-total' ),
		'extremesports' => __( 'Extreme Sports', 'cuerda-feed-total' ),
		'senbatsu'      => __( 'Senbatsu LIVE!', 'cuerda-feed-total' ),
		'big6tv'        => __( 'Tokyo Big6 Baseball', 'cuerda-feed-total' ),
		'tohto'         => __( 'Tohto University Baseball', 'cuerda-feed-total' ),
		'wintersports'  => __( 'Winter Sports', 'cuerda-feed-total' ),
		'tennis'        => __( 'Tennis', 'cuerda-feed-total' ),
		'soccer'        => __( 'Soccer', 'cuerda-feed-total' ),
		'motorsports'   => __( 'Motorsports', 'cuerda-feed-total' ),
		'vk'            => __( 'Virtual Koshien', 'cuerda-feed-total' ),
		'basketball'    => __( 'Basketball', 'cuerda-feed-total' ),
		'crazy'         => __( 'CRAZY ATHLETES', 'cuerda-feed-total' ),
		'bullsshow'     => __( 'BULL\'S SHOW', 'cuerda-feed-total' ),
		'samuraiblue'   => __( 'Samurai Blue', 'cuerda-feed-total' ),
		'baseball'      => __( 'Baseball', 'cuerda-feed-total' ),
		'businessman'   => __( 'Businessman Monsters', 'cuerda-feed-total' ),
		'hockey'        => __( 'Hockey', 'cuerda-feed-total' ),
		'battle'        => __( 'Sumo & Martial Arts', 'cuerda-feed-total' ),
		'parasports'    => __( 'Parasports', 'cuerda-feed-total' ),
		'taikoku'       => __( 'Sports Superpower', 'cuerda-feed-total' ),
		'golf'          => __( 'Golf', 'cuerda-feed-total' ),
		'cheer'         => __( 'CHEER', 'cuerda-feed-total' ),
		'abema'         => __( 'ABEMA', 'cuerda-feed-total' ),
	);
}

	/**
	 * 配信先ごとのフィード確認ボタンを出力する.
	 *
	 * @param string $code 配信先コード.
	 * @return void
	 */
function cuerda_render_feed_button( $code ) {
	if ( $code === 'xxx' ) {
		return;
	}
	$options = cuerda_get_distribution_options();
	$label   = $options[ $code ]['name'] ?? strtoupper( $code ); // name が無ければ大文字に
	$url     = home_url( '/' ) . '?feed=cuerda_total&' . $code;
	echo '<a id="cuerda_h2_a" class="button-primary" target="_blank" href="' . esc_url( $url ) . '">';
	echo esc_html( $label );
	if ( $code === 'ynf' ) {
		echo esc_html__( ' Open FTP result information for distribution destination', 'cuerda-feed-total' );
	} else {
		echo esc_html__( ' Open RSS', 'cuerda-feed-total' );
	}
	echo '</a>';
}

/**
 * OPTION → post_type 配列化（'post','page' or CSV/配列を許容）
 */
function cuerda_get_total_post_types_option() {
	$raw = get_option( 'cuerda_total_post_type', 'post' );
	if ( is_array( $raw ) ) {
		$pt = array_values( array_filter( array_map( 'strval', $raw ) ) );
	} else {
		$pt = array_filter( array_map( 'trim', explode( ',', (string) $raw ) ) );
	}
	if ( empty( $pt ) ) {
		return array( 'post' );
	}
	return $pt;
}

	/**
	 * 投稿が当該ISP向けに投稿別除外ONか？
	 * _cuerda_post_exclude_{isp} === '1' を真とする。
	 */
if ( ! function_exists( 'cuerda_is_post_excluded_for_isp' ) ) {
	/**
	 * 投稿が指定 ISP 向けに除外されているかを判定する.
	 *
	 * @param int    $post_id 対象の投稿 ID.
	 * @param string $isp 対象の ISP キー.
	 * @return bool
	 */
	function cuerda_is_post_excluded_for_isp( int $post_id, string $isp ): bool {
		$isp = sanitize_key( (string) $isp );
		$key = '_cuerda_post_exclude_' . $isp;
		$val = get_post_meta( $post_id, $key, true );
		return (string) $val === '1';
	}
}

	/**
	 * 有効なISP一覧（option: cuerda_total_choice から 1 のキーを返す）
	 */
if ( ! function_exists( 'cuerda_get_enabled_isps' ) ) {
	/**
	 * 有効化されている ISP キーの一覧を取得する.
	 *
	 * @return array
	 */
	function cuerda_get_enabled_isps(): array {
		$opt = get_option( 'cuerda_total_choice', array() );
		if ( ! is_array( $opt ) ) {
			return array(); }
		$enabled = array();
		foreach ( $opt as $k => $v ) {
			if ( (int) $v === 1 ) {
				$enabled[] = sanitize_key( (string) $k ); }
		}
		return array_values( array_unique( $enabled ) );
	}
}

	/**
	 * ステータスコード（ISP個別に filters で上書き可能）
	 * 既定: create=1, update=2, delete=3, excluded=9
	 */
if ( ! function_exists( 'cuerda_get_status_codes' ) ) {
	/**
	 * ISP ごとのステータスコード定義を取得する.
	 *
	 * @param string $isp 対象の ISP キー.
	 * @return array
	 */
	function cuerda_get_status_codes( string $isp ): array {
		$codes = array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		);
		/**
		 * フィルター: cuerda_status_codes
		 *
		 * @param array  $codes デフォルトのコード配列.
		 * @param string $isp ISP 識別子.
		 */
		return (array) apply_filters( 'cuerda_status_codes', $codes, sanitize_key( $isp ) );
	}
}

	/**
	 * 除外ON時に publish→非publish 同等の withdraw（=delete扱い）を刻むか？
	 * 既定は true。ISPごとに filters でオーバーライド可能。
	 */
if ( ! function_exists( 'cuerda_withdraw_on_exclude' ) ) {
	/**
	 * 除外時に delete 扱いへするかを判定する.
	 *
	 * @param string $isp 対象の ISP キー.
	 * @return bool
	 */
	function cuerda_withdraw_on_exclude( string $isp ): bool {
		$default = true;
		/**
		 * フィルター: cuerda_withdraw_on_exclude
		 *
		 * @param bool   $default 既定値(true).
		 * @param string $isp ISP 識別子.
		 */
		return (bool) apply_filters( 'cuerda_withdraw_on_exclude', $default, sanitize_key( $isp ) );
	}
}

	/**
	 * 保存形式の統一: revision_status は「常に JSON 文字列」で保存する.
	 * 取得時は JSON/配列混在に耐える（配列ならそのまま、壊れていれば空配列）.
	 *
	 * @param int $post_id 対象の投稿 ID.
	 * @return array
	 */
function cuerda_get_revision_status_array( $post_id ) {
	$post_id = (int) $post_id;

	// 1) 正：cuerda_revision_status
	$base = array();
	$raw  = get_post_meta( $post_id, 'cuerda_revision_status', true );

	if ( is_array( $raw ) ) {
		$base = $raw;
	} elseif ( is_string( $raw ) && $raw !== '' ) {
		$decoded = json_decode( $raw, true );
		if ( is_array( $decoded ) ) {
			$base = $decoded;
		}
	}

	// 2) 旧：_cuerda_revision_status（YNF publisher が現状ここに書いている）
	$legacy_raw = get_post_meta( $post_id, '_cuerda_revision_status', true );
	$legacy     = array();

	if ( is_array( $legacy_raw ) ) {
		$legacy = $legacy_raw;
	} elseif ( is_string( $legacy_raw ) && $legacy_raw !== '' ) {
		$decoded = json_decode( $legacy_raw, true );
		if ( is_array( $decoded ) ) {
			$legacy = $decoded;
		}
	}

	// 3) legacy があれば base にマージ（total は予約領域なので触らない）
	if ( ! empty( $legacy ) ) {
		foreach ( $legacy as $k => $v ) {
			if ( 'total' === (string) $k ) {
				continue;
			}
			if ( ! isset( $base[ $k ] ) ) {
				$base[ $k ] = $v;
				continue;
			}
			// 既に存在する場合は shallow merge（配列同士のみ）
			if ( is_array( $base[ $k ] ) && is_array( $v ) ) {
				$base[ $k ] = array_merge( $base[ $k ], $v );
			}
		}

		// 4) 移行：正キーへ保存して旧キー削除
		update_post_meta( $post_id, 'cuerda_revision_status', wp_json_encode( $base ) );
		delete_post_meta( $post_id, '_cuerda_revision_status' );
	}

	return $base;
}

	/**
	 * Save the revision_status array as a JSON string.
	 *
	 * @param int   $post_id 対象の投稿 ID.
	 * @param array $data 保存する revision_status 配列.
	 * @return void
	 */
function cuerda_save_revision_status_array( $post_id, array $data ) {
	$post_id = (int) $post_id;

	if ( empty( $data ) ) {
		delete_post_meta( $post_id, 'cuerda_revision_status' );
		delete_post_meta( $post_id, '_cuerda_revision_status' );
		return;
	}

	update_post_meta( $post_id, 'cuerda_revision_status', wp_json_encode( $data ) );

	// レガシーは寄せたら削除（以後は正キーのみ）
	delete_post_meta( $post_id, '_cuerda_revision_status' );
}

/**
 * 予約キー（システム管理領域）
 */
function cuerda_revision_reserved_keys() {
	return array( 'total' );
}

	/**
	 * ISPごとの投稿ステータス（1/2/3）と更新時刻（GMT）を保存する.
	 * - 既存の total / 他ISP キーは温存
	 * - $isp は sanitize_key、予約キーは拒否
	 *
	 * @param int    $post_id 対象の投稿 ID.
	 * @param string $isp 対象の ISP キー.
	 * @param int    $status 保存するステータスコード.
	 * @return void
	 */
function cuerda_update_isp_revision_status( $post_id, $isp, $status ) {
	$status = (int) $status;
	if ( ! in_array( $status, array( 1, 2, 3 ), true ) ) {
		return;
	}

	$key = sanitize_key( (string) $isp );
	if ( $key === '' || in_array( $key, cuerda_revision_reserved_keys(), true ) ) {
		return;
	}

	$data         = cuerda_get_revision_status_array( $post_id );
	$data[ $key ] = array(
		'status'  => $status,
		'updated' => gmdate( 'Y-m-d H:i:s' ),
	);
	cuerda_save_revision_status_array( $post_id, $data );
}

	/**
	 * ISP エントリを削除する（他キー温存）.
	 *
	 * @param int    $post_id 対象の投稿 ID.
	 * @param string $isp 削除対象の ISP キー.
	 * @return void
	 */
function cuerda_delete_isp_revision_status( $post_id, $isp ) {
	$key = sanitize_key( (string) $isp );
	if ( $key === '' || in_array( $key, cuerda_revision_reserved_keys(), true ) ) {
		return;
	}
	$data = cuerda_get_revision_status_array( $post_id );
	unset( $data[ $key ] );
	cuerda_save_revision_status_array( $post_id, $data );
}

/**
 * ISP別の「日数オプション」を取得（未設定なら general のデフォルトを採用）
 *
 * - オプションが null / '' の場合はデフォルト採用
 * - 数値でなければデフォルト採用
 * - 0 以下は「制限なし（フィルタなし）」扱い（呼び出し側で判定）
 *
 * @param string $isp 対象の ISP キー.
 * @param string $suffix 例: 'after_modified', 'after_date'.
 * @param string $general_key 例: 'after_modified_default_value', 'after_date_default_value'.
 * @return int
 */
function cuerda_get_isp_days_option_or_default( $isp, $suffix, $general_key ) {
	$opt_key = 'cuerda_' . $isp . '_' . $suffix;

	// 第2引数を null にして「未設定」を判別できるようにする
	$raw = get_option( $opt_key, null );

	$general = function_exists( 'cuerda_get_general_settings' ) ? cuerda_get_general_settings() : array();
	$default = isset( $general[ $general_key ] ) ? (int) $general[ $general_key ] : 0;

	// 未設定（空文字 / null）はデフォルト
	if ( $raw === null || $raw === '' ) {
		return $default;
	}

	// 数値以外はデフォルト
	if ( ! is_numeric( $raw ) ) {
		return $default;
	}

	return (int) $raw;
}

	/**
	 * 更新日基準の抽出日数を取得する.
	 *
	 * @param string $isp 対象の ISP キー.
	 * @return int
	 */
function cuerda_get_after_modified_days( $isp ) {
	return cuerda_get_isp_days_option_or_default( $isp, 'after_modified', 'after_modified_default_value' );
}

	/**
	 * 公開日基準の抽出日数を取得する.
	 *
	 * @param string $isp 対象の ISP キー.
	 * @return int
	 */
function cuerda_get_after_date_days( $isp ) {
	return cuerda_get_isp_days_option_or_default( $isp, 'after_date', 'after_date_default_value' );
}


// === XML helpers =========================================================
if ( ! function_exists( 'cuerda_xml_cdata' ) ) {
	/**
	 * Make text safe for use inside <![CDATA[ ... ]]> by removing invalid control chars
	 * and splitting any CDATA terminator occurrences.
	 *
	 * @param string $text Raw text.
	 * @return string Safe text for CDATA.
	 */
	function cuerda_xml_cdata( $text ) {
		$text = (string) $text;
		// Remove disallowed control characters for XML 1.0 (keep TAB/CR/LF)
		$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
		// Split "]]>" which would otherwise terminate CDATA
		return str_replace( ']]>', ']]]]><![CDATA[>', $text );
	}
}

// === YNF RelatedLink normalizer ==============================================
if ( ! function_exists( 'cuerda_ynf_normalize_related_links' ) ) {
	/**
	 * Normalize YNF <RelatedLink> list:
	 * - remove empty/self/duplicate URLs
	 * - keep at most 1 photo (as first, Id=1 if exists)
	 * - cap pc links to option 'cuerda_ynf_rel_count' (0..5)
	 * - cap total links to 6
	 * - reassign Ids from 1..N
	 *
	 * @param array    $links    Each item: ['type'=>'photo'|'pc','title'=>string,'url'=>string].
	 * @param string   $self_url Permalink of the post.
	 * @param int|null $max_pc   Optional override; default reads option (0..5, fallback 5).
	 * @return array<int, array{id:int,type:string,title:string,url:string}>
	 */
	function cuerda_ynf_normalize_related_links( array $links, $self_url = '', $max_pc = null ) {
		$max_pc    = is_null( $max_pc ) ? (int) get_option( 'cuerda_ynf_rel_count', 5 ) : (int) $max_pc;
		$max_pc    = max( 0, min( 5, $max_pc ) );
		$max_total = 6;

		$self = untrailingslashit( (string) $self_url );

		// 1) 前処理：空/自己URL排除・URL正規化・重複排除
		$seen     = array();
		$prepared = array();
		foreach ( $links as $it ) {
			$type  = isset( $it['type'] ) ? strtolower( (string) $it['type'] ) : '';
			$title = isset( $it['title'] ) ? (string) $it['title'] : '';
			$url   = isset( $it['url'] ) ? (string) $it['url'] : '';

			if ( $type !== 'photo' && $type !== 'pc' ) {
				continue; }
			if ( $title === '' || $url === '' ) {
				continue; }

			$norm = untrailingslashit( $url );
			if ( $self !== '' && $norm === $self ) {
				continue; } // 自己URL禁止
			if ( isset( $seen[ $norm ] ) ) {
				continue; }         // 重複URL禁止
			$seen[ $norm ] = true;

			$prepared[] = array(
				'type'  => $type,
				'title' => $title,
				'url'   => $url,
			);
		}

		// 2) 分離（photoは先頭1件のみ）
		$photo = null;
		$pcs   = array();
		foreach ( $prepared as $it ) {
			if ( $it['type'] === 'photo' ) {
				if ( is_null( $photo ) ) {
					$photo = $it; } // 先着のみ
			} else {
				$pcs[] = $it;
			}
		}

		// 3) pc 上限＆総数上限適用
		$pcs   = array_slice( $pcs, 0, $max_pc );
		$stack = array();
		if ( $photo ) {
			$stack[] = $photo; }
		foreach ( $pcs as $p ) {
			if ( count( $stack ) >= $max_total ) {
				break; }
			$stack[] = $p;
		}

		// 4) Id 付与（photo があれば Id=1）
		$out = array();
		$id  = 1;
		foreach ( $stack as $it ) {
			$out[] = array(
				'id'    => $id++,
				'type'  => $it['type'],
				'title' => $it['title'],
				'url'   => $it['url'],
			);
		}
		return $out;
	}
}
// --- YNF: ファイル命名規則（仕様に合わせてここで完全定義可能）
add_filter(
	'cuerda_ynf_build_filenames',
	function ( $names, $post_id, $rev_or_ctx = null, $is_delete = null, $media_arg = null, $icext = null ) {
		// Backward compatibility:
		// - Old style: ($names, $post_id, $ctx_array) where $ctx_array = ['rev'=>.., 'is_delete'=>.., 'media'=>.., 'icext'=>..]
		// - New style: ($names, $post_id, $rev, $is_delete, $media, $icext)
		$rev     = 0;
		$is_del  = false;
		$media   = is_string( $media_arg ) ? $media_arg : '';
		$icext_s = is_string( $icext ) ? $icext : '';

		if ( is_array( $rev_or_ctx ) ) {
			$ctx     = $rev_or_ctx;
			$rev     = isset( $ctx['rev'] ) ? (int) $ctx['rev'] : 0;
			$is_del  = ! empty( $ctx['is_delete'] );
			$media   = isset( $ctx['media'] ) ? (string) $ctx['media'] : $media;
			$icext_s = isset( $ctx['icext'] ) ? (string) $ctx['icext'] : $icext_s;
		} else {
			$rev    = (int) $rev_or_ctx;
			$is_del = (bool) $is_delete;
		}

		// Normalize inputs
		$media = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $media );
		if ( $media === '' ) {
			if ( class_exists( 'Cuerda_Options_Helper' ) && method_exists( 'Cuerda_Options_Helper', 'get' ) ) {
				$media = (string) Cuerda_Options_Helper::get( 'cuerda_ynf_id', '' );
			} else {
				$media = (string) get_option( 'cuerda_ynf_id', '' );
			}
			$media = preg_replace( '/[^A-Za-z0-9_-]/', '', $media );
		}
		if ( $media === '' ) {
			$media = 'cuerda';
		}

		$icext_s = strtolower( preg_replace( '/[^a-z0-9]/', '', (string) $icext_s ) );
		if ( $icext_s === 'jpeg' ) {
			$icext_s = 'jpg';
		}

		// DateId: publisher から渡されたもの（優先）→ meta の固定値 → fallback
		$date_id = '';
		if ( is_array( $rev_or_ctx ) && isset( $rev_or_ctx['date_id'] ) ) {
			$date_id = preg_replace( '/[^0-9]/', '', (string) $rev_or_ctx['date_id'] );
		}

		if ( $date_id === '' && function_exists( 'cuerda_get_revision_status_array' ) ) {
			$st = cuerda_get_revision_status_array( (int) $post_id );
			if ( isset( $st['ynf']['date_id'] ) ) {
				$date_id = preg_replace( '/[^0-9]/', '', (string) $st['ynf']['date_id'] );
			}
		}

		if ( strlen( $date_id ) !== 8 ) {
			$date_id = '';
			if ( is_array( $rev_or_ctx ) && ! empty( $rev_or_ctx['date_id'] ) ) {
				$date_id = preg_replace( '/[^0-9]/', '', (string) $rev_or_ctx['date_id'] );
			}
			if ( strlen( $date_id ) !== 8 ) {
				$date_id = current_time( 'Ymd' );
			}
		}

		// Spec-compliant names
		$news_id = '';
		if ( is_array( $rev_or_ctx ) && isset( $rev_or_ctx['news_id'] ) ) {
			$news_id = preg_replace( '/[^0-9]/', '', (string) $rev_or_ctx['news_id'] );
		}
		if ( 8 !== strlen( $news_id ) ) {
			$news_id = str_pad( (string) (int) $post_id, 8, '0', STR_PAD_LEFT );
		}
		$rev_for_name = $is_del ? 'del' : (string) (int) $rev;

		$names['xml'] = sprintf( '%s-%s-%s-%s.xml', $date_id, $news_id, $media, $rev_for_name );
		if ( $icext_s ) {
			$names['icatch'] = sprintf( '%s-%s-%s-%s-00-view.%s', $date_id, $news_id, $media, $rev_for_name, $icext_s );
		}

		return $names;
	},
	10,
	6
);
if ( ! function_exists( 'cuerda_parse_distribution_ids' ) ) {
	/**
	 * 配信オプションの ID リストを int 配列へ正規化する.
	 *
	 * @param mixed $raw Raw option value.
	 * @return int[]
	 */
	function cuerda_parse_distribution_ids( $raw ): array {
		if ( is_array( $raw ) ) {
			$raw = implode( ',', array_map( 'strval', $raw ) );
		}

		$parts = preg_split( '/\s*,\s*/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) || empty( $parts ) ) {
			return array();
		}

		return array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $parts ),
					static function ( $value ) {
						return $value > 0;
					}
				)
			)
		);
	}
}

if ( ! function_exists( 'cuerda_get_distribution_option_ids' ) ) {
	/**
	 * 指定 ISP の include / exclude オプションを ID 配列で取得する.
	 *
	 * @param string $isp    ISP key.
	 * @param string $suffix Option suffix.
	 * @return int[]
	 */
	function cuerda_get_distribution_option_ids( string $isp, string $suffix ): array {
		$isp    = sanitize_key( (string) $isp );
		$suffix = strtolower( preg_replace( '/[^a-z0-9_]/', '', (string) $suffix ) );

		if ( '' === $isp || '' === $suffix ) {
			return array();
		}

		$option_suffix = 'post__not_in' === $suffix ? 'exclude_posts' : $suffix;
		$option_name   = sprintf( 'cuerda_%s_%s', $isp, $option_suffix );
		$raw           = class_exists( 'Cuerda_Options_Helper' )
			? Cuerda_Options_Helper::opt( $option_name, null )
			: get_option( $option_name, null );

		if ( 'post__not_in' !== $suffix || null !== $raw ) {
			return cuerda_parse_distribution_ids( $raw );
		}

		$legacy_option_name = sprintf( 'cuerda_%s_post__not_in', $isp );
		$legacy_raw         = class_exists( 'Cuerda_Options_Helper' )
			? Cuerda_Options_Helper::opt( $legacy_option_name, '' )
			: get_option( $legacy_option_name, '' );

		return cuerda_parse_distribution_ids( $legacy_raw );
	}
}

if ( ! function_exists( 'cuerda_post_has_any_terms' ) ) {
	/**
	 * 投稿が対象 taxonomy の指定 term のいずれかを持つか判定する.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy key.
	 * @param int[]  $term_ids Term IDs.
	 * @return bool
	 */
	function cuerda_post_has_any_terms( int $post_id, string $taxonomy, array $term_ids ): bool {
		static $cache = array();

		$post_id  = (int) $post_id;
		$taxonomy = sanitize_key( (string) $taxonomy );
		$term_ids = array_values( array_unique( array_map( 'intval', $term_ids ) ) );

		if ( $post_id <= 0 || '' === $taxonomy || empty( $term_ids ) || ! taxonomy_exists( $taxonomy ) ) {
			return false;
		}

		$cache_key = $post_id . ':' . $taxonomy;
		if ( ! isset( $cache[ $cache_key ] ) ) {
			$terms = wp_get_post_terms(
				$post_id,
				$taxonomy,
				array(
					'fields' => 'ids',
				)
			);

			$cache[ $cache_key ] = is_wp_error( $terms )
				? array()
				: array_values( array_unique( array_map( 'intval', (array) $terms ) ) );
		}

		return ! empty( array_intersect( $cache[ $cache_key ], $term_ids ) );
	}
}

if ( ! function_exists( 'cuerda_matches_distribution_policy' ) ) {
	/**
	 * 投稿が指定 ISP の配信 include / exclude 条件を満たすか判定する.
	 *
	 * - *_not_in は *_in より優先
	 * - category__in / tag__in は「1件でも一致すれば可」
	 *
	 * @param int    $post_id Post ID.
	 * @param string $isp     ISP key.
	 * @return bool
	 */
	function cuerda_matches_distribution_policy( int $post_id, string $isp ): bool {
		$post_id = (int) $post_id;
		$isp     = sanitize_key( (string) $isp );
		$post    = get_post( $post_id );

		if ( $post_id <= 0 || '' === $isp || ! ( $post instanceof WP_Post ) ) {
			return false;
		}

		$post__in = cuerda_get_distribution_option_ids( $isp, 'post__in' );
		if ( ! empty( $post__in ) && ! in_array( $post_id, $post__in, true ) ) {
			return false;
		}

		$post__not_in = cuerda_get_distribution_option_ids( $isp, 'post__not_in' );
		if ( in_array( $post_id, $post__not_in, true ) ) {
			return false;
		}

		$author_id        = (int) $post->post_author;
		$author__not_in   = cuerda_get_distribution_option_ids( $isp, 'author__not_in' );
		$author__in       = cuerda_get_distribution_option_ids( $isp, 'author__in' );
		$category__not_in = cuerda_get_distribution_option_ids( $isp, 'category__not_in' );
		$category__in     = cuerda_get_distribution_option_ids( $isp, 'category__in' );
		$tag__not_in      = cuerda_get_distribution_option_ids( $isp, 'tag__not_in' );
		$tag__in          = cuerda_get_distribution_option_ids( $isp, 'tag__in' );

		if ( in_array( $author_id, $author__not_in, true ) ) {
			return false;
		}
		if ( ! empty( $author__in ) && ! in_array( $author_id, $author__in, true ) ) {
			return false;
		}

		if ( ! empty( $category__not_in ) && cuerda_post_has_any_terms( $post_id, 'category', $category__not_in ) ) {
			return false;
		}
		if ( ! empty( $category__in ) && ! cuerda_post_has_any_terms( $post_id, 'category', $category__in ) ) {
			return false;
		}

		if ( ! empty( $tag__not_in ) && cuerda_post_has_any_terms( $post_id, 'post_tag', $tag__not_in ) ) {
			return false;
		}
		if ( ! empty( $tag__in ) && ! cuerda_post_has_any_terms( $post_id, 'post_tag', $tag__in ) ) {
			return false;
		}

		return true;
	}
}

// --- YNF: 対象判定（カテゴリ/タグ/著者などの include/exclude を既存ロジックで判定）
add_filter(
	'cuerda_ynf_should_handle_post',
	function ( $default, $post_id ) {
		// 既に統合判定関数がある場合はそれを使う
		if ( function_exists( 'cuerda_matches_distribution_policy' ) ) {
			return (bool) cuerda_matches_distribution_policy( $post_id, 'ynf' );
		}
		// 無ければ既定（true）のまま
		return $default;
	},
	10,
	2
);
