<?php
/**
 * Unsplash API client.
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

class UnsplashClient {
	const API_BASE = 'https://api.unsplash.com';
	const APP_NAME = 'refresh_storyengine';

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
		$args = is_array( $args ) ? $args : array();
		if ( ! $this->options->get( 'enable_unsplash_images', 0 ) ) {
			return new \WP_Error( 'rse_unsplash_disabled', __( 'Unsplash image search is disabled.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$key = $this->options->get_secret( 'unsplash_access_key' );

		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_unsplash_key', __( 'Add an Unsplash access key before searching Unsplash.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$url = add_query_arg(
			array(
				'query'       => is_scalar( $query ) ? rawurlencode( sanitize_text_field( (string) $query ) ) : '',
				'per_page'    => isset( $args['limit'] ) && is_scalar( $args['limit'] ) && is_numeric( $args['limit'] ) ? max( 1, min( 30, absint( $args['limit'] ) ) ) : 12,
				'orientation' => isset( $args['orientation'] ) && is_scalar( $args['orientation'] ) ? sanitize_key( (string) $args['orientation'] ) : null,
			),
			self::API_BASE . '/search/photos'
		);

		$response = $this->http->request_json(
			'GET',
			$url,
			null,
			array(
				'Authorization'    => 'Client-ID ' . $key,
				'Accept-Version'   => 'v1',
			),
			isset( $args['timeout'] ) ? absint( $args['timeout'] ) : 45
		);

		$this->logger->log(
			'provider_request',
			array(
				'provider'     => 'unsplash',
				'request_type' => 'photos.search',
				'status'       => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'        => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->normalise_error( $response );
		}

		return $this->map_photos( $response );
	}

	public function test_connection( $api_key = '' ) {
		$key = trim( (string) $api_key );
		if ( '' === $key || preg_match( '/^\*{4,}/', $key ) ) {
			$key = $this->options->get_secret( 'unsplash_access_key' );
		}

		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_unsplash_key', __( 'Add an Unsplash access key before testing Unsplash.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$url = add_query_arg(
			array(
				'query'    => 'editorial workspace',
				'per_page' => 1,
			),
			self::API_BASE . '/search/photos'
		);

		$response = $this->http->request_json(
			'GET',
			$url,
			null,
			array(
				'Authorization'  => 'Client-ID ' . $key,
				'Accept-Version' => 'v1',
			)
		);

		$this->logger->log(
			'provider_test',
			array(
				'provider' => 'unsplash',
				'status'   => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'    => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->normalise_error( $response );
		}

		return $response;
	}

	public function track_download( $download_location ) {
		$download_location = $this->safe_api_url( $download_location );

		if ( ! $download_location ) {
			return false;
		}

		$key = $this->options->get_secret( 'unsplash_access_key' );

		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_unsplash_key', __( 'Add an Unsplash access key before tracking an Unsplash download.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$response = $this->http->request_json(
			'GET',
			$download_location,
			null,
			array(
				'Authorization'  => 'Client-ID ' . $key,
				'Accept-Version' => 'v1',
			)
		);

		$this->logger->log(
			'provider_request',
			array(
				'provider'     => 'unsplash',
				'request_type' => 'photos.download',
				'status'       => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'        => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		return is_wp_error( $response ) ? $this->normalise_error( $response ) : $response;
	}

	private function map_photos( $response ) {
		$photos = isset( $response['results'] ) && is_array( $response['results'] ) ? $response['results'] : array();
		$assets = array();

		foreach ( $photos as $photo ) {
			if ( ! is_array( $photo ) ) {
				continue;
			}
			$user       = isset( $photo['user'] ) && is_array( $photo['user'] ) ? $photo['user'] : array();
			$user_links = isset( $user['links'] ) && is_array( $user['links'] ) ? $user['links'] : array();
			$links      = isset( $photo['links'] ) && is_array( $photo['links'] ) ? $photo['links'] : array();
			$urls       = isset( $photo['urls'] ) && is_array( $photo['urls'] ) ? $photo['urls'] : array();
			$creator    = isset( $user['name'] ) && is_scalar( $user['name'] ) ? sanitize_text_field( (string) $user['name'] ) : '';
			$source_url = isset( $links['html'] ) && is_scalar( $links['html'] ) ? $this->utm_url( (string) $links['html'] ) : '';
			$creator_url = isset( $user_links['html'] ) && is_scalar( $user_links['html'] ) ? $this->utm_url( (string) $user_links['html'] ) : '';
			$source_id  = isset( $photo['id'] ) && is_scalar( $photo['id'] ) ? (string) $photo['id'] : '';

			$assets[] = array(
				'id'          => 'unsplash_photo_' . ( $source_id ? sanitize_key( $source_id ) : wp_generate_uuid4() ),
				'type'        => 'image',
				'status'      => 'search_result',
				'provider'    => 'unsplash',
				'source_id'   => sanitize_text_field( $source_id ),
				'source_url'  => $source_url,
				'url'         => isset( $urls['regular'] ) && is_scalar( $urls['regular'] ) ? esc_url_raw( (string) $urls['regular'] ) : '',
				'thumbnail'   => isset( $urls['small'] ) && is_scalar( $urls['small'] ) ? esc_url_raw( (string) $urls['small'] ) : '',
				'creator'     => $creator,
				'creator_url' => $creator_url,
				'provider_url' => $this->utm_url( 'https://unsplash.com/' ),
				'download_location' => isset( $links['download_location'] ) && is_scalar( $links['download_location'] ) ? $this->safe_api_url( (string) $links['download_location'] ) : '',
				'alt'         => isset( $photo['alt_description'] ) && is_scalar( $photo['alt_description'] ) ? sanitize_text_field( (string) $photo['alt_description'] ) : '',
				'attribution' => $creator ? 'Photo by ' . $creator . ' on Unsplash' : 'Photo on Unsplash',
			);
		}

		return $assets;
	}

	private function utm_url( $url ) {
		return esc_url_raw(
			add_query_arg(
				array(
					'utm_source' => self::APP_NAME,
					'utm_medium' => 'referral',
				),
				$url
			)
		);
	}

	private function safe_api_url( $url ) {
		if ( ! is_scalar( $url ) ) {
			return '';
		}

		$url = esc_url_raw( (string) $url, array( 'https' ) );
		if ( ! $url || ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || 'api.unsplash.com' !== strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) {
			return '';
		}

		$port = wp_parse_url( $url, PHP_URL_PORT );
		return null === $port || 443 === (int) $port ? $url : '';
	}

	private function normalise_error( $error ) {
		if ( ! is_wp_error( $error ) ) {
			return $error;
		}

		$message = $error->get_error_message();

		if ( false !== stripos( $message, 'OAuth error' ) || false !== stripos( $message, 'access token is invalid' ) ) {
			return new \WP_Error(
				'rse_unsplash_access_key_invalid',
				__( 'Unsplash rejected this key. Paste the Application Access Key from Unsplash Developers, not the Secret Key or Application ID.', 'refresh-storyengine' ),
				$error->get_error_data()
			);
		}

		return $error;
	}
}
