<?php
/**
 * Server-side OpenAI client.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\AI;

use Refresh\StoryEngine\Support\Http;
use Refresh\StoryEngine\Support\Logger;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenAIClient {
	const API_BASE = 'https://api.openai.com/v1';

	/**
	 * @var Options
	 */
	private $options;

	/**
	 * @var Logger
	 */
	private $logger;

	/**
	 * @var Http
	 */
	private $http;

	public function __construct( Options $options = null, Logger $logger = null, Http $http = null ) {
		$this->options = $options ? $options : new Options();
		$this->logger  = $logger ? $logger : new Logger();
		$this->http    = $http ? $http : new Http();
	}

	public function has_api_key() {
		return '' !== $this->api_key();
	}

	public function create_structured_response( $system_prompt, $user_prompt, $schema, $name = 'refresh_story_plan', $api_key = '', $timeout = 90, $args = array() ) {
		$args          = is_array( $args ) ? $args : array();
		$system_prompt = is_scalar( $system_prompt ) ? (string) $system_prompt : '';
		$user_prompt   = is_scalar( $user_prompt ) ? (string) $user_prompt : '';
		$schema        = is_array( $schema ) ? $schema : array();
		$name          = is_scalar( $name ) ? (string) $name : 'refresh_story_plan';
		if ( '' === $this->api_key( $api_key ) ) {
			return new \WP_Error(
				'rse_missing_openai_key',
				sprintf(
					/* translators: %s: requested OpenAI response type. */
					__( '%s could not be generated because the OpenAI API key is missing. Add a key in StoryEngine -> Settings -> AI.', 'refresh-storyengine' ),
					$this->response_label( $name )
				),
				array( 'status' => 400 )
			);
		}

		$model = trim( (string) $this->options->get( 'default_text_model' ) );
		$model = $model ?: Options::DEFAULT_TEXT_MODEL;
		$payload = array(
			'model' => $model,
			'store' => false,
			'input' => array(
				array(
					'role'    => 'system',
					'content' => (string) $system_prompt,
				),
				array(
					'role'    => 'user',
					'content' => (string) $user_prompt,
				),
			),
		);

		// Only the native picture editor supplies frames. Never forward URLs from a model.
		if ( 'refresh_reading_plan' === $name && ! empty( $args['frames'] ) && is_array( $args['frames'] ) ) {
			$content = array( array( 'type' => 'input_text', 'text' => $user_prompt ) );
			foreach ( array_slice( $args['frames'], 0, 16, true ) as $label => $frame ) {
				if ( ! preg_match( '/^f[0-9]+$/D', $label ) || ! is_string( $frame ) || strlen( $frame ) > 350000 ||
					! preg_match( '#^data:image/(jpeg|png|webp);base64,[a-zA-Z0-9+/]+=*$#D', $frame ) ) {
					continue;
				}
				$content[] = array( 'type' => 'input_text', 'text' => 'Frame ' . $label );
				$content[] = array( 'type' => 'input_image', 'image_url' => $frame, 'detail' => 'low' );
			}
			$payload['input'][1]['content'] = $content;
		}

		if ( ! empty( $args['max_output_tokens'] ) ) {
			$payload['max_output_tokens'] = absint( $args['max_output_tokens'] );
		}
		if ( 0 === strpos( $model, 'gpt-6' ) ) {
			$payload['reasoning'] = array( 'effort' => 'low' );
		}

		if ( $this->options->get( 'use_structured_outputs', 1 ) ) {
			$payload['text'] = array(
				'format' => array(
					'type'   => 'json_schema',
					'name'   => sanitize_key( $name ),
					'schema' => $schema,
					'strict' => ! empty( $args['strict'] ),
				),
			);
		} else {
			$payload['text'] = array(
				'format' => array(
					'type' => 'json_object',
				),
			);
		}

		$temperature = (float) $this->options->get( 'temperature', 0.35 );
		if ( $temperature >= 0 && $this->model_supports_temperature( $model ) ) {
			$payload['temperature'] = $temperature;
		}

		$response = $this->post_json( '/responses', $payload, 'responses.create', $api_key, $timeout );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$provider_limits = SchemaValidator::validate_resource_limits( $response );
		if ( empty( $provider_limits['valid'] ) ) {
			return new \WP_Error(
				'rse_openai_response_limits',
				__( 'OpenAI returned a response that exceeded StoryEngine safety limits.', 'refresh-storyengine' ),
				array( 'status' => 502, 'errors' => $provider_limits['errors'] )
			);
		}

		if ( isset( $response['status'] ) && 'incomplete' === $response['status'] ) {
			$details = isset( $response['incomplete_details'] ) && is_array( $response['incomplete_details'] ) ? $response['incomplete_details'] : array();
			$reason  = isset( $details['reason'] ) && is_scalar( $details['reason'] ) ? sanitize_key( (string) $details['reason'] ) : 'unknown';
			return new \WP_Error(
				'rse_openai_incomplete_response',
				sprintf(
					/* translators: 1: requested response type, 2: provider reason. */
					__( 'OpenAI returned an incomplete %1$s (%2$s). Please try again; StoryEngine has kept your source article unchanged.', 'refresh-storyengine' ),
					strtolower( $this->response_label( $name ) ),
					str_replace( '_', ' ', $reason )
				),
				array(
					'status' => 502,
					'reason' => $reason,
				)
			);
		}

		$text = $this->extract_output_text( $response );
		$refusal = $this->extract_refusal( $response );
		if ( $refusal ) {
			return new \WP_Error(
				'rse_openai_refusal',
				sprintf(
					/* translators: %s: requested OpenAI response type. */
					__( 'OpenAI could not provide the requested %s. Adjust the source or planning brief and try again; the article remains unchanged.', 'refresh-storyengine' ),
					strtolower( $this->response_label( $name ) )
				),
				array( 'status' => 422 )
			);
		}
		$data = $this->decode_output_json( $text );

		if ( ! is_array( $data ) ) {
			$error_data = array(
				'status' => 502,
			);

			if ( $this->options->get( 'debug_mode', 0 ) ) {
				$error_data['output_excerpt'] = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 1200 ) : substr( $text, 0, 1200 );
			}

			return new \WP_Error(
				'rse_openai_invalid_json',
				sprintf(
					/* translators: %s: requested OpenAI response type. */
					__( 'OpenAI returned a response, but it was not valid %s JSON. Please try again; your source article has not been changed.', 'refresh-storyengine' ),
					strtolower( $this->response_label( $name ) )
				),
				$error_data
			);
		}

		return $data;
	}

	public function generate_image( $prompt, $args = array() ) {
		$args   = is_array( $args ) ? $args : array();
		$prompt = is_scalar( $prompt ) ? (string) $prompt : '';
		if ( ! $this->has_api_key() ) {
			return new \WP_Error(
				'rse_missing_openai_key',
				__( 'Image could not be generated because the OpenAI API key is missing.', 'refresh-storyengine' ),
				array( 'status' => 400 )
			);
		}

		if ( ! $this->options->get( 'enable_generated_images', 0 ) ) {
			return new \WP_Error(
				'rse_generated_images_disabled',
				__( 'Generated images are disabled in StoryEngine settings.', 'refresh-storyengine' ),
				array( 'status' => 403 )
			);
		}

		$image_count = isset( $args['n'] ) && is_scalar( $args['n'] ) && is_numeric( $args['n'] ) ? absint( $args['n'] ) : 1;
		$image_size  = isset( $args['size'] ) && is_scalar( $args['size'] ) ? sanitize_text_field( (string) $args['size'] ) : '1024x1024';
		$payload = array(
			'model'  => (string) $this->options->get( 'default_image_model', 'gpt-image-2' ),
			'prompt' => (string) $prompt,
			'n'      => max( 1, min( 4, $image_count ) ),
			'size'   => $image_size ? $image_size : '1024x1024',
		);

		if ( ! empty( $args['quality'] ) && is_scalar( $args['quality'] ) ) {
			$payload['quality'] = sanitize_key( (string) $args['quality'] );
		}

		return $this->post_json( '/images/generations', $payload, 'images.generate' );
	}

	public function test_connection( $api_key = '' ) {
		return $this->create_structured_response(
			'Return a minimal JSON object that says the connection works.',
			'Return {"ok":true}.',
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'required'             => array( 'ok' ),
				'properties'           => array(
					'ok' => array( 'type' => 'boolean' ),
				),
			),
			'refresh_storyengine_connection_test',
			$api_key,
			30,
			array(
				'max_output_tokens' => 1024,
				'strict'            => true,
			)
		);
	}

	private function post_json( $endpoint, $payload, $request_type, $api_key = '', $timeout = 90 ) {
		$url = self::API_BASE . $endpoint;

		$response = $this->http->request_json(
			'POST',
			$url,
			$payload,
			array(
				'Authorization' => 'Bearer ' . $this->api_key( $api_key ),
			),
			$timeout
		);

		$this->logger->log(
			'provider_request',
			array(
				'provider'     => 'openai',
				'request_type' => $request_type,
				'status'       => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'        => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->friendly_provider_error( $response, $timeout );
		}

		return $response;
	}

	private function friendly_provider_error( $error, $timeout ) {
		$message = $error->get_error_message();

		if ( false !== stripos( $message, 'cURL error 28' ) || false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'operation timed out' ) ) {
			return new \WP_Error(
				'rse_openai_timeout',
				sprintf(
					/* translators: %d: timeout in seconds. */
					__( 'OpenAI did not return a planning response within %d seconds. Try the AI review step first, reduce the source article length, or switch to a faster text model in StoryEngine settings.', 'refresh-storyengine' ),
					absint( $timeout )
				),
				array(
					'status'   => 504,
					'original' => $message,
				)
			);
		}

		return $error;
	}

	private function api_key( $override = '' ) {
		$override = is_scalar( $override ) ? trim( (string) $override ) : '';

		if ( '' !== $override && ! preg_match( '/^\*{4,}/', $override ) ) {
			return $override;
		}

		return trim( (string) $this->options->get_secret( 'openai_api_key' ) );
	}

	private function model_supports_temperature( $model ) {
		$model = strtolower( trim( (string) $model ) );

		if ( '' === $model ) {
			return true;
		}

		return ! preg_match( '/^(gpt-[56]|o[0-9])/', $model );
	}

	private function extract_output_text( $response ) {
		if ( isset( $response['output_text'] ) && is_string( $response['output_text'] ) ) {
			return $response['output_text'];
		}

		if ( empty( $response['output'] ) || ! is_array( $response['output'] ) ) {
			return '';
		}

		$parts = array();

		foreach ( $response['output'] as $output ) {
			if ( ! is_array( $output ) || empty( $output['content'] ) || ! is_array( $output['content'] ) ) {
				continue;
			}

			foreach ( $output['content'] as $content ) {
				if ( ! is_array( $content ) ) {
					continue;
				}
				if ( isset( $content['text'] ) && is_string( $content['text'] ) ) {
					$parts[] = $content['text'];
				} elseif ( isset( $content['output_text'] ) && is_string( $content['output_text'] ) ) {
					$parts[] = $content['output_text'];
				}
			}
		}

		return trim( implode( "\n", $parts ) );
	}

	private function extract_refusal( $response ) {
		if ( empty( $response['output'] ) || ! is_array( $response['output'] ) ) {
			return '';
		}

		foreach ( $response['output'] as $output ) {
			if ( ! is_array( $output ) || empty( $output['content'] ) || ! is_array( $output['content'] ) ) {
				continue;
			}

			foreach ( $output['content'] as $content ) {
				if ( ! is_array( $content ) ) {
					continue;
				}
				if ( isset( $content['type'] ) && 'refusal' === $content['type'] ) {
					return isset( $content['refusal'] ) && is_scalar( $content['refusal'] ) ? sanitize_text_field( (string) $content['refusal'] ) : 'refused';
				}
			}
		}

		return '';
	}

	private function decode_output_json( $text ) {
		$text = is_scalar( $text ) ? trim( (string) $text ) : '';

		if ( '' === $text ) {
			return null;
		}

		$data = json_decode( $text, true );
		if ( is_array( $data ) ) {
			return $data;
		}

		if ( preg_match( '/```(?:json)?\s*(\{.*\})\s*```/is', $text, $match ) ) {
			$data = json_decode( $match[1], true );
			if ( is_array( $data ) ) {
				return $data;
			}
		}

		$start = strpos( $text, '{' );
		$end   = strrpos( $text, '}' );
		if ( false !== $start && false !== $end && $end > $start ) {
			$data = json_decode( substr( $text, $start, ( $end - $start ) + 1 ), true );
			if ( is_array( $data ) ) {
				return $data;
			}
		}

		return null;
	}

	private function response_label( $name ) {
		$name = is_scalar( $name ) ? sanitize_key( (string) $name ) : '';

		if ( false !== strpos( $name, 'module_refinement' ) ) {
			return __( 'Module refinement', 'refresh-storyengine' );
		}

		if ( false !== strpos( $name, 'article_review' ) ) {
			return __( 'Editorial review', 'refresh-storyengine' );
		}

		if ( false !== strpos( $name, 'connection_test' ) ) {
			return __( 'Connection test', 'refresh-storyengine' );
		}

		return __( 'Story plan', 'refresh-storyengine' );
	}
}
