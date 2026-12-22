<?php
/**
 * Creates private demo posts that mount StoryEngine stories.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Publishing;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Logger;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DemoPostCreator {
	/**
	 * @var Options
	 */
	private $options;

	/**
	 * @var Logger
	 */
	private $logger;

	public function __construct( Options $options = null, Logger $logger = null ) {
		$this->options = $options ? $options : new Options();
		$this->logger  = $logger ? $logger : new Logger();
	}

	public function create_for_story( $story_id, $title_prefix = 'StoryEngine Demo - ', $reuse_existing = true ) {
		$story_id = absint( $story_id );
		$story    = get_post( $story_id );

		if ( ! $story || RSE_POST_TYPE !== $story->post_type ) {
			return new \WP_Error( 'rse_story_not_found', __( 'Story was not found.', 'refresh-storyengine' ) );
		}

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot create a demo post for this story.', 'refresh-storyengine' ) );
		}

		if ( $reuse_existing ) {
			$existing = $this->existing_post_for_story( $story_id );
			if ( $existing ) {
				return $existing;
			}
		}

		$meta = array(
			'_rse_demo_post'                         => 1,
			'_rse_demo_story_id'                     => $story_id,
			StoryMountManager::MOUNT_META           => $story_id,
			StoryMountManager::MANAGED_EXCERPT_META => StoryMountManager::excerpt_for_story( $story_id ),
		);

		if ( $this->options->get( 'add_noindex_to_demo_posts', 1 ) ) {
			$meta['_rse_noindex']                     = 1;
			$meta['_yoast_wpseo_meta-robots-noindex'] = 1;
			$meta['rank_math_robots']                 = array( 'noindex' );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'    => 'post',
				'post_status'  => 'private',
				'post_title'   => $title_prefix . get_the_title( $story ),
				'post_content' => '[refresh_story id="' . absint( $story_id ) . '"]',
				'post_excerpt' => StoryMountManager::excerpt_for_story( $story_id ),
				'post_author'  => get_current_user_id(),
				'meta_input'   => $meta,
			),
			true
		);

		if ( ! is_wp_error( $post_id ) ) {
			$this->logger->log( 'demo_post_created', array( 'story_id' => $story_id, 'post_id' => $post_id ) );
		}

		return $post_id;
	}

	public function response( $story_id, $post_id ) {
		return array(
			'story_id'           => absint( $story_id ),
			'story_edit_link'    => admin_url( 'admin.php?page=rse-story-editor&story_id=' . absint( $story_id ) ),
			'shortcode'          => '[refresh_story id="' . absint( $story_id ) . '"]',
			'post_id'            => absint( $post_id ),
			'edit_link'          => get_edit_post_link( $post_id, 'raw' ),
			'preview_link'       => get_preview_post_link( $post_id ),
			'private_post_title' => get_the_title( $post_id ),
		);
	}

	public function find_for_story( $story_id ) {
		return $this->existing_post_for_story( absint( $story_id ) );
	}

	public function find_public_mount( $story_id ) {
		return StoryMountManager::find_mount_for_story( absint( $story_id ), array( 'publish' ) );
	}

	private function existing_post_for_story( $story_id ) {
		$existing = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => array( 'draft', 'private', 'publish' ),
				'posts_per_page' => 1,
				'meta_key'       => '_rse_demo_story_id',
				'meta_value'     => absint( $story_id ),
			)
		);

		return ! empty( $existing ) ? absint( $existing[0]->ID ) : 0;
	}
}
