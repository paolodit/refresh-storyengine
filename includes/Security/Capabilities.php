<?php
/**
 * Capability checks.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Capabilities {
	public static function required_capability( $context = 'stories' ) {
		$context = is_scalar( $context ) ? sanitize_key( (string) $context ) : 'stories';
		return (string) apply_filters( 'rse_required_capability', 'manage_options', $context );
	}

	public static function can_use_storyengine() {
		return current_user_can( self::required_capability( 'stories' ) );
	}

	public static function can_manage_settings() {
		return current_user_can( self::required_capability( 'settings' ) );
	}

	public static function can_create_story() {
		return self::can_use_storyengine();
	}

	public static function can_edit_story( $story_id ) {
		$story_id = is_scalar( $story_id ) && is_numeric( $story_id ) ? absint( $story_id ) : 0;

		if ( ! $story_id ) {
			return self::can_create_story();
		}

		$post = get_post( $story_id );
		if ( ! $post || RSE_POST_TYPE !== $post->post_type ) {
			return false;
		}

		return self::can_use_storyengine() && current_user_can( 'edit_post', $story_id );
	}

	public static function can_delete_story( $story_id ) {
		$story_id = is_scalar( $story_id ) && is_numeric( $story_id ) ? absint( $story_id ) : 0;

		if ( ! $story_id ) {
			return false;
		}

		$post = get_post( $story_id );
		if ( ! $post || RSE_POST_TYPE !== $post->post_type ) {
			return false;
		}

		return self::can_use_storyengine() && current_user_can( 'delete_post', $story_id );
	}

	public static function can_view_story( $story_id ) {
		$story_id = is_scalar( $story_id ) && is_numeric( $story_id ) ? absint( $story_id ) : 0;

		if ( ! $story_id ) {
			return false;
		}

		$post = get_post( $story_id );
		if ( ! $post || RSE_POST_TYPE !== $post->post_type ) {
			return false;
		}

		if ( 'publish' === $post->post_status ) {
			return true;
		}

		return self::can_edit_story( $story_id );
	}

	public static function can_import_media() {
		return self::can_use_storyengine() && current_user_can( 'upload_files' );
	}
}
