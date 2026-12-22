<?php
/**
 * Searches existing WordPress media first.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaLibrarySearch {
	public function search( $query, $args = array() ) {
		$args  = is_array( $args ) ? $args : array();
		$query = is_scalar( $query ) ? sanitize_text_field( (string) $query ) : '';
		$limit = isset( $args['limit'] ) && is_scalar( $args['limit'] ) && is_numeric( $args['limit'] ) ? max( 1, min( 30, absint( $args['limit'] ) ) ) : 12;
		$type  = isset( $args['type'] ) && is_scalar( $args['type'] ) ? sanitize_key( (string) $args['type'] ) : '';

		$post_args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $limit,
			's'              => $query,
		);

		if ( 'image' === $type ) {
			$post_args['post_mime_type'] = 'image';
		} elseif ( 'video' === $type ) {
			$post_args['post_mime_type'] = 'video';
		}

		$attachments = get_posts( $post_args );
		$results     = array();

		foreach ( $attachments as $attachment ) {
			$mime = get_post_mime_type( $attachment );
			$kind = 0 === strpos( (string) $mime, 'video/' ) ? 'video' : 'image';

			$results[] = array(
				'id'          => 'wp_' . $attachment->ID,
				'type'        => $kind,
				'status'      => 'imported',
				'provider'    => 'wordpress',
				'wp_media_id' => $attachment->ID,
				'title'       => get_the_title( $attachment ),
				'alt'         => get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
				'caption'     => wp_get_attachment_caption( $attachment->ID ),
				'description' => $attachment->post_content,
				'url'         => wp_get_attachment_url( $attachment->ID ),
				'thumbnail'   => wp_get_attachment_image_url( $attachment->ID, 'medium' ),
				'mime_type'   => $mime,
			);
		}

		return $results;
	}
}
