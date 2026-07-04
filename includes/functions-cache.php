<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // 直接アクセス禁止
}

/**
 * カテゴリ一覧をキャッシュして取得
 *
 * @return array
 */
function cuerda_get_cached_categories() {
	$cached_categories = get_transient( 'cuerda_cached_categories' );
	if ( $cached_categories === false ) {
		$cached_categories = get_categories(
			array(
				'orderby'    => 'name',
				'order'      => 'ASC',
				'hide_empty' => false,
			)
		);
		set_transient( 'cuerda_cached_categories', $cached_categories, MINUTE_IN_SECONDS );
	}
	return $cached_categories;
}

/**
 * タグ一覧をキャッシュして取得
 *
 * @return array
 */
function cuerda_get_cached_tags() {
	$cached_tags = get_transient( 'cuerda_cached_tags' );
	if ( $cached_tags === false ) {
		$cached_tags = get_terms(
			array(
				'taxonomy'   => 'post_tag',
				'orderby'    => 'name',
				'order'      => 'ASC',
				'hide_empty' => false, // ← 未使用のタグも取得
			)
		);
		set_transient( 'cuerda_cached_tags', $cached_tags, MINUTE_IN_SECONDS );
	}
	return $cached_tags;
}

/**
 * 著者一覧をキャッシュして取得
 *
 * @return array
 */
function cuerda_get_cached_authors() {
	$cached_authors = get_transient( 'cuerda_cached_authors' );
	if ( $cached_authors === false ) {
		$cached_authors = get_users(
			array(
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);
		set_transient( 'cuerda_cached_authors', $cached_authors, MINUTE_IN_SECONDS );
	}
	return $cached_authors;
}
