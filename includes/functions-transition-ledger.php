<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; }

/**
 * 依存ヘルパ（utils）を条件付きで読み込む
 * - 他所で既に読み込まれていれば何もしない
 */
if ( ! function_exists( 'cuerda_get_total_post_types_option' ) || ! function_exists( 'cuerda_get_revision_status_array' ) ) {
	require_once plugin_dir_path( __FILE__ ) . 'functions-utils.php';
}

if ( ! function_exists( 'cuerda_normalize_status' ) ) {
	/**
	 * ステータスを WordPress 用に正規化する.
	 *
	 * @param mixed $status 正規化するステータス値.
	 * @return string
	 */
	function cuerda_normalize_status( $status ) {
		return sanitize_key( (string) $status );
	}
}

/**
 * “publish が関与したか” と “触れた時刻(GMT)” を記録
 * - total セクション: {from,to,has_publish,updated}
 * - 併せてクエリ用スカラーも維持
 */
if ( ! function_exists( 'cuerda_on_transition_store_total' ) ) {

	/**
	 * 追跡対象ステータス
	 */
	function cuerda_trackable_statuses() {
		return array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );
	}

	/**
	 * 無視すべきノイズステータス
	 */
	function cuerda_ignored_statuses() {
		return array( 'new', 'auto-draft', 'inherit' );
	}

	/**
	 * “publish が関与したか” と “触れた時刻(GMT)” を記録
	 * - total セクション: {from,to,has_publish,updated}
	 * - 併せてクエリ用スカラーも維持
	 *
	 * @param string  $new_status 遷移後の投稿ステータス.
	 * @param string  $old_status 遷移前の投稿ステータス.
	 * @param WP_Post $post 対象の投稿オブジェクト.
	 * @return void
	 */
	function cuerda_on_transition_store_total( $new_status, $old_status, $post ) {

		// 自動保存/リビジョン除外
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}

		// 対象 post_type のみに限定
		if ( ! in_array( $post->post_type, cuerda_get_total_post_types_option(), true ) ) {
			return;
		}

		// 変化なしは無視
		if ( $new_status === $old_status ) {
			return;
		}

		$old = sanitize_key( (string) $old_status );
		$new = sanitize_key( (string) $new_status );

		// ノイズ遷移は無視（publish が絡む場合は例外）
		$ignored = cuerda_ignored_statuses();
		if ( ( in_array( $old, $ignored, true ) || in_array( $new, $ignored, true ) )
			&& $old !== 'publish' && $new !== 'publish' ) {
			return;
		}

		// 追跡対象に含まれなければ無視
		$trackable = cuerda_trackable_statuses();
		if ( ! in_array( $old, $trackable, true ) && ! in_array( $new, $trackable, true ) ) {
			return;
		}

		$has_publish = ( $new === 'publish' ) ? '1' : '0';

		// 既存 total を読み込み
		$data    = cuerda_get_revision_status_array( $post->ID );
		$now_gmt = gmdate( 'Y-m-d H:i:s' );

		$data['total'] = array(
			'from'        => $old,
			'to'          => $new,
			'has_publish' => (int) $has_publish,
			'updated'     => $now_gmt,
		);

		// JSON 形式で保存
		cuerda_save_revision_status_array( $post->ID, $data );

		// クエリ用スカラー
		update_post_meta( $post->ID, '_cuerda_total_has_publish', $has_publish );
		update_post_meta( $post->ID, '_cuerda_total_touched_ts', (string) time() );

		// demoted フラグ
		if ( $old === 'publish' && $new !== 'publish' ) {
			update_post_meta( $post->ID, '_cuerda_total_demoted', '1' );
		} elseif ( $new === 'publish' ) {
			// 再公開になったらリセット
			update_post_meta( $post->ID, '_cuerda_total_demoted', '0' );
		}
	}
}

if ( ! function_exists( 'cuerda_get_total_last_delta_run_ts' ) ) {
	/**
	 * 最後にデルタフィードを生成した時刻を取得する.
	 *
	 * @return int
	 */
	function cuerda_get_total_last_delta_run_ts() {
		$ts = (int) get_option( 'cuerda_total_last_delta_run_ts', 0 );
		return max( 0, $ts );
	}
}
if ( ! function_exists( 'cuerda_mark_total_delta_run_consumed_now' ) ) {
	/**
	 * デルタフィード生成時刻を現在時刻で更新する.
	 *
	 * @return void
	 */
	function cuerda_mark_total_delta_run_consumed_now() {
		update_option( 'cuerda_total_last_delta_run_ts', (int) time() );
	}
}
if ( ! function_exists( 'cuerda_mark_revision_status_for_post_ctrl' ) ) {
	/**
	 * 投稿別除外トグルに応じて revision_status を更新する.
	 * - 除外ON: 既発行っぽい履歴があれば delete、無ければ excluded を刻む
	 * - 除外OFF: ここでは updated のみ更新（create/update 判定は通常フローに委ね）
	 *
	 * @param int    $post_id 対象の投稿 ID.
	 * @param string $isp 対象の ISP キー.
	 * @param bool   $is_excluded 除外状態かどうか.
	 * @return void
	 */
	function cuerda_mark_revision_status_for_post_ctrl( int $post_id, string $isp, bool $is_excluded ): void {
		$isp   = sanitize_key( $isp );
		$data  = cuerda_get_revision_status_array( $post_id );
		$now   = current_time( 'mysql' );
		$codes = cuerda_get_status_codes( $isp );

		$prev         = isset( $data[ $isp ]['status'] ) ? (int) $data[ $isp ]['status'] : 0;
		$was_pub_like = in_array( $prev, array( $codes['create'], $codes['update'] ), true );

		if ( $is_excluded ) {
			$data[ $isp ] = array(
				'status'  => ( $was_pub_like && cuerda_withdraw_on_exclude( $isp ) ) ? $codes['delete'] : $codes['excluded'],
				'updated' => $now,
			);
		} else {
			$data[ $isp ] = array(
				'status'  => $prev,
				'updated' => $now,
			);
		}

		cuerda_save_revision_status_array( $post_id, $data );
	}
}
add_action( 'transition_post_status', 'cuerda_on_transition_store_total', 10, 3 );

add_action( 'save_post', 'cuerda_handle_post_ctrl_on_save', 20, 3 );
if ( ! function_exists( 'cuerda_handle_post_ctrl_on_save' ) ) {
	/**
	 * 投稿保存時に投稿別除外フラグの変更を処理する.
	 *
	 * @param int     $post_id 保存対象の投稿 ID.
	 * @param WP_Post $post 保存対象の投稿オブジェクト.
	 * @param bool    $update 既存投稿の更新かどうか.
	 * @return void
	 */
	function cuerda_handle_post_ctrl_on_save( $post_id, $post, $update ) {
		if ( wp_is_post_revision( $post_id ) ) {
			return; }
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return; }

		// REST（Gutenberg）経由はここでは触らない（JSON なので $_POST が無い）
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return; }
		// Classic 明示保存のときだけ動かす（nonce 必須）
			// Classic 明示保存のときだけ動かす（nonce 必須）
		if ( ! isset( $_POST['cuerda_post_exclude_nonce'] ) ) {
			return; }
			$nonce = sanitize_text_field( wp_unslash( $_POST['cuerda_post_exclude_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'cuerda_post_exclude' ) ) {
			return; }

			// Classic の入力名は cuerda_post_exclude[{$isp}]
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- presence checkのみ。値は直後で wp_unslash + sanitize_key で正規化
			$raw_incoming = isset( $_POST['cuerda_post_exclude'] ) ? wp_unslash( $_POST['cuerda_post_exclude'] ) : array();
			$incoming     = array();
		if ( is_array( $raw_incoming ) ) {
			foreach ( $raw_incoming as $raw_k => $raw_v ) {
				$k              = sanitize_key( (string) $raw_k );
				$incoming[ $k ] = (string) ( is_scalar( $raw_v ) ? $raw_v : '0' );
			}
		}
		$isps = function_exists( 'cuerda_get_enabled_isps' ) ? cuerda_get_enabled_isps() : array();
		if ( ! is_array( $isps ) ) {
			return;
		}
		$normalized_isps = array();
		foreach ( $isps as $isp ) {
			$isp = sanitize_key( (string) $isp );
			if ( '' !== $isp ) {
				$normalized_isps[] = $isp;
			}
		}
		$isps = array_values( array_unique( $normalized_isps ) );
		foreach ( $isps as $isp ) {
			$isp = sanitize_key( (string) $isp );
			$key = '_cuerda_post_exclude_' . $isp;
			$new = ( isset( $incoming[ $isp ] ) && $incoming[ $isp ] === '1' ) ? '1' : '0';
			$old = get_post_meta( $post_id, $key, true ) === '1' ? '1' : '0';
			if ( $new !== $old ) {
				cuerda_mark_revision_status_for_post_ctrl( $post_id, $isp, $new === '1' );
				// 変更がYNFの場合は専用フックで直ちに除外トグル処理
				if ( $isp === 'ynf' ) {
					while ( $ts = wp_next_scheduled( 'cuerda_ynf_run_debounced', array( (int) $post_id ) ) ) {
						wp_unschedule_event( $ts, 'cuerda_ynf_run_debounced', array( (int) $post_id ) ); }
					while ( $ts = wp_next_scheduled( 'cuerda_ynf_run_debounced', array( (int) $post_id ) ) ) {
						wp_unschedule_event( $ts, 'cuerda_ynf_run_debounced', array( (int) $post_id ) ); }
					do_action( 'cuerda_ynf_run_on_exclude_toggle', (int) $post_id ); }
			}
		}
	}
}

if ( ! function_exists( 'cuerda_handle_post_ctrl_meta_change_for_ynf' ) ) {
	/**
	 * YNF の除外メタ更新時に即時処理を実行する.
	 *
	 * @param int    $meta_id 更新されたメタ ID.
	 * @param int    $object_id 対象の投稿 ID.
	 * @param string $meta_key 更新されたメタキー.
	 * @param mixed  $_meta_value 更新後のメタ値.
	 * @return void
	 */
	function cuerda_handle_post_ctrl_meta_change_for_ynf( $meta_id, $object_id, $meta_key, $_meta_value ) {
		if ( '_cuerda_post_exclude_ynf' !== (string) $meta_key ) {
			return; }
		$post = get_post( (int) $object_id );
		if ( ! $post ) {
			return; }
		$is_excluded = get_post_meta( (int) $object_id, '_cuerda_post_exclude_ynf', true ) === '1';
		cuerda_mark_revision_status_for_post_ctrl( (int) $object_id, 'ynf', $is_excluded );
		while ( $ts = wp_next_scheduled( 'cuerda_ynf_run_debounced', array( (int) $object_id ) ) ) {
			wp_unschedule_event( $ts, 'cuerda_ynf_run_debounced', array( (int) $object_id ) ); }
		while ( $ts = wp_next_scheduled( 'cuerda_ynf_run_debounced', array( (int) $object_id ) ) ) {
			wp_unschedule_event( $ts, 'cuerda_ynf_run_debounced', array( (int) $object_id ) ); }
		do_action( 'cuerda_ynf_run_on_exclude_toggle', (int) $object_id );
	}
}
add_action( 'updated_post_meta', 'cuerda_handle_post_ctrl_meta_change_for_ynf', 10, 4 );
add_action( 'added_post_meta', 'cuerda_handle_post_ctrl_meta_change_for_ynf', 10, 4 );
add_action(
	'deleted_post_meta',
	function ( $meta_ids, $object_id, $meta_key, $meta_values ) {
		if ( '_cuerda_post_exclude_ynf' !== (string) $meta_key ) {
			return; }
		$post = get_post( (int) $object_id );
		if ( ! $post ) {
			return; }
		// 削除は OFF と解釈
		cuerda_mark_revision_status_for_post_ctrl( (int) $object_id, 'ynf', false );
		while ( $ts = wp_next_scheduled( 'cuerda_ynf_run_debounced', array( (int) $object_id ) ) ) {
			wp_unschedule_event( $ts, 'cuerda_ynf_run_debounced', array( (int) $object_id ) ); }
		while ( $ts = wp_next_scheduled( 'cuerda_ynf_run_debounced', array( (int) $object_id ) ) ) {
			wp_unschedule_event( $ts, 'cuerda_ynf_run_debounced', array( (int) $object_id ) ); }
		do_action( 'cuerda_ynf_run_on_exclude_toggle', (int) $object_id );
	},
	10,
	4
);
