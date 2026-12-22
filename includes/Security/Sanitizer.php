<?php
/**
 * Sanitization helpers.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sanitizer {
	const MAX_RECURSION_DEPTH = 24;
	const MAX_RECURSIVE_ITEMS = 50000;
	const MAX_SCHEMA_JSON_BYTES = 16777216;

	public static function story_allowed_html() {
		return array(
			'a'          => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'abbr'       => array( 'title' => true ),
			'b'          => array(),
			'br'         => array(),
			'aside'      => array( 'class' => true ),
			'blockquote' => array( 'class' => true ),
			'cite'       => array(),
			'code'       => array(),
			'dd'         => array(),
			'del'        => array(),
			'dfn'        => array(),
			'div'        => array( 'class' => true ),
			'dl'         => array(),
			'dt'         => array(),
			'em'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'h5'         => array(),
			'i'          => array(),
			'li'         => array(),
			'mark'       => array(),
			'ol'         => array(),
			'p'          => array( 'class' => true ),
			'pre'        => array(),
			'q'          => array(),
			's'          => array(),
			'small'      => array(),
			'span'       => array( 'class' => true ),
			'strong'     => array(),
			'sub'        => array(),
			'sup'        => array(),
			'table'      => array(),
			'tbody'      => array(),
			'td'         => array(
				'colspan' => true,
				'rowspan' => true,
			),
			'tfoot'      => array(),
			'th'         => array(
				'colspan' => true,
				'rowspan' => true,
				'scope'   => true,
			),
			'thead'      => array(),
			'tr'         => array(),
			'ul'         => array(),
		);
	}

	public static function story_html( $value ) {
		if ( ! is_scalar( $value ) && null !== $value ) {
			return '';
		}

		return wp_kses(
			(string) $value,
			self::story_allowed_html(),
			array( 'http', 'https', 'mailto', 'tel' )
		);
	}

	/**
	 * Sanitize pasted source and editor notes without turning Markdown syntax into
	 * stored HTML entities. Source text is intentionally plain text/Markdown; using
	 * wp_kses() here made every save re-encode ampersands and quote markers.
	 *
	 * The bounded entity decode also repairs drafts saved by older releases while
	 * remaining idempotent on subsequent saves.
	 *
	 * @param mixed $value Source textarea value.
	 * @return string
	 */
	public static function source_text( $value ) {
		if ( ! is_scalar( $value ) && null !== $value ) {
			return '';
		}

		$text    = (string) $value;
		$charset = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'charset' ) : 'UTF-8';
		$charset = $charset ? $charset : 'UTF-8';
		for ( $pass = 0; $pass < 4; ++$pass ) {
			$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, $charset );
			if ( $decoded === $text ) {
				break;
			}
			$text = $decoded;
		}

		$text = str_replace( "\0", '', $text );
		$text = preg_replace( '/[\x{0001}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', '', $text );

		return sanitize_textarea_field( $text );
	}

	public static function story_schema( $value ) {
		if ( is_string( $value ) ) {
			if ( strlen( $value ) > self::MAX_SCHEMA_JSON_BYTES ) {
				return array();
			}
			// Meta sanitizers receive values after WordPress has handled request
			// slashes. Decode the valid JSON first: unslashing it again can remove
			// escaped quotes inside HTML strings and silently collapse the schema.
			$decoded = json_decode( $value, true );
			if ( ! is_array( $decoded ) ) {
				$decoded = json_decode( wp_unslash( $value ), true );
			}
			$value = $decoded;
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		return self::recursive( $value );
	}

	public static function recursive( $value ) {
		$items = 0;
		return self::recursive_value( $value, 0, $items );
	}

	private static function recursive_value( $value, $depth, &$items ) {
		++$items;
		if ( $items > self::MAX_RECURSIVE_ITEMS || $depth > self::MAX_RECURSION_DEPTH ) {
			return is_array( $value ) ? array() : '';
		}

		if ( is_array( $value ) ) {
			$output = array();
			foreach ( $value as $key => $item ) {
				if ( $items >= self::MAX_RECURSIVE_ITEMS ) {
					break;
				}

				if ( is_int( $key ) ) {
					$safe_key = $key;
				} else {
					$safe_key = sanitize_key( (string) $key );
					if ( '' === $safe_key ) {
						continue;
					}
				}

				$output[ $safe_key ] = self::recursive_value( $item, $depth + 1, $items );
			}
			return $output;
		}

		if ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
			return $value;
		}

		return is_scalar( $value ) || null === $value ? self::story_html( $value ) : '';
	}

	public static function story_args( $args ) {
		$args = is_array( $args ) ? $args : array();

		return array(
			'theme'   => isset( $args['theme'] ) && is_scalar( $args['theme'] ) ? sanitize_key( (string) $args['theme'] ) : '',
			'motion'  => isset( $args['motion'] ) && is_scalar( $args['motion'] ) ? sanitize_key( (string) $args['motion'] ) : '',
			'class'   => isset( $args['class'] ) ? self::css_classes( $args['class'] ) : '',
			'preview' => ! empty( $args['preview'] ),
		);
	}

	public static function css_classes( $classes ) {
		$classes = is_array( $classes ) ? $classes : preg_split( '/\s+/', (string) $classes );
		$classes = array_filter( $classes, 'is_scalar' );
		$classes = array_filter( array_map( 'sanitize_html_class', $classes ) );

		return implode( ' ', $classes );
	}
}
