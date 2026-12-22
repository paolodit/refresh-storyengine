<?php
/**
 * JSON helpers.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Json {
	const MAX_DECODE_BYTES = 16777216;

	public static function decode( $json ) {
		if ( is_array( $json ) ) {
			return $json;
		}

		if ( ! is_string( $json ) || '' === trim( $json ) || strlen( $json ) > self::MAX_DECODE_BYTES ) {
			return array();
		}

		$data = json_decode( $json, true );

		return is_array( $data ) ? $data : array();
	}

	public static function encode( $data ) {
		$flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT;

		if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}

		return wp_json_encode( $data, $flags );
	}
}
