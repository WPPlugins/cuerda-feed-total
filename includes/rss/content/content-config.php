<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'global' => array(
		// 代替テンプレ（alternate_content_for_the_cuerda_feed.php）を無効にするISPの配列
		// 例: ynfではテンプレを使わない
		// 'disable_alternate_for_isps' => ['ynf'],
		// 'remove_table' => false, //  table 要素の除去を無効化出来る
		// 'table_transform' => false, // table 要素を利用可能要素に置き換えを無効化出来る
// 'force' => [
			// 'anchor' の指定:
			// 'all'   … <a>〜</a> をアンカーテキストごと削除（= remove_a_all）
			// 'strip' … リンクだけ外して中身テキストは残す（= strip_a_keep_text）
			// false   … アンカー処理を強制的に無効化
// 'anchor' => 'strip',

			// 'tables' の指定:
			// true    … table 削除を強制
			// false   … table 削除を強制的に無効化
// 'tables' => true,
// ],
// 'embed' => [
// 'enabled'   => true,
// 'providers' => [
// 'youtube'    => true,
// 'twitter'    => true,（あえてtwitterという旧名称を使用）
// 'instagram'  => true,
// 'tiktok'     => true,
// 'facebook'   => true,
// 'googlemap'  => true,
// 'vimeo'      => true,
// 'vine'       => false,
// 'brightcove' => true,
// ],
// ],
		// 明示的に禁止された属性
// 'deny_attrs' => ['class','style','id','srcset','sizes','background','bgcolor','border'],
		// 不要要素の除去（div は中身を残してタグだけ落とす）
// 'strip_elements' => ['div'],
// 'table_style_dcm' => true,  // dcm 専用で、tableタグにスタイル付与
// 'fix_empty_alt' => true,
		// ブロック要素が含まれない本文で <br> 区切りを <p> に変換（安全運用）
// 'wrap_br_to_p'         => true,
		// 空の <p>, <h1-6>, <span> を削除（&nbsp; や 全角スペース、区切り文字のみを空判定）
// 'remove_empty_inline'  => true,
		// <li><p>…</p></li> を <li>…</li> にフラット化
// 'flatten_li_p'         => true,
	),

	// YJT.
	'yjt'    => array(
		'youtube_enabled'         => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'      => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'       => true, // リンクだけ除去して中身テキストは残す
		'embed'                   => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => false,
				'tiktok'     => false,
				'facebook'   => false,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'strip_iframe_dimensions' => 0,
		'deny_attrs'              => array( 'class', 'style', 'id', 'width', 'height', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'          => array( 'div', 'blockquote', 'header', 'nav' ),
		'fix_empty_alt'           => true,
		'transform'               => array(
			'enabled' => true,
			'ref'     => array( 'yjt-basic', 'spb-basic' ),
		),
		'nl2br_outside_tags'      => false,
		'wrap_br_to_p'            => true,
		'remove_empty_inline'     => true,
		'flatten_li_p'            => true,
		'autop_lines'             => true,
		'autop_fixup'             => 'yjt',
	),
	// Goo.
	'goo'    => array(
		'youtube_enabled'         => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'      => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'       => false, // リンクだけ除去して中身テキストは残す
		'embed'                   => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => true,
				'facebook'   => true,
				'googlemap'  => true,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'strip_iframe_dimensions' => 0,
		'deny_attrs'              => array( 'class', 'style', 'id', 'background', 'bgcolor', 'border' ),
		'strip_elements'          => array( 'div', 'header', 'nav' ),
		'fix_empty_alt'           => true,
		'transform'               => array(
			'enabled' => true,
			'ref'     => 'goo-basic',
		),
		'nl2br_outside_tags'      => false,
		'wrap_br_to_p'            => true,
		'remove_empty_inline'     => true,
		'flatten_li_p'            => true,
		'autop_lines'             => true,
		'autop_fixup'             => 'goo_snf_gnf',
		'figure_cleanup'          => true,
	),
	// LNR.
	'lnr'    => array(
		'youtube_enabled'         => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'      => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'       => true, // リンクだけ除去して中身テキストは残す
		'embed'                   => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true, // Instagram の通常投稿埋め込みは許可するが、Reel は class-content-processor.php 側で無条件削除する
				'tiktok'     => false,
				'facebook'   => false,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'strip_iframe_dimensions' => 1,
		'deny_attrs'              => array( 'class', 'style', 'id', 'width', 'height', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'          => array( 'div', 'header', 'nav' ),
		'transform'               => array(
			'enabled' => true,
			'ref'     => 'lnr-basic',
		),
		'nl2br_outside_tags'      => false,
		'wrap_br_to_p'            => true,
		'remove_empty_inline'     => true,
		'flatten_li_p'            => true,
		'caption_normalize'       => true,

	),
	// SNF.
	'snf'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
	// 'strip_a_keep_text'  => true, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => true,
				'googlemap'  => false,
				'vimeo'      => true,
				'vine'       => true,
				'brightcove' => true,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'sizes', 'background', 'bgcolor', 'border', 'aria-label' ),
		'strip_elements'      => array( 'div' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'snf-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'autop_fixup'         => 'goo_snf_gnf',

	),
	// GNF.
	'gnf'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
	// 'strip_a_keep_text'  => true, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => true,
				'googlemap'  => false,
				'vimeo'      => true,
				'vine'       => true,
				'brightcove' => true,
			),
		),
		'remove_script'       => 1,
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'sizes', 'background', 'bgcolor', 'border', 'aria-label' ),
		'strip_elements'      => array( 'div' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'gnf-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'autop_fixup'         => 'goo_snf_gnf',

	),
	// LDN.
	'ldn'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'   => true, // リンクだけ除去して中身テキストは残す
		'force'               => array(
			'anchor' => 'strip', // ← リンクだけ外して中身テキストは残す
			'tables' => true, // true    … table 削除を強制
		),
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => false,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'      => array( 'div', 'header', 'nav' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'ldn-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'paragraph_to_br'     => 0,
		'p_to_br'             => 0,
		'autop_to_br'         => 0,
		'force_plaintext'     => false,
		'supports_plaintext'  => false,
		'wrap_br_to_p'        => 0,
	),
	// Antenna.
	'ant'    => array(
		'strip_a_keep_text'   => true, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => false,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => false,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'      => array( 'div', 'blockquote', 'header', 'nav' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'ant-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => false,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,

	),
	// Trill.
	'trl'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
		'remove_a_all'        => false, // <a ...> ～ </a> を丸ごと削除（改行跨ぎ・大文字小文字対応）
		'strip_a_keep_text'   => true, // リンクだけ除去して中身テキストは残す
		'force_figcaption'    => true, // figcaption が無い figure にだけ自動補完する
		'ul_fix'              => array(
			'enabled'          => true,   // このISPでUL修復を行う
			'wrap_orphan_li'   => true,   // 孤立<li>の自動ラップ
			'dedupe_nested_ul' => true,   // <ul><ul>…</ul></ul> の一重化
		),
		'ol_fix'              => array(
			'enabled'          => true,
			'wrap_orphan_li'   => true,
			'dedupe_nested_ol' => true,
		),
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => true,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'      => array( 'div', 'header', 'nav' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'trl-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'autop_fixup'         => 'trl',

	),
	// Default.
	'def'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'   => false, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => true,
				'facebook'   => true,
				'googlemap'  => true,
				'vimeo'      => true,
				'vine'       => true,
				'brightcove' => true,
			),
		),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'def-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,

	),
	// ISN.
	'isn'    => array(
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'   => true, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => false,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => false,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'      => array( 'div', 'blockquote', 'header', 'nav' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'isn-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'autop_fixup'         => 'isn',

	),
	// DCM.
	'dcm'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'   => true, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => true,
				'googlemap'  => false,
				'vimeo'      => false,
				'vine'       => false,
				'brightcove' => false,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'      => array( 'div', 'header', 'nav' ),
		'table_style_dcm'     => true,
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'dcm-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'autop_fixup'         => 'dcm_spb',

	),
	// SPB.
	'spb'    => array(
		'youtube_enabled'     => true, // YouTube タグがセットされている場合のカスタムフィード呼び出しとタグの整形
		'supports_plaintext'  => true, // プレーンテキストの本文をHTML化する
		'strip_a_keep_text'   => true, // リンクだけ除去して中身テキストは残す
		'embed'               => array(
			'enabled'   => true,
			'providers' => array(
				'youtube'    => true,
				'twitter'    => true,
				'instagram'  => true,
				'tiktok'     => false,
				'facebook'   => false,
				'googlemap'  => true,
				'vimeo'      => true,
				'vine'       => true,
				'brightcove' => true,
			),
		),
		'deny_attrs'          => array( 'class', 'style', 'id', 'width', 'height', 'srcset', 'sizes', 'background', 'bgcolor', 'border' ),
		'strip_elements'      => array( 'div', 'blockquote' ),
		'fix_empty_alt'       => true,
		'transform'           => array(
			'enabled' => true,
			'ref'     => 'spb-basic',
		),
		'nl2br_outside_tags'  => false,
		'wrap_br_to_p'        => true,
		'remove_empty_inline' => true,
		'flatten_li_p'        => true,
		'autop_lines'         => true,
		'autop_fixup'         => 'dcm_spb',

	),
);
