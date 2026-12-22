<?php
/**
 * LinkedIn-native article handoff for completed stories.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Publishing;

use Refresh\StoryEngine\AI\SchemaValidator;
use Refresh\StoryEngine\Media\AssetRepository;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Json;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LinkedInArticlePack {
	const MAX_BUNDLED_MEDIA_BYTES = 104857600;

	public function register() {
		add_action( 'admin_post_rse_export_linkedin_article_pack', array( $this, 'export' ) );
	}

	/**
	 * Build the copy-ready article fields and ordered media handoff.
	 *
	 * @param array  $schema Story schema.
	 * @param string $source Original source article.
	 * @param string $title Story title.
	 * @return array
	 */
	public static function build( $schema, $source, $title ) {
		$schema     = is_array( $schema ) ? $schema : array();
		$title      = trim( wp_strip_all_tags( (string) $title ) );
		$title      = $title ? $title : __( 'Untitled article', 'refresh-storyengine' );
		$modules    = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
		$assets     = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		$paragraphs = isset( $schema['source']['paragraphs'] ) && is_array( $schema['source']['paragraphs'] ) ? $schema['source']['paragraphs'] : array();
		$summary    = self::summary( $schema, $paragraphs, $source );

		$module_map   = array();
		$module_order = array();
		$asset_order  = array();
		$cover_id     = '';

		foreach ( $modules as $module_index => $module ) {
			if ( ! is_array( $module ) || empty( $module['id'] ) || ( isset( $module['approval_status'] ) && 'rejected' === $module['approval_status'] ) ) {
				continue;
			}

			$module_id                  = sanitize_key( $module['id'] );
			$module_map[ $module_id ]   = $module;
			$module_order[ $module_id ] = absint( $module_index );

			foreach ( isset( $module['asset_ids'] ) && is_array( $module['asset_ids'] ) ? $module['asset_ids'] : array() as $asset_id ) {
				$asset_id = sanitize_key( $asset_id );
				if ( $asset_id && ! isset( $asset_order[ $asset_id ] ) ) {
					$asset_order[ $asset_id ] = count( $asset_order );
				}
				if ( ! $cover_id && 'editorial_hero' === ( isset( $module['type'] ) ? $module['type'] : '' ) ) {
					$cover_id = $asset_id;
				}
			}
		}

		$usable_assets = array();
		foreach ( $assets as $asset_index => $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['id'] ) || ! AssetRepository::is_decided( $asset ) || 'rejected' === ( isset( $asset['status'] ) ? $asset['status'] : '' ) ) {
				continue;
			}

			$asset_id = sanitize_key( $asset['id'] );
			$module_id = isset( $asset['module_id'] ) ? sanitize_key( $asset['module_id'] ) : '';
			if ( ! $module_id ) {
				foreach ( $module_map as $candidate_id => $module ) {
					if ( ! empty( $module['asset_ids'] ) && in_array( $asset_id, array_map( 'sanitize_key', $module['asset_ids'] ), true ) ) {
						$module_id = $candidate_id;
						break;
					}
				}
			}

			$asset['_rse_id']           = $asset_id;
			$asset['_rse_module_id']    = $module_id;
			$asset['_rse_module_order'] = isset( $module_order[ $module_id ] ) ? $module_order[ $module_id ] : 10000 + absint( $asset_index );
			$asset['_rse_asset_order']  = isset( $asset_order[ $asset_id ] ) ? $asset_order[ $asset_id ] : 10000 + absint( $asset_index );
			$usable_assets[]            = $asset;
		}

		if ( $cover_id && ! in_array( $cover_id, wp_list_pluck( $usable_assets, '_rse_id' ), true ) ) {
			$cover_id = '';
		}

		usort(
			$usable_assets,
			static function ( $left, $right ) use ( $cover_id ) {
				$left_cover  = $cover_id && $left['_rse_id'] === $cover_id;
				$right_cover = $cover_id && $right['_rse_id'] === $cover_id;
				if ( $left_cover !== $right_cover ) {
					return $left_cover ? -1 : 1;
				}
				if ( $left['_rse_module_order'] !== $right['_rse_module_order'] ) {
					return $left['_rse_module_order'] <=> $right['_rse_module_order'];
				}
				return $left['_rse_asset_order'] <=> $right['_rse_asset_order'];
			}
		);

		$section_anchors = self::source_section_anchors( $modules );
		$media           = array();
		$markers         = array();

		foreach ( $usable_assets as $asset ) {
			$number    = str_pad( (string) ( count( $media ) + 1 ), 2, '0', STR_PAD_LEFT );
			$module_id = $asset['_rse_module_id'];
			$module     = isset( $module_map[ $module_id ] ) ? $module_map[ $module_id ] : array();
			$is_cover   = $asset['_rse_id'] === $cover_id;
			$label      = self::asset_label( $asset, $module, $is_cover );
			$anchor     = $is_cover ? 0 : self::module_anchor( $module, $section_anchors );
			$filename   = self::media_filename( $number, $label, $asset );
			$marker     = $is_cover ? '' : sprintf( '[ADD %1$s — %2$s HERE]', $number, strtoupper( $label ) );
			$url        = self::asset_url( $asset );

			$item = array(
				'number'        => $number,
				'asset_id'      => $asset['_rse_id'],
				'attachment_id' => ! empty( $asset['wp_media_id'] ) ? absint( $asset['wp_media_id'] ) : 0,
				'type'          => self::asset_type( $asset ),
				'is_cover'      => $is_cover,
				'label'         => $label,
				'filename'      => $filename,
				'url'           => $url,
				'placement'     => $is_cover ? __( 'LinkedIn cover image or video', 'refresh-storyengine' ) : self::module_label( $module ),
				'alt'           => isset( $asset['alt'] ) ? trim( wp_strip_all_tags( $asset['alt'] ) ) : '',
				'caption'       => isset( $asset['caption'] ) ? trim( wp_strip_all_tags( $asset['caption'] ) ) : '',
				'credit'        => self::asset_credit( $asset ),
				'marker'        => $marker,
				'anchor'        => $anchor,
			);

			$media[] = $item;
			if ( ! $is_cover ) {
				$markers[ $anchor ]   = isset( $markers[ $anchor ] ) ? $markers[ $anchor ] : array();
				$markers[ $anchor ][] = $item;
			}
		}

		$body_html = self::body_html( $paragraphs, $source, $markers );

		return array(
			'title'           => $title,
			'body_html'       => $body_html,
			'body_text'       => self::html_to_text( $body_html ),
			'seo_title'       => self::limit_text( $title, 60 ),
			'seo_description' => self::limit_text( $summary, 160 ),
			'slug'            => sanitize_title( $title ),
			'share_copy'      => $summary,
			'media'           => $media,
			'cover'           => self::cover_from_media( $media ),
		);
	}

	public function export() {
		$story_id = isset( $_GET['story_id'] ) && is_scalar( $_GET['story_id'] ) && is_numeric( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) && is_scalar( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';

		if ( ! $story_id || ! wp_verify_nonce( $nonce, 'rse_export_linkedin_article_pack_' . $story_id ) || ! Capabilities::can_edit_story( $story_id ) ) {
			wp_die( esc_html__( 'You do not have permission to export this LinkedIn article pack.', 'refresh-storyengine' ), '', array( 'response' => 403 ) );
		}

		$story  = get_post( $story_id );
		$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
		$assets = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		if ( ! $story || RSE_POST_TYPE !== $story->post_type || 'publish' !== $story->post_status || ! SchemaValidator::is_valid( $schema ) || empty( $schema['modules'] ) || AssetRepository::pending_assets( $assets ) ) {
			wp_die( esc_html__( 'The LinkedIn article pack is available only after the story is fully completed and published.', 'refresh-storyengine' ), '', array( 'response' => 400 ) );
		}

		$pack  = self::build( $schema, get_post_meta( $story_id, '_rse_source_article', true ), get_the_title( $story ) );
		$stage = $this->temporary_directory();
		if ( is_wp_error( $stage ) ) {
			wp_die( esc_html( $stage->get_error_message() ), '', array( 'response' => 500 ) );
		}

		$files = array(
			'article-body.html'       => "<!doctype html>\n<meta charset=\"utf-8\">\n<title>" . esc_html( $pack['title'] ) . "</title>\n<article>\n<h1>" . esc_html( $pack['title'] ) . "</h1>\n" . $pack['body_html'] . "\n</article>\n",
			'article-body.txt'        => $pack['body_text'] . "\n",
			'linkedin-fields.txt'     => $this->fields_text( $pack ),
			'publishing-sequence.txt' => $this->guide_text( $pack ),
		);

		foreach ( $files as $filename => $contents ) {
			if ( false === file_put_contents( trailingslashit( $stage ) . $filename, $contents ) ) {
				$this->cleanup( $stage );
				wp_die( esc_html__( 'WordPress could not write the LinkedIn article pack.', 'refresh-storyengine' ), '', array( 'response' => 500 ) );
			}
		}

		$media_dir = trailingslashit( $stage ) . 'numbered-media';
		wp_mkdir_p( $media_dir );
		foreach ( $pack['media'] as $media ) {
			$source_file = $this->bundled_attachment_file( $media['attachment_id'], $media['type'] );
			if ( $source_file ) {
				if ( copy( $source_file, trailingslashit( $media_dir ) . $media['filename'] ) ) {
					continue;
				}
			}

			$sidecar_name = pathinfo( $media['filename'], PATHINFO_FILENAME ) . '-source.txt';
			file_put_contents( trailingslashit( $media_dir ) . $sidecar_name, $this->media_text( $media ) );
		}

		$zip_path = wp_tempnam( 'rse-linkedin-article-pack.zip' );
		if ( ! $zip_path ) {
			$this->cleanup( $stage );
			wp_die( esc_html__( 'WordPress could not create the LinkedIn article archive.', 'refresh-storyengine' ), '', array( 'response' => 500 ) );
		}

		$result = $this->create_zip( $stage, $zip_path );
		$this->cleanup( $stage );
		if ( is_wp_error( $result ) ) {
			@unlink( $zip_path );
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
		}

		$download_name = sanitize_file_name( sanitize_title( $pack['title'] ) . '-linkedin-article-pack.zip' );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
		header( 'Content-Length: ' . (string) filesize( $zip_path ) );
		readfile( $zip_path );
		@unlink( $zip_path );
		exit;
	}

	private static function summary( $schema, $paragraphs, $source ) {
		foreach ( array( 'summary', 'reader_promise' ) as $field ) {
			if ( ! empty( $schema['meta'][ $field ] ) ) {
				return trim( wp_strip_all_tags( $schema['meta'][ $field ] ) );
			}
		}

		foreach ( $paragraphs as $paragraph ) {
			if ( is_array( $paragraph ) && ( empty( $paragraph['type'] ) || 'paragraph' === $paragraph['type'] ) && ! empty( $paragraph['text'] ) ) {
				return self::limit_text( wp_strip_all_tags( $paragraph['text'] ), 220 );
			}
		}

		return self::limit_text( wp_strip_all_tags( (string) $source ), 220 );
	}

	private static function source_section_anchors( $modules ) {
		$anchors = array();
		foreach ( $modules as $module ) {
			if ( ! is_array( $module ) || empty( $module['source_preserved'] ) || empty( $module['source_paragraph_ids'] ) || ! is_array( $module['source_paragraph_ids'] ) ) {
				continue;
			}
			$end = 0;
			foreach ( $module['source_paragraph_ids'] as $id ) {
				$end = max( $end, self::source_number( $id ) );
			}
			foreach ( $module['source_paragraph_ids'] as $id ) {
				$anchors[ sanitize_key( $id ) ] = $end;
			}
		}
		return $anchors;
	}

	private static function module_anchor( $module, $section_anchors ) {
		$anchor = 0;
		foreach ( isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? $module['source_paragraph_ids'] : array() as $id ) {
			$key    = sanitize_key( $id );
			$anchor = max( $anchor, isset( $section_anchors[ $key ] ) ? $section_anchors[ $key ] : self::source_number( $id ) );
		}
		return $anchor;
	}

	private static function body_html( $paragraphs, $source, $markers ) {
		$allowed = array(
			'p'          => array(),
			'br'         => array(),
			'strong'     => array(),
			'b'          => array(),
			'em'         => array(),
			'i'          => array(),
			'a'          => array( 'href' => true, 'title' => true ),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'blockquote' => array(),
			'cite'       => array(),
			'code'       => array(),
			'pre'        => array(),
			'h2'         => array(),
			'h3'         => array(),
			'hr'         => array(),
		);
		$html    = '';

		foreach ( $paragraphs as $paragraph ) {
			if ( ! is_array( $paragraph ) ) {
				continue;
			}
			$id      = self::source_number( isset( $paragraph['id'] ) ? $paragraph['id'] : '' );
			$type    = isset( $paragraph['type'] ) ? sanitize_key( $paragraph['type'] ) : 'paragraph';

			if ( 'heading' === $type ) {
				$level = absint( isset( $paragraph['level'] ) ? $paragraph['level'] : 0 );
				if ( 1 !== $level ) {
					$heading = ! empty( $paragraph['heading'] ) ? $paragraph['heading'] : preg_replace( '/^#{1,6}\s+/', '', isset( $paragraph['text'] ) ? $paragraph['text'] : '' );
					$tag     = $level > 2 ? 'h3' : 'h2';
					$html   .= '<' . $tag . '>' . esc_html( trim( wp_strip_all_tags( $heading ) ) ) . '</' . $tag . '>';
				}
			} elseif ( 'table' === $type ) {
				$html .= self::table_as_list( isset( $paragraph['text'] ) ? $paragraph['text'] : '' );
			} elseif ( ! empty( $paragraph['html'] ) ) {
				$html .= wp_kses( $paragraph['html'], $allowed );
			} elseif ( ! empty( $paragraph['text'] ) ) {
				$html .= '<p>' . esc_html( $paragraph['text'] ) . '</p>';
			}

			if ( isset( $markers[ $id ] ) ) {
				$html .= self::marker_html( $markers[ $id ] );
				unset( $markers[ $id ] );
			}
		}

		if ( '' === trim( $html ) ) {
			$source = trim( (string) $source );
			$html   = false !== strpos( $source, '<' ) ? wp_kses( $source, $allowed ) : wpautop( esc_html( $source ) );
		}

		foreach ( $markers as $marker_items ) {
			$html .= self::marker_html( $marker_items );
		}

		return trim( $html );
	}

	private static function table_as_list( $text ) {
		$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\r?\n/', trim( (string) $text ) ) ), 'strlen' ) );
		if ( count( $lines ) < 2 ) {
			return '<p>' . esc_html( (string) $text ) . '</p>';
		}

		$headers = array_map( 'trim', explode( '|', trim( array_shift( $lines ), '|' ) ) );
		if ( ! empty( $lines ) && preg_match( '/^\s*\|?\s*:?-{3,}/', $lines[0] ) ) {
			array_shift( $lines );
		}
		$html = '<ul>';
		foreach ( $lines as $line ) {
			$cells = array_map( 'trim', explode( '|', trim( $line, '|' ) ) );
			$parts = array();
			foreach ( $cells as $index => $cell ) {
				$label   = isset( $headers[ $index ] ) ? $headers[ $index ] : sprintf( __( 'Column %d', 'refresh-storyengine' ), $index + 1 );
				$parts[] = '<strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $cell );
			}
			$html .= '<li>' . implode( ' — ', $parts ) . '</li>';
		}
		return $html . '</ul>';
	}

	private static function marker_html( $items ) {
		$html = '<hr>';
		foreach ( $items as $item ) {
			$html .= '<p><strong>' . esc_html( $item['marker'] ) . '</strong></p>';
		}
		return $html . '<hr>';
	}

	private static function html_to_text( $html ) {
		$text = preg_replace( '~<br\s*/?>~i', "\n", (string) $html );
		$text = preg_replace( '~<li\b[^>]*>~i', '• ', $text );
		$text = preg_replace( '~</(p|h2|h3|blockquote|pre|li)>~i', "</$1>\n\n", $text );
		$text = preg_replace( '~<hr\s*/?>~i', "\n---\n", $text );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, get_bloginfo( 'charset' ) );
		$text = preg_replace( "/\r\n?|\x{2028}|\x{2029}/u", "\n", $text );
		return trim( preg_replace( '/\n{3,}/', "\n\n", $text ) );
	}

	private static function cover_from_media( $media ) {
		foreach ( $media as $item ) {
			if ( ! empty( $item['is_cover'] ) ) {
				return $item;
			}
		}
		return null;
	}

	private static function asset_url( $asset ) {
		if ( ! empty( $asset['wp_media_id'] ) ) {
			$url = wp_get_attachment_url( absint( $asset['wp_media_id'] ) );
			if ( $url ) {
				return esc_url_raw( $url );
			}
		}
		foreach ( array( 'url', 'remote_url', 'source_url' ) as $field ) {
			if ( ! empty( $asset[ $field ] ) ) {
				return esc_url_raw( $asset[ $field ] );
			}
		}
		return '';
	}

	private static function asset_type( $asset ) {
		$type = isset( $asset['type'] ) ? sanitize_key( $asset['type'] ) : '';
		if ( 'video' === $type || ( ! empty( $asset['mime_type'] ) && 0 === strpos( $asset['mime_type'], 'video/' ) ) ) {
			return 'video';
		}
		return 'image';
	}

	private static function asset_label( $asset, $module, $is_cover ) {
		if ( $is_cover ) {
			return __( 'cover', 'refresh-storyengine' );
		}
		foreach ( array( 'role', 'title', 'id' ) as $field ) {
			if ( ! empty( $asset[ $field ] ) ) {
				return trim( str_replace( '_', ' ', wp_strip_all_tags( $asset[ $field ] ) ) );
			}
		}
		return self::module_label( $module );
	}

	private static function module_label( $module ) {
		foreach ( array( 'heading', 'title', 'type' ) as $field ) {
			if ( ! empty( $module[ $field ] ) ) {
				return trim( str_replace( '_', ' ', wp_strip_all_tags( $module[ $field ] ) ) );
			}
		}
		return __( 'End of article', 'refresh-storyengine' );
	}

	private static function asset_credit( $asset ) {
		if ( ! empty( $asset['attribution'] ) ) {
			return trim( wp_strip_all_tags( $asset['attribution'] ) );
		}
		$parts = array();
		if ( ! empty( $asset['creator'] ) ) {
			$parts[] = trim( wp_strip_all_tags( $asset['creator'] ) );
		}
		if ( ! empty( $asset['provider'] ) ) {
			$parts[] = trim( wp_strip_all_tags( ucfirst( $asset['provider'] ) ) );
		}
		return implode( ' · ', array_unique( $parts ) );
	}

	private static function media_filename( $number, $label, $asset ) {
		$extension = '';
		if ( ! empty( $asset['wp_media_id'] ) ) {
			$file      = get_attached_file( absint( $asset['wp_media_id'] ) );
			$extension = $file ? pathinfo( $file, PATHINFO_EXTENSION ) : '';
		}
		if ( ! $extension ) {
			$url_path  = parse_url( self::asset_url( $asset ), PHP_URL_PATH );
			$extension = $url_path ? pathinfo( $url_path, PATHINFO_EXTENSION ) : '';
		}
		$extension = preg_match( '/^[a-z0-9]{2,5}$/i', (string) $extension ) ? strtolower( $extension ) : ( 'video' === self::asset_type( $asset ) ? 'mp4' : 'jpg' );
		return sanitize_file_name( $number . '-' . sanitize_title( $label ) . '.' . $extension );
	}

	private static function source_number( $id ) {
		return preg_match( '/(\d+)/', (string) $id, $match ) ? absint( $match[1] ) : 0;
	}

	private static function limit_text( $text, $limit ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		if ( self::text_length( $text ) <= $limit ) {
			return $text;
		}
		$short = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $limit - 1 ) : substr( $text, 0, $limit - 1 );
		$short = preg_replace( '/\s+\S*$/', '', $short );
		return rtrim( $short, " \t\n\r\0\x0B,.;:-" ) . '…';
	}

	private static function text_length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	private function fields_text( $pack ) {
		return "TITLE\n{$pack['title']}\n\nSEO TITLE\n{$pack['seo_title']}\n\nSEO DESCRIPTION\n{$pack['seo_description']}\n\nARTICLE URL SLUG\n{$pack['slug']}\n\nSHARING COMMENTARY\n{$pack['share_copy']}\n";
	}

	private function guide_text( $pack ) {
		$guide  = "LINKEDIN ARTICLE PUBLISHING SEQUENCE\n\n";
		$guide .= "1. Open LinkedIn's article editor and choose Individual article or the appropriate newsletter.\n";
		$guide .= "2. Copy the title from linkedin-fields.txt.\n";
		$guide .= "3. Upload the numbered cover file when one is supplied.\n";
		$guide .= "4. Use StoryEngine's Copy formatted article button, or copy from article-body.html.\n";
		$guide .= "5. Replace each [ADD NN — ... HERE] marker with the matching numbered media file, then delete the marker.\n";
		$guide .= "6. Add the supplied alt text, caption, and credit.\n";
		$guide .= "7. Add the SEO title, description, URL slug, and sharing commentary. Preview before publishing.\n\n";
		$guide .= "NUMBERED MEDIA\n";
		if ( empty( $pack['media'] ) ) {
			return $guide . "No media is required for this article.\n";
		}
		foreach ( $pack['media'] as $media ) {
			$guide .= "\n{$media['number']} — {$media['label']}\n";
			$guide .= "File: {$media['filename']}\nPlacement: {$media['placement']}\nAlt text: {$media['alt']}\nCaption: {$media['caption']}\nCredit: {$media['credit']}\nSource: {$media['url']}\n";
		}
		return $guide;
	}

	private function media_text( $media ) {
		return "MEDIA {$media['number']}\n\nLabel: {$media['label']}\nPlacement: {$media['placement']}\nSource: {$media['url']}\nAlt text: {$media['alt']}\nCaption: {$media['caption']}\nCredit: {$media['credit']}\n\nThis file was not copied into the bundle because it is remote, larger than 100 MB, or could not be verified as supported media.\n";
	}

	private function bundled_attachment_file( $attachment_id, $expected_type ) {
		$attachment_id = is_numeric( $attachment_id ) ? absint( $attachment_id ) : 0;
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			return '';
		}

		$file  = get_attached_file( $attachment_id );
		$bytes = is_string( $file ) && is_file( $file ) && is_readable( $file ) ? filesize( $file ) : false;
		if ( false === $bytes || $bytes <= 0 || $bytes > self::MAX_BUNDLED_MEDIA_BYTES ) {
			return '';
		}

		if ( 'video' !== sanitize_key( (string) $expected_type ) ) {
			$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $file ) : '';
			return wp_attachment_is_image( $attachment_id ) && in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ? $file : '';
		}

		$declared = get_post_mime_type( $attachment_id );
		$detected = wp_check_filetype( wp_basename( $file ) );
		$allowed  = array( 'video/mp4', 'video/webm', 'video/ogg', 'video/quicktime' );
		return in_array( $declared, $allowed, true ) && isset( $detected['type'] ) && $declared === $detected['type'] ? $file : '';
	}

	private function temporary_directory() {
		$path = wp_tempnam( 'rse-linkedin-export-' );
		if ( ! $path ) {
			return new \WP_Error( 'rse_linkedin_temp_failed', __( 'WordPress could not create a temporary LinkedIn export directory.', 'refresh-storyengine' ) );
		}
		@unlink( $path );
		if ( ! wp_mkdir_p( $path ) ) {
			return new \WP_Error( 'rse_linkedin_temp_failed', __( 'WordPress could not create a temporary LinkedIn export directory.', 'refresh-storyengine' ) );
		}
		return $path;
	}

	private function create_zip( $source, $destination ) {
		if ( class_exists( '\\ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
				return new \WP_Error( 'rse_linkedin_zip_failed', __( 'WordPress could not create the LinkedIn article archive.', 'refresh-storyengine' ) );
			}
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $source, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file->isFile() ) {
					$relative = ltrim( str_replace( '\\', '/', substr( $file->getPathname(), strlen( $source ) ) ), '/' );
					$zip->addFile( $file->getPathname(), $relative );
				}
			}
			$zip->close();
			return true;
		}

		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$archive = new \PclZip( $destination );
		$result  = $archive->create( trailingslashit( $source ) . '*', PCLZIP_OPT_REMOVE_PATH, $source );
		return 0 === $result ? new \WP_Error( 'rse_linkedin_zip_failed', __( 'WordPress could not create the LinkedIn article archive.', 'refresh-storyengine' ) ) : true;
	}

	private function cleanup( $path ) {
		$path       = untrailingslashit( (string) $path );
		$temp       = untrailingslashit( wp_normalize_path( get_temp_dir() ) );
		$normalised = wp_normalize_path( $path );
		if ( ! $path || 0 !== strpos( $normalised, $temp . '/' ) || ! is_dir( $path ) ) {
			return;
		}
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $iterator as $item ) {
			$item->isDir() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
		}
		@rmdir( $path );
	}
}
