<?php
/**
 * Seeds safe fixture stories for setup and QA.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Publishing;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Support\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FixtureStorySeeder {
	/**
	 * @var Logger
	 */
	private $logger;

	public function __construct( Logger $logger = null ) {
		$this->logger = $logger ? $logger : new Logger();
	}

	public function seed( $schema, $meta_key ) {
		if ( ! Capabilities::can_create_story() ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot create StoryEngine fixtures.', 'refresh-storyengine' ) );
		}

		if ( ! is_array( $schema ) || empty( $schema['meta']['title'] ) || empty( $schema['version'] ) ) {
			return new \WP_Error( 'rse_invalid_fixture_schema', __( 'Fixture schema is incomplete.', 'refresh-storyengine' ) );
		}

		$existing = get_posts(
			array(
				'post_type'      => RSE_POST_TYPE,
				'post_status'    => array( 'draft', 'private', 'publish' ),
				'posts_per_page' => 1,
				'meta_key'       => $meta_key,
				'meta_value'     => '1',
			)
		);

		if ( ! empty( $existing ) ) {
			return absint( $existing[0]->ID );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => RSE_POST_TYPE,
				'post_status' => 'draft',
				'post_title'  => sanitize_text_field( $schema['meta']['title'] ),
				'post_author' => get_current_user_id(),
				'meta_input'  => array(
					'_rse_story_schema'      => wp_slash( Json::encode( $schema ) ),
					'_rse_story_version'     => sanitize_text_field( $schema['version'] ),
					'_rse_generation_status' => 'demo',
					'_rse_approval_status'   => 'draft',
					'_rse_brand_preset'      => isset( $schema['style']['brand_preset'] ) ? sanitize_key( $schema['style']['brand_preset'] ) : '',
					'_rse_noindex'           => 1,
					$meta_key                => 1,
				),
			),
			true
		);

		if ( ! is_wp_error( $post_id ) ) {
			$this->logger->log( 'fixture_story_seeded', array( 'story_id' => $post_id, 'fixture' => $meta_key ) );
		}

		return $post_id;
	}
}
