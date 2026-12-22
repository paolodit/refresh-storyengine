<?php
/**
 * Resolves manual video URLs.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VideoResolver {
	public function resolve( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'https' ) );

		if ( '' === $url || ! wp_http_validate_url( $url ) || 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return new \WP_Error( 'rse_invalid_video_url', __( 'The video URL must be a valid HTTPS URL.', 'refresh-storyengine' ) );
		}

		$youtube_id = $this->youtube_id( $url );
		if ( $youtube_id ) {
			return array(
				'provider'  => 'youtube',
				'url'       => $url,
				'embed_url' => 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $youtube_id ),
			);
		}

		$vimeo_id = $this->vimeo_id( $url );
		if ( $vimeo_id ) {
			return array(
				'provider'  => 'vimeo',
				'url'       => $url,
				'embed_url' => 'https://player.vimeo.com/video/' . rawurlencode( $vimeo_id ),
			);
		}

		$extension = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, array( 'mp4', 'webm', 'ogg' ), true ) ) {
			return new \WP_Error( 'rse_invalid_video_url', __( 'Manual video URLs must be YouTube, Vimeo, or a direct MP4/WebM/Ogg file.', 'refresh-storyengine' ) );
		}

		return array(
			'provider'  => 'file',
			'url'       => $url,
			'embed_url' => '',
		);
	}

	private function youtube_id( $url ) {
		if ( preg_match( '~(?:youtu\.be/|youtube\.com/(?:watch\?v=|embed/|shorts/))([A-Za-z0-9_-]{6,})~', $url, $matches ) ) {
			return $matches[1];
		}

		return '';
	}

	private function vimeo_id( $url ) {
		if ( preg_match( '~vimeo\.com/(?:video/)?([0-9]{6,})~', $url, $matches ) ) {
			return $matches[1];
		}

		return '';
	}
}
