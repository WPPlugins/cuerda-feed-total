<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * 管理画面（基本設定）向けのオプション定義を取得
 *
 * @return array
 */
function cuerda_get_admin_basic_option_definitions() {
	return array(
		'post_status'      => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'post_type'        => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'post_ctrl'        => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'cf_youtube'       => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'link_override'    => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'rel_urlpass'      => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'optout_log'       => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'optout_admininfo' => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
	);
}

/**
 * 管理画面向けのオプション定義を取得
 *
 * @return array
 */
function cuerda_get_admin_option_definitions() {
	return array(
		'post_exclude_default'      => array(
			'type'      => 'radio',
			'list_type' => null,
		),
		'title'                     => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'blogdescription'           => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'after_date'                => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'after_modified'            => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'expire'                    => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'ynf_category'              => array(
			'type'      => 'mapping',
			'list_type' => null,
		),
		'gnf_category'              => array(
			'type'      => 'mapping',
			'list_type' => null,
		),
		'spb_category'              => array(
			'type'      => 'mapping',
			'list_type' => null,
		),
		'posts_per_page'            => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'category__absolute'        => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'category__in'              => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'category',
		),
		'category__not_in'          => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'category',
		),
		'tag__in'                   => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'tag',
		),
		'tag__not_in'               => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'tag',
		),
		'tag__not_in_ggn'           => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'tag',
		),
		'tag__not_in_gnp'           => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'tag',
		),
		'tag__not_in_gst'           => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'tag',
		),
		'author__in'                => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'author',
		),
		'author__not_in'            => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'author',
		),
		'exclude_posts'             => array(
			'type'      => 'text',
			'list_type' => null,
		), // post__not_in → exclude_posts に変更
		'rel_count'                 => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'rel_tag'                   => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'rel__not_tag'              => array(
			'type'       => 'text',
			'use_ac_box' => true,
			'list_type'  => 'tag',
		),
		'rel_newpost_count'         => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'cf_creator'                => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'cf_tailoutput'             => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'content_source'            => array(
			'type'      => 'content_source',
			'list_type' => null,
		),
		'rel_photo'                 => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'rel_photo_url'             => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'cf_rel_photo_title'        => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'cf_rel_photo_url'          => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'rel_cf_use'                => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'cf_rel_info'               => array(
			'type'      => 'info',
			'list_type' => null,
		),
		'cf_rel_1_title'            => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_1_url'              => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_2_title'            => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_2_url'              => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_3_title'            => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_3_url'              => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_4_title'            => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_4_url'              => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_5_title'            => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'cf_rel_5_url'              => array(
			'type'      => 'cf_rel',
			'list_type' => null,
		),
		'image'                     => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'icatch'                    => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'add_icatch'                => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'hide_icatch_caption'       => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'hide_icatch_credit'        => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'video'                     => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'exclude_imgauthor'         => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'suppress_duplicate_image_caption' => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'enclosure_alt'             => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'cf_creator'                => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'cf_creator_url'            => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'alink'                     => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'atag'                      => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'sentence_delete'           => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'regular_expression_delete' => array(
			'type'      => 'textarea',
			'list_type' => null,
		),
		'text_html'                 => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'strip_shortcodes'          => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'analytics'                 => array(
			'type'      => 'textarea_allow_script',
			'list_type' => null,
		),
		'analytics_gn'              => array(
			'type'      => 'textarea_allow_script',
			'list_type' => null,
		),
		'analytics_st'              => array(
			'type'      => 'textarea_allow_script',
			'list_type' => null,
		),
		'area_city'                 => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'copyright'                 => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'ttl'                       => array(
			'type'      => 'number',
			'list_type' => null,
		),
		'logo'                      => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'wide_logo'                 => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'darkmodelogo'              => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'rel_ad'                    => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'rel_link1'                 => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'rel_title1'                => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'rel_thumbnail1'            => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'rel_advertiser1'           => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'rel_link2'                 => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'rel_title2'                => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'rel_thumbnail2'            => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'rel_advertiser2'           => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'table'                     => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'table_inline'              => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'table_inline_delimiter'    => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'thumbnail'                 => array(
			'type'      => 'url',
			'list_type' => null,
		),
		'articletype'               => array(
			'type'      => 'radio',
			'list_type' => null,
		),
		'output_summary'            => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'multi_paragraph_images'    => array(
			'type' => 'radio',
		),
		'paragraph_heading'         => array(
			'type' => 'heading_select',
		),
		'ftp_put'                   => array(
			'type'      => 'checkbox',
			'list_type' => null,
		),
		'ftp_server'                => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'ftp_user_name'             => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'ftp_password'              => array(
			'type'      => 'password',
			'list_type' => null,
		),
		'ftp_remote_dir'            => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'id'                        => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'ldap_user'                 => array(
			'type'      => 'text',
			'list_type' => null,
		),
		'ldap_pass'                 => array(
			'type'      => 'password',
			'list_type' => null,
		),
	);
}
