<?php
/**
 * Portable story package export and import.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Publishing;

use Refresh\StoryEngine\AI\SchemaValidator;
use Refresh\StoryEngine\Media\MediaImporter;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryPackageTransfer {
	const FORMAT_VERSION = 1;
	const MAX_PACKAGE_BYTES = 150000000;
	const MAX_MANIFEST_BYTES = 10485760;
	const MAX_MEDIA_BYTES = 26214400;
	const MAX_EXPANDED_BYTES = 314572800;
	const MAX_ARCHIVE_ENTRIES = 502;

	public function register() {
		add_action( 'admin_post_rse_export_story_package', array( $this, 'export_story' ) );
		add_action( 'admin_post_rse_import_story_package', array( $this, 'import_story' ) );
	}

	public function export_story() {
		$story_id = isset( $_GET['story_id'] ) && is_scalar( $_GET['story_id'] ) && is_numeric( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
		$nonce    = isset( $_GET['_wpnonce'] ) && is_scalar( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';

		if ( ! $story_id || ! wp_verify_nonce( $nonce, 'rse_export_story_package_' . $story_id ) || ! Capabilities::can_edit_story( $story_id ) ) {
			wp_die( esc_html__( 'You do not have permission to export this story.', 'refresh-storyengine' ), '', array( 'response' => 403 ) );
		}

		$story  = get_post( $story_id );
		$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
		if ( ! $story || RSE_POST_TYPE !== $story->post_type || empty( $schema ) || ! SchemaValidator::is_valid( $schema ) ) {
			wp_die( esc_html__( 'The story package could not be created because the story schema is missing or invalid.', 'refresh-storyengine' ), '', array( 'response' => 400 ) );
		}

		// A package must reproduce the source story rather than silently adopting
		// destination-wide defaults. Older stories store only some design tokens,
		// so snapshot the remaining effective defaults into the portable schema.
		$schema = $this->with_portable_style_defaults( $schema );

		$stage = $this->temporary_directory( 'rse-story-export-' );
		if ( is_wp_error( $stage ) ) {
			wp_die( esc_html( $stage->get_error_message() ), '', array( 'response' => 500 ) );
		}

		$media_dir = trailingslashit( $stage ) . 'media';
		wp_mkdir_p( $media_dir );
		$media              = array();
		$exported_asset_ids = array();

		foreach ( isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array() as $asset ) {
			if ( ! is_array( $asset ) || empty( $asset['id'] ) || ! is_scalar( $asset['id'] ) || empty( $asset['wp_media_id'] ) || ! is_numeric( $asset['wp_media_id'] ) ) {
				continue;
			}

			$attachment_id = absint( $asset['wp_media_id'] );
			$asset_id      = sanitize_key( (string) $asset['id'] );
			if ( ! $asset_id || isset( $exported_asset_ids[ $asset_id ] ) ) {
				continue;
			}
			if ( 'video' === ( isset( $asset['type'] ) && is_scalar( $asset['type'] ) ? sanitize_key( (string) $asset['type'] ) : '' ) ) {
				continue;
			}
			$source_file = $attachment_id ? get_attached_file( $attachment_id ) : '';
			$mime_type   = $this->supported_attachment_image_mime( $attachment_id, $source_file );
			if ( ! $mime_type ) {
				continue;
			}

			$filename = wp_unique_filename( $media_dir, sanitize_file_name( $asset_id . '-' . wp_basename( $source_file ) ) );
			$relative = 'media/' . $filename;
			$target   = trailingslashit( $media_dir ) . $filename;
			if ( ! copy( $source_file, $target ) ) {
				continue;
			}

			$media[] = array(
				'asset_id' => $asset_id,
				'file'     => $relative,
				'filename' => wp_basename( $source_file ),
				'mime_type'=> $mime_type,
				'bytes'    => (int) filesize( $target ),
			);
			$exported_asset_ids[ $asset_id ] = true;
		}

		$manifest = array(
			'package' => array(
				'type'           => 'refresh-storyengine-story',
				'format_version' => self::FORMAT_VERSION,
				'plugin_version' => RSE_VERSION,
				'exported_at'    => gmdate( 'c' ),
				'source_site'    => home_url( '/' ),
			),
			'story'   => array(
				'title'  => get_the_title( $story ),
				'status' => $story->post_status,
			),
			'schema'  => $schema,
			'meta'    => $this->export_meta( $story_id ),
			'media'   => $media,
		);

		$manifest_path = trailingslashit( $stage ) . 'manifest.json';
		if ( false === file_put_contents( $manifest_path, Json::encode( $manifest ) ) ) {
			$this->cleanup( $stage );
			wp_die( esc_html__( 'WordPress could not write the story package manifest.', 'refresh-storyengine' ), '', array( 'response' => 500 ) );
		}

		$zip_path = wp_tempnam( 'rse-story-package.zip' );
		if ( ! $zip_path ) {
			$this->cleanup( $stage );
			wp_die( esc_html__( 'WordPress could not create a temporary package file.', 'refresh-storyengine' ), '', array( 'response' => 500 ) );
		}

		$result = $this->create_zip( $stage, $zip_path );
		$this->cleanup( $stage );
		if ( is_wp_error( $result ) ) {
			@unlink( $zip_path );
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 500 ) );
		}

		$download_name = sanitize_file_name( sanitize_title( get_the_title( $story ) ) . '-storyengine.zip' );
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $download_name . '"' );
		header( 'Content-Length: ' . (string) filesize( $zip_path ) );
		readfile( $zip_path );
		@unlink( $zip_path );
		exit;
	}

	public function import_story() {
		if ( ! Capabilities::can_create_story() || ! Capabilities::can_import_media() ) {
			wp_die( esc_html__( 'You do not have permission to import story packages.', 'refresh-storyengine' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'rse_import_story_package', 'rse_import_story_package_nonce' );
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}
		$file = isset( $_FILES['rse_story_package'] ) && is_array( $_FILES['rse_story_package'] ) ? $_FILES['rse_story_package'] : array();
		if ( empty( $file['tmp_name'] ) || ! is_string( $file['tmp_name'] ) || ! isset( $file['error'] ) || ! is_scalar( $file['error'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
			$this->redirect( 'upload_failed' );
		}

		$size = is_file( $file['tmp_name'] ) ? (int) filesize( $file['tmp_name'] ) : 0;
		if ( ! $size || $size > self::MAX_PACKAGE_BYTES ) {
			$this->redirect( 'package_too_large' );
		}

		$filename = isset( $file['name'] ) && is_scalar( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		if ( 'zip' !== strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
			$this->redirect( 'invalid_package' );
		}
		if ( ! $this->archive_is_safe( $file['tmp_name'] ) ) {
			$this->redirect( 'invalid_package' );
		}

		$stage = $this->temporary_directory( 'rse-story-import-' );
		if ( is_wp_error( $stage ) ) {
			$this->redirect( 'extract_failed' );
		}

		$unzipped = $this->extract_archive( $file['tmp_name'], $stage );
		if ( is_wp_error( $unzipped ) ) {
			$this->cleanup( $stage );
			$this->redirect( 'extract_failed' );
		}
		if ( ! $this->extracted_tree_is_safe( $stage ) ) {
			$this->cleanup( $stage );
			$this->redirect( 'invalid_package' );
		}

		$manifest_path = $this->safe_extracted_file( $stage, 'manifest.json', self::MAX_MANIFEST_BYTES );
		if ( ! $manifest_path ) {
			$this->cleanup( $stage );
			$this->redirect( 'invalid_package' );
		}

		$manifest = Json::decode( file_get_contents( $manifest_path ) );
		$raw_schema = isset( $manifest['schema'] ) ? $manifest['schema'] : array();
		$limits   = SchemaValidator::validate_resource_limits( $raw_schema );
		$schema   = ! empty( $limits['valid'] ) ? Sanitizer::story_schema( $raw_schema ) : array();
		if ( ! $this->valid_manifest( $manifest ) || empty( $limits['valid'] ) || ! SchemaValidator::is_valid( $schema ) ) {
			$this->cleanup( $stage );
			$this->redirect( 'invalid_package' );
		}

		$schema = $this->clear_source_media_references( $schema );
		$title  = isset( $manifest['story']['title'] ) && is_scalar( $manifest['story']['title'] ) ? sanitize_text_field( (string) $manifest['story']['title'] ) : '';
		$story_id = wp_insert_post(
			array(
				'post_type'   => RSE_POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => $title ? $title : __( 'Imported StoryEngine story', 'refresh-storyengine' ),
				'post_author' => get_current_user_id(),
			),
			true
		);

		if ( is_wp_error( $story_id ) ) {
			$this->cleanup( $stage );
			$this->redirect( 'story_failed' );
		}

		update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
		update_post_meta( $story_id, '_rse_story_version', isset( $schema['version'] ) ? sanitize_text_field( $schema['version'] ) : SchemaValidator::VERSION );
		$this->import_meta( $story_id, isset( $manifest['meta'] ) && is_array( $manifest['meta'] ) ? $manifest['meta'] : array() );

		$imported = 0;
		$failed   = 0;
		$media    = isset( $manifest['media'] ) && is_array( $manifest['media'] ) ? $manifest['media'] : array();
		$assets   = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		$assets_by_id = array();
		foreach ( $assets as $asset ) {
			if ( is_array( $asset ) && ! empty( $asset['id'] ) ) {
				$assets_by_id[ sanitize_key( $asset['id'] ) ] = $asset;
			}
		}

		$importer = new MediaImporter();
		foreach ( $media as $item ) {
			$asset_id = is_array( $item ) && ! empty( $item['asset_id'] ) && is_scalar( $item['asset_id'] ) ? sanitize_key( (string) $item['asset_id'] ) : '';
			$relative = is_array( $item ) && ! empty( $item['file'] ) && is_scalar( $item['file'] ) ? $this->safe_relative_path( (string) $item['file'] ) : '';
			if ( ! $asset_id || ! isset( $assets_by_id[ $asset_id ] ) || ! $relative ) {
				++$failed;
				continue;
			}

			$path = $this->safe_extracted_file( $stage, $relative, self::MAX_MEDIA_BYTES );
			if ( ! $path ) {
				++$failed;
				continue;
			}

			$item_filename = isset( $item['filename'] ) && is_scalar( $item['filename'] ) ? sanitize_file_name( (string) $item['filename'] ) : wp_basename( $path );
			$result = $importer->import_local_asset( $story_id, $assets_by_id[ $asset_id ], $path, $item_filename );
			if ( is_wp_error( $result ) ) {
				++$failed;
			} else {
				++$imported;
			}
		}

		$this->cleanup( $stage );
		update_post_meta( $story_id, '_rse_approval_status', 'draft' );
		update_post_meta( $story_id, '_rse_generation_status', 'imported' );
		$this->redirect( $failed ? 'imported_partial' : 'imported', $story_id, $imported, $failed );
	}

	private function export_meta( $story_id ) {
		$meta = array();
		foreach ( array( '_rse_source_article', '_rse_planning_notes', '_rse_article_review', '_rse_generation_status', '_rse_approval_status', '_rse_brand_preset', '_rse_noindex' ) as $key ) {
			$meta[ $key ] = get_post_meta( $story_id, $key, true );
		}

		return $meta;
	}

	private function import_meta( $story_id, $meta ) {
		if ( isset( $meta['_rse_source_article'] ) ) {
			update_post_meta( $story_id, '_rse_source_article', Sanitizer::source_text( $meta['_rse_source_article'] ) );
		}
		if ( isset( $meta['_rse_planning_notes'] ) ) {
			update_post_meta( $story_id, '_rse_planning_notes', Sanitizer::source_text( $meta['_rse_planning_notes'] ) );
		}
		if ( isset( $meta['_rse_article_review'] ) ) {
			$review = Sanitizer::story_schema( $meta['_rse_article_review'] );
			update_post_meta( $story_id, '_rse_article_review', wp_slash( Json::encode( $review ) ) );
		}
		if ( isset( $meta['_rse_brand_preset'] ) && is_scalar( $meta['_rse_brand_preset'] ) ) {
			update_post_meta( $story_id, '_rse_brand_preset', sanitize_key( (string) $meta['_rse_brand_preset'] ) );
		}
		if ( ! empty( $meta['_rse_noindex'] ) ) {
			update_post_meta( $story_id, '_rse_noindex', true );
		}
	}

	private function with_portable_style_defaults( $schema ) {
		$options = ( new Options() )->all();
		$style   = isset( $schema['style'] ) && is_array( $schema['style'] ) ? $schema['style'] : array();
		$mapping = array(
			'accent_colour'         => 'default_accent_colour',
			'secondary_colour'      => 'default_secondary_colour',
			'background_colour'     => 'default_background_colour',
			'surface_colour'        => 'default_surface_colour',
			'text_colour'           => 'default_text_colour',
			'muted_colour'          => 'default_muted_colour',
			'highlight_colour'      => 'default_highlight_colour',
			'gradient_start_colour' => 'default_gradient_start_colour',
			'gradient_end_colour'   => 'default_gradient_end_colour',
			'font_stack'             => 'font_stack',
			'display_font_stack'     => 'display_font_stack',
			'body_font_stack'        => 'body_font_stack',
			'max_content_width'      => 'max_text_width',
			'max_story_width'        => 'max_story_width',
			'border_radius'          => 'border_radius',
			'brand_preset'           => 'default_brand_preset',
			'motion_intensity'       => 'motion_intensity',
		);

		foreach ( $mapping as $style_key => $option_key ) {
			$has_value = array_key_exists( $style_key, $style ) && is_scalar( $style[ $style_key ] ) && '' !== trim( (string) $style[ $style_key ] );
			if ( ! $has_value && isset( $options[ $option_key ] ) ) {
				$style[ $style_key ] = $options[ $option_key ];
			}
		}

		$schema['style'] = $style;
		return $schema;
	}

	private function clear_source_media_references( $schema ) {
		if ( empty( $schema['assets'] ) || ! is_array( $schema['assets'] ) ) {
			return $schema;
		}

		foreach ( $schema['assets'] as $index => $asset ) {
			if ( ! is_array( $asset ) ) {
				continue;
			}
			if ( 'video' === ( isset( $asset['type'] ) ? sanitize_key( $asset['type'] ) : '' ) ) {
				continue;
			}
			$had_local_media = ! empty( $asset['wp_media_id'] );
			foreach ( array( 'wp_media_id', 'url', 'thumbnail', 'mime_type', 'optimisation' ) as $key ) {
				unset( $asset[ $key ] );
			}
			if ( $had_local_media ) {
				$asset['status'] = 'suggested';
			}
			$schema['assets'][ $index ] = $asset;
		}

		return $schema;
	}

	private function valid_manifest( $manifest ) {
		if ( ! is_array( $manifest ) ) {
			return false;
		}

		if ( empty( $manifest['package'] ) || ! is_array( $manifest['package'] ) || ! isset( $manifest['package']['type'], $manifest['package']['format_version'] ) ) {
			return false;
		}
		if ( ! is_scalar( $manifest['package']['type'] ) || 'refresh-storyengine-story' !== (string) $manifest['package']['type'] || ! is_scalar( $manifest['package']['format_version'] ) || self::FORMAT_VERSION !== absint( $manifest['package']['format_version'] ) || empty( $manifest['schema'] ) || ! is_array( $manifest['schema'] ) ) {
			return false;
		}

		$media = isset( $manifest['media'] ) ? $manifest['media'] : array();
		if ( ! is_array( $media ) || count( $media ) > SchemaValidator::MAX_ASSETS ) {
			return false;
		}
		$asset_ids = array();
		$files     = array();
		foreach ( $media as $item ) {
			if ( ! is_array( $item ) || empty( $item['asset_id'] ) || ! is_scalar( $item['asset_id'] ) || empty( $item['file'] ) || ! is_scalar( $item['file'] ) || ! $this->safe_relative_path( (string) $item['file'] ) ) {
				return false;
			}
			if ( isset( $item['filename'] ) && ! is_scalar( $item['filename'] ) ) {
				return false;
			}

			$asset_id = sanitize_key( (string) $item['asset_id'] );
			$file     = strtolower( $this->safe_relative_path( (string) $item['file'] ) );
			if ( ! $asset_id || isset( $asset_ids[ $asset_id ] ) || isset( $files[ $file ] ) ) {
				return false;
			}
			$asset_ids[ $asset_id ] = true;
			$files[ $file ]         = true;
		}

		return true;
	}

	private function supported_attachment_image_mime( $attachment_id, $source_file ) {
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) || ! is_string( $source_file ) || ! is_file( $source_file ) || ! is_readable( $source_file ) ) {
			return '';
		}

		$bytes = filesize( $source_file );
		if ( false === $bytes || $bytes <= 0 || $bytes > self::MAX_MEDIA_BYTES ) {
			return '';
		}

		$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $source_file ) : '';
		return in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ? $mime : '';
	}

	private function safe_relative_path( $path ) {
		$path = wp_normalize_path( (string) $path );
		if ( ! $path || false !== strpos( $path, "\0" ) || preg_match( '/[\x00-\x1f\x7f]/', $path ) || preg_match( '#(^|/)\.\.(/|$)#', $path ) || ! preg_match( '#^media/[^/]+$#u', $path ) || false !== strpos( wp_basename( $path ), ':' ) ) {
			return '';
		}

		return $path;
	}

	private function create_zip( $source, $destination ) {
		if ( class_exists( '\\ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
				return new \WP_Error( 'rse_package_zip_failed', __( 'WordPress could not create the story package archive.', 'refresh-storyengine' ) );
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
		return 0 === $result ? new \WP_Error( 'rse_package_zip_failed', __( 'WordPress could not create the story package archive.', 'refresh-storyengine' ) ) : true;
	}

	private function archive_is_safe( $path ) {
		if ( ! $this->zip_entry_count_is_safe( $path ) ) {
			return false;
		}

		$entries = array();
		if ( class_exists( '\\ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				return false;
			}
			if ( $zip->numFiles <= 0 || $zip->numFiles > self::MAX_ARCHIVE_ENTRIES ) {
				$zip->close();
				return false;
			}
			for ( $index = 0; $index < $zip->numFiles; $index++ ) {
				$stat = $zip->statIndex( $index );
				if ( is_array( $stat ) ) {
					$is_link = false;
					if ( method_exists( $zip, 'getExternalAttributesIndex' ) ) {
						$opsys = 0;
						$attributes = 0;
						if ( $zip->getExternalAttributesIndex( $index, $opsys, $attributes ) && 3 === (int) $opsys ) {
							$file_type = ( $attributes >> 16 ) & 0170000;
							$is_link = 0120000 === $file_type || ( 0 !== $file_type && ! in_array( $file_type, array( 0040000, 0100000 ), true ) );
						}
					}
					$entries[] = array(
						'name'    => isset( $stat['name'] ) ? $stat['name'] : '',
						'size'    => isset( $stat['size'] ) ? $stat['size'] : 0,
						'is_link' => $is_link,
						'is_dir'  => isset( $stat['name'] ) && '/' === substr( (string) $stat['name'], -1 ),
					);
				}
			}
			$zip->close();
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
			$archive = new \PclZip( $path );
			$list = $archive->listContent();
			if ( 0 === $list || ! is_array( $list ) ) {
				return false;
			}
			foreach ( $list as $item ) {
				$entries[] = array(
					'name'    => isset( $item['filename'] ) ? $item['filename'] : '',
					'size'    => isset( $item['size'] ) ? $item['size'] : 0,
					'is_link' => false,
					'is_dir'  => ! empty( $item['folder'] ) || ( isset( $item['filename'] ) && '/' === substr( (string) $item['filename'], -1 ) ),
				);
			}
		}

		if ( empty( $entries ) || count( $entries ) > self::MAX_ARCHIVE_ENTRIES ) {
			return false;
		}

		$total = 0;
		$manifest_count = 0;
		$seen = array();
		foreach ( $entries as $entry ) {
			$name = wp_normalize_path( (string) $entry['name'] );
			$size = max( 0, (int) $entry['size'] );
			$total += $size;
			if ( ! $name || ! empty( $entry['is_link'] ) || false !== strpos( $name, "\0" ) || preg_match( '/[\x00-\x1f\x7f]/', $name ) || 0 === strpos( $name, '/' ) || preg_match( '#^[a-z]:/#i', $name ) || preg_match( '#(^|/)\.\.(/|$)#', $name ) ) {
				return false;
			}

			$lookup = strtolower( $name );
			if ( isset( $seen[ $lookup ] ) ) {
				return false;
			}
			$seen[ $lookup ] = true;

			if ( ! empty( $entry['is_dir'] ) ) {
				if ( 'media/' !== $name ) {
					return false;
				}
				continue;
			}

			if ( 'manifest.json' === $name ) {
				++$manifest_count;
				if ( $size <= 0 || $size > self::MAX_MANIFEST_BYTES ) {
					return false;
				}
				continue;
			}

			if ( ! preg_match( '#^media/[^/]+$#u', $name ) || false !== strpos( wp_basename( $name ), ':' ) || $size <= 0 || $size > self::MAX_MEDIA_BYTES ) {
				return false;
			}
		}

		return 1 === $manifest_count && $total <= self::MAX_EXPANDED_BYTES;
	}

	private function zip_entry_count_is_safe( $path ) {
		$size = is_file( $path ) ? filesize( $path ) : false;
		if ( false === $size || $size < 22 ) {
			return false;
		}

		$read_bytes = min( (int) $size, 65557 );
		$handle     = @fopen( $path, 'rb' );
		if ( ! $handle || 0 !== fseek( $handle, -$read_bytes, SEEK_END ) ) {
			if ( $handle ) {
				fclose( $handle );
			}
			return false;
		}

		$tail = fread( $handle, $read_bytes );
		fclose( $handle );
		if ( ! is_string( $tail ) || strlen( $tail ) !== $read_bytes ) {
			return false;
		}

		$position = strrpos( $tail, "\x50\x4b\x05\x06" );
		if ( false === $position || strlen( $tail ) < $position + 22 ) {
			return false;
		}

		$end = unpack( 'vdisk/vcentral_disk/ventries_disk/ventries/Vcentral_size/Vcentral_offset/vcomment_length', substr( $tail, $position + 4, 18 ) );
		if ( ! is_array( $end ) || 0 !== (int) $end['disk'] || 0 !== (int) $end['central_disk'] || (int) $end['entries_disk'] !== (int) $end['entries'] || (int) $end['entries'] <= 0 || (int) $end['entries'] > self::MAX_ARCHIVE_ENTRIES || 0xffff === (int) $end['entries'] ) {
			return false;
		}

		$central_end = (int) $end['central_offset'] + (int) $end['central_size'];
		return $position + 22 + (int) $end['comment_length'] === strlen( $tail ) && $central_end > 0 && $central_end <= $size;
	}

	private function extract_archive( $path, $destination ) {
		if ( class_exists( '\\ZipArchive' ) ) {
			$zip = new \ZipArchive();
			if ( true !== $zip->open( $path ) ) {
				return new \WP_Error( 'rse_package_extract_failed', __( 'WordPress could not open the story package.', 'refresh-storyengine' ) );
			}
			$result = $zip->extractTo( $destination );
			$zip->close();
			return $result ? true : new \WP_Error( 'rse_package_extract_failed', __( 'WordPress could not unpack the story package.', 'refresh-storyengine' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$archive = new \PclZip( $path );
		$result  = $archive->extract( PCLZIP_OPT_PATH, $destination );
		return 0 === $result ? new \WP_Error( 'rse_package_extract_failed', __( 'WordPress could not unpack the story package.', 'refresh-storyengine' ) ) : true;
	}

	private function extracted_tree_is_safe( $stage ) {
		$root = realpath( $stage );
		if ( ! $root || ! is_dir( $root ) ) {
			return false;
		}

		$root = untrailingslashit( wp_normalize_path( $root ) );
		$count          = 0;
		$total          = 0;
		$manifest_count = 0;
		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $stage, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ( $iterator as $item ) {
				++$count;
				if ( $count > self::MAX_ARCHIVE_ENTRIES || $item->isLink() ) {
					return false;
				}

				$real = realpath( $item->getPathname() );
				if ( ! $real ) {
					return false;
				}
				$real = wp_normalize_path( $real );
				if ( 0 !== strpos( $real, $root . '/' ) ) {
					return false;
				}

				$relative = ltrim( substr( $real, strlen( $root ) ), '/' );
				if ( $item->isDir() ) {
					if ( 'media' !== $relative ) {
						return false;
					}
					continue;
				}

				$size = (int) $item->getSize();
				$total += max( 0, $size );
				if ( $total > self::MAX_EXPANDED_BYTES ) {
					return false;
				}
				if ( 'manifest.json' === $relative ) {
					++$manifest_count;
					if ( $size <= 0 || $size > self::MAX_MANIFEST_BYTES ) {
						return false;
					}
					continue;
				}

				if ( ! preg_match( '#^media/[^/]+$#u', $relative ) || $size <= 0 || $size > self::MAX_MEDIA_BYTES ) {
					return false;
				}
			}
		} catch ( \Throwable $error ) {
			unset( $error );
			return false;
		}

		return 1 === $manifest_count;
	}

	private function safe_extracted_file( $stage, $relative, $max_bytes ) {
		$root = realpath( $stage );
		if ( ! $root || ! is_scalar( $relative ) ) {
			return '';
		}

		$relative = wp_normalize_path( (string) $relative );
		if ( ! $relative || false !== strpos( $relative, "\0" ) || preg_match( '/[\x00-\x1f\x7f]/', $relative ) || 0 === strpos( $relative, '/' ) || preg_match( '#^[a-z]:/#i', $relative ) || preg_match( '#(^|/)\.\.(/|$)#', $relative ) ) {
			return '';
		}

		$path = trailingslashit( $stage ) . $relative;
		if ( is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}

		$real = realpath( $path );
		$root = untrailingslashit( wp_normalize_path( $root ) );
		$real = $real ? wp_normalize_path( $real ) : '';
		$size = $real ? (int) filesize( $real ) : 0;
		if ( ! $real || 0 !== strpos( $real, $root . '/' ) || $size <= 0 || $size > absint( $max_bytes ) ) {
			return '';
		}

		return $real;
	}

	private function temporary_directory( $prefix ) {
		$path = wp_tempnam( $prefix );
		if ( ! $path ) {
			return new \WP_Error( 'rse_package_temp_failed', __( 'WordPress could not create a temporary package directory.', 'refresh-storyengine' ) );
		}
		@unlink( $path );
		if ( ! wp_mkdir_p( $path ) ) {
			return new \WP_Error( 'rse_package_temp_failed', __( 'WordPress could not create a temporary package directory.', 'refresh-storyengine' ) );
		}

		return $path;
	}

	private function cleanup( $path ) {
		$path = untrailingslashit( (string) $path );
		$temp = untrailingslashit( wp_normalize_path( get_temp_dir() ) );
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

	private function redirect( $status, $story_id = 0, $imported = 0, $failed = 0 ) {
		$args = array(
			'page'         => 'rse-stories',
			'rse_transfer' => sanitize_key( $status ),
		);
		if ( $story_id ) {
			$args['story_id'] = absint( $story_id );
			$args['imported'] = absint( $imported );
			$args['failed']   = absint( $failed );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
