<?php
/**
 * Pexels API client.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

use Refresh\StoryEngine\Support\Http;
use Refresh\StoryEngine\Support\Logger;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PexelsClient {
	const API_BASE = 'https://api.pexels.com';

	/**
	 * @var Options
	 */
	private $options;

	/**
	 * @var Http
	 */
	private $http;

	/**
	 * @var Logger
	 */
	private $logger;

	public function __construct( Options $options = null, Http $http = null, Logger $logger = null ) {
		$this->options = $options ? $options : new Options();
		$this->http    = $http ? $http : new Http();
		$this->logger  = $logger ? $logger : new Logger();
	}

	public function search_photos( $query, $args = array() ) {
		if ( ! $this->options->get( 'enable_pexels_images', 0 ) ) {
			return new \WP_Error( 'rse_pexels_images_disabled', __( 'Pexels image search is disabled.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		return $this->search( '/v1/search', $query, $args, 'photos' );
	}

	public function search_videos( $query, $args = array() ) {
		if ( ! $this->options->get( 'enable_pexels_videos', 0 ) ) {
			return new \WP_Error( 'rse_pexels_videos_disabled', __( 'Pexels video search is disabled.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		return $this->search( '/videos/search', $query, $args, 'videos' );
	}

	public function test_connection( $api_key = '' ) {
		$key = trim( (string) $api_key );
		if ( '' === $key || preg_match( '/^\*{4,}/', $key ) ) {
			$key = $this->options->get_secret( 'pexels_api_key' );
		}

		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_pexels_key', __( 'Add a Pexels API key before testing Pexels.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$url = add_query_arg(
			array(
				'query'    => 'editorial workspace',
				'per_page' => 1,
			),
			self::API_BASE . '/v1/search'
		);

		$response = $this->http->request_json(
			'GET',
			$url,
			null,
			array(
				'Authorization' => $key,
			)
		);

		$this->logger->log(
			'provider_test',
			array(
				'provider' => 'pexels',
				'status'   => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'    => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		return $response;
	}

	private function search( $path, $query, $args, $collection_key ) {
		$args = is_array( $args ) ? $args : array();
		$key = $this->options->get_secret( 'pexels_api_key' );

		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_pexels_key', __( 'Add a Pexels API key before searching Pexels.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$url = add_query_arg(
			array(
				'query'       => is_scalar( $query ) ? rawurlencode( sanitize_text_field( (string) $query ) ) : '',
				'per_page'    => isset( $args['limit'] ) && is_scalar( $args['limit'] ) && is_numeric( $args['limit'] ) ? max( 1, min( 30, absint( $args['limit'] ) ) ) : 12,
				'orientation' => isset( $args['orientation'] ) && is_scalar( $args['orientation'] ) ? sanitize_key( (string) $args['orientation'] ) : null,
			),
			self::API_BASE . $path
		);

		$response = $this->http->request_json(
			'GET',
			$url,
			null,
			array(
				'Authorization' => $key,
			),
			isset( $args['timeout'] ) ? absint( $args['timeout'] ) : 45
		);

		$this->logger->log(
			'provider_request',
			array(
				'provider'     => 'pexels',
				'request_type' => $collection_key . '.search',
				'status'       => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'        => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return 'videos' === $collection_key ? $this->map_videos( $response ) : $this->map_photos( $response );
	}

	private function map_photos( $response ) {
		$photos = isset( $response['photos'] ) && is_array( $response['photos'] ) ? $response['photos'] : array();
		$assets = array();

		foreach ( $photos as $photo ) {
			if ( ! is_array( $photo ) ) {
				continue;
			}
			$source_id = isset( $photo['id'] ) && is_scalar( $photo['id'] ) ? (string) $photo['id'] : '';
			$src       = isset( $photo['src'] ) && is_array( $photo['src'] ) ? $photo['src'] : array();
			$creator   = isset( $photo['photographer'] ) && is_scalar( $photo['photographer'] ) ? sanitize_text_field( (string) $photo['photographer'] ) : '';
			$assets[] = array(
				'id'          => 'pexels_photo_' . ( $source_id ? sanitize_key( $source_id ) : wp_generate_uuid4() ),
				'type'        => 'image',
				'status'      => 'search_result',
				'provider'    => 'pexels',
				'source_id'   => $source_id,
				'source_url'  => isset( $photo['url'] ) && is_scalar( $photo['url'] ) ? esc_url_raw( (string) $photo['url'] ) : '',
				'url'         => isset( $src['large2x'] ) && is_scalar( $src['large2x'] ) ? esc_url_raw( (string) $src['large2x'] ) : '',
				'thumbnail'   => isset( $src['medium'] ) && is_scalar( $src['medium'] ) ? esc_url_raw( (string) $src['medium'] ) : '',
				'creator'     => $creator,
				'creator_url' => isset( $photo['photographer_url'] ) && is_scalar( $photo['photographer_url'] ) ? esc_url_raw( (string) $photo['photographer_url'] ) : '',
				'alt'         => isset( $photo['alt'] ) && is_scalar( $photo['alt'] ) ? sanitize_text_field( (string) $photo['alt'] ) : '',
				'attribution' => $creator ? $creator . ' via Pexels' : 'Pexels',
			);
		}

		return $assets;
	}

	private function map_videos( $response ) {
		$videos = isset( $response['videos'] ) && is_array( $response['videos'] ) ? $response['videos'] : array();
		$assets = array();

		foreach ( $videos as $video ) {
			if ( ! is_array( $video ) ) {
				continue;
			}
			$file_url = '';
			if ( ! empty( $video['video_files'] ) && is_array( $video['video_files'] ) ) {
				foreach ( $video['video_files'] as $file ) {
					if ( ! is_array( $file ) ) {
						continue;
					}
					if ( ! empty( $file['link'] ) && is_scalar( $file['link'] ) && ( empty( $file_url ) || ( isset( $file['quality'] ) && 'hd' === $file['quality'] ) ) ) {
						$file_url = esc_url_raw( (string) $file['link'] );
					}
				}
			}
			$source_id = isset( $video['id'] ) && is_scalar( $video['id'] ) ? (string) $video['id'] : '';
			$user      = isset( $video['user'] ) && is_array( $video['user'] ) ? $video['user'] : array();
			$creator   = isset( $user['name'] ) && is_scalar( $user['name'] ) ? sanitize_text_field( (string) $user['name'] ) : '';

			$assets[] = array(
				'id'          => 'pexels_video_' . ( $source_id ? sanitize_key( $source_id ) : wp_generate_uuid4() ),
				'type'        => 'video',
				'status'      => 'search_result',
				'provider'    => 'pexels',
				'source_id'   => $source_id,
				'source_url'  => isset( $video['url'] ) && is_scalar( $video['url'] ) ? esc_url_raw( (string) $video['url'] ) : '',
				'url'         => $file_url,
				'thumbnail'   => isset( $video['image'] ) && is_scalar( $video['image'] ) ? esc_url_raw( (string) $video['image'] ) : '',
				'creator'     => $creator,
				'creator_url' => isset( $user['url'] ) && is_scalar( $user['url'] ) ? esc_url_raw( (string) $user['url'] ) : '',
				'alt'         => '',
				'attribution' => $creator ? $creator . ' via Pexels' : 'Pexels',
			);
		}

		return $assets;
	}
}
