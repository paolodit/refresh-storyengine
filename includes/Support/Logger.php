<?php
/**
 * Small redacting log store for admin diagnostics.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Logger {
	const OPTION = 'rse_logs';
	const LIMIT  = 200;

	public function log( $action, $context = array() ) {
		if ( ! ( new Options() )->get( 'logging_enabled', 1 ) ) {
			return;
		}

		$logs = get_option( self::OPTION, array() );

		if ( ! is_array( $logs ) ) {
			$logs = array();
		}

		$action = is_scalar( $action ) ? sanitize_key( (string) $action ) : 'unknown';
		array_unshift(
			$logs,
			array(
				'time'    => current_time( 'mysql' ),
				'user_id' => get_current_user_id(),
				'action'  => $action,
				'context' => $this->redact( $context ),
			)
		);

		$logs = array_slice( $logs, 0, self::LIMIT );
		update_option( self::OPTION, $logs, false );
	}

	public function all() {
		$logs = get_option( self::OPTION, array() );
		return is_array( $logs ) ? $logs : array();
	}

	public function redact( $value ) {
		if ( is_array( $value ) ) {
			$output = array();
			foreach ( $value as $key => $item ) {
				$key_string = strtolower( (string) $key );
				if ( false !== strpos( $key_string, 'key' ) || false !== strpos( $key_string, 'authorization' ) || false !== strpos( $key_string, 'token' ) ) {
					$output[ $key ] = '[redacted]';
					continue;
				}
				$output[ $key ] = $this->redact( $item );
			}
			return $output;
		}

		if ( is_string( $value ) ) {
			$value = preg_replace( '/\b(Bearer|Client-ID)\s+[A-Za-z0-9._~+\/=\-]+/i', '$1 [redacted]', $value );
			$value = preg_replace( '/\b(Authorization|x-magnific-api-key|api[-_ ]?key)\s*[:=]\s*[^\s,;]+/i', '$1: [redacted]', $value );
			$value = preg_replace( '/\bsk-[A-Za-z0-9_-]{8,}\b/', '[redacted]', $value );
			$value = preg_replace( "/\b(api[-_ ]?key(?:\s+(?:provided|is))?\s*[:=]?\s*)[\"']?[A-Za-z0-9._~+\/=\-]{8,}[\"']?/i", '$1[redacted]', $value );

			$options = new Options();
			foreach ( array( 'openai_api_key', 'pexels_api_key', 'unsplash_access_key', 'magnific_api_key' ) as $secret_key ) {
				$secret = trim( (string) $options->get_secret( $secret_key ) );
				if ( strlen( $secret ) >= 6 ) {
					$value = str_replace( $secret, '[redacted]', $value );
				}
			}

			return $value;
		}

		return $value;
	}
}
