<?php
/**
 * Asset helpers for story schema objects.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Media;

use Refresh\StoryEngine\AI\SchemaValidator;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Json;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AssetRepository {
	/**
	 * Whether an asset has a final editorial decision.
	 *
	 * Keep this rule shared by the story list, editor, and media queue so a
	 * generated image cannot appear complete on one screen and pending on another.
	 */
	public static function is_decided( $asset ) {
		if ( ! is_array( $asset ) ) {
			return false;
		}

		$status = isset( $asset['status'] ) && is_scalar( $asset['status'] ) ? sanitize_key( (string) $asset['status'] ) : '';
		if ( 'rejected' === $status || 'imported' === $status ) {
			return true;
		}

		if ( 'approved' === $status ) {
			return true;
		}

		return 'generated' === $status && ! empty( $asset['wp_media_id'] );
	}

	public static function pending_assets( $assets ) {
		return array_filter( is_array( $assets ) ? $assets : array(), static function ( $asset ) {
			return ! self::is_decided( $asset );
		} );
	}

	public function get_schema( $story_id ) {
		return Json::decode( get_post_meta( absint( $story_id ), '_rse_story_schema', true ) );
	}

	public function save_schema( $story_id, $schema ) {
		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot edit this story.', 'refresh-storyengine' ) );
		}

		$limits = SchemaValidator::validate_resource_limits( $schema );
		if ( empty( $limits['valid'] ) ) {
			return new \WP_Error(
				'rse_story_schema_limits',
				__( 'The media change exceeded StoryEngine schema safety limits.', 'refresh-storyengine' ),
				array( 'errors' => $limits['errors'] )
			);
		}
		$schema = Sanitizer::story_schema( $schema );
		$validation = SchemaValidator::validate( $schema );
		if ( empty( $validation['valid'] ) ) {
			return new \WP_Error(
				'rse_invalid_story_schema',
				__( 'The media change was rejected because it would make the story schema invalid.', 'refresh-storyengine' ),
				array( 'errors' => $validation['errors'] )
			);
		}
		update_post_meta( absint( $story_id ), '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
		update_post_meta( absint( $story_id ), '_rse_story_version', isset( $schema['version'] ) ? sanitize_text_field( $schema['version'] ) : SchemaValidator::VERSION );

		return $schema;
	}

	public function find_asset( $story_id, $asset_id ) {
		$schema = $this->get_schema( $story_id );
		$asset_id = is_scalar( $asset_id ) ? (string) $asset_id : '';

		if ( empty( $schema['assets'] ) || ! is_array( $schema['assets'] ) ) {
			return null;
		}

		foreach ( $schema['assets'] as $asset ) {
			if ( is_array( $asset ) && isset( $asset['id'] ) && is_scalar( $asset['id'] ) && (string) $asset['id'] === $asset_id ) {
				return $asset;
			}
		}

		return null;
	}

	public function upsert_asset( $story_id, $asset ) {
		if ( ! is_array( $asset ) || empty( $asset['id'] ) || ! is_scalar( $asset['id'] ) ) {
			return new \WP_Error( 'rse_invalid_asset', __( 'The media item was malformed and was not saved.', 'refresh-storyengine' ) );
		}

		$schema = $this->get_schema( $story_id );

		if ( empty( $schema['assets'] ) || ! is_array( $schema['assets'] ) ) {
			$schema['assets'] = array();
		}

		$found = false;
		foreach ( $schema['assets'] as $index => $existing ) {
			if ( is_array( $existing ) && isset( $existing['id'] ) && is_scalar( $existing['id'] ) && (string) $existing['id'] === (string) $asset['id'] ) {
				$schema['assets'][ $index ] = array_merge( $existing, $asset );
				$found = true;
				break;
			}
		}

		if ( ! $found ) {
			$schema['assets'][] = $asset;
		}

		return $this->save_schema( $story_id, $schema );
	}

	public function update_status( $story_id, $asset_id, $status ) {
		$allowed = array( 'suggested', 'search_result', 'approved', 'imported', 'rejected', 'generated', 'failed' );
		$status  = sanitize_key( $status );

		if ( ! in_array( $status, $allowed, true ) ) {
			return new \WP_Error( 'rse_invalid_asset_status', __( 'Invalid asset status.', 'refresh-storyengine' ) );
		}

		$asset = $this->find_asset( $story_id, $asset_id );

		if ( ! $asset ) {
			return new \WP_Error( 'rse_asset_not_found', __( 'Asset was not found in this story.', 'refresh-storyengine' ) );
		}

		$asset['status'] = $status;

		return $this->upsert_asset( $story_id, $asset );
	}
}
