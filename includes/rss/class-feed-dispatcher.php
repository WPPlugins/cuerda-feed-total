<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ISP ごとのフィード出力を振り分けるディスパッチャー.
 */
class Cuerda_Total_Feed_Dispatcher {

	/**
	 * Dispatch the custom feed.
	 *
	 * Resolves ISP from query flags (&goo, &ynf, etc.), buffers generator output,
	 * sets safe headers (inline, no attachment), and prints the XML.
	 *
	 * @return void
	 */
	public static function dispatch() {
		$supported_isps = array( 'def', 'ynf', 'yjt', 'goo', 'dcm', 'spb', 'snf', 'gnf', 'lnr', 'ldn', 'isn', 'ant', 'trl' );
		$isp            = null;

		// Public feed access: GET only; nonces are not required here.
		foreach ( $supported_isps as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET[ $key ] ) ) {
				$isp = $key;
				break;
			}
		}

		$has_admin_key = filter_has_var( INPUT_GET, 'admin' );

		if ( ! $isp ) {
			// Avoid fatal template errors: respond with a minimal RSS explaining the issue.
			self::send_headers( $has_admin_key );
			echo self::minimal_stub( 'No ISP specified.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		// --- YNF: XML ではなく FTP状況ページ（text/plain）を返す ---
		if ( 'ynf' === $isp ) {
			// クラスが未ロードなら読み込み（このファイルは includes/ynf/ 配下）
			if ( ! class_exists( 'Cuerda_YNF_Info_Endpoint' ) ) {
				require_once dirname( __DIR__ ) . '/ynf/class-ynf-info-endpoint.php';
			}
			\Cuerda_YNF_Info_Endpoint::render();
			exit; // ここで終了（以降の XML 生成には進まない）
		}
		// --- /YNF 分岐ここまで ---

		require_once plugin_dir_path( __FILE__ ) . 'class-feed-generator-wrapper.php';

		// Buffer whatever the generator echoes (Base/YNF echo directly).
		ob_start();
		$generator = new \Cuerda_Total_Feed_Generator_Wrapper( $isp );
		$failed = false;
		try {
			$generator->generate();
		} catch ( \Throwable $e ) {
			$failed = true;
			if ( function_exists( 'cuerda_save_debug_info' ) ) {
				cuerda_save_debug_info( '[dispatch] fatal during generate: ' . $e->getMessage() );
			}
		}
		$xml = ob_get_clean();

		self::send_headers( $has_admin_key );
		if ( $failed || ! is_string( $xml ) || '' === $xml || ! $generator->is_response_current() ) {
			status_header( 503 );
			header_remove( 'X-Cuerda-Feed-Cache' );
			header_remove( 'X-Cuerda-Feed-Cache-Isp' );
			header_remove( 'X-Cuerda-Feed-Cache-Variant' );
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Retry-After: 5' );
			echo self::minimal_stub( 'Feed temporarily unavailable.' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Send safe feed headers.
	 *
	 * @param bool $has_admin_key Whether the request contains the admin query key.
	 * @return void
	 */
	protected static function send_headers( $has_admin_key ) {
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		if ( $has_admin_key ) {
			header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		}
		$charset      = get_option( 'blog_charset', 'UTF-8' );
		$content_type = apply_filters( 'cuerda/feed/content_type', 'application/rss+xml; charset=' . $charset );
		header( 'Content-Type: ' . $content_type );
		// Explicit inline to override any "attachment" added by intermediaries.
		header( 'Content-Disposition: inline' );
		header( 'X-Content-Type-Options: nosniff' );
	}

	/**
	 * Minimal valid RSS2 document with a message.
	 *
	 * @param string $message フィード内に表示するメッセージ.
	 * @return string
	 */
	protected static function minimal_stub( $message ) {
		$site = get_bloginfo( 'name' );
		$link = home_url( '/' );
		$nowr = date_i18n( 'r', time(), false );

		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<rss version="2.0">' . "\n";
		$xml .= "\t<channel>\n";
		$xml .= "\t\t<title><![CDATA[" . esc_html( $site ) . " / cuerda_total]]></title>\n";
		$xml .= "\t\t<link>" . esc_url( $link ) . "</link>\n";
		$xml .= "\t\t<description><![CDATA[" . esc_html( $message ) . "]]></description>\n";
		$xml .= "\t\t<lastBuildDate>" . esc_html( $nowr ) . "</lastBuildDate>\n";
		$xml .= "\t</channel>\n";
		$xml .= '</rss>' . "\n";
		return $xml;
	}
}
