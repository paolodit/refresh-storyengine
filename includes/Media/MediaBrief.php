<?php
/**
 * Human-facing labels and stock-search terms for media briefs.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaBrief {
	/**
	 * Turn internal planner roles into labels an editor can understand.
	 *
	 * @param array $asset Media brief.
	 * @return string
	 */
	public static function role_label( $asset ) {
		$role = strtolower( self::scalar( $asset, 'role' ) . ' ' . self::scalar( $asset, 'label' ) );
		$type = strtolower( self::scalar( $asset, 'type' ) );

		if ( 'video' === $type || false !== strpos( $role, 'ambient_video' ) || false !== strpos( $role, 'ambientvideo' ) ) {
			return __( 'Ambient video', 'refresh-storyengine' );
		}
		if ( false !== strpos( $role, 'closing' ) || false !== strpos( $role, 'cta' ) ) {
			return __( 'Closing image', 'refresh-storyengine' );
		}
		if ( false !== strpos( $role, 'framework' ) ) {
			return __( 'Framework background image', 'refresh-storyengine' );
		}
		if ( false !== strpos( $role, 'quote' ) || false !== strpos( $role, 'atmospheric' ) ) {
			return __( 'Quote background image', 'refresh-storyengine' );
		}
		if ( false !== strpos( $role, 'concept' ) ) {
			return __( 'Concept image', 'refresh-storyengine' );
		}
		if ( false !== strpos( $role, 'hero' ) || false !== strpos( $role, 'opening' ) ) {
			return __( 'Hero image', 'refresh-storyengine' );
		}

		return __( 'Supporting image', 'refresh-storyengine' );
	}

	/**
	 * Return a short provider-friendly stock query with planner jargon removed.
	 *
	 * @param array $asset Media brief.
	 * @return string
	 */
	public static function stock_query( $asset ) {
		$query = self::clean_query( self::scalar( $asset, 'query' ) );
		$query = self::strip_role_prefix( $query, $asset );
		$query = self::finish_query( $query );
		if ( self::is_usable_query( $query ) ) {
			return self::finish_query( self::limit_words( $query, 7 ) );
		}

		$query = self::finish_query( self::query_from_alt( self::scalar( $asset, 'alt' ) ) );
		if ( self::is_usable_query( $query ) ) {
			return self::finish_query( self::limit_words( $query, 7 ) );
		}

		$fallback = strtolower( self::role_label( $asset ) . ' editorial workplace' );
		return self::limit_words( self::clean_query( $fallback ), 7 );
	}

	/**
	 * Whether an AI-image route was explicitly ruled out in the saved brief.
	 *
	 * @param string $prompt Generation prompt.
	 * @return bool
	 */
	public static function generation_is_discouraged( $prompt ) {
		$prompt = strtolower( trim( wp_strip_all_tags( is_scalar( $prompt ) ? (string) $prompt : '' ) ) );
		return '' === $prompt || (bool) preg_match( '/\b(?:not recommended|do not generate|use stock photography|use approved client imagery)\b/i', $prompt );
	}

	private static function clean_query( $query ) {
		$query = strtolower( trim( sanitize_text_field( is_scalar( $query ) ? (string) $query : '' ) ) );
		$query = preg_replace( '/[_\-]+/', ' ', $query );
		$query = preg_replace(
			array(
				'/\bheroatmosphere\b/i',
				'/\b(?:heroimageform|atmosphericimageform|conceptualimageform|frameworkbackgroundimageform|quotebackgroundimageform|closingctaimageform)\d*\b/i',
				'/\b(?:form|module|asset|slot|scene|panel)m?\d+\b/i',
				'/\bm\d+\b/i',
			),
			' ',
			$query
		);

		// Role words are useful to the planner but reduce stock-provider relevance.
		do {
			$before = $query;
			$query = preg_replace( '/^\s*(?:hero|atmosphere|atmospheric|image|stock|photo|visual|background|concept|conceptual|editorial|framework|quote|closing|cta|ambient|video)\s+/i', '', $query );
		} while ( $before !== $query );

		$query = trim( preg_replace( '/[^a-z0-9\s]+/i', ' ', $query ) );
		return trim( preg_replace( '/\s+/', ' ', $query ) );
	}

	private static function strip_role_prefix( $query, $asset ) {
		$role = self::finish_query( self::clean_query( self::scalar( $asset, 'role' ) ) );
		if ( '' !== $role && ( $query === $role || 0 === strpos( $query, $role . ' ' ) ) ) {
			$query = trim( substr( $query, strlen( $role ) ) );
		}
		return $query;
	}

	private static function finish_query( $query ) {
		$query = trim( (string) $query );
		$query = preg_replace( '/^(?:\b(?:a|an|the|for|of|on|in|at|to|with|from|by)\b\s*)+/i', '', $query );
		$query = preg_replace( '/(?:\s+\b(?:a|an|the|of|on|in|at|to|for|with|from|by|through|into|over|under|top|around)\b)+$/i', '', $query );
		return trim( preg_replace( '/\s+/', ' ', $query ) );
	}

	private static function query_from_alt( $alt ) {
		$alt = strtolower( trim( wp_strip_all_tags( is_scalar( $alt ) ? (string) $alt : '' ) ) );
		$alt = preg_replace( '/[^a-z0-9\s]+/i', ' ', $alt );
		$stop = array_flip(
			array(
				'a', 'an', 'the', 'of', 'on', 'in', 'at', 'to', 'for', 'with', 'from', 'by', 'and', 'or',
				'is', 'are', 'this', 'that', 'these', 'those', 'its', 'their', 'our', 'your', 'out',
				'image', 'photo', 'photograph', 'scene', 'showing', 'shows', 'featuring', 'features',
				'professional', 'modern', 'elegant', 'large', 'looks', 'look', 'looking', 'thoughtfully',
			)
		);
		$terms = array();
		foreach ( preg_split( '/\s+/', trim( $alt ) ) as $term ) {
			if ( '' === $term || isset( $stop[ $term ] ) || strlen( $term ) < 3 ) {
				continue;
			}
			$terms[] = $term;
			if ( 7 === count( $terms ) ) {
				break;
			}
		}
		return implode( ' ', $terms );
	}

	private static function is_usable_query( $query ) {
		if ( '' === $query || preg_match( '/\b(?:not recommended|do not|placeholder|approved client|generation brief|heroatmosphere)\b/i', $query ) ) {
			return false;
		}
		$words = preg_split( '/\s+/', trim( $query ) );
		return count( $words ) >= 2;
	}

	private static function limit_words( $value, $limit ) {
		$words = preg_split( '/\s+/', trim( (string) $value ) );
		return implode( ' ', array_slice( array_filter( $words ), 0, absint( $limit ) ) );
	}

	private static function scalar( $asset, $key ) {
		return is_array( $asset ) && isset( $asset[ $key ] ) && is_scalar( $asset[ $key ] ) ? (string) $asset[ $key ] : '';
	}
}
