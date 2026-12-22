<?php
/**
 * Magnific API client.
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

class MagnificClient {
	const API_BASE = 'https://api.magnific.com';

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

	public function has_api_key() {
		return '' !== $this->api_key();
	}

	public function start_upscale( $image_base64, $args = array() ) {
		$args         = is_array( $args ) ? $args : array();
		$image_base64 = is_scalar( $image_base64 ) ? (string) $image_base64 : '';
		$key = $this->api_key();
		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_magnific_key', __( 'Add a Magnific API key before enhancing an image.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$payload = array(
			'image'         => (string) $image_base64,
			'scale_factor'  => isset( $args['scale_factor'] ) && is_string( $args['scale_factor'] ) && in_array( $args['scale_factor'], array( '2x', '4x' ), true ) ? $args['scale_factor'] : '2x',
			'optimized_for' => isset( $args['optimized_for'] ) && is_scalar( $args['optimized_for'] ) ? sanitize_key( (string) $args['optimized_for'] ) : 'standard',
			'prompt'        => isset( $args['prompt'] ) && is_scalar( $args['prompt'] ) ? wp_strip_all_tags( (string) $args['prompt'] ) : '',
			'creativity'    => isset( $args['creativity'] ) && is_scalar( $args['creativity'] ) && is_numeric( $args['creativity'] ) ? max( -10, min( 10, (int) $args['creativity'] ) ) : -2,
			'hdr'           => isset( $args['hdr'] ) && is_scalar( $args['hdr'] ) && is_numeric( $args['hdr'] ) ? max( -10, min( 10, (int) $args['hdr'] ) ) : 0,
			'resemblance'   => isset( $args['resemblance'] ) && is_scalar( $args['resemblance'] ) && is_numeric( $args['resemblance'] ) ? max( -10, min( 10, (int) $args['resemblance'] ) ) : 4,
			'fractality'    => isset( $args['fractality'] ) && is_scalar( $args['fractality'] ) && is_numeric( $args['fractality'] ) ? max( -10, min( 10, (int) $args['fractality'] ) ) : 0,
			'engine'        => 'automatic',
			'filter_nsfw'   => true,
		);

		return $this->request( 'POST', '/v1/ai/image-upscaler', $payload, 'image.upscale' );
	}

	public function get_upscale( $task_id ) {
		$task_id = is_scalar( $task_id ) ? preg_replace( '/[^a-zA-Z0-9-]/', '', (string) $task_id ) : '';
		if ( '' === $task_id ) {
			return new \WP_Error( 'rse_missing_magnific_task', __( 'The Magnific enhancement task was missing.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		return $this->request( 'GET', '/v1/ai/image-upscaler/' . rawurlencode( $task_id ), null, 'image.upscale.status' );
	}

	public function test_connection( $api_key = '' ) {
		$key = $this->api_key( $api_key );

		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_magnific_key', __( 'Add a Magnific API key before testing Magnific.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$response = $this->http->request_json(
			'GET',
			self::API_BASE . '/v1/resources',
			null,
			array(
				'x-magnific-api-key' => $key,
			)
		);

		$this->logger->log(
			'provider_test',
			array(
				'provider' => 'magnific',
				'status'   => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'    => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		return $response;
	}

	private function request( $method, $path, $payload, $request_type ) {
		$key = $this->api_key();
		if ( '' === $key ) {
			return new \WP_Error( 'rse_missing_magnific_key', __( 'Add a Magnific API key before using Magnific.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$response = $this->http->request_json(
			$method,
			self::API_BASE . $path,
			$payload,
			array( 'x-magnific-api-key' => $key ),
			90
		);

		$this->logger->log(
			'provider_request',
			array(
				'provider'     => 'magnific',
				'request_type' => $request_type,
				'status'       => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'        => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		return $response;
	}

	private function api_key( $override = '' ) {
		$override = is_scalar( $override ) ? trim( (string) $override ) : '';

		if ( '' !== $override && ! preg_match( '/^\*{4,}/', $override ) ) {
			return $override;
		}

		return trim( (string) $this->options->get_secret( 'magnific_api_key' ) );
	}
}
