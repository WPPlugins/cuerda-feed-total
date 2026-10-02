<?php
/**
 * Normalized YNF article for the opt-in multiple paragraph format.
 *
 * @package Cuerda_Feed_Total
 */

defined( 'ABSPATH' ) || exit;

// DOM properties follow the PHP DOM API's camelCase naming.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
/** The Article model, builder, validator, and XML Article renderer. */
final class Cuerda_YNF_Article {
	/** Whether the opt-in format is active. */
	public static function enabled() {
		return '1' === (string) get_option( 'cuerda_ynf_multi_paragraph_images', '0' );
	}

	/**
	 * Build the sole source for XML paths and FTP images.
	 *
	 * @param int      $post_id Post ID.
	 * @param string   $html Final YNF body HTML.
	 * @param array    $context Revision and naming context.
	 * @param callable $plain_text Existing YNF text conversion.
	 * @return array
	 * @throws RuntimeException If an Article cannot be delivered safely.
	 */
	public static function build( $post_id, $html, array $context, $plain_text ) {
		$heading = cuerda_ynf_sanitize_paragraph_heading( get_option( 'cuerda_ynf_paragraph_heading', 'h2' ) );
		$doc     = new DOMDocument();
		$old     = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="cuerda-ynf-root">' . (string) $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		$root = $doc->getElementsByTagName( 'div' )->item( 0 );
		if ( ! $root ) {
			throw new RuntimeException( 'YNF HTML parser could not create a root element.' );
		}
		$parts = array(
			array(
				'header' => '',
				'html'   => '',
			),
		);
		foreach ( $root->childNodes as $child ) {
			self::walk( $child, $heading, $parts, $doc );
		}
		$credit = (string) get_option( 'cuerda_ynf_title', '' );
		if ( '' === $credit ) {
			$credit = (string) get_bloginfo( 'name' );
		}
		$article  = array(
			'paragraphs' => array(),
			'images'     => array(),
		);
		$seen     = array();
		$featured = (int) get_post_thumbnail_id( $post_id );
		if ( 1 !== (int) get_option( 'cuerda_ynf_icatch', 0 ) ) {
			$featured = 0;
		}
		foreach ( $parts as $part_index => $part ) {
			$body = call_user_func( $plain_text, $part['html'] );
			$body = self::trim_body_edges( $body );
			if ( '' === $body && '' === $part['header'] ) {
				$adopted_image = false;
				foreach ( self::image_nodes( $part['html'] ) as $img ) {
					$reason = '';
					$id     = self::resolve_image( $img, $reason );
					if ( $id > 0 && self::supported( $id ) ) {
						$adopted_image = true;
						break;
					}
					self::log_rejected_image( $img, $id > 0 ? self::unsupported_reason( $id ) : $reason, $part_index + 1 );
				}
				if ( ! $adopted_image ) {
					continue;
				}
			}
			if ( '' === $body ) {
				throw new RuntimeException( sprintf( 'YNF Body required at paragraph %d.', count( $article['paragraphs'] ) + 1 ) );
			}
			$paragraph = array(
				'id'             => count( $article['paragraphs'] ) + 1,
				'section_header' => $part['header'],
				'body'           => $body,
				'items'          => array(),
			);
			if ( ! $article['paragraphs'] && $featured > 0 && self::supported( $featured ) ) {
				self::add_image( $article, $paragraph, $featured, $credit, $context, true );
				$seen[ $featured ] = true;
			} elseif ( ! $article['paragraphs'] && $featured > 0 ) {
				self::log( 'featured image not adopted: attachment=' . $featured );
			}
			foreach ( self::image_nodes( $part['html'] ) as $img ) {
				$reason = '';
				$id     = self::resolve_image( $img, $reason );
				if ( $id <= 0 || ! self::supported( $id ) ) {
					self::log_rejected_image( $img, $id > 0 ? self::unsupported_reason( $id ) : $reason, $part_index + 1 );
					continue;
				}
				if ( isset( $seen[ $id ] ) ) {
					continue;
				}
				self::add_image( $article, $paragraph, $id, $credit, $context, false );
				$seen[ $id ] = true;
			}
			$article['paragraphs'][] = $paragraph;
		}
		self::validate( $article );
		return $article;
	}

	/**
	 * Remove whitespace left at Body edges after HTML and image cleanup.
	 * Keep line breaks and blank lines inside the Body unchanged.
	 *
	 * @param string $body Paragraph Body text.
	 * @return string
	 */
	private static function trim_body_edges( $body ) {
		$clean = preg_replace( '/\A[ \t\r\n\x{00A0}]+|[ \t\r\n\x{00A0}]+\z/u', '', (string) $body );
		return null === $clean ? (string) $body : $clean;
	}

	/**
	 * Walk HTML without discarding headings inside block wrappers.
	 *
	 * @param DOMNode     $node Current HTML node.
	 * @param string      $heading Selected heading.
	 * @param array       $parts Accumulated HTML sections.
	 * @param DOMDocument $doc Parsed document.
	 * @return void
	 * @throws RuntimeException If the heading has no text.
	 */
	private static function walk( $node, $heading, array &$parts, $doc ) {
		if ( XML_ELEMENT_NODE === $node->nodeType && $heading === strtolower( $node->nodeName ) ) {
			$text = (string) $node->textContent;
			$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
			if ( '' === $text ) {
				throw new RuntimeException( 'YNF SectionHeader is empty.' );
			}
			$parts[] = array(
				'header' => $text,
				'html'   => '',
			);
			return;
		}
		$last = count( $parts ) - 1;
		if ( XML_ELEMENT_NODE !== $node->nodeType || ! $node->hasChildNodes() || in_array( strtolower( $node->nodeName ), array( 'img', 'br', 'hr', 'input', 'source' ), true ) ) {
			$parts[ $last ]['html'] .= $doc->saveHTML( $node );
			return;
		}
		$open                    = self::opening_tag( $node );
		$parts[ $last ]['html'] .= $open;
		foreach ( $node->childNodes as $child ) {
			$before = count( $parts );
			self::walk( $child, $heading, $parts, $doc );
			if ( count( $parts ) > $before ) {
				for ( $index = $before - 1; $index < count( $parts ) - 1; $index++ ) {
					$parts[ $index ]['html'] .= '</' . $node->nodeName . '>';
				}
				for ( $index = $before; $index < count( $parts ); $index++ ) {
					$parts[ $index ]['html'] = $open . $parts[ $index ]['html'];
				}
			}
		}
		$parts[ count( $parts ) - 1 ]['html'] .= '</' . $node->nodeName . '>';
	}

	/**
	 * Build an opening tag with escaped attribute values.
	 *
	 * @param DOMNode $node HTML element.
	 * @return string
	 */
	private static function opening_tag( $node ) {
		$tag = '<' . $node->nodeName;
		foreach ( $node->attributes as $attribute ) {
			$tag .= ' ' . $attribute->nodeName . '="' . htmlspecialchars( $attribute->nodeValue, ENT_QUOTES, 'UTF-8' ) . '"';
		}
		return $tag . '>';
	}

	/**
	 * Return image nodes in source order.
	 *
	 * @param string $html Section HTML.
	 * @return DOMNodeList
	 */
	private static function image_nodes( $html ) {
		$doc = new DOMDocument();
		$old = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		return $doc->getElementsByTagName( 'img' );
	}

	/**
	 * Resolve an HTML image to one local attachment.
	 *
	 * @param DOMElement $img Image element.
	 * @param string     $reason Rejection reason, if any.
	 * @return int
	 */
	private static function resolve_image( $img, &$reason = '' ) {
		$src = (string) $img->getAttribute( 'src' );
		if ( '' === $src || 0 === strpos( $src, 'data:' ) || ! attachment_url_to_postid( $src ) ) {
			foreach ( array( 'data-src', 'data-lazy-src' ) as $attribute ) {
				if ( $img->hasAttribute( $attribute ) ) {
					$src = (string) $img->getAttribute( $attribute );
					break;
				}
			}
		}
		$scheme = strtolower( (string) wp_parse_url( $src, PHP_URL_SCHEME ) );
		if ( 0 === strpos( $src, 'data:' ) ) {
			$reason = 'data_uri';
			return 0;
		}
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			$reason = 'unsupported_source';
			return 0;
		}
		$host = wp_parse_url( $src, PHP_URL_HOST );
		if ( ! $host || strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
			$reason = 'external_url';
			return 0;
		}
		$id = 0;
		if ( preg_match( '/(?:^|\s)wp-image-([0-9]+)(?:\s|$)/', (string) $img->getAttribute( 'class' ), $match ) ) {
			$id = (int) $match[1];
		}
		if ( ! $id && $img->hasAttribute( 'data-id' ) ) {
			$id = (int) $img->getAttribute( 'data-id' );
		}
		$url_id = (int) attachment_url_to_postid( $src );
		if ( $id && $url_id && $id !== $url_id ) {
			$reason = 'attachment_url_mismatch';
			return 0;
		}
		if ( $id && ! $url_id && ! self::matches_attachment_file( $id, $src ) ) {
			$reason = 'attachment_url_mismatch';
			return 0;
		}
		if ( ! $id && ! $url_id ) {
			$reason = 'attachment_not_found';
		}
		return $id ? $id : $url_id;
	}

	/**
	 * Confirm a class-derived attachment ID against the displayed source.
	 *
	 * @param int    $id Attachment ID.
	 * @param string $src Displayed URL.
	 * @return bool
	 */
	private static function matches_attachment_file( $id, $src ) {
		$uploads  = wp_upload_dir();
		$base_url = isset( $uploads['baseurl'] ) ? (string) $uploads['baseurl'] : '';
		if ( '' === $base_url || empty( $uploads['basedir'] ) || ! empty( $uploads['error'] ) ) {
			return false;
		}
		$target   = self::uploads_relative_path( $src, $base_url );
		if ( '' === $target ) {
			return false;
		}
		$known    = array();
		$basedir  = isset( $uploads['basedir'] ) ? trailingslashit( wp_normalize_path( $uploads['basedir'] ) ) : '';
		$attached = wp_normalize_path( (string) get_attached_file( $id ) );
		if ( '' !== $basedir && 0 === strpos( $attached, $basedir ) ) {
			$known[] = substr( $attached, strlen( $basedir ) );
		}
		$metadata = wp_get_attachment_metadata( $id );
		if ( is_array( $metadata ) && ! empty( $metadata['file'] ) ) {
			$file    = ltrim( wp_normalize_path( $metadata['file'] ), '/' );
			$dir     = dirname( $file );
			$prefix  = '.' === $dir ? '' : trailingslashit( $dir );
			$known[] = $file;
			if ( ! empty( $metadata['original_image'] ) ) {
				$known[] = $prefix . basename( $metadata['original_image'] );
			}
			foreach ( isset( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ? $metadata['sizes'] : array() as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$known[] = $prefix . basename( $size['file'] );
				}
			}
		}
		if ( function_exists( 'wp_get_original_image_url' ) ) {
			$known[] = self::uploads_relative_path( (string) wp_get_original_image_url( $id ), $base_url );
		}
		$known[] = self::uploads_relative_path( (string) wp_get_attachment_url( $id ), $base_url );
		return in_array( $target, $known, true );
	}

	/**
	 * Compare URL paths relative to the site's uploads directory.
	 *
	 * @param string $url      Image URL.
	 * @param string $base_url Uploads base URL.
	 * @return string
	 */
	private static function uploads_relative_path( $url, $base_url ) {
		if ( '' === $base_url ) {
			return '';
		}
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$base = rtrim( rawurldecode( (string) wp_parse_url( $base_url, PHP_URL_PATH ) ), '/' ) . '/';
		if ( '' === $path || 0 !== strpos( $path, $base ) ) {
			return '';
		}
		$relative = substr( $path, strlen( $base ) );
		if ( '' === $relative || false !== strpos( $relative, '\\' ) || preg_match( '~(?:^|/)\.\.?(?:/|$)~', $relative ) ) {
			return '';
		}
		return $relative;
	}

	/**
	 * Distinguish SVG from other unsupported attachment sources.
	 *
	 * @param int $id Attachment ID.
	 * @return string
	 */
	private static function unsupported_reason( $id ) {
		return 'image/svg+xml' === get_post_mime_type( $id ) ? 'svg' : 'unsupported_source';
	}

	/**
	 * Log a rejection without URL query strings, fragments, or data URI payloads.
	 *
	 * @param DOMElement $img       Rejected image.
	 * @param string     $reason    Rejection reason.
	 * @param int        $source_part Source fragment number.
	 * @return void
	 */
	private static function log_rejected_image( $img, $reason, $source_part ) {
		$src  = (string) $img->getAttribute( 'src' );
		$host = (string) wp_parse_url( $src, PHP_URL_HOST );
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		$url  = 'data_uri' === $reason ? '[data URI]' : str_replace( array( "\r", "\n" ), '', $host . $path );
		self::log( sprintf( 'image not adopted: reason=%s source_part=%d url=%s', $reason, $source_part, $url ) );
	}

	/**
	 * Check whether the existing JPEG preparation route accepts this image.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	private static function supported( $id ) {
		return 'attachment' === get_post_type( $id ) && in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/pjpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true );
	}

	/**
	 * Add one adopted image to both Paragraph and ordered FTP manifest.
	 *
	 * @param array  $article Article model.
	 * @param array  $paragraph Current paragraph.
	 * @param int    $id Attachment ID.
	 * @param string $credit Credit text.
	 * @param array  $context Naming context.
	 * @param bool   $featured Featured image flag.
	 * @return void
	 */
	private static function add_image( array &$article, array &$paragraph, $id, $credit, array $context, $featured ) {
		$number  = count( $article['images'] );
		$caption = '';
		if ( $featured ) {
			$caption = 1 === (int) get_option( 'cuerda_ynf_enclosure_alt', 0 ) ? (string) get_the_title( $id ) : (string) wp_get_attachment_caption( $id );
		} else {
			$caption = (string) wp_get_attachment_caption( $id );
			if ( '' === $caption ) {
				$caption = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
			}
			if ( '' === $caption ) {
				$caption = (string) get_the_title( $id );
			}
		}
		if ( '' === $caption ) {
			$caption = '（写真：' . $credit . '）';
		}
		$base                 = $context['date_id'] . '-' . $context['news_id'] . '-' . $context['media_id'] . '-' . $context['rev'];
		$item                 = array(
			'seq'           => count( $paragraph['items'] ) + 1,
			'attachment_id' => $id,
			'image_number'  => $number,
			'filename'      => $base . '-' . sprintf( '%02d', $number ) . '-view.jpg',
			'caption'       => self::item_text( $caption ),
			'credit'        => self::item_text( $credit ),
			'position'      => 'left',
		);
		$paragraph['items'][] = $item;
		$article['images'][]  = $item;
	}

	/**
	 * Normalize Yahoo! Item text forbidden characters.
	 *
	 * @param string $text Item text.
	 * @return string
	 */
	private static function item_text( $text ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return str_replace( array( ',', '"' ), array( '，', '”' ), $text );
	}

	/**
	 * Validate final Unicode strings before adding CDATA.
	 *
	 * @param array $article Normalized Article.
	 * @return void
	 * @throws RuntimeException If a limit or required Body is violated.
	 */
	public static function validate( array $article ) {
		self::limit( 'Paragraph', count( $article['paragraphs'] ), 64, 0 );
		self::limit( 'Item', count( $article['images'] ), 64, 0 );
		if ( ! $article['paragraphs'] ) {
			throw new RuntimeException( 'YNF Article has no Body.' );
		}
		$total = 0;
		foreach ( $article['paragraphs'] as $index => $paragraph ) {
			$place = $index + 1;
			if ( $paragraph['id'] !== $place || '' === $paragraph['body'] ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception with an integer location; callers escape any displayed message.
				throw new RuntimeException( sprintf( 'YNF invalid Paragraph Id or empty Body at %d.', $place ) );
			}
			$header_length = self::length( $paragraph['section_header'] );
			$body_length   = self::length( $paragraph['body'] );
			self::limit( 'SectionHeader', $header_length, 255, $place );
			self::limit( 'Body', $body_length, 32767, $place );
			$total += $header_length + $body_length;
			foreach ( $paragraph['items'] as $item_index => $item ) {
				if ( $item['seq'] !== $item_index + 1 ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception with an integer location; callers escape any displayed message.
					throw new RuntimeException( sprintf( 'YNF invalid Item Seq at Paragraph %d.', $place ) );
				}
			}
		}
		self::limit( 'Article text', $total, 32767, 0 );
		self::limit( 'Image number', count( $article['images'] ) - 1, 99, 0 );
	}

	/**
	 * Count Unicode characters in final content.
	 *
	 * @param string $text Final text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : preg_match_all( '/./us', $text );
	}

	/**
	 * Reject a Yahoo! limit violation with values and location.
	 *
	 * @param string $name Limit name.
	 * @param int    $actual Actual value.
	 * @param int    $maximum Maximum value.
	 * @param int    $paragraph Paragraph number or zero.
	 * @return void
	 * @throws RuntimeException If the value is too large.
	 */
	private static function limit( $name, $actual, $maximum, $paragraph ) {
		if ( $actual > $maximum ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Internal exception uses fixed limit names and integer values; callers escape display output.
			throw new RuntimeException( sprintf( 'YNF %s limit %d, actual %d, Paragraph %d.', $name, $maximum, $actual, $paragraph ) );
		}
	}

	/**
	 * Render the common Article fragment used by preview and FTP.
	 *
	 * @param array $article Normalized Article.
	 * @return string
	 */
	public static function render( array $article ) {
		self::validate( $article );
		$xml      = "\t<Article>\n";
		$multiple = count( $article['paragraphs'] ) > 1;
		foreach ( $article['paragraphs'] as $paragraph ) {
			$xml .= "\t\t<Paragraph" . ( $multiple ? ' Id="' . $paragraph['id'] . '"' : '' ) . ">\n";
			if ( '' !== $paragraph['section_header'] ) {
				$xml .= "\t\t\t<SectionHeader><![CDATA[" . cuerda_xml_cdata( $paragraph['section_header'] ) . "]]></SectionHeader>\n";
			}
			$xml .= "\t\t\t<Body><![CDATA[" . cuerda_xml_cdata( $paragraph['body'] ) . "]]></Body>\n";
			if ( $paragraph['items'] ) {
				$xml .= "\t\t\t<Enclosure>\n";
				foreach ( $paragraph['items'] as $item ) {
					$xml .= "\t\t\t\t<Item Seq=\"" . $item['seq'] . "\">\n";
					$xml .= "\t\t\t\t\t<Caption><![CDATA[" . cuerda_xml_cdata( $item['caption'] ) . "]]></Caption>\n";
					$xml .= "\t\t\t\t\t<Credit><![CDATA[" . cuerda_xml_cdata( $item['credit'] ) . "]]></Credit>\n";
					$xml .= "\t\t\t\t\t<Image><Path>" . esc_html( $item['filename'] ) . "</Path></Image>\n";
					$xml .= "\t\t\t\t</Item>\n";
				}
				$xml .= "\t\t\t</Enclosure>\n";
			}
			$xml .= "\t\t</Paragraph>\n";
		}
		return $xml . "\t</Article>\n";
	}

	/**
	 * Record why an HTML image was not adopted.
	 *
	 * @param string $message Rejection reason.
	 * @return void
	 */
	private static function log( $message ) {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Operational rejection diagnostics; image URLs are redacted before logging.
		error_log( '[Cuerda YNF] ' . $message );
	}
}
// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
