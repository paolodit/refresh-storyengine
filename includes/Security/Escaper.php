<?php
/**
 * Escaping helpers.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Escaper {
	public static function text( $value ) {
		return esc_html( (string) $value );
	}

	public static function attr( $value ) {
		return esc_attr( (string) $value );
	}

	public static function html( $value ) {
		return Sanitizer::story_html( (string) $value );
	}

	public static function url( $value ) {
		return esc_url( (string) $value );
	}

	public static function classes( $classes ) {
		$classes = is_array( $classes ) ? $classes : preg_split( '/\s+/', (string) $classes );
		$classes = array_filter( array_map( 'sanitize_html_class', $classes ) );

		return esc_attr( implode( ' ', $classes ) );
	}
}
