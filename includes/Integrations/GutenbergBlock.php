<?php
/**
 * Gutenberg dynamic block integration.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Integrations;

use Refresh\StoryEngine\AI\OpenAIClient;
use Refresh\StoryEngine\Media\CinematicLibrary;
use Refresh\StoryEngine\Renderer\Renderer;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GutenbergBlock {
	/**
	 * @var Renderer
	 */
	private $renderer;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register() {
		wp_register_script( 'rse-cinema', RSE_PLUGIN_URL . 'assets/js/cinema.js', array(), RSE_VERSION, true );
		add_filter( 'render_block_core/group', array( $this, 'cinema_assets' ), 10, 2 );
		wp_enqueue_block_style( 'core/group', array(
			'handle' => 'rse-edition',
			'src'    => RSE_PLUGIN_URL . 'assets/css/edition.css',
			'ver'    => RSE_VERSION,
		) );
		wp_register_style( 'rse-composer', RSE_PLUGIN_URL . 'assets/css/composer.css', array(), RSE_VERSION );
		wp_register_style( 'rse-storyengine', RSE_PLUGIN_URL . 'assets/css/storyengine.css', array(), RSE_VERSION );
		wp_register_script(
			'rse-edition',
			RSE_PLUGIN_URL . 'assets/js/edition.js',
			array( 'wp-blocks', 'wp-i18n', 'wp-escape-html' ),
			RSE_VERSION,
			true
		);
		wp_register_script(
			'rse-gutenberg-block',
			RSE_PLUGIN_URL . 'assets/js/gutenberg-block.js',
			array( 'rse-edition', 'wp-api-fetch', 'wp-data', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ),
			RSE_VERSION,
			true
		);

		register_block_type(
			'refresh/story',
			array(
				'api_version'     => version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2,
				'editor_script'   => 'rse-gutenberg-block',
				'editor_style'    => array( 'rse-composer', 'rse-storyengine' ),
				'render_callback' => array( $this, 'render' ),
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'attributes'      => array(
					'storyId'     => array(
						'type'    => 'number',
						'default' => 0,
					),
					'theme'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'motion'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'previewMode' => array(
						'type'    => 'string',
						'default' => 'desktop',
					),
					'className'   => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_data' ) );
	}

	// A story includes only core blocks after insertion. Load motion only for those
	// groups explicitly authored as films, including ones inside synced patterns.
	public function cinema_assets( $html, $block ) {
		$classes = $block['attrs']['className'] ?? '';
		if ( ! is_admin() && is_string( $classes ) && preg_match( '/(?:^|\s)rse-film(?:\s|$)/', $classes ) ) {
			$options = new Options();
			if ( $options->get( 'enable_motion' ) && 'none' !== $options->get( 'motion_intensity' ) ) {
				wp_enqueue_script( 'rse-cinema' );
			}
		}
		return $html;
	}

	public function enqueue_editor_data() {
		$options = new Options();
		wp_add_inline_script(
			'rse-gutenberg-block',
			'window.RefreshStoryEngineBlock = ' . wp_json_encode(
				array(
					'stories' => $this->story_options(),
					'canUse'  => Capabilities::can_create_story(),
					'canPlan' => Capabilities::can_create_story() && $options->get( 'enable_ai_planning' ) && ( new OpenAIClient( $options ) )->has_api_key(),
					'model'   => $options->get( 'default_text_model' ) ?: Options::DEFAULT_TEXT_MODEL,
					'css'     => add_query_arg( 'ver', RSE_VERSION, RSE_PLUGIN_URL . 'assets/css/edition.css' ),
					'cinema'  => add_query_arg( 'ver', RSE_VERSION, RSE_PLUGIN_URL . 'assets/js/cinema.js' ),
					'brand'   => $options->get( 'default_brand_name' ),
					'pictures' => Capabilities::can_import_media(),
					'settings' => Capabilities::can_manage_settings() ? admin_url( 'admin.php?page=rse-settings' ) : '',
					'stock' => array_keys( ( new CinematicLibrary() )->providers() ),
					'motion'  => $options->get( 'enable_motion' ) && 'none' !== $options->get( 'motion_intensity' ),
					'video'   => (bool) $options->get( 'enable_uploaded_video' ),
					'mobileVideo' => ! $options->get( 'disable_video_background_mobile' ),
					'create'  => admin_url( 'admin.php?page=rse-story-editor' ),
					'api'     => version_compare( get_bloginfo( 'version' ), '6.3', '>=' ) ? 3 : 2,
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	public function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$story_id   = isset( $attributes['storyId'] ) && is_scalar( $attributes['storyId'] ) && is_numeric( $attributes['storyId'] ) ? absint( $attributes['storyId'] ) : 0;
		if ( ! $story_id ) {
			return '';
		}
		$classes    = isset( $attributes['className'] ) ? $attributes['className'] : '';
		$align      = isset( $attributes['align'] ) && is_scalar( $attributes['align'] ) ? sanitize_key( (string) $attributes['align'] ) : '';
		if ( in_array( $align, array( 'wide', 'full' ), true ) ) {
			$classes .= ' align' . $align;
		}

		return $this->renderer->render_story(
			$story_id,
			Sanitizer::story_args(
				array(
					'theme'  => isset( $attributes['theme'] ) ? $attributes['theme'] : '',
					'motion' => isset( $attributes['motion'] ) ? $attributes['motion'] : '',
					'class'  => $classes,
				)
			)
		);
	}

	private function story_options() {
		if ( ! Capabilities::can_create_story() ) {
			return array(
				array(
					'label' => __( 'Select a story', 'refresh-storyengine' ),
					'value' => 0,
				),
			);
		}

		$stories = get_posts(
			array(
				'post_type'      => RSE_POST_TYPE,
				'post_status'    => array( 'draft', 'private', 'publish' ),
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);

		$options = array(
			array(
				'label' => __( 'Select a story', 'refresh-storyengine' ),
				'value' => 0,
			),
		);

		foreach ( $stories as $story ) {
			$options[] = array(
				'label'    => get_the_title( $story ) . ' · ' . get_post_status_object( $story->post_status )->label,
				'value'    => $story->ID,
				'editUrl'  => admin_url( 'admin.php?page=rse-story-editor&story_id=' . absint( $story->ID ) ),
				'mediaUrl' => admin_url( 'admin.php?page=rse-media-queue&story_id=' . absint( $story->ID ) ),
			);
		}

		return $options;
	}
}
