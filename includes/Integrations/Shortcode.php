<?php
/**
 * Shortcode integration.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Integrations;

use Refresh\StoryEngine\Renderer\Renderer;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Shortcode {
	/**
	 * @var Renderer
	 */
	private $renderer;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register() {
		add_shortcode( 'refresh_story', array( $this, 'render' ) );
	}

	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'      => 0,
				'theme'   => '',
				'motion'  => '',
				'class'   => '',
				'preview' => false,
			),
			(array) $atts,
			'refresh_story'
		);

		$args = Sanitizer::story_args( $atts );

		if ( $args['preview'] && ! Capabilities::can_create_story() ) {
			return '';
		}

		$story_id = isset( $atts['id'] ) && is_scalar( $atts['id'] ) && is_numeric( $atts['id'] ) ? absint( $atts['id'] ) : 0;
		return $this->renderer->render_story( $story_id, $args );
	}
}
