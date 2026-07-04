<?php
/**
 * Class-post-ctrl.php (stable).
 *
 * - 仕様どおりの ISP スラッグをそのまま使用（エイリアス変換なし）
 * - Block Editor（Gutenberg）では REST(meta) で boolean 保存
 * - Classic は nonce がある時だけ保存（未チェックは meta 削除）
 * - Classic メタボックスは Block Editor では非表示（UI 混乱回避）
 * - 0 上書き犯を無効化する HARD GUARD + backtrace ログ
 * - デバッグログは uploads/cuerda-feed-total/debug-cuerda.log へ出力
 *
 * @package cuerda-feed-total
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Post distribution control (ISP exclude) class.
 */
final class Cuerda_Post_Ctrl {

	/** Init hook. */
	public static function init() {
		// 管理画面で有効な時のみ処理（かつ post_type が存在する環境を前提に）
		add_action(
			'plugins_loaded',
			static function () {
				// 設定で有効な場合のみ UI / 保存処理を有効化
				$enabled = get_option( 'cuerda_total_post_ctrl', '0' );
				if ( is_string( $enabled ) ) {
					$enabled = trim( $enabled );
				}

				if ( 1 === (int) $enabled ) {

					// REST メタはこのリクエストから有効化（is_admin() 依存にしない／遅延させない）
					self::register_post_meta_for_rest();

					// REST 経由保存の最後に、受け取った meta を DB へ確定同期（他フックより後に実行）
					add_action( 'rest_after_insert_post', array( __CLASS__, 'sync_rest_meta_to_db' ), 999, 2 );

					if ( is_admin() ) {
						// メタボックス（必要なら Classic でも表示）
						add_action( 'add_meta_boxes', array( __CLASS__, 'add_metabox' ), 10, 2 );

						// Classic 保存は最後（他が 0 を書いても上書きできる）
						add_action( 'save_post', array( __CLASS__, 'save' ), 999, 2 );

						// Gutenberg のサイドパネル注入
						add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_enqueue_editor' ), 10 );
					}
				}
			}
		);
	}

	/** ISP スラッグ一覧（UI/保存対象）：cuerda_total_choice で '1' のものだけ */
	private static function get_isp_slugs() {
		// 1) テーマ/プラグイン側でヘルパーがあればそれを最優先
		if ( function_exists( 'cuerda_get_enabled_isps' ) ) {
			$out = array();
			foreach ( (array) cuerda_get_enabled_isps() as $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( $slug !== '' ) {
					$out[] = $slug; }
			}
			return array_values( array_unique( $out ) );
		}

		// 2) オプション cuerda_total_choice を参照（'1' が有効）
		$choice = get_option( 'cuerda_total_choice', array() );
		if ( is_string( $choice ) ) {
			$choice = maybe_unserialize( $choice );
		}
		$out = array();
		if ( is_array( $choice ) ) {
			foreach ( $choice as $slug => $flag ) {
				$slug = sanitize_key( (string) $slug );
				if ( $slug !== '' && ( $flag === '1' || $flag === 1 || $flag === true ) ) {
					$out[] = $slug;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Get the translated display label for an ISP slug.
	 *
	 * @param string $isp ISP slug.
	 * @return string Display label.
	 */
	private static function get_isp_display_name( $isp ) {
		// スラッグを標準化（def, ynf, goo など）
		$isp = sanitize_key( (string) $isp );

		// 1) ライセンス／設定画面と共通の表示名リストがあれば最優先
		if ( function_exists( 'cuerda_get_display_isp_list' ) ) {
			$list = (array) cuerda_get_display_isp_list();
			foreach ( $list as $slug => $label ) {
				$slug  = sanitize_key( (string) $slug );
				$label = (string) $label;
				if ( '' === $slug || '' === $label ) {
					continue;
				}
				if ( $slug === $isp ) {
					return $label;
				}
			}
		}

		// 2) distribution options 由来（Ver3 互換：'name' 優先）
		if ( function_exists( 'cuerda_get_distribution_options' ) ) {
			$opts = (array) cuerda_get_distribution_options();

			if ( isset( $opts[ $isp ] ) && is_array( $opts[ $isp ] ) ) {
				// まずは従来どおり 'name' を最優先
				if ( ! empty( $opts[ $isp ]['name'] ) ) {
					return (string) $opts[ $isp ]['name'];
				}
				// 将来 'label' キーを使う場合はこちらもフォロー
				if ( ! empty( $opts[ $isp ]['label'] ) ) {
					return (string) $opts[ $isp ]['label'];
				}
			}
		}

		// 3) 最終フォールバック：スラッグを大文字3文字などでそのまま
		return strtoupper( $isp );
	}

	/**
	 * Get the post meta key for an ISP slug.
	 *
	 * @param string $isp ISP slug.
	 * @return string Meta key.
	 */
	private static function get_meta_key( $isp ) {
		$isp = sanitize_key( (string) $isp );
		if ( '' === $isp ) {
			return '';
		}
		return '_cuerda_post_exclude_' . $isp;
	}

	/**
	 * 出力可否（API）：post_ctrl の除外フラグが ON (=1) なら false を返す。
	 *
	 * @param int|\WP_Post $post_or_id 投稿 ID または WP_Post オブジェクト.
	 * @param string       $isp       ISP スラッグ.
	 * @return bool true: 出力許可, false: 除外.
	 */
	public static function is_allowed_for_isp( $post_or_id, $isp ) {
		$post_id = $post_or_id instanceof \WP_Post ? (int) $post_or_id->ID : (int) $post_or_id;
		$isp     = sanitize_key( (string) $isp );
		if ( $post_id <= 0 || '' === $isp ) {
			return true; // 異常系は「除外しない」とみなす.
		}
		$key = self::get_meta_key( $isp );
		if ( '' === $key ) {
			return true;
		}
		$val = (int) get_post_meta( $post_id, $key, true );
		return ( 1 !== $val );
	}

	/**
	 * Add the Classic Editor metabox when needed.
	 *
	 * @param string   $post_type Current post type.
	 * @param \WP_Post $post      Current post object.
	 * @return void
	 */
	public static function add_metabox( $post_type, $post ) {
		if ( ! ( $post instanceof \WP_Post ) ) {
			return;
		}

		// ISP スラッグ（有効なものだけ）
		$slugs = self::get_isp_slugs();
		if ( empty( $slugs ) ) {
			return;
		}

		// Block Editor かどうか（Classic Editor プラグインなどを考慮）
		$use_block_editor = function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( $post );
		if ( $use_block_editor ) {
			// Block Editor の場合は，同じ機能を Gutenberg サイドバーで提供するので Classic メタボックスは出さない
			return;
		}

		add_meta_box(
			'cuerda_post_ctrl_box',
			esc_html__( 'Feed distribution', 'cuerda-feed-total' ),
			array( __CLASS__, 'render_metabox' ),
			$post_type,
			'side',
			'default'
		);
	}

	/**
	 * Render the Classic Editor metabox.
	 *
	 * @param \WP_Post $post Current post object.
	 * @return void
	 */
	public static function render_metabox( $post ) {
		if ( ! ( $post instanceof \WP_Post ) ) {
			return;
		}

		$slugs = self::get_isp_slugs();
		if ( empty( $slugs ) ) {
			return;
		}

		wp_nonce_field( 'cuerda_post_exclude', 'cuerda_post_exclude_nonce' );

		echo '<p class="description" style="margin:4px 0 8px;">'
			. esc_html__( 'Checked destinations will not be distributed.', 'cuerda-feed-total' )
			. '</p>';

		echo '<div class="cuerda-post-ctrl-wrap">';
		foreach ( $slugs as $isp ) {
			$key   = self::get_meta_key( $isp );
			$val   = (int) get_post_meta( (int) $post->ID, $key, true ); // 1: 除外
			$label = self::get_isp_display_name( $isp );
			echo '<label style="display:block;margin:4px 0;">';
			echo '<input type="checkbox" name="cuerda_post_exclude[' . esc_attr( $isp ) . ']" value="1" ' . checked( 1, $val, false ) . ' />';
			echo ' ' . esc_html( $label );
			echo '</label>';
		}
		echo '</div>';
	}

	/**
	 * Save Classic Editor exclusion flags when the nonce is present.
	 *
	 * @param int      $post_id Current post ID.
	 * @param \WP_Post $post    Current post object.
	 * @return void
	 */
	public static function save( $post_id, $post ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Block Editor の場合でも Classic メタボックスは非表示だが，
		// 念のため nonce が無いリクエストでは処理しない
		if ( ! isset( $_POST['cuerda_post_exclude_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cuerda_post_exclude_nonce'] ) ), 'cuerda_post_exclude' ) ) {
			return;
		}

		$slugs = self::get_isp_slugs();
		if ( empty( $slugs ) ) {
			return;
		}

		// 入力値：配列（チェックされている ISP スラッグのみ '1' が届く想定）
		$raw = array();
		if ( isset( $_POST['cuerda_post_exclude'] ) ) {
			$raw = wp_unslash( $_POST['cuerda_post_exclude'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$flags = array();
		foreach ( $raw as $isp => $val ) {
			// キーは meta_key の一部なので sanitize_key で正規化
			$isp = sanitize_key( (string) $isp );
			if ( '' === $isp ) {
				continue;
			}

			// 値は '1' かどうかだけを見る（それ以外は OFF 扱い）
			$val           = is_scalar( $val ) ? (string) $val : '';
			$flags[ $isp ] = ( '1' === $val ) ? 1 : 0;
		}

		foreach ( $slugs as $isp ) {
			$key = self::get_meta_key( $isp );
			if ( '' === $key ) {
				continue;
			}
			$on = isset( $flags[ $isp ] ) ? ( 1 === (int) $flags[ $isp ] ) : false;

			if ( $on ) {
				update_post_meta( $post_id, $key, '1' );
			} else {
				delete_post_meta( $post_id, $key );
			}
		}
	}

	/**
	 * REST 用メタ登録（Block Editor などから使う）
	 *
	 * - meta_key: _cuerda_post_exclude_{isp}
	 * - type: boolean
	 * - single: true
	 * - show_in_rest: true
	 */
	private static function register_post_meta_for_rest() {
		$slugs = self::get_isp_slugs();
		if ( empty( $slugs ) ) {
			return;
		}

		foreach ( $slugs as $isp ) {
			$key = self::get_meta_key( $isp );
			if ( '' === $key ) {
				continue;
			}

			register_post_meta(
				'',
				$key,
				array(
					'type'              => 'boolean',
					'single'            => true,
					'show_in_rest'      => true,
					'auth_callback'     => static function () {
						return current_user_can( 'edit_posts' );
					},
					'sanitize_callback' => static function ( $value ) {
						return (bool) $value;
					},
				)
			);
		}
	}

	/**
	 * Enqueue the Gutenberg sidebar integration for post control.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function admin_enqueue_editor( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}

		$slugs = self::get_isp_slugs();
		if ( empty( $slugs ) ) {
			return;
		} // 有効ISPが無ければパネル不要

		$labels = array();
		foreach ( $slugs as $isp ) {
			$labels[ $isp ] = self::get_isp_display_name( $isp );
		}

		// 翻訳済みラベル（JS に埋め込む）
		$title = esc_js( __( 'Feed distribution', 'cuerda-feed-total' ) );
		$desc  = esc_js( __( 'Checked destinations will not be distributed.', 'cuerda-feed-total' ) );

		// 必要スクリプト
		wp_enqueue_script( 'wp-edit-post' );
		wp_enqueue_script( 'wp-plugins' );
		wp_enqueue_script( 'wp-i18n' );

		$inline = '(function(wp){'
			. 'if(!wp||!wp.plugins||!wp.editPost||!wp.coreData||!wp.data||!wp.element||!wp.i18n){return;}'
			. 'const { registerPlugin }=wp.plugins;'
			. 'const { PluginDocumentSettingPanel }=wp.editPost;'
			. 'const { ToggleControl }=wp.components;'
			. 'const { useEntityProp }=wp.coreData;'
			. 'const { createElement: el, useEffect }=wp.element;'
			. 'const ISP=' . wp_json_encode( array_values( $slugs ) ) . ';'
			. 'const LABELS=' . wp_json_encode( $labels ) . ';'

			// Classic ↔ meta 同期
			. 'function setMetaKey(isp,value){'
			. ' try{'
			. '  const postType=wp.data.select("core/editor").getCurrentPostType();'
			. '  const postId=wp.data.select("core/editor").getCurrentPostId();'
			. '  const current=wp.data.select("core/editor").getEditedPostAttribute("meta")||{};'
			. '  const key="_cuerda_post_exclude_"+isp;'
			. '  const next=Object.assign({},current,{[key]:!!value});'
			. '  wp.data.dispatch("core").editEntityRecord("postType",postType,postId,{meta:next});'
			. ' }catch(e){}'
			. '}'

			. 'function syncClassicFromMeta(){'
			. ' const meta=wp.data.select("core/editor").getEditedPostAttribute("meta")||{};'
			. ' document.querySelectorAll(\'input[name^="cuerda_post_exclude["]\').forEach(function(box){'
			. '  const m=box.name.match(/\\[(.+?)\\]/); if(!m){return;}'
			. '  const isp=m[1]; const desired=!!meta["_cuerda_post_exclude_"+isp];'
			. '  if(box.checked!==desired){ box.checked=desired; }'
			. ' });'
			. '}'

			. 'function wireClassic(){'
			. ' document.querySelectorAll(\'input[name^="cuerda_post_exclude["]\').forEach(function(box){'
			. '  box.addEventListener("change",function(e){'
			. '   const m=e.target.name.match(/\\[(.+?)\\]/); if(!m){return;}'
			. '   setMetaKey(m[1], e.target.checked);'
			. '  },{passive:true});'
			. ' });'
			. ' syncClassicFromMeta();'
			. '}'

			. 'function Panel(){'
			. ' const postType=wp.data.select("core/editor").getCurrentPostType();'
			. ' const [meta,setMeta]=useEntityProp("postType",postType,"meta");'
			. ' useEffect(function(){'
			. '  wireClassic();'
			. '  const unsub=wp.data.subscribe(function(){ syncClassicFromMeta(); });'
			. '  return function(){ if(unsub){unsub();} };'
			. ' },[]);'
			. ' return el(PluginDocumentSettingPanel,{name:"cuerda-post-ctrl",title:"' . $title . '",initialOpen:true},'
			. '  el("p",{className:"cuerda-post-ctrl-desc",style:{fontSize:"12px",margin:"0 0 8px",opacity:0.8}},"' . $desc . '"),'
			. '  ISP.map(function(isp){'
			. '   const key="_cuerda_post_exclude_"+isp;'
			. '   const checked=!!meta[key];'
			. '   return el(ToggleControl,{'
			. '     key:isp,label:(LABELS[isp]||isp.toUpperCase()),checked:checked,'
			. '     onChange:function(next){ setMeta(Object.assign({},meta,{[key]:!!next})); }'
			. '   });'
			. '  })'
			. ' );'
			. '}'
			. 'registerPlugin("cuerda-post-ctrl",{render:Panel});'
			. '})(window.wp);';

		wp_add_inline_script( 'wp-edit-post', $inline );
	}

	/**
	 * REST 保存後に meta を DB に同期する。
	 *
	 * - Block Editor からの保存（REST 経由）時、meta は REST リクエストで渡される。
	 * - このメソッドは rest_after_insert_post で呼ばれ、REST リクエストに含まれる meta を DB へ反映する。
	 *
	 * @param \WP_Post         $post    Post object.
	 * @param \WP_REST_Request $request Request object.
	 */
	public static function sync_rest_meta_to_db( $post, $request ) {
		if ( ! ( $post instanceof \WP_Post ) ) {
			return;
		}
		if ( ! ( $request instanceof \WP_REST_Request ) ) {
			return;
		}

		$slugs = self::get_isp_slugs();
		if ( empty( $slugs ) ) {
			return;
		}

		$meta = $request->get_param( 'meta' );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}

		$post_id = (int) $post->ID;

		foreach ( $slugs as $isp ) {
			$key = self::get_meta_key( $isp );
			if ( '' === $key ) {
				continue;
			}

			// RESTメタは boolean として届く想定（truthyなら ON）
			$new_on = isset( $meta[ $key ] ) ? (bool) $meta[ $key ] : false;
			$old_on = ( get_post_meta( $post_id, $key, true ) === '1' );

			// 保存（ON は '1' を保存、OFF はメタ削除）
			if ( $new_on ) {
				update_post_meta( $post_id, $key, '1' );
			} else {
				delete_post_meta( $post_id, $key );
			}

			// 変化があれば：リビジョン（削除マーキング）＋ タッチ
			if ( $old_on !== $new_on && function_exists( 'cuerda_mark_revision_status_for_post_ctrl' ) ) {
				cuerda_mark_revision_status_for_post_ctrl(
					$post_id,
					$isp,
					$new_on ? 'exclude_on' : 'exclude_off'
				);
			}
		}
	}
}

Cuerda_Post_Ctrl::init();

/**
 * HARD GUARD: meta_value に 0 を強制書き込みする犯人をブロック
 *
 * - 0 で上書きされると「メタ無し」と同義なのに、意図せず 0 を保存するコードがあると問題になる
 * - ここでは update_post_metadata フィルタで `0` を書こうとする操作を検知し、ログを出力した上でブロックする
 * - ただし「本プラグイン自身の保存処理」は通す必要があるため、スタックトレースを見て自己呼び出しかどうかを判定
 */

if ( ! function_exists( 'cuerda_dbg_log' ) ) {
	/**
	 * Write a line to the plugin debug log when WP_DEBUG is enabled.
	 *
	 * @param string $message Log message.
	 * @return void
	 */
	function cuerda_dbg_log( $message ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}

		$log_dir = trailingslashit( $uploads['basedir'] ) . 'cuerda-feed-total';
		if ( ! wp_mkdir_p( $log_dir ) ) {
			return;
		}
		if ( ! wp_is_writable( $log_dir ) ) {
			return;
		}

		$log_file = trailingslashit( $log_dir ) . 'debug-cuerda.log';
		$line     = '[' . gmdate( 'Y-m-d H:i:s' ) . ' UTC] ' . $message . PHP_EOL; // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $log_file, $line, FILE_APPEND | LOCK_EX );
	}
}

add_filter(
	'update_post_metadata',
	function ( $check, $object_id, $meta_key, $meta_value, $prev_value ) {
		if ( 0 !== $meta_value && '0' !== $meta_value ) {
			return $check;
		}

		if ( strpos( (string) $meta_key, '_cuerda_post_exclude_' ) !== 0 ) {
			return $check;
		}

		// スタックトレースを取得し、本クラス内からの呼び出しかどうかを判定
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS );
		$allow = false;

		foreach ( $trace as $frame ) {
			if ( isset( $frame['class'], $frame['function'] ) && 'Cuerda_Post_Ctrl' === $frame['class'] && 'save' === $frame['function'] ) {
				$allow = true;
				break;
			}
			if ( isset( $frame['class'], $frame['function'] ) && 'Cuerda_Post_Ctrl' === $frame['class'] && 'sync_rest_meta_to_db' === $frame['function'] ) {
				$allow = true;
				break;
			}
		}

		if ( ! $allow ) {
			// ブロックしつつログ出力
			$post_id = (int) $object_id;
			$trace_s = '';
			foreach ( $trace as $t ) {
				$trace_s .= ( $t['class'] ?? '' ) . ( isset( $t['type'] ) ? $t['type'] : '' ) . ( $t['function'] ?? '' ) . ' @ ' . ( $t['file'] ?? '' ) . ':' . ( $t['line'] ?? 0 ) . "\n";
			}
			cuerda_dbg_log( sprintf( '[guard] block 0-write post=%d key=%s', $post_id, (string) $meta_key ) . "\n" . $trace_s );
			return true;
		}

		return $check;
	},
	1,
	5
);

/* 保存後の現値も随時メモ（最小限・デバッグ用） */
add_action(
	'save_post',
	function ( $post_id, $post ) {
		$key     = '_cuerda_post_exclude_ldn';
		$cur     = get_post_meta( $post_id, $key, true );
		$cur_str = is_scalar( $cur ) ? (string) $cur : wp_json_encode( $cur );
		cuerda_dbg_log(
			sprintf(
				'[save_post tail] post=%d %s=%s has_nonce=%s is_rest=%s',
				(int) $post_id,
				$key,
				$cur_str,
				'N/A',
				( defined( 'REST_REQUEST' ) && REST_REQUEST ) ? '1' : '0'
			)
		);
	},
	99,
	2
);
