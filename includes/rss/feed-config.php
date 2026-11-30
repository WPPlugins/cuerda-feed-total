<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// 'isp' => [
// 'include_items'                          => true, // class Cuerda_Feed_Channel_Renderer
// 'include_description'                    => true,// class Cuerda_Feed_Channel_Renderer
// 'include_language'                       => true,// class Cuerda_Feed_Channel_Renderer
// 'include_copyright'                      => true,// class Cuerda_Feed_Channel_Renderer
// 'include_ttl'                            => false,// class Cuerda_Feed_Channel_Renderer
// 'include_logo'                           => false,// class Cuerda_Feed_Channel_Renderer
// 'logo_element'                           => [],
// 'include_darkmodelogo'                   => false,
// 'include_widelogo'                       => false,
// 'date_element'                           => 'pubDate', // 'pubDate' or 'lastBuildDate' or null
// 'timezone'                               => null,
// 'namespaces'                             => [],
// 'version'                                => [],
// 'guid'                                   => 'permalink', // 'permalink' or 'id' or 'none'
// 'title_exclude_statuses'                 => ['future', 'private', 'trash', 'draft', 'pending'],
// 'title_decode_html_entity'               => true,
// 'output_link'                            => ['publish', 'future', 'private', 'trash', 'draft', 'pending'],
// 'suppress_statuses'                      => ['future', 'private', 'trash', 'draft', 'pending'],
// 'empty_statuses'                         => ['future', 'private', 'trash', 'draft', 'pending'],
// 'adjust_on_publish'                      => true,
// 'status_codes' => [
// 'create'   => 1,
// 'update'   => 2,
// 'delete'   => 3,
// 'excluded' => 9,
// ],
// 除外ON時に withdraw を明示的に出すか（= publish→非publish同等）
// ISPによっては沈黙撤回で良い場合は 0 に
// 'post_ctrl' => [
// 'withdraw_on_exclude' => 1,
// ],
// 'modified'                               => [
// 'tag'                                => 'lastpubDate',
// 'format'                             => DATE_RFC2822,
// 'statuses'                           => ['publish', 'future', 'private', 'trash', 'draft', 'pending'],
// ],
// 'expire'                                 => [
// 'tag'                                => 'oa:expireDate',
// 'default'                            => '', // 空であれば無期限
// ],
// 'delete'                                 => [
// 'statuses'                           => ['future', 'private', 'trash', 'draft', 'pending'],
// 'output'                             => '<goonews:delete>1</goonews:delete>',
// ],
// 'status'                                 => [
// 'type'                               => 'static', // または 'dynamic', 'self_closing'
// 'tag'                                => 'media:status',
// 'attribute'                          => 'state',
// 'create'                             => '1', // 'create' など
// 'update'                             => '2', // 'update' など
// 'value'                              => 'active',
// ],
// 'author'                                 => [
// 'tag'                                => 'author',
// 'nested_tag'                         => 'authorName',
// 'status'                             => ['publish'],
// ],
// 'category'                               => [
// 'tag'                                => 'category',       // 出力タグ名
// 'statuses'                           => ['publish'],      // 出力対象ステータス（空配列は全対象）
// 'mapping_option_pre'                 => '',
// 'absolute_option'                    => 'cuerda_goo_category__absolute', // 先頭に出力するオプション
// 'multiple'                           => false,            // 複数カテゴリ出力可否
// 'default'                            => 'Uncategorized',  // デフォルトカテゴリ名
// 'fixed_value'                        => 'trend',  // 常に「trend」出力
// 'delimiter'                          => ',',            // カテゴリ連結用デリミタ
// 'mode'                               => 'joined', //1タグに連結
// 'mode'                               => 'repeat', //複数タグで並列
// 'mode'                               => 'single', //先頭ひとつだけ
// ],
// 'area'                                   => [
// 'status'                             => ['publish'],
// 'output_type'                        => 'nested_area', // goo用: <area><prefecture><city>構造
// 'output_type'                        => 'block_pref', // spb用: ブロック・都道府県リスト
// 'output_type'                        => 'oa_codes', // lnr用: oa:prefectureCode, oa:cityCode
// 'elements'                           => [
// 'container_tag'                  => 'area',
// 'pref_tag'                       => 'prefecture',
// 'city_tag'                       => 'city',
// ],
// ],
// 'description'                            => [
// 'text_count'                         => 50,
// ],
// 'content'                                => [
// 'statuses'                           => ['publish','future', 'private', 'trash', 'draft', 'pending'],
// 'content_element'                    => 'content:encoded',
// 'delete_statuses'                    => ['future', 'private', 'trash', 'draft', 'pending'],
// ],
// 'analytics'                              => true,
// 'analytics_gn'                           => true,
// 'analytics_st'                           => true,
// 'related' => [
// 'count_default'                      => 3,
// 'skip_statuses'                      => ['future','private','trash','draft','pending'],
// 'format'                             => 'goo',
// ],
// 'ads' => [
// rel_ad のフラグを格納しているオプション名（互換のため既定は cuerda_snf_rel_ad）
// 'auto_flag_option'                   => 'cuerda_snf_rel_ad',
// 手動スロット（必要数だけ並べる。今回は1・2本目の2枠）
// 'static_slots'                       => [
// [
// 'link'                       => 'cuerda_snf_rel_link1',
// 'title'                      => 'cuerda_snf_rel_title1',
// 'thumbnail'                  => 'cuerda_snf_rel_thumbnail1',
// 'advertiser'                 => 'cuerda_snf_rel_advertiser1',
// ],
// [
// 'link'                       => 'cuerda_snf_rel_link2',
// 'title'                      => 'cuerda_snf_rel_title2',
// 'thumbnail'                  => 'cuerda_snf_rel_thumbnail2',
// 'advertiser'                 => 'cuerda_snf_rel_advertiser2',
// ],
// ],
// ],
// ],

return array(
	// YNF.
	'ynf' => array(
		'custom_generator' => 'Cuerda_Feed_Generator_YNF',
		'related'          => array(
			'count_default' => 5,                      // pc の既定最大
			'skip_statuses' => array(),                     // generator側で publish のみ取得
			'format'        => 'ynf',                  // ドキュメント上の目印（実処理は generator）
		),
		'title_image'      => array(
			'enabled_default'        => 1, // cuerda_ynf_titleimage
			'fallback_from_body_def' => 1, // cuerda_ynf_titleimage_fallback_from_body
		),
		'area'             => array(
			'statuses'    => array( 'publish' ),
			'output_type' => 'nested_area',
			'elements'    => array(
				'container_tag' => 'RelatedArea',
				'city_tag'      => 'JpnAreaCode',
			),
		),
	),

	// YJT.
	'yjt' => array(
		'include_description'      => true,
		'include_items'            => true,
		'date_element'             => 'lastBuildDate',
		'timezone'                 => 'Asia/Tokyo',
		'namespaces'               => array(
			'yj' => 'http://cmspf.yahoo.co.jp/rss',
		),
		'version'                  => array(
			'yj:version' => '1.0',
		),
		'guid'                     => 'id',
		'title_decode_html_entity' => true,
		'output_link'              => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'empty_statuses'           => array( 'future', 'private', 'trash', 'draft', 'pending' ),
		'adjust_on_publish'        => true,
		'status_codes'             => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'                => array(
			'withdraw_on_exclude' => 1,
		),
		'author'                   => array(
			'tag'    => 'author',
			'status' => array( 'publish' ),
		),
		'category'                 => array(
			'tag'         => 'category',
			'multiple'    => false,
			'fixed_value' => 'trend',
		),
		'content'                  => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'description',
			'delete_statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'related'                  => array(
			'count_default' => 5,
			'skip_statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'format'        => 'yjt',
		),
	),
	// Goo.
	'goo' => array(
		'include_items'          => true,
		'include_description'    => true,
		'include_language'       => true,
		'include_copyright'      => true,
		'timezone'               => null,
		'namespaces'             => array(
			'content' => 'http://purl.org/rss/1.0/modules/content/',
			'dc'      => 'http://purl.org/dc/elements/1.1/',
			'goonews' => 'http://news.goo.ne.jp/rss/2.0/news/goonews/',
			'smp'     => 'http://news.goo.ne.jp/rss/2.0/news/smp/',
		),
		'status_codes'           => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'              => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                   => 'id',
		'title_exclude_statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
		'output_link'            => array( 'publish' ),
		'suppress_statuses'      => array( 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'               => array(
			'tag'      => 'goonews:modified',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish' ),
		),
		'delete'                 => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<goonews:delete>1</goonews:delete>',
			'minimal'  => true,
		),
		'author'                 => array(
			'tag'    => 'dc:creator',
			'status' => array( 'publish' ),
		),
		'category'               => array(
			'tag'             => 'category',
			'statuses'        => array( 'publish' ),
			'absolute_option' => 'cuerda_goo_category__absolute',
			'multiple'        => false,
			'default'         => 'Uncategorized',
			'mode'            => 'repeat',
		),
		'area'                   => array(
			'statuses'    => array( 'publish' ),
			'output_type' => 'nested_area',
			'elements'    => array(
				'container_tag' => 'area',
				'pref_tag'      => 'prefecture',
				'city_tag'      => 'city',
			),
		),
		'content'                => array(
			'statuses'        => array( 'publish' ),
			'content_element' => 'description',
		),
		'video'                  => array(
			'enabled_option'   => 'cuerda_goo_video', // get_option() で参照するキー
			'exclude_statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output_type'      => 'enclosure',
			'thumbnail_first'  => true,               // 動画サムネイルを先に出力
			'attributes'       => array(
				'include_rev'    => true,
				'include_length' => true,
				'include_alt'    => true,
				'include_thumb'  => true,
			),
		),
		'related'                => array(
			'count_default' => 3,
			'skip_statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'format'        => 'goo',
		),
	),
	// LNR.
	'lnr' => array(
		'include_items'       => true,
		'include_description' => true,
		'include_language'    => true,
		'date_element'        => 'lastBuildDate',
		'timezone'            => 'Asia/Tokyo',
		'namespaces'          => array(
			'oa'      => 'http://news.line.me/rss/1.0/oa',
			'content' => 'http://purl.org/rss/1.0/modules/content/',
			'wfw'     => 'http://wellformedweb.org/CommentAPI/',
			'dc'      => 'http://purl.org/dc/elements/1.1/',
			'atom'    => 'http://www.w3.org/2005/Atom',
		),
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'id',
		'output_link'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'            => array(
			'tag'      => 'oa:lastPubDate',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'expire'              => array(
			'tag'     => 'oa:expireDate',
			'default' => '', // 空であれば無期限
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<oa:delStatus>1</oa:delStatus>',
			'minimal'  => true,
		),
		'status'              => array(),
		'author'              => array(
			'tag'            => 'oa:imgAuthor',
			'nested_tag'     => 'oa:authorName',
			'nested_url_tag' => 'oa:authorUrl',
			'status'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'category'            => array(
			'tag'      => 'category',
			'multiple' => true,
			'default'  => 'Uncategorized',
			'mode'     => 'repeat',
		),
		'area'                => array(
			'statuses'    => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'output_type' => 'oa_codes',
			'elements'    => array(
				'pref_tag' => 'oa:prefectureCode',
				'city_tag' => 'oa:cityCode',
			),
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'description',
		),
		'video'               => array(
			'enabled_option'   => 'cuerda_lnr_video', // get_option() で参照するキー
			'exclude_statuses' => array(),
			'output_type'      => 'enclosure',
			'thumbnail_first'  => true,               // 動画サムネイルを先に出力
			'attributes'       => array(
				'include_length' => true,
			),
		),
		'related'             => array(
			'count_default' => 5,
			'skip_statuses' => array(),
			'format'        => 'lnr',
		),
	),
	// SNF.
	'snf' => array(
		'include_items'         => true,
		'include_description'   => true,
		'include_language'      => true,
		'include_ttl'           => true,
		'include_logo'          => true,
		'logo_element'          => array(
			'tag'      => 'snf:logo',
			'url_wrap' => true,
		),
		'include_darkmodelogo'  => true,
		'darkmode_logo_element' => array(
			'tag'      => 'snf:darkModelogo',
			'url_wrap' => true,
		),
		'date_element'          => 'pubDate',
		'timezone'              => 'Asia/Tokyo',
		'namespaces'            => array(
			'content' => 'http://purl.org/rss/1.0/modules/content/',
			'dc'      => 'http://purl.org/dc/elements/1.1/',
			'media'   => 'http://search.yahoo.com/mrss/',
			'snf'     => 'http://www.smartnews.be/snf',
		),
		'status_codes'          => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'             => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                  => 'id',
		'output_link'           => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'delete'                => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<media:status>deleted</media:status>',
		),
		'status'                => array(
			'type'  => 'static',
			'tag'   => 'media:status',
			'value' => 'active',
		),
		'author'                => array(
			'tag' => 'dc:creator',
		),
		'category'              => array(
			'tag'      => 'category',
			'multiple' => true,
			'default'  => 'Uncategorized',
			'mode'     => 'repeat',
		),
		'content'               => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'content:encoded',
		),
		'analytics'             => true,
		'video'                 => array(
			'enabled_option'   => 'cuerda_snf_video', // get_option() で参照するキー
			'exclude_statuses' => array(),
			'output_type'      => 'snf:video',
			'thumbnail_first'  => true,               // 動画サムネイルを先に出力
			'attributes'       => array(
				'include_caption' => true,
			),
		),
		'related'               => array(
			'count_default' => 2,
			'skip_statuses' => array(),
			'format'        => 'snf_ad',
		),
		'ads'                   => array(
			// rel_ad のフラグを格納しているオプション名（互換のため既定は cuerda_snf_rel_ad）
			'auto_flag_option' => 'cuerda_snf_rel_ad',
			// 手動スロット（必要数だけ並べる。今回は1・2本目の2枠）
			'static_slots'     => array(
				array(
					'link'       => 'cuerda_snf_rel_link1',
					'title'      => 'cuerda_snf_rel_title1',
					'thumbnail'  => 'cuerda_snf_rel_thumbnail1',
					'advertiser' => 'cuerda_snf_rel_advertiser1',
				),
				array(
					'link'       => 'cuerda_snf_rel_link2',
					'title'      => 'cuerda_snf_rel_title2',
					'thumbnail'  => 'cuerda_snf_rel_thumbnail2',
					'advertiser' => 'cuerda_snf_rel_advertiser2',
				),
			),
		),
	),
	// GNF.
	'gnf' => array(
		'include_items'       => true,
		'include_description' => true,
		'include_language'    => true,
		'include_copyright'   => true,
		'include_ttl'         => true,
		'include_logo'        => true,
		'logo_element'        => array(
			'tag'           => 'image',
			'wrap_children' => array(
				'title' => true,
				'link'  => true,
			),
		),
		'include_widelogo'    => true,
		'date_element'        => 'lastBuildDate',
		'timezone'            => 'Asia/Tokyo',
		'namespaces'          => array(
			'media'   => 'http://search.yahoo.com/mrss/',
			'content' => 'http://purl.org/rss/1.0/modules/content/',
			'dc'      => 'http://purl.org/dc/elements/1.1/',
			'gnf'     => 'http://assets.gunosy.com/media/gnf',
		),
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'id',
		'output_link'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'            => array(
			'tag'      => 'gnf:modified',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<media:status state="deleted" />',
			'minimal'  => true,
		),
		'status'              => array(
			'type'      => 'self_closing',
			'tag'       => 'media:status',
			'attribute' => 'state',
			'value'     => 'active',
		),
		'author'              => array(
			'tag' => 'dc:creator',
		),
		'category'            => array(
			'tag'                => 'gnf:category',
			'mapping_option_pre' => 'cuerda_gnf_category_',
			'multiple'           => false,
			'default'            => 'column',
		),
		'description'         => array(
			'text_count' => 50,
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'content:encoded',
		),
		'analytics'           => true,
		'analytics_gn'        => true,
		'analytics_st'        => true,
		'related'             => array(
			'count_default' => 3,
			'skip_statuses' => array(),
			'format'        => 'gnf',
		),
	),
	// LDN.
	'ldn' => array(
		'include_items'       => true,
		'include_description' => true,
		'include_language'    => true,
		'timezone'            => 'Asia/Tokyo',
		'namespaces'          => array(
			'ldnfeed' => 'http://news.livedoor.com/ldnfeed/1.1/',
			'atom'    => 'http://www.w3.org/2005/Atom',
		),
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'permalink',
		'output_link'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'            => array(
			'tag'      => 'lastpubDate',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<status>0</status>',
		),
		'status'              => array(
			'type'   => 'dynamic',
			'tag'    => 'status',
			'create' => '1',
			'update' => '2',
		),
		'category'            => array(
			'tag'      => 'category',
			'multiple' => false,
			'default'  => 'Uncategorized',
			'mode'     => 'single',
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'description',
		),
		'related'             => array(
			'count_default' => 3,
			'skip_statuses' => array(),
			'format'        => 'ldn',
		),
	),
	// Antenna.
	'ant' => array(
		'include_items'       => true,
		'include_description' => true,
		'include_language'    => true,
		'include_copyright'   => true,
		'date_element'        => 'lastBuildDate',
		'timezone'            => 'Asia/Tokyo',
		'namespaces'          => array(
			'content' => 'http://purl.org/rss/1.0/modules/content/',
			'snf'     => 'https://antenna.jp/',
		),
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'none',
		'output_link'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'expire'              => array(
			'tag'     => 'endDate',
			'default' => '30',
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'dynamic'  => true, // ← 特殊処理を使う合図
			'tag'      => 'endDate',
			'format'   => DATE_RFC2822,
		),
		'category'            => array(
			'tag'      => 'category',
			'multiple' => true,
			'mode'     => 'joined',
		),
		'description'         => array(
			'text_count' => 200,
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'content:encoded',
		),
	),
	// Trill.
	'trl' => array(
		'include_items'          => true,
		'item_disallowed_status' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
		'include_description'    => true,
		'include_language'       => true,
		'timezone'               => 'Asia/Tokyo',
		'namespaces'             => array(
			'content' => 'http://purl.org/rss/1.0/modules/content/',
			'atom'    => 'http://www.w3.org/2005/Atom',
			'trill'   => 'https://trilltrill.jp/rss-module/',
		),
		'status_codes'           => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'              => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                   => 'id',
		'output_link'            => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'               => array(
			'tag'      => 'atom:updated',
			'format'   => DATE_ATOM,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'description'            => array(
			'text_count' => 50,
		),
		'content'                => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'content:encoded',
		),
		'related'                => array(
			'count_default' => 3,
			'skip_statuses' => array(),
			'format'        => 'trl',
		),
	),
	// Default.
	'def' => array(
		'include_items'          => true,
		'item_disallowed_status' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
		'include_description'    => true,
		'include_language'       => true,
		'include_copyright'      => true,
		'date_element'           => 'pubDate',
		'timezone'               => null,
		'status_codes'           => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'              => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                   => 'permalink',
		'output_link'            => array( 'publish' ),
		'modified'               => array(
			'tag'      => 'modifiedDate',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'category'               => array(
			'tag'      => 'category',
			'multiple' => true,
			'default'  => 'Uncategorized',
			'mode'     => 'repeat',
		),
		'content'                => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'encoded',
		),
	),
	// ISN.
	'isn' => array(
		'include_items'       => true,
		'include_description' => true,
		'date_element'        => 'lastBuildDate',
		'timezone'            => 'Asia/Tokyo',
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'id',
		'modified'            => array(
			'tag'      => 'lastpubDate',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<status>delete</status>',
			'minimal'  => true,
		),
		'status'              => array(
			'type'   => 'dynamic',
			'tag'    => 'status',
			'create' => 'create',
			'update' => 'update',
		),
		'category'            => array(
			'tag'      => 'category',
			'multiple' => false,
			'default'  => 'Uncategorized',
			'mode'     => 'single',
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'description',
		),
		'related'             => array(
			'count_default' => 3,
			'skip_statuses' => array(),
			'format'        => 'isn',
		),
	),
	// DCM.
	'dcm' => array(
		'include_items'       => true,
		'include_description' => true,
		'include_language'    => true,
		'include_copyright'   => true,
		'date_element'        => 'pubDate',
		'timezone'            => 'Asia/Tokyo',
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'id',
		'output_link'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'            => array(
			'tag'      => 'modifiedDate',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<delete>1</delete>',
			'minimal'  => true,
		),
		'category'            => array(
			'tag'      => 'category',
			'multiple' => false,
			'default'  => 'Uncategorized',
			'mode'     => 'repeat',
		),
		'description'         => array(
			'text_count' => 120,
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'encoded',
		),
		'related'             => array(
			'count_default' => 3,
			'skip_statuses' => array(),
			'format'        => 'dcm',
		),
	),
	// SPB.
	'spb' => array(
		'include_items'       => true,
		'include_description' => true,
		'include_language'    => true,
		'include_copyright'   => true,
		'include_ttl'         => true,
		'date_element'        => 'lastBuildDate',
		'timezone'            => 'Asia/Tokyo',
		'status_codes'        => array(
			'create'   => 1,
			'update'   => 2,
			'delete'   => 3,
			'excluded' => 9,
		),
		'post_ctrl'           => array(
			'withdraw_on_exclude' => 1,
		),
		'guid'                => 'id',
		'output_link'         => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		'modified'            => array(
			'tag'      => 'lastUpdate',
			'format'   => DATE_RFC2822,
			'statuses' => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
		),
		'delete'              => array(
			'statuses' => array( 'future', 'private', 'trash', 'draft', 'pending' ),
			'output'   => '<status>0</status>',
			'minimal'  => true,
		),
		'status'              => array(
			'type'  => 'static',
			'tag'   => 'status',
			'value' => '1',
		),
		'category'            => array(
			'tag'                => 'category',
			'statuses'           => array(),
			'mapping_option_pre' => 'cuerda_spb_category_',
			'multiple'           => false,
		),
		'area'                => array(
			'statuses'    => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'output_type' => 'block_pref',
			'elements'    => array(
				'area_tag' => 'area',
				'pref_tag' => 'pref',
			),
		),
		'content'             => array(
			'statuses'        => array( 'publish', 'future', 'private', 'trash', 'draft', 'pending' ),
			'content_element' => 'description',
		),
		'related'             => array(
			'count_default' => 5,
			'skip_statuses' => array(),
			'format'        => 'spb',
		),
	),
);
