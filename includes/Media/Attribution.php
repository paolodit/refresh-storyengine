<?php
/**
 * Provider attribution helpers.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Attribution {
	public function format( $asset ) {
		$asset = is_array( $asset ) ? $asset : array();

		if ( empty( $asset['provider'] ) || 'wordpress' === $asset['provider'] ) {
			return '';
		}

		$creator  = isset( $asset['creator'] ) ? $asset['creator'] : '';
		$provider = sanitize_key( $asset['provider'] );
		$label    = 'unsplash' === $provider ? 'Unsplash' : ucfirst( $provider );

		if ( 'unsplash' === $provider ) {
			return $creator ? sprintf( 'Photo by %1$s on %2$s', $creator, $label ) : sprintf( 'Photo on %1$s', $label );
		}

		if ( $creator ) {
			return sprintf( '%1$s via %2$s', $creator, $label );
		}

		return $label;
	}

	public function html( $asset ) {
		$asset = is_array( $asset ) ? $asset : array();

		if ( empty( $asset['provider'] ) || 'wordpress' === $asset['provider'] ) {
			return '';
		}

		$provider     = sanitize_key( $asset['provider'] );
		$creator      = isset( $asset['creator'] ) ? sanitize_text_field( $asset['creator'] ) : '';
		$creator_url  = isset( $asset['creator_url'] ) ? $this->safe_credit_url( $asset['creator_url'] ) : '';
		$source_url   = isset( $asset['source_url'] ) ? $this->safe_credit_url( $asset['source_url'] ) : '';
		$provider_url = isset( $asset['provider_url'] ) ? $this->safe_credit_url( $asset['provider_url'] ) : $source_url;

		if ( 'unsplash' === $provider ) {
			$creator_html  = $creator_url && $creator ? '<a href="' . esc_url( $creator_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $creator ) . '</a>' : esc_html( $creator );
			$provider_html = $provider_url ? '<a href="' . esc_url( $provider_url ) . '" target="_blank" rel="noopener noreferrer">Unsplash</a>' : 'Unsplash';

			return $creator ? sprintf( 'Photo by %1$s on %2$s', $creator_html, $provider_html ) : sprintf( 'Photo on %1$s', $provider_html );
		}

		if ( 'pexels' === $provider ) {
			$creator_html  = $creator_url && $creator ? '<a href="' . esc_url( $creator_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $creator ) . '</a>' : esc_html( $creator );
			$provider_html = $source_url ? '<a href="' . esc_url( $source_url ) . '" target="_blank" rel="noopener noreferrer">Pexels</a>' : 'Pexels';

			return $creator ? sprintf( 'Photo by %1$s on %2$s', $creator_html, $provider_html ) : sprintf( 'Photo on %1$s', $provider_html );
		}

		if ( ! empty( $asset['attribution'] ) ) {
			return esc_html( sanitize_text_field( $asset['attribution'] ) );
		}

		return esc_html( $this->format( $asset ) );
	}

	private function safe_credit_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'https' ) );
		return $url && wp_http_validate_url( $url ) ? $url : '';
	}
}
