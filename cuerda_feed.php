<?php
/*
 * Plugin Name:       Cuerda-Feed-total
 * Plugin URI:        https://cuerda.org/
 * Description:       コンテンツ配信用 RSS フィードのプラグインです。
 * Version:           3.3.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Kimiya Watabe / cuerda
 * Author URI:        https://s317.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */
// cuerda（クエルダ）は本プログラムソースコードの著作権を保有しています。
// Copyright (C) 2020 CUERDA(https://cuerda.org).
if(!defined('ABSPATH')){
die('Forbidden');
}

$ynf_ftp_put_option = get_option('cuerda_ynf_ftp_put', 0);
if($ynf_ftp_put_option == ''){
	$ynf_ftp_put = 0;
}else{
	$ynf_ftp_put = $ynf_ftp_put_option;
}
if($ynf_ftp_put == 1){

	function cuerda_ynf_ftp_function_trans($new_status, $old_status, $post){
		$function_name = 'transition';
		$post_id = $post->ID;
		$post_type = get_post_type($post_id);
		$post_modified = get_post_field('post_modified', $post_id, 'raw');
		$old_modified = get_post_meta($post_id, '_cuerda_old_modified', true);
		$debug_file_path = plugin_dir_path(__FILE__) . 'debug.php'; // デバッグファイル
	
		// 最終更新日時が一定以上経過しているかを確認
		if (strtotime($post_modified) > strtotime($old_modified) + 3) {
			$result = 'OK';
		} else {
			$result = 'NG';
		}
	
		// 前回のリビジョンを取得
		$old_rev = get_post_meta($post_id, '_cuerda_old_rev', true);
		if (empty($old_rev) || $old_rev === '') {
			$old_rev = '';
		}
	
		// 配信する記事の種類を抽出する
		$post_type_accept = get_option('cuerda_total_post_type', 'post');
		if ($post_type_accept == '') {
			$post_type_accept = array('post');
		} else {
			$post_type_accept = explode(",", $post_type_accept); // 正しい変数を参照
		}

		// 処理判定
		if (!in_array($post_type, $post_type_accept) || ($new_status !== 'publish' && $old_status !== 'publish') || $result !== 'OK') {
			return; // スキップ条件
		}
	
		// 処理用のリビジョン
		if ($new_status === 'publish' && $old_status !== 'publish') {
			$rev = 'new';
		} elseif ($new_status === 'publish' && $old_status === 'publish') {
			$rev = $old_rev;
		} else {
			$rev = 'del';
		}

		// 処理前に cuerda_ynf_function_info をリセット
		update_option('cuerda_ynf_function_info', []);

		// debug mode start
		$current_time_tokyo = current_time('Y-m-d H:i:s');
		$on_debug = [
			'time' => $current_time_tokyo,
			'function' => $function_name,
			'post_id' => $post_id,
			'post_type' => $post_type,
			'new_status' => $new_status,
			'old_status' => $old_status,
			'old_modified' => $old_modified,
			'post_modified' => $post_modified,
			'old_rev' => $old_rev,
			'rev' => $rev
		];

		// WPオプションにデバッグ情報を保存
		$existing_debug_info = get_option('cuerda_ynf_function_info', []);
		if (!is_array($existing_debug_info)) {
			$existing_debug_info = [];
		}
		$existing_debug_info[] = $on_debug; // 新しいデバッグ情報を追加
		update_option('cuerda_ynf_function_info', $existing_debug_info);
		// debug mode end
	
		// DISABLE_WP_CRON と ALTERNATE_WP_CRON を考慮した条件分岐
		if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
			if (defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON) {
				// TYPE_B: DISABLE_WP_CRON = true, ALTERNATE_WP_CRON = true
				cuerda_async_ynf_ftp_function($post_id, $new_status, $old_status, $post, $post_modified, $rev, $debug_file_path, $old_rev, $old_modified);
			} else {
				// TYPE_A: DISABLE_WP_CRON = true, ALTERNATE_WP_CRON = null or false
				cuerda_async_ynf_ftp_function($post_id, $new_status, $old_status, $post, $post_modified, $rev, $debug_file_path, $old_rev, $old_modified);
			}
		} else {
			if (defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON) {
				// TYPE_B: DISABLE_WP_CRON = false or null, ALTERNATE_WP_CRON = true
				wp_schedule_single_event(time(), 'cuerda_async_ynf_ftp_function', array($post_id, $new_status, $old_status, $post, $post_modified, $rev, $debug_file_path, $old_rev, $old_modified));
			} else {
				// TYPE_B: DISABLE_WP_CRON = false or null, ALTERNATE_WP_CRON = null or false
				wp_schedule_single_event(time(), 'cuerda_async_ynf_ftp_function', array($post_id, $new_status, $old_status, $post, $post_modified, $rev, $debug_file_path, $old_rev, $old_modified));
			}
		}
	}

	function cuerda_async_ynf_ftp_function($post_id, $new_status, $old_status, $post, $post_modified, $rev, $debug_file_path, $old_rev, $old_modified) {
		$function_name = 'async';

		// デバッグログ（WPオプションに追記）
		$current_time_tokyo = current_time('Y-m-d H:i:s');
		$on_debug = [
			'time' => $current_time_tokyo,
			'function' => $function_name,
			'post_id' => $post_id,
			'new_status' => $new_status,
			'old_status' => $old_status,
			'old_modified' => $old_modified,
			'post_modified' => $post_modified,
			'old_rev' => $old_rev,
			'rev' => $rev
		];

		$existing_debug_info = get_option('cuerda_ynf_function_info', []);
		if (!is_array($existing_debug_info)) {
			$existing_debug_info = [];
		}
		$existing_debug_info[] = $on_debug; // 新しいデバッグ情報を追記
		update_option('cuerda_ynf_function_info', $existing_debug_info);

		$put_ftp_ynf_path = plugin_dir_path(__FILE__) . 'put_ftp_ynf.php';
		if (file_exists($put_ftp_ynf_path)) {
			require_once $put_ftp_ynf_path;
		}
	}
	add_action('transition_post_status',        'cuerda_ynf_ftp_function_trans', 10, 3);
	add_action('cuerda_async_ynf_ftp_function', 'cuerda_async_ynf_ftp_function', 12, 9);
}

// オプションキーの読み込み
require 'cuerda_feed_option.php';
// フィードプログラムのアクションフック
function CFTL_do_feed_cuerda_total(){
	$feed_template_total = plugin_dir_path( __FILE__ ) . 'func_base.php';
	load_template( $feed_template_total );
}
add_action('do_feed_cuerda_total','CFTL_do_feed_cuerda_total');

// 管理メニューのアクションフック
add_action('admin_menu','CFTL_admin_menu_feed_cuerda_total');

// アクションフックのコールバック関数
function CFTL_admin_menu_feed_cuerda_total(){
	add_options_page(
		'cuerda 配信設定',// ページタイトル
		'cuerda 配信設定',// メニュータイトル
		'manage_options',// 権限
		'cuerda_feed_settings',// 固定された安全なメニュースラッグ
		'cuerda_feed_cuerda_total'// コールバック関数
	);
}
// メニュー追加のためのアクションフック
add_action( 'admin_menu', 'CFTL_admin_menu_feed_cuerda_total' );

cuerda_register_cuerda_total();
function cuerda_feed_cuerda_total(){
require 'version.php';

// 設定画面の始まり
require 'cuerda_feed_config_total.php';
//wp_register_style('cuerda-feed-style', false);
//wp_add_inline_style('cuerda-feed-style', $inline_style);
//wp_enqueue_style('cuerda-feed-style');
echo '<div class="wrap">';
echo '<h2>'.$header_name.'</h2>';

// 設定画面
if (!current_user_can('manage_options')){
cuerda_share_Unauthorized();
}else{
echo '<form method="post" action="options.php">';
settings_fields('option-settings-group_total');
do_settings_sections('option-settings-group_total');
CFTL_cuerda_share_enqueue_scripts();
submit_button();

/**********************************
ここから詳細設定
**********************************/
cuerda_share_tab();
cuerda_share_thead();
CFTL_setting_tabblock('total');
CFTL_setting_post_type('total');
CFTL_setting_post_status('total');
CFTL_setting_publish_status('total');
CFTL_setting_expires('total');
CFTL_setting_cf_youtube('total');
//CFTL_setting_nordot_unit_id('total');
//CFTL_setting_nordot_cu_id('total');
CFTL_setting_rel_urlpass('total');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_ynf" class="tab-content">';
echo '<table class="form-table cuerda config_ynf">';
cuerda_share_thead();
cuerda_show_rss('ynf');
CFTL_setting_title('ynf');
CFTL_setting_ynf_category('ynf');
//CFTL_setting_after_date('ynf');
//CFTL_setting_publish_delay('ynf');
//CFTL_setting_cf_publish_delay('ynf');
//CFTL_setting_after_modified('ynf');
//CFTL_setting_posts_per_page('ynf');
//CFTL_setting_category__absolute('ynf');
CFTL_setting_category__in('ynf');
CFTL_setting_category__not_in('ynf');
CFTL_setting_tag__in('ynf');
CFTL_setting_tag__not_in('ynf');
CFTL_setting_rel__not_tag('ynf');
CFTL_setting_author__in('ynf');
CFTL_setting_author__not_in('ynf');
CFTL_setting_post__not_in('ynf');
CFTL_setting_rel_count('ynf');
CFTL_setting_rel_tag('ynf');
CFTL_setting_rel_cf_use('ynf');
CFTL_setting_cf_rel_1_title('ynf');
CFTL_setting_cf_rel_1_url('ynf');
CFTL_setting_cf_rel_2_title('ynf');
CFTL_setting_cf_rel_2_url('ynf');
CFTL_setting_cf_rel_3_title('ynf');
CFTL_setting_cf_rel_3_url('ynf');
CFTL_setting_cf_rel_4_title('ynf');
CFTL_setting_cf_rel_4_url('ynf');
CFTL_setting_cf_rel_5_title('ynf');
CFTL_setting_cf_rel_5_url('ynf');
CFTL_setting_rel_photo('ynf');
CFTL_setting_rel_photo_url('ynf');
CFTL_setting_cf_rel_photo_title('ynf');
CFTL_setting_cf_rel_photo_url('ynf');
//CFTL_setting_rel_manual('ynf');
//CFTL_setting_rel_feeld1('ynf');
//CFTL_setting_rel_feeld2('ynf');
//CFTL_setting_rel_feeld3('ynf');
//CFTL_setting_rel_nor_set('ynf');
//CFTL_setting_image('ynf');
//CFTL_setting_strip_shortcodes('ynf');
CFTL_setting_icatch('ynf');
//CFTL_setting_cf_tailoutput('ynf');
CFTL_setting_cf_creator('ynf');
//CFTL_setting_article_summary('ynf');
CFTL_setting_enclosure_alt('ynf');
//CFTL_setting_video('ynf');
CFTL_setting_area_city('ynf');
CFTL_setting_sentence_delete('ynf');
CFTL_setting_regular_expression_delete('ynf');
CFTL_setting_articletype();
cuerda_btn_script();
CFTL_setting_ftp_put_ynf();
CFTL_setting_ftp_server('ynf');
CFTL_setting_ftp_user_name('ynf');
CFTL_setting_ftp_password('ynf');
CFTL_setting_ftp_remote_dir('ynf');
CFTL_setting_ynf_id();
CFTL_setting_ldap_user('ynf');
CFTL_setting_ldap_pass('ynf');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_yjt" class="tab-content">';
echo '<table class="form-table cuerda config_yjt">';
cuerda_share_thead();
cuerda_show_rss('yjt');
CFTL_setting_title('yjt');
CFTL_setting_blogdescription('yjt');
CFTL_setting_after_date('yjt');
//CFTL_setting_publish_delay('yjt');
//CFTL_setting_cf_publish_delay('yjt');
CFTL_setting_after_modified('yjt');
CFTL_setting_posts_per_page('yjt');
//CFTL_setting_category__absolute('yjt');
CFTL_setting_category__in('yjt');
CFTL_setting_category__not_in('yjt');
CFTL_setting_tag__in('yjt');
CFTL_setting_tag__not_in('yjt');
CFTL_setting_rel__not_tag('yjt');
CFTL_setting_author__in('yjt');
CFTL_setting_author__not_in('yjt');
CFTL_setting_post__not_in('yjt');
CFTL_setting_rel_count('yjt');
CFTL_setting_rel_tag('yjt');
//CFTL_setting_rel_nor_set('yjt');
//CFTL_setting_rel_cf_use('yjt');
//CFTL_setting_cf_rel_1_title('yjt');
//CFTL_setting_cf_rel_1_url('yjt');
//CFTL_setting_cf_rel_2_title('yjt');
//CFTL_setting_cf_rel_2_url('yjt');
//CFTL_setting_cf_rel_3_title('yjt');
//CFTL_setting_cf_rel_3_url('yjt');
//CFTL_setting_cf_rel_4_title('yjt');
//CFTL_setting_cf_rel_4_url('yjt');
//CFTL_setting_cf_rel_5_title('yjt');
//CFTL_setting_cf_rel_5_url('yjt');
//CFTL_setting_rel_feeld('yjt');
CFTL_setting_strip_shortcodes('yjt');
CFTL_setting_image('yjt');
CFTL_setting_icatch('yjt');
CFTL_setting_enclosure_alt('yjt');
//CFTL_setting_video('yjt');
CFTL_setting_cf_tailoutput('yjt');
CFTL_setting_cf_creator('yjt');
//CFTL_setting_area_city('yjt');
CFTL_setting_table('yjt');
CFTL_setting_sentence_delete('yjt');
CFTL_setting_regular_expression_delete('yjt');
CFTL_setting_table_inline('yjt');
CFTL_setting_table_inline_delimiter('yjt');
CFTL_setting_text_html('yjt');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_goo" class="tab-content">';
echo '<table class="form-table cuerda config_goo">';
cuerda_share_thead();
cuerda_show_rss('goo');
CFTL_setting_title('goo');
CFTL_setting_blogdescription('goo');
CFTL_setting_after_date('goo');
CFTL_setting_publish_delay('goo');
CFTL_setting_cf_publish_delay('goo');
CFTL_setting_after_modified('goo');
CFTL_setting_posts_per_page('goo');
CFTL_setting_category__absolute('goo');
CFTL_setting_category__in('goo');
CFTL_setting_category__not_in('goo');
CFTL_setting_tag__in('goo');
CFTL_setting_tag__not_in('goo');
CFTL_setting_author__in('goo');
CFTL_setting_author__not_in('goo');
CFTL_setting_post__not_in('goo');
CFTL_setting_rel_count('goo');
CFTL_setting_rel_tag('goo');
CFTL_setting_rel__not_tag('goo');
//CFTL_setting_rel_cf_use('goo');
//CFTL_setting_cf_rel_1_title('goo');
//CFTL_setting_cf_rel_1_url('goo');
//CFTL_setting_cf_rel_2_title('goo');
//CFTL_setting_cf_rel_2_url('goo');
//CFTL_setting_cf_rel_3_title('goo');
//CFTL_setting_cf_rel_3_url('goo');
//CFTL_setting_cf_rel_4_title('goo');
//CFTL_setting_cf_rel_4_url('goo');
//CFTL_setting_cf_rel_5_title('goo');
//CFTL_setting_cf_rel_5_url('goo');
//CFTL_setting_rel_nor_set('goo');
CFTL_setting_strip_shortcodes('goo');
CFTL_setting_image('goo');
CFTL_setting_icatch('goo');
CFTL_setting_enclosure_alt('goo');
CFTL_setting_video('goo');
CFTL_setting_cf_tailoutput('goo');
CFTL_setting_cf_creator('goo');
CFTL_setting_area_city('goo');
CFTL_setting_alink('goo');
CFTL_setting_sentence_delete('goo');
CFTL_setting_regular_expression_delete('goo');
CFTL_setting_text_html('goo');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_dcm" class="tab-content">';
echo '<table class="form-table cuerda config_dcm">';
cuerda_share_thead();
cuerda_show_rss('dcm');
CFTL_setting_title('dcm');
CFTL_setting_blogdescription('dcm');
CFTL_setting_after_date('dcm');
CFTL_setting_publish_delay('dcm');
CFTL_setting_cf_publish_delay('dcm');
CFTL_setting_after_modified('dcm');
CFTL_setting_posts_per_page('dcm');
CFTL_setting_category__absolute('dcm');
CFTL_setting_category__in('dcm');
CFTL_setting_category__not_in('dcm');
CFTL_setting_tag__in('dcm');
CFTL_setting_tag__not_in('dcm');
CFTL_setting_author__in('dcm');
CFTL_setting_author__not_in('dcm');
CFTL_setting_post__not_in('dcm');
CFTL_setting_rel_count('dcm');
CFTL_setting_rel_tag('dcm');
CFTL_setting_rel__not_tag('dcm');
//CFTL_setting_rel_cf_use('dcm');
//CFTL_setting_cf_rel_1_title('dcm');
//CFTL_setting_cf_rel_1_url('dcm');
//CFTL_setting_cf_rel_2_title('dcm');
//CFTL_setting_cf_rel_2_url('dcm');
//CFTL_setting_cf_rel_3_title('dcm');
//CFTL_setting_cf_rel_3_url('dcm');
//CFTL_setting_cf_rel_4_title('dcm');
//CFTL_setting_cf_rel_4_url('dcm');
//CFTL_setting_cf_rel_5_title('dcm');
//CFTL_setting_cf_rel_5_url('dcm');
//CFTL_setting_rel_nor_set('dcm');
CFTL_setting_cf_tailoutput('dcm');
CFTL_setting_strip_shortcodes('dcm');
CFTL_setting_image('dcm');
CFTL_setting_icatch('dcm');
CFTL_setting_table('dcm');
CFTL_setting_copyright('dcm');
CFTL_setting_sentence_delete('dcm');
CFTL_setting_text_html('dcm');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_spb" class="tab-content">';
echo '<table class="form-table cuerda config_spb">';
cuerda_share_thead();
cuerda_show_rss('spb');
CFTL_setting_spb_category('spb');
CFTL_setting_title('spb');
CFTL_setting_blogdescription('spb');
CFTL_setting_ttl('spb');
CFTL_setting_after_date('spb');
//CFTL_setting_publish_delay('spb');
//CFTL_setting_cf_publish_delay('spb');
CFTL_setting_after_modified('spb');
CFTL_setting_posts_per_page('spb');
//CFTL_setting_category__absolute('spb');
CFTL_setting_category__in('spb');
CFTL_setting_category__not_in('spb');
CFTL_setting_tag__in('spb');
CFTL_setting_tag__not_in('spb');
CFTL_setting_author__in('spb');
CFTL_setting_author__not_in('spb');
CFTL_setting_post__not_in('spb');
CFTL_setting_rel_count('spb');
CFTL_setting_rel_tag('spb');
CFTL_setting_rel__not_tag('spb');
//CFTL_setting_rel_cf_use('spb');
//CFTL_setting_cf_rel_1_title('spb');
//CFTL_setting_cf_rel_1_url('spb');
//CFTL_setting_cf_rel_2_title('spb');
//CFTL_setting_cf_rel_2_url('spb');
//CFTL_setting_cf_rel_3_title('spb');
//CFTL_setting_cf_rel_3_url('spb');
//CFTL_setting_cf_rel_4_title('spb');
//CFTL_setting_cf_rel_4_url('spb');
//CFTL_setting_cf_rel_5_title('spb');
//CFTL_setting_cf_rel_5_url('spb');
//CFTL_setting_rel_nor_set('spb');
//CFTL_setting_image('spb');
CFTL_setting_cf_tailoutput('spb');
CFTL_setting_strip_shortcodes('spb');
CFTL_setting_icatch('spb');
CFTL_setting_table('spb');
CFTL_setting_copyright('spb');
CFTL_setting_area_city('spb');
CFTL_setting_sentence_delete('spb');
CFTL_setting_regular_expression_delete('spb');
CFTL_setting_text_html('spb');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_snf" class="tab-content">';
echo '<table class="form-table cuerda config_snf">';
cuerda_share_thead();
cuerda_show_rss('snf');
CFTL_setting_title('snf');
CFTL_setting_blogdescription('snf');
CFTL_setting_ttl('snf');
CFTL_setting_after_date('snf');
CFTL_setting_publish_delay('snf');
CFTL_setting_cf_publish_delay('snf');
CFTL_setting_after_modified('snf');
CFTL_setting_posts_per_page('snf');
CFTL_setting_category__in('snf');
CFTL_setting_category__not_in('snf');
CFTL_setting_tag__in('snf');
CFTL_setting_tag__not_in('snf');
CFTL_setting_author__in('snf');
CFTL_setting_author__not_in('snf');
CFTL_setting_post__not_in('snf');
CFTL_setting_rel_count('snf');
CFTL_setting_rel_tag('snf');
CFTL_setting_rel__not_tag('snf');
//CFTL_setting_rel_cf_use('snf');
//CFTL_setting_cf_rel_1_title('snf');
//CFTL_setting_cf_rel_1_url('snf');
//CFTL_setting_cf_rel_2_title('snf');
//CFTL_setting_cf_rel_2_url('snf');
//CFTL_setting_cf_rel_3_title('snf');
//CFTL_setting_cf_rel_3_url('snf');
//CFTL_setting_cf_rel_4_title('snf');
//CFTL_setting_cf_rel_4_url('snf');
//CFTL_setting_cf_rel_5_title('snf');
//CFTL_setting_cf_rel_5_url('snf');
//CFTL_setting_rel_nor_set('snf');
CFTL_setting_cf_tailoutput('snf');
CFTL_setting_strip_shortcodes('snf');
CFTL_setting_image('snf');
CFTL_setting_video('snf');
CFTL_setting_icatch('snf');
CFTL_setting_cf_creator('snf');
CFTL_setting_logo('snf');
CFTL_setting_darkmodelogo('snf');
CFTL_setting_thumbnail('snf');
CFTL_setting_analytics('snf');
CFTL_setting_rel_ad('snf');
CFTL_setting_rel_link1('snf');
CFTL_setting_rel_title1('snf');
CFTL_setting_rel_thumbnail1('snf');
CFTL_setting_rel_advertiser1('snf');
CFTL_setting_rel_link2('snf');
CFTL_setting_rel_title2('snf');
CFTL_setting_rel_thumbnail2('snf');
CFTL_setting_rel_advertiser2('snf');
CFTL_setting_sentence_delete('snf');
CFTL_setting_regular_expression_delete('snf');
CFTL_setting_text_html('snf');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_gnf" class="tab-content">';
echo '<table class="form-table cuerda config_gnf">';
cuerda_share_thead();
cuerda_show_rss('gnf');
CFTL_setting_gnf_category();
CFTL_setting_title('gnf');
CFTL_setting_blogdescription('gnf');
CFTL_setting_ttl('gnf');
CFTL_setting_after_date('gnf');
CFTL_setting_publish_delay('gnf');
CFTL_setting_cf_publish_delay('gnf');
CFTL_setting_after_modified('gnf');
CFTL_setting_posts_per_page('gnf');
CFTL_setting_category__in('gnf');
CFTL_setting_category__not_in('gnf');
CFTL_setting_tag__in('gnf');
CFTL_setting_tag__not_in('gnf');
CFTL_setting_tag__not_in_ggn('gnf');
CFTL_setting_tag__not_in_gnp('gnf');
CFTL_setting_tag__not_in_gst('gnf');
CFTL_setting_author__in('gnf');
CFTL_setting_author__not_in('gnf');
CFTL_setting_post__not_in('gnf');
CFTL_setting_rel_count('gnf');
CFTL_setting_rel_tag('gnf');
CFTL_setting_rel__not_tag('gnf');
//CFTL_setting_rel_cf_use('gnf');
//CFTL_setting_cf_rel_1_title('gnf');
//CFTL_setting_cf_rel_1_url('gnf');
//CFTL_setting_cf_rel_2_title('gnf');
//CFTL_setting_cf_rel_2_url('gnf');
//CFTL_setting_cf_rel_3_title('gnf');
//CFTL_setting_cf_rel_3_url('gnf');
//CFTL_setting_cf_rel_4_title('gnf');
//CFTL_setting_cf_rel_4_url('gnf');
//CFTL_setting_cf_rel_5_title('gnf');
//CFTL_setting_cf_rel_5_url('gnf');
//CFTL_setting_rel_nor_set('gnf');
CFTL_setting_cf_tailoutput('gnf');
CFTL_setting_strip_shortcodes('gnf');
CFTL_setting_image('gnf');
CFTL_setting_icatch('gnf');
CFTL_setting_enclosure_alt('gnf');
CFTL_setting_cf_creator('gnf');
CFTL_setting_logo('gnf');
CFTL_setting_wide_logo('gnf');
CFTL_setting_analytics('gnf');
CFTL_setting_analytics_gn('gnf');
//CFTL_setting_analytics_lc('gnf');
CFTL_setting_analytics_st('gnf');
CFTL_setting_copyright('gnf');
CFTL_setting_sentence_delete('gnf');
CFTL_setting_regular_expression_delete('gnf');
CFTL_setting_table('gnf');
CFTL_setting_table_inline('gnf');
CFTL_setting_table_inline_delimiter('gnf');
CFTL_setting_text_html('gnf');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_lnr" class="tab-content">';
echo '<table class="form-table cuerda config_lnr">';
cuerda_share_thead();
cuerda_show_rss('lnr');
CFTL_setting_title('lnr');
CFTL_setting_blogdescription('lnr');
CFTL_setting_after_date('lnr');
CFTL_setting_publish_delay('lnr');
CFTL_setting_cf_publish_delay('lnr');
CFTL_setting_after_modified('lnr');
CFTL_setting_posts_per_page('lnr');
CFTL_setting_category__in('lnr');
CFTL_setting_category__not_in('lnr');
CFTL_setting_tag__in('lnr');
CFTL_setting_tag__not_in('lnr');
CFTL_setting_author__in('lnr');
CFTL_setting_author__not_in('lnr');
CFTL_setting_post__not_in('lnr');
CFTL_setting_rel_count('lnr');
CFTL_setting_rel_tag('lnr');
CFTL_setting_rel__not_tag('lnr');
//CFTL_setting_rel_cf_use('lnf');
//CFTL_setting_cf_rel_1_title('lnf');
//CFTL_setting_cf_rel_1_url('lnf');
//CFTL_setting_cf_rel_2_title('lnf');
//CFTL_setting_cf_rel_2_url('lnf');
//CFTL_setting_cf_rel_3_title('lnf');
//CFTL_setting_cf_rel_3_url('lnf');
//CFTL_setting_cf_rel_4_title('lnf');
//CFTL_setting_cf_rel_4_url('lnf');
//CFTL_setting_cf_rel_5_title('lnf');
//CFTL_setting_cf_rel_5_url('lnf');
//CFTL_setting_rel_nor_set('lnr');
CFTL_setting_cf_tailoutput('lnr');
CFTL_setting_strip_shortcodes('lnr');
CFTL_setting_image('lnr');
CFTL_setting_icatch('lnr');
CFTL_setting_video('lnr');
CFTL_setting_cf_creator('lnr');
CFTL_setting_area_city('lnr');
CFTL_setting_alink('lnr');
CFTL_setting_table('lnr');
CFTL_setting_expire('lnr');
CFTL_setting_sentence_delete('lnr');
CFTL_setting_regular_expression_delete('lnr');
CFTL_setting_text_html('lnr');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_ldn" class="tab-content">';
echo '<table class="form-table cuerda config_ldn">';
cuerda_share_thead();
cuerda_show_rss('ldn');
CFTL_setting_title('ldn');
CFTL_setting_blogdescription('ldn');
CFTL_setting_after_date('ldn');
CFTL_setting_publish_delay('ldn');
CFTL_setting_cf_publish_delay('ldn');
CFTL_setting_after_modified('ldn');
CFTL_setting_posts_per_page('ldn');
CFTL_setting_category__in('ldn');
CFTL_setting_category__not_in('ldn');
CFTL_setting_tag__in('ldn');
CFTL_setting_tag__not_in('ldn');
CFTL_setting_author__in('ldn');
CFTL_setting_author__not_in('ldn');
CFTL_setting_post__not_in('ldn');
CFTL_setting_rel_count('ldn');
CFTL_setting_rel_tag('ldn');
CFTL_setting_rel__not_tag('ldn');
//CFTL_setting_rel_cf_use('ldn');
//CFTL_setting_cf_rel_1_title('ldn');
//CFTL_setting_cf_rel_1_url('ldn');
//CFTL_setting_cf_rel_2_title('ldn');
//CFTL_setting_cf_rel_2_url('ldn');
//CFTL_setting_cf_rel_3_title('ldn');
//CFTL_setting_cf_rel_3_url('ldn');
//CFTL_setting_rel_nor_set('ldn');
CFTL_setting_cf_tailoutput('ldn');
CFTL_setting_strip_shortcodes('ldn');
CFTL_setting_image('ldn');
CFTL_setting_icatch('ldn');
CFTL_setting_enclosure_alt('ldn');
CFTL_setting_cf_creator('ldn');
CFTL_setting_sentence_delete('ldn');
CFTL_setting_regular_expression_delete('ldn');
CFTL_setting_text_html('ldn');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_isn" class="tab-content">';
echo '<table class="form-table cuerda config_isn">';
cuerda_share_thead();
cuerda_show_rss('isn');
CFTL_setting_title('isn');
CFTL_setting_blogdescription('isn');
CFTL_setting_after_date('isn');
CFTL_setting_publish_delay('isn');
CFTL_setting_cf_publish_delay('isn');
CFTL_setting_after_modified('isn');
CFTL_setting_posts_per_page('isn');
CFTL_setting_category__in('isn');
CFTL_setting_category__not_in('isn');
CFTL_setting_tag__in('isn');
CFTL_setting_tag__not_in('isn');
CFTL_setting_author__in('isn');
CFTL_setting_author__not_in('isn');
CFTL_setting_post__not_in('isn');
CFTL_setting_rel_count('isn');
CFTL_setting_rel_tag('isn');
CFTL_setting_rel__not_tag('isn');
//CFTL_setting_rel_cf_use('isn');
//CFTL_setting_cf_rel_1_title('isn');
//CFTL_setting_cf_rel_1_url('isn');
//CFTL_setting_cf_rel_2_title('isn');
//CFTL_setting_cf_rel_2_url('isn');
//CFTL_setting_cf_rel_3_title('isn');
//CFTL_setting_cf_rel_3_url('isn');
//CFTL_setting_cf_rel_4_title('isn');
//CFTL_setting_cf_rel_4_url('isn');
//CFTL_setting_cf_rel_5_title('isn');
//CFTL_setting_cf_rel_5_url('isn');
//CFTL_setting_rel_nor_set('isn');
CFTL_setting_cf_tailoutput('isn');
CFTL_setting_strip_shortcodes('isn');
CFTL_setting_icatch('isn');
CFTL_setting_enclosure_alt('isn');
CFTL_setting_cf_creator('isn');
CFTL_setting_sentence_delete('isn');
CFTL_setting_regular_expression_delete('isn');
CFTL_setting_text_html('isn');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_ant" class="tab-content">';
echo '<table class="form-table cuerda config_ant">';
cuerda_share_thead();
cuerda_show_rss('ant');
CFTL_setting_title('ant');
CFTL_setting_blogdescription('ant');
CFTL_setting_after_date('ant');
CFTL_setting_publish_delay('ant');
CFTL_setting_cf_publish_delay('ant');
CFTL_setting_after_modified('ant');
CFTL_setting_posts_per_page('ant');
CFTL_setting_category__in('ant');
CFTL_setting_category__not_in('ant');
CFTL_setting_tag__in('ant');
CFTL_setting_tag__not_in('ant');
CFTL_setting_author__in('ant');
CFTL_setting_author__not_in('ant');
CFTL_setting_post__not_in('ant');
CFTL_setting_cf_tailoutput('ant');
CFTL_setting_strip_shortcodes('ant');
CFTL_setting_icatch('ant');
CFTL_setting_expire('ant');
CFTL_setting_copyright('ant');
CFTL_setting_sentence_delete('ant');
CFTL_setting_regular_expression_delete('ant');
//CFTL_setting_text_html('ant');
cuerda_share_table_end();
echo '</div>';

echo '<div id="tab-content_trl" class="tab-content">';
echo '<table class="form-table cuerda config_trl">';
cuerda_share_thead();
cuerda_show_rss('trl');
CFTL_setting_title('trl');
CFTL_setting_blogdescription('trl');
CFTL_setting_after_date('trl');
CFTL_setting_publish_delay('trl');
CFTL_setting_cf_publish_delay('trl');
CFTL_setting_after_modified('trl');
CFTL_setting_posts_per_page('trl');
CFTL_setting_category__in('trl');
CFTL_setting_category__not_in('trl');
CFTL_setting_tag__in('trl');
CFTL_setting_tag__not_in('trl');
CFTL_setting_author__in('trl');
CFTL_setting_author__not_in('trl');
CFTL_setting_post__not_in('trl');
CFTL_setting_rel_count('trl');
CFTL_setting_rel_tag('trl');
CFTL_setting_rel__not_tag('trl');
//CFTL_setting_rel_cf_use('trl');
//CFTL_setting_cf_rel_1_title('trl');
//CFTL_setting_cf_rel_1_url('trl');
//CFTL_setting_cf_rel_2_title('trl');
//CFTL_setting_cf_rel_2_url('trl');
//CFTL_setting_cf_rel_3_title('trl');
//CFTL_setting_cf_rel_3_url('trl');
//CFTL_setting_cf_rel_4_title('trl');
//CFTL_setting_cf_rel_4_url('trl');
//CFTL_setting_cf_rel_5_title('trl');
//CFTL_setting_cf_rel_5_url('trl');
//CFTL_setting_rel_nor_set('trl');
CFTL_setting_cf_tailoutput('trl');
CFTL_setting_strip_shortcodes('trl');
CFTL_setting_icatch('trl');
CFTL_setting_add_icatch('trl');
CFTL_setting_enclosure_alt('trl');
CFTL_setting_cf_creator('trl');
CFTL_setting_cf_creator_url('trl');
CFTL_setting_alink('trl');
CFTL_setting_atag('trl');
CFTL_setting_table('trl');
CFTL_setting_sentence_delete('trl');
CFTL_setting_regular_expression_delete('trl');
CFTL_setting_table_inline('trl');
CFTL_setting_table_inline_delimiter('trl');
CFTL_setting_text_html('trl');
cuerda_share_table_end();
echo '</div>';

/**********************************
ここまで詳細設定
**********************************/
echo '</div><!-- //tab-content-wrap -->';
echo '</div><!-- //tab-area -->';
submit_button();
echo '</form>';
echo '</div>';
}
}
//--------------------------------------------------------------------------
// プラグイン削除の際に行うオプションの削除
//--------------------------------------------------------------------------
if ( function_exists('register_uninstall_hook') ) {
	register_uninstall_hook(__FILE__, 'uninstall_hook_feed_cuerda_total');
}
require 'cuerda_feed_option_delete.php';
