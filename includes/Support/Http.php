<?php
/**
 * HTTP helpers for provider clients.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Http {
	const MAX_JSON_RESPONSE_BYTES = 10485760;
	const MAX_ERROR_MESSAGE_BYTES = 2000;

	public function request_json( $method, $url, $payload = null, $headers = array(), $timeout = 45 ) {
		$method  = is_scalar( $method ) ? strtoupper( (string) $method ) : 'GET';
		$url     = is_scalar( $url ) ? esc_url_raw( (string) $url, array( 'https' ) ) : '';
		$headers = is_array( $headers ) ? $headers : array();
		$timeout = is_scalar( $timeout ) && is_numeric( $timeout ) ? max( 1, min( 180, absint( $timeout ) ) ) : 45;
		if ( ! $url || ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new \WP_Error( 'rse_invalid_provider_url', __( 'Provider URL must be a valid HTTPS URL.', 'refresh-storyengine' ) );
		}

		$args = array(
			'method'              => $method,
			'timeout'             => $timeout,
			'redirection'         => 0,
			'sslverify'           => true,
			'limit_response_size' => self::MAX_JSON_RESPONSE_BYTES + 1,
			'headers'             => array_merge(
				array(
					'Accept' => 'application/json',
				),
				$headers
			),
		);

		if ( null !== $payload ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $payload );
		}

		$response = wp_safe_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( strlen( $body ) > self::MAX_JSON_RESPONSE_BYTES ) {
			return new \WP_Error( 'rse_provider_response_too_large', __( 'Provider response exceeded the 10 MB safety limit.', 'refresh-storyengine' ) );
		}
		$json = json_decode( $body, true );

		if ( $code < 200 || $code >= 300 ) {
			$message = $this->error_message( $json, $body );
			return new \WP_Error(
				'rse_http_error',
				$message ? $message : __( 'Provider request failed.', 'refresh-storyengine' ),
				array(
					'status' => $code,
					'body'   => $json,
				)
			);
		}

		if ( null === $json && '' !== trim( $body ) ) {
			return new \WP_Error( 'rse_invalid_json', __( 'Provider returned invalid JSON.', 'refresh-storyengine' ) );
		}

		return is_array( $json ) ? $json : array();
	}

	private function error_message( $json, $body ) {
		$message = '';
		if ( ! is_array( $json ) ) {
			$message = trim( (string) $body );
		} elseif ( isset( $json['error']['message'] ) && is_string( $json['error']['message'] ) ) {
			$message = $json['error']['message'];
		} elseif ( isset( $json['message'] ) && is_string( $json['message'] ) ) {
			$message = $json['message'];
		} elseif ( isset( $json['errors'] ) && is_array( $json['errors'] ) ) {
			$message = implode( ' ', array_map( 'strval', array_filter( $json['errors'], 'is_scalar' ) ) );
		} elseif ( isset( $json['error'] ) && is_string( $json['error'] ) ) {
			$message = $json['error'];
		} else {
			$message = trim( (string) $body );
		}

		$message = trim( wp_strip_all_tags( (string) $message ) );
		return strlen( $message ) > self::MAX_ERROR_MESSAGE_BYTES ? substr( $message, 0, self::MAX_ERROR_MESSAGE_BYTES ) . '...' : $message;
	}
}
