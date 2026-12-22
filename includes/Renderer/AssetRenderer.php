<?php
/**
 * Renders approved story assets.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

use Refresh\StoryEngine\Media\Attribution;
use Refresh\StoryEngine\Security\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AssetRenderer {
	/**
	 * @var Attribution
	 */
	private $attribution;

	public function __construct( Attribution $attribution = null ) {
		$this->attribution = $attribution ? $attribution : new Attribution();
	}

	public function find( $schema, $asset_id ) {
		$asset_id = (string) $asset_id;

		if ( empty( $schema['assets'] ) || ! is_array( $schema['assets'] ) ) {
			return null;
		}

		foreach ( $schema['assets'] as $asset ) {
			if ( is_array( $asset ) && isset( $asset['id'] ) && (string) $asset['id'] === $asset_id ) {
				return $asset;
			}
		}

		return null;
	}

	public function first_for_module( $module, $schema ) {
		if ( empty( $module['asset_ids'] ) || ! is_array( $module['asset_ids'] ) ) {
			return null;
		}

		foreach ( $module['asset_ids'] as $asset_id ) {
			$asset = $this->find( $schema, $asset_id );
			$role = is_array( $asset ) && isset( $asset['role'] ) ? sanitize_key( $asset['role'] ) : '';
			if ( $this->is_renderable( $asset ) && false === strpos( $role, 'icon' ) ) {
				return $asset;
			}
		}

		return null;
	}

	public function image( $asset, $class = '' ) {
		if ( ! $this->is_renderable( $asset ) ) {
			return '';
		}

		$class = trim( 'rse-media rse-media--image ' . $class );
		$alt   = isset( $asset['alt'] ) ? $asset['alt'] : '';

		$image = '';
		if ( ! empty( $asset['wp_media_id'] ) ) {
			$image = wp_get_attachment_image(
				absint( $asset['wp_media_id'] ),
				'large',
				false,
				array(
					'class'   => 'rse-media__image',
					'loading' => 'lazy',
					'alt'     => $alt,
				)
			);
		} elseif ( ! empty( $asset['url'] ) ) {
			$url = $this->safe_media_url( $asset['url'] );
			if ( ! $url ) {
				return '';
			}
			$image = sprintf(
				'<img class="rse-media__image" src="%1$s" alt="%2$s" loading="lazy" decoding="async">',
				esc_url( $url ),
				esc_attr( $alt )
			);
		}

		if ( ! $image ) {
			$image = sprintf(
				'<div class="rse-media__placeholder" role="img" aria-label="%1$s"><span>%2$s</span></div>',
				esc_attr( $alt ? $alt : __( 'StoryEngine placeholder image', 'refresh-storyengine' ) ),
				esc_html( isset( $asset['title'] ) && $asset['title'] ? $asset['title'] : __( 'Approved image slot', 'refresh-storyengine' ) )
			);
		}

		$caption = isset( $asset['caption'] ) ? $asset['caption'] : '';
		$credit  = $this->attribution->html( $asset );
		if ( ! $credit ) {
			$credit = isset( $asset['attribution'] ) && $asset['attribution'] ? esc_html( $asset['attribution'] ) : esc_html( $this->attribution->format( $asset ) );
		}

		return sprintf(
			'<figure class="%1$s">%2$s%3$s%4$s</figure>',
			esc_attr( $class ),
			$image,
			$caption ? '<figcaption class="rse-media__caption">' . Sanitizer::story_html( $caption ) . '</figcaption>' : '',
			$credit ? '<span class="rse-media__credit">' . Sanitizer::story_html( $credit ) . '</span>' : ''
		);
	}

	public function video( $asset, $class = '', $background = false ) {
		if ( ! $this->is_renderable( $asset ) ) {
			return '';
		}

		$class  = trim( 'rse-media rse-media--video ' . $class );
		$poster = ! empty( $asset['poster'] ) ? $this->safe_media_url( $asset['poster'] ) : ( ! empty( $asset['thumbnail'] ) ? $this->safe_media_url( $asset['thumbnail'] ) : '' );
		$caption = isset( $asset['caption'] ) ? $asset['caption'] : '';
		$credit  = $this->attribution->html( $asset );
		if ( ! $credit && ! empty( $asset['attribution'] ) ) {
			$credit = esc_html( $asset['attribution'] );
		}
		$caption_markup = $caption ? '<figcaption class="rse-media__caption">' . Sanitizer::story_html( $caption ) . '</figcaption>' : '';
		$credit_markup  = $credit ? '<span class="rse-media__credit">' . Sanitizer::story_html( $credit ) . '</span>' : '';

		if ( ! empty( $asset['embed_url'] ) && $this->safe_embed_url( $asset['embed_url'] ) ) {
			return sprintf(
				'<figure class="%1$s"><iframe class="rse-media__iframe" src="%2$s" title="%3$s" loading="lazy" allow="fullscreen; picture-in-picture" allowfullscreen></iframe>%4$s%5$s</figure>',
				esc_attr( $class ),
				esc_url( $this->safe_embed_url( $asset['embed_url'] ) ),
				esc_attr( isset( $asset['title'] ) ? $asset['title'] : __( 'Embedded video', 'refresh-storyengine' ) ),
				$caption_markup,
				$credit_markup
			);
		}

		$url = ! empty( $asset['url'] ) ? $this->safe_media_url( $asset['url'] ) : '';
		if ( ! $url ) {
			if ( ! $poster ) {
				return '';
			}
			return sprintf(
				'<figure class="%1$s"><img class="rse-media__poster" src="%2$s" alt="%3$s" loading="lazy" decoding="async">%4$s%5$s</figure>',
				esc_attr( $class ),
				esc_url( $poster ),
				esc_attr( isset( $asset['alt'] ) && $asset['alt'] ? $asset['alt'] : ( isset( $asset['title'] ) ? $asset['title'] : __( 'Video poster', 'refresh-storyengine' ) ) ),
				$caption_markup,
				$credit_markup
			);
		}

		$attrs = $background ? ' autoplay muted loop playsinline' : ' controls';
		if ( $poster ) {
			$attrs .= ' poster="' . esc_attr( $poster ) . '"';
		}

		$track = '';
		if ( ! empty( $asset['captions_url'] ) && $this->safe_media_url( $asset['captions_url'] ) ) {
			$language = ! empty( $asset['captions_language'] ) ? strtolower( preg_replace( '/[^a-z0-9-]/i', '', (string) $asset['captions_language'] ) ) : 'en';
			$label    = ! empty( $asset['captions_label'] ) ? $asset['captions_label'] : __( 'Captions', 'refresh-storyengine' );
			$track    = '<track kind="captions" src="' . esc_url( $this->safe_media_url( $asset['captions_url'] ) ) . '" srclang="' . esc_attr( $language ? $language : 'en' ) . '" label="' . esc_attr( $label ) . '" default>';
		}

		return sprintf(
			'<figure class="%1$s"><video class="rse-media__video"%2$s><source src="%3$s">%4$s</video>%5$s%6$s</figure>',
			esc_attr( $class ),
			$attrs,
			esc_url( $url ),
			$track,
			$caption_markup,
			$credit_markup
		);
	}

	private function safe_media_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'https' ) );
		return $url && wp_http_validate_url( $url ) ? $url : '';
	}

	private function safe_embed_url( $url ) {
		$url = esc_url_raw( (string) $url, array( 'https' ) );
		if ( ! $url || ! wp_http_validate_url( $url ) ) {
			return '';
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$allowed_hosts = (array) apply_filters(
			'rse_allowed_embed_hosts',
			array(
				'www.youtube-nocookie.com',
				'www.youtube.com',
				'youtube.com',
				'player.vimeo.com',
			)
		);

		return in_array( $host, array_map( 'strtolower', $allowed_hosts ), true ) ? $url : '';
	}

	public function is_renderable( $asset ) {
		if ( ! is_array( $asset ) ) {
			return false;
		}

		$status = isset( $asset['status'] ) ? $asset['status'] : '';

		if ( in_array( $status, array( 'approved', 'imported' ), true ) ) {
			return true;
		}

		return 'generated' === $status && ! empty( $asset['approved'] );
	}
}
