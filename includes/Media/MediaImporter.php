<?php
/**
 * Approved media import into WordPress.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Logger;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaImporter {
	const MAX_GENERATED_IMAGE_BYTES = 20971520;
	const MAX_IMAGE_BYTES = 26214400;
	const MAX_IMAGE_PIXELS = 64000000;

	/**
	 * @var AssetRepository
	 */
	private $assets;

	/**
	 * @var Logger
	 */
	private $logger;

	/**
	 * @var Options
	 */
	private $options;

	public function __construct( AssetRepository $assets = null, Logger $logger = null, Options $options = null ) {
		$this->assets = $assets ? $assets : new AssetRepository();
		$this->logger = $logger ? $logger : new Logger();
		$this->options = $options ? $options : new Options();
	}

	public function import_asset( $story_id, $asset_id ) {
		if ( ! Capabilities::can_import_media() ) {
			return new \WP_Error( 'rse_upload_forbidden', __( 'You do not have permission to import media.', 'refresh-storyengine' ) );
		}

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot edit this story.', 'refresh-storyengine' ) );
		}

		$asset = $this->assets->find_asset( $story_id, $asset_id );

		if ( ! $asset ) {
			return new \WP_Error( 'rse_asset_not_found', __( 'Asset was not found in this story.', 'refresh-storyengine' ) );
		}

		if ( empty( $asset['status'] ) || ! in_array( $asset['status'], array( 'approved', 'generated' ), true ) ) {
			return new \WP_Error( 'rse_asset_not_approved', __( 'Only approved assets can be imported.', 'refresh-storyengine' ) );
		}

		return $this->import_remote( $story_id, $asset );
	}

	public function import_edition_photo( $asset ) {
		if ( ! Capabilities::can_import_media() || ! $this->options->get( 'import_remote_images' ) || 'pexels' !== ( $asset['provider'] ?? '' ) ) {
			return new \WP_Error( 'rse_upload_forbidden', __( 'Cannot import this photo.', 'refresh-storyengine' ) );
		}
		return $this->import_remote( null, $asset );
	}

	private function import_remote( $story_id, $asset ) {
		$asset_id = $asset['id'];
		$url = isset( $asset['url'] ) ? $this->safe_import_url( $asset['url'] ) : '';

		if ( is_wp_error( $url ) ) {
			return $url;
		}

		if ( ! $url ) {
			return new \WP_Error( 'rse_invalid_asset_url', __( 'Asset URL is missing or invalid.', 'refresh-storyengine' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( ! empty( $asset['download_location'] ) && ! empty( $asset['provider'] ) && 'unsplash' === $asset['provider'] ) {
			( new UnsplashClient() )->track_download( $asset['download_location'] );
		}

		$tmp = $this->download_remote_image( $url );

		if ( is_wp_error( $tmp ) ) {
			$this->logger->log( 'media_import_failed', array( 'story_id' => $story_id, 'asset_id' => $asset_id, 'error' => $tmp->get_error_message() ) );
			return $tmp;
		}

		$filename = basename( (string) parse_url( $url, PHP_URL_PATH ) );
		return $this->sideload_image( $story_id, $asset, $tmp, $filename );
	}

	public function import_base64_asset( $story_id, $asset, $base64 ) {
		if ( ! Capabilities::can_import_media() || ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_upload_forbidden', __( 'You do not have permission to import generated media.', 'refresh-storyengine' ) );
		}
		if ( ! is_array( $asset ) || empty( $asset['id'] ) || ! is_scalar( $asset['id'] ) || ! is_scalar( $base64 ) ) {
			return new \WP_Error( 'rse_invalid_generated_image', __( 'The generated image slot was invalid.', 'refresh-storyengine' ) );
		}

		$base64 = preg_replace( '#^data:image/[a-z0-9.+-]+;base64,#i', '', (string) $base64 );
		$max_encoded_bytes = (int) ceil( self::MAX_GENERATED_IMAGE_BYTES * 4 / 3 ) + 16;
		if ( strlen( $base64 ) > $max_encoded_bytes ) {
			return new \WP_Error( 'rse_generated_image_too_large', __( 'The generated image exceeded the 20 MB import limit.', 'refresh-storyengine' ) );
		}
		$binary = base64_decode( $base64, true );
		if ( false === $binary || '' === $binary ) {
			return new \WP_Error( 'rse_invalid_generated_image', __( 'The generated image data was invalid.', 'refresh-storyengine' ) );
		}

		if ( strlen( $binary ) > self::MAX_GENERATED_IMAGE_BYTES ) {
			return new \WP_Error( 'rse_generated_image_too_large', __( 'The generated image exceeded the 20 MB import limit.', 'refresh-storyengine' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( 'rse-generated-image' );
		if ( ! $tmp || false === file_put_contents( $tmp, $binary ) ) {
			return new \WP_Error( 'rse_generated_image_write_failed', __( 'WordPress could not stage the generated image.', 'refresh-storyengine' ) );
		}

		unset( $binary );
		return $this->sideload_image( $story_id, $asset, $tmp, sanitize_file_name( (string) $asset['id'] . '.png' ) );
	}

	public function import_local_asset( $story_id, $asset, $file_path, $filename = '' ) {
		if ( ! Capabilities::can_import_media() || ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_upload_forbidden', __( 'You do not have permission to import packaged media.', 'refresh-storyengine' ) );
		}

		if ( ! is_array( $asset ) || empty( $asset['id'] ) || ! is_scalar( $asset['id'] ) || ! is_string( $file_path ) || ! is_file( $file_path ) || ! is_readable( $file_path ) || filesize( $file_path ) > self::MAX_IMAGE_BYTES ) {
			return new \WP_Error( 'rse_invalid_packaged_media', __( 'The packaged media file is missing or invalid.', 'refresh-storyengine' ) );
		}

		$filename = is_scalar( $filename ) ? (string) $filename : '';
		$tmp = wp_tempnam( sanitize_file_name( $filename ? $filename : (string) $asset['id'] ) );
		if ( ! $tmp || ! copy( $file_path, $tmp ) ) {
			if ( $tmp ) {
				@unlink( $tmp );
			}
			return new \WP_Error( 'rse_packaged_media_stage_failed', __( 'WordPress could not stage the packaged media file.', 'refresh-storyengine' ) );
		}

		$asset['status'] = 'approved';
		return $this->sideload_image( $story_id, $asset, $tmp, sanitize_file_name( $filename ? $filename : (string) $asset['id'] ) );
	}

	private function sideload_image( $story_id, $asset, $tmp, $filename = '' ) {
		$filename = is_scalar( $filename ) ? (string) $filename : '';
		$original_bytes = is_file( $tmp ) ? (int) filesize( $tmp ) : 0;
		if ( $original_bytes <= 0 || $original_bytes > self::MAX_IMAGE_BYTES ) {
			@unlink( $tmp );
			return new \WP_Error( 'rse_image_file_too_large', __( 'The image was empty or exceeded the 25 MB import limit.', 'refresh-storyengine' ) );
		}

		$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $tmp ) : '';
		$extensions = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
			'image/avif' => 'avif',
		);

		if ( ! isset( $extensions[ $mime ] ) ) {
			@unlink( $tmp );
			return new \WP_Error( 'rse_unsupported_image_type', __( 'The provider did not return a supported image file.', 'refresh-storyengine' ) );
		}

		$dimensions = function_exists( 'wp_getimagesize' ) ? @wp_getimagesize( $tmp ) : @getimagesize( $tmp );
		$width      = is_array( $dimensions ) && ! empty( $dimensions[0] ) ? absint( $dimensions[0] ) : 0;
		$height     = is_array( $dimensions ) && ! empty( $dimensions[1] ) ? absint( $dimensions[1] ) : 0;
		if ( ! $width || ! $height || $height > (int) floor( self::MAX_IMAGE_PIXELS / $width ) ) {
			@unlink( $tmp );
			return new \WP_Error( 'rse_unsafe_image_dimensions', __( 'The image dimensions were invalid or exceeded the 64 megapixel safety limit.', 'refresh-storyengine' ) );
		}

		$filename = sanitize_file_name( $filename ? $filename : $asset['id'] );
		$type     = wp_check_filetype( $filename );
		if ( empty( $type['ext'] ) || empty( $type['type'] ) || $type['type'] !== $mime ) {
			$filename = preg_replace( '/\.[a-z0-9]{1,5}$/i', '', $filename ) . '.' . $extensions[ $mime ];
		}

		$file = array(
			'name'     => sanitize_file_name( $filename ),
			'tmp_name' => $tmp,
		);
		$attachment_title = isset( $asset['title'] ) && is_scalar( $asset['title'] ) ? sanitize_text_field( (string) $asset['title'] ) : '';
		$attachment_id = media_handle_sideload( $file, 0, $attachment_title );

		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp );
			$this->logger->log( 'media_import_failed', array( 'story_id' => $story_id, 'asset_id' => $asset['id'], 'error' => $attachment_id->get_error_message() ) );
			return $attachment_id;
		}

		$optimisation = $this->optimise_attachment( $attachment_id, $original_bytes );
		if ( ! empty( $asset['alt'] ) && is_scalar( $asset['alt'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( (string) $asset['alt'] ) );
		}

		update_post_meta( $attachment_id, '_rse_story_id', absint( $story_id ) );
		update_post_meta( $attachment_id, '_rse_asset_id', sanitize_text_field( (string) $asset['id'] ) );
		update_post_meta( $attachment_id, '_rse_provider', isset( $asset['provider'] ) && is_scalar( $asset['provider'] ) ? sanitize_key( (string) $asset['provider'] ) : '' );
		update_post_meta( $attachment_id, '_rse_source_url', isset( $asset['source_url'] ) && is_scalar( $asset['source_url'] ) ? esc_url_raw( (string) $asset['source_url'] ) : '' );
		update_post_meta( $attachment_id, '_rse_creator_url', isset( $asset['creator_url'] ) && is_scalar( $asset['creator_url'] ) ? esc_url_raw( (string) $asset['creator_url'] ) : '' );
		update_post_meta( $attachment_id, '_rse_attribution', isset( $asset['attribution'] ) && is_scalar( $asset['attribution'] ) ? sanitize_text_field( (string) $asset['attribution'] ) : '' );

		$asset['wp_media_id'] = $attachment_id;
		$asset['url']         = wp_get_attachment_url( $attachment_id );
		$asset['thumbnail']   = wp_get_attachment_image_url( $attachment_id, 'medium_large' );
		$asset['mime_type']   = get_post_mime_type( $attachment_id );
		$asset['status']      = 'imported';
		$asset['optimisation'] = $optimisation;

		if ( null === $story_id ) {
			return $attachment_id;
		}
		$saved = $this->assets->upsert_asset( $story_id, $asset );
		if ( is_wp_error( $saved ) ) {
			wp_delete_attachment( $attachment_id, true );
			return $saved;
		}
		$this->logger->log( 'media_imported', array( 'story_id' => $story_id, 'asset_id' => $asset['id'], 'attachment_id' => $attachment_id, 'optimisation' => $optimisation ) );

		return $attachment_id;
	}

	private function optimise_attachment( $attachment_id, $original_bytes ) {
		$file = get_attached_file( $attachment_id );
		$max_dimension = max( 1200, min( 5000, absint( $this->options->get( 'media_max_dimension', 2560 ) ) ) );
		$quality = max( 60, min( 95, absint( $this->options->get( 'media_image_quality', 82 ) ) ) );
		$result = array(
			'original_bytes'  => absint( $original_bytes ),
			'optimised_bytes' => $file && file_exists( $file ) ? (int) filesize( $file ) : absint( $original_bytes ),
			'max_dimension'   => $max_dimension,
			'quality'         => $quality,
			'resized'         => false,
		);

		if ( ! $file || ! file_exists( $file ) ) {
			return $result;
		}

		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) {
			return $result;
		}

		$size = $editor->get_size();
		$current_bytes = (int) filesize( $file );
		$current_metadata = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $current_metadata ) ) {
			$result['width']  = isset( $current_metadata['width'] ) ? absint( $current_metadata['width'] ) : 0;
			$result['height'] = isset( $current_metadata['height'] ) ? absint( $current_metadata['height'] ) : 0;
		}
		$editor->set_quality( $quality );
		if ( ! empty( $size['width'] ) && ! empty( $size['height'] ) && ( $size['width'] > $max_dimension || $size['height'] > $max_dimension ) ) {
			$editor->resize( $max_dimension, $max_dimension, false );
			$result['resized'] = true;
		}

		$source_mime = get_post_mime_type( $attachment_id );
		$convert_to_webp = 'image/png' === $source_mime && $original_bytes > 2 * MB_IN_BYTES;
		if ( ! $result['resized'] && ! $convert_to_webp && $current_bytes <= 1536 * 1024 ) {
			$result['optimised_bytes'] = $current_bytes;
			return $result;
		}
		$save_path = $file;
		$save_mime = null;
		if ( $convert_to_webp ) {
			$directory = dirname( $file );
			$name = wp_unique_filename( $directory, pathinfo( $file, PATHINFO_FILENAME ) . '.webp' );
			$save_path = trailingslashit( $directory ) . $name;
			$save_mime = 'image/webp';
		}

		$saved = $editor->save( $save_path, $save_mime );
		if ( is_wp_error( $saved ) && $convert_to_webp ) {
			$convert_to_webp = false;
			$file = get_attached_file( $attachment_id );
			$saved = $editor->save( $file );
		}
		if ( ! is_wp_error( $saved ) ) {
			if ( $convert_to_webp && ! empty( $saved['path'] ) && $saved['path'] !== $file ) {
				$old_file = $file;
				$file = $saved['path'];
				update_attached_file( $attachment_id, $file );
				wp_update_post( array( 'ID' => $attachment_id, 'post_mime_type' => 'image/webp' ) );
				wp_delete_file( $old_file );
				$result['converted_to_webp'] = true;
			}
			$metadata = wp_generate_attachment_metadata( $attachment_id, $file );
			if ( is_array( $metadata ) ) {
				wp_update_attachment_metadata( $attachment_id, $metadata );
				$result['width']  = isset( $metadata['width'] ) ? absint( $metadata['width'] ) : 0;
				$result['height'] = isset( $metadata['height'] ) ? absint( $metadata['height'] ) : 0;
			}
			clearstatcache( true, $file );
			$result['optimised_bytes'] = (int) filesize( $file );
		}

		return $result;
	}

	private function safe_import_url( $url ) {
		if ( ! is_scalar( $url ) ) {
			return new \WP_Error( 'rse_invalid_asset_url', __( 'Asset URL must be a valid HTTPS URL.', 'refresh-storyengine' ) );
		}

		$url = esc_url_raw( (string) $url, array( 'https' ) );

		if ( ! $url || ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new \WP_Error( 'rse_invalid_asset_url', __( 'Asset URL must be a valid HTTPS URL.', 'refresh-storyengine' ) );
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ! $host || 'localhost' === $host || preg_match( '/(?:^|\.)localhost$|\.local$|\.internal$/', $host ) ) {
			return new \WP_Error( 'rse_invalid_asset_url', __( 'Asset URL host is not allowed.', 'refresh-storyengine' ) );
		}

		$ips = $this->resolved_ips( $host );
		if ( empty( $ips ) ) {
			return new \WP_Error( 'rse_invalid_asset_url', __( 'Asset URL host could not be resolved safely.', 'refresh-storyengine' ) );
		}

		foreach ( $ips as $ip ) {
			if ( ! $this->is_public_ip( $ip ) ) {
				return new \WP_Error( 'rse_invalid_asset_url', __( 'Asset URL resolves to a private or reserved network address.', 'refresh-storyengine' ) );
			}
		}

		return $url;
	}

	private function download_remote_image( $url ) {
		$tmp = wp_tempnam( $url );
		if ( ! $tmp ) {
			return new \WP_Error( 'rse_media_download_failed', __( 'WordPress could not create a temporary media file.', 'refresh-storyengine' ) );
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 120,
				'redirection'         => 3,
				'sslverify'           => true,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => self::MAX_IMAGE_BYTES + 1,
				'user-agent'          => 'RefreshStoryEngine/' . RSE_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			@unlink( $tmp );
			return $response;
		}

		$code  = (int) wp_remote_retrieve_response_code( $response );
		$bytes = is_file( $tmp ) ? (int) filesize( $tmp ) : 0;
		if ( $code < 200 || $code >= 300 ) {
			@unlink( $tmp );
			return new \WP_Error( 'rse_media_download_failed', __( 'The media provider returned an unsuccessful download response.', 'refresh-storyengine' ) );
		}
		if ( $bytes <= 0 || $bytes > self::MAX_IMAGE_BYTES ) {
			@unlink( $tmp );
			return new \WP_Error( 'rse_image_file_too_large', __( 'The remote image was empty or exceeded the 25 MB import limit.', 'refresh-storyengine' ) );
		}

		return $tmp;
	}

	private function resolved_ips( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return array( $host );
		}

		$ips = array();
		$dns_flags = ( defined( 'DNS_A' ) ? DNS_A : 1 ) + ( defined( 'DNS_AAAA' ) ? DNS_AAAA : 0 );
		$records = function_exists( 'dns_get_record' ) ? @dns_get_record( $host, $dns_flags ) : array();
		if ( is_array( $records ) ) {
			foreach ( $records as $record ) {
				if ( ! empty( $record['ip'] ) ) {
					$ips[] = $record['ip'];
				}
				if ( ! empty( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		if ( empty( $ips ) ) {
			$resolved = @gethostbynamel( $host );
			if ( is_array( $resolved ) ) {
				$ips = array_merge( $ips, $resolved );
			}
		}

		return array_values( array_unique( array_filter( $ips ) ) );
	}

	private function is_public_ip( $ip ) {
		return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
	}
}
