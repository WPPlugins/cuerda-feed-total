<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content-transform-map.php
 * Ver3 の置換群を宣言的プリセットに正規化
 * - op: strip_comments | rename | unwrap | wrap_text | remove_by_rx(拡張)
 * - ルールは上から順に適用
 */
return array(

	/* ***** yjt ********************************************************* */
	'yjt-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'blink',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'   => 'rename',
				'from' => 'dt',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'b',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'em',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'figure',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'figcaption',
				'to'   => 'cite',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h1',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h3',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'li',
				'before' => '<p>・',
				'after'  => '</p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'li',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
		),
	),

	/* ***** goo ********************************************************* */
	'goo-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'b',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'big',
				'to'   => 'strong',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'blink',
				'before' => '<p><em>',
				'after'  => '</em></p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'pre',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'marquee',
				'before' => '<em>',
				'after'  => '</em>',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
		),
	),

	/* ***** lnr ********************************************************* */
	'lnr-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'b',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'big',
				'to'   => 'strong',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'blink',
				'before' => '<p><strong>',
				'after'  => '</strong></p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'dt',
				'before' => '<p><strong>',
				'after'  => '</strong></p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'em',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h3',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'marquee',
				'before' => '<strong>',
				'after'  => '</strong>',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
		),
	),

	/* ***** dcm ********************************************************* */
	'dcm-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'b',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'big',
				'to'   => 'strong',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'blink',
				'before' => '<p><strong>',
				'after'  => '</strong></p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'dt',
				'before' => '<p><strong>',
				'after'  => '</strong></p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'em',
				'to'   => 'strong',
			),
			array(
				'op'   => 'rename',
				'from' => 'figcaption',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h1',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h3',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'li',
				'before' => '<p>・',
				'after'  => '</p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'marquee',
				'before' => '<strong>',
				'after'  => '</strong>',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
		),
	),

	/* ***** spb ********************************************************* */
	'spb-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'b',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'big',
			),
			array(
				'op'   => 'rename',
				'from' => 'div',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'blink',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'   => 'rename',
				'from' => 'dt',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'em',
			),
			array(
				'op'   => 'rename',
				'from' => 'figcaption',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h1',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h3',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h2',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'li',
				'before' => '<p>・',
				'after'  => '</p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'marquee',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
		),
	),

	/* ***** gnf ********************************************************* */
	'gnf-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'     => 'wrap_text',
				'from'   => 'blink',
				'before' => '<p><strong>',
				'after'  => '</strong></p>',
			),
			array(
				'op'   => 'rename',
				'from' => 'h1',
				'to'   => 'h2',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h5',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'marquee',
				'before' => '<strong>',
				'after'  => '</strong>',
			),
		),
	),

	/* ***** snf ********************************************************* */
	'snf-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
		),
	),

	/* ***** ldn ********************************************************* */
	'ldn-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'blink',
				'to'   => 'p',
			),

			// SNS系 blockquote の丸ごと削除（Ver3 同等）
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote\s*(.*?)class="instagram-media"\s*(.*?)>[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote\s*(.*?)class="fb-xfbml-parse-ignore"\s*>[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote\s*(.*?)class="tiktok-embed"\s*(.*?)>[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote\s*(.*?)class="twitter-tweet">\s*(.*?)>[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote cite="https:\/\/www\.facebook\.com\/[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote cite="https:\/\/ja-jp\.facebook\.com\/[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op' => 'remove_by_rx',
				'rx' => '/<blockquote cite="https:\/\/www\.tiktok\.com\/[\s\S]*?<\/blockquote>/im',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'   => 'rename',
				'from' => 'dt',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'figcaption',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h1',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h2',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h3',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'li',
				'before' => '・',
				'after'  => '',
			),
			array(
				'op'   => 'rename',
				'from' => 'li',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
		),
	),

	/* ***** isn ********************************************************* */
	'isn-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'blink',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'dt',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'   => 'rename',
				'from' => 'figcaption',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h1',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h2',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h3',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'li',
				'before' => '・',
				'after'  => '<br>',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
		),
	),

	/* ***** ant ********************************************************* */
	'ant-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'     => 'wrap_text',
				'from'   => 'address',
				'before' => '',
				'after'  => '<br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'blink',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'dd',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'dt',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'figcaption',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'h1',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'h2',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'h3',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'h4',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'h5',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'h6',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'li',
				'before' => '・',
				'after'  => '<br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'listing',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'p',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'pre',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'textarea',
				'before' => '',
				'after'  => '<br><br>',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ul',
			),
			array(
				'op'   => 'unwrap',
				'from' => 'ol',
			),
		),
	),

	/* ***** trl ********************************************************* */
	'trl-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
			array(
				'op'   => 'rename',
				'from' => 'address',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'blink',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'dd',
				'to'   => 'p',
			),
			array(
				'op'     => 'wrap_text',
				'from'   => 'del',
				'before' => '（ここから文削除→ ',
				'after'  => ' ←ここまで文削除）',
			),
			array(
				'op'   => 'rename',
				'from' => 'dt',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'footer',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'h4',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h5',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'h6',
				'to'   => 'h3',
			),
			array(
				'op'   => 'rename',
				'from' => 'listing',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'pre',
				'to'   => 'p',
			),
			array(
				'op'   => 'rename',
				'from' => 'textarea',
				'to'   => 'p',
			),
		),
	),

	/* ***** def ********************************************************* */
	'def-basic' => array(
		'rules' => array(
			array( 'op' => 'strip_comments' ),
		),
	),
);
