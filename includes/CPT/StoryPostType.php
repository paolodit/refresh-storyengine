<?php
/**
 * Story custom post type.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\CPT;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Json;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryPostType {
	public function register() {
		register_post_type(
			RSE_POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'StoryEngine Stories', 'refresh-storyengine' ),
					'singular_name'      => __( 'StoryEngine Story', 'refresh-storyengine' ),
					'add_new_item'       => __( 'Add New Story', 'refresh-storyengine' ),
					'edit_item'          => __( 'Edit Story', 'refresh-storyengine' ),
					'new_item'           => __( 'New Story', 'refresh-storyengine' ),
					'view_item'          => __( 'View Story', 'refresh-storyengine' ),
					'search_items'       => __( 'Search Stories', 'refresh-storyengine' ),
					'not_found'          => __( 'No stories found.', 'refresh-storyengine' ),
					'not_found_in_trash' => __( 'No stories found in Trash.', 'refresh-storyengine' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'capability_type'     => 'post',
				'capabilities'        => $this->capabilities(),
				'map_meta_cap'        => true,
				'supports'            => array( 'title', 'author', 'revisions' ),
				'has_archive'         => false,
				'exclude_from_search' => true,
				'rewrite'             => false,
			)
		);

		$this->register_meta();
	}

	private function register_meta() {
		$meta_keys = array(
			'_rse_story_schema'      => 'string',
			'_rse_story_version'     => 'string',
			'_rse_source_article'    => 'string',
			'_rse_planning_notes'    => 'string',
			'_rse_article_review'    => 'string',
			'_rse_generation_status' => 'string',
			'_rse_approval_status'   => 'string',
			'_rse_brand_preset'      => 'string',
			'_rse_last_render_hash'  => 'string',
			'_rse_provider_usage'    => 'string',
			'_rse_noindex'           => 'boolean',
		);

		foreach ( $meta_keys as $key => $type ) {
			register_post_meta(
				RSE_POST_TYPE,
				$key,
				array(
					'type'              => $type,
					'single'            => true,
					'show_in_rest'      => false,
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return Capabilities::can_edit_story( $post_id );
					},
					'sanitize_callback' => array( $this, 'sanitize_meta' ),
				)
			);
		}
	}

	private function capabilities() {
		$capability = Capabilities::required_capability( 'stories' );

		return array(
			'edit_post'              => 'edit_rse_story',
			'read_post'              => 'read_rse_story',
			'delete_post'            => 'delete_rse_story',
			'edit_posts'             => $capability,
			'edit_others_posts'      => $capability,
			'delete_posts'           => $capability,
			'publish_posts'          => $capability,
			'read_private_posts'     => $capability,
			'delete_private_posts'   => $capability,
			'delete_published_posts' => $capability,
			'delete_others_posts'    => $capability,
			'edit_private_posts'     => $capability,
			'edit_published_posts'   => $capability,
			'create_posts'           => $capability,
		);
	}

	public function sanitize_meta( $value, $key ) {
		if ( '_rse_noindex' === $key ) {
			return (bool) $value;
		}

		if ( '_rse_story_schema' === $key || '_rse_article_review' === $key ) {
			return is_string( $value ) ? Json::encode( Sanitizer::story_schema( $value ) ) : '';
		}

		if ( '_rse_source_article' === $key || '_rse_planning_notes' === $key ) {
			return is_string( $value ) ? Sanitizer::source_text( $value ) : '';
		}

		if ( '_rse_provider_usage' === $key ) {
			return is_string( $value ) ? sanitize_textarea_field( $value ) : '';
		}

		return is_string( $value ) ? sanitize_text_field( $value ) : '';
	}
}
