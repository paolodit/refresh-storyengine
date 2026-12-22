<?php
/**
 * Image prompt helper.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\AI;

use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ImagePromptGenerator {
	private $options;

	public function __construct( Options $options = null ) {
		$this->options = $options ? $options : new Options();
	}

	public function build_prompt( $brief, $style = array() ) {
		$style = is_array( $style ) ? $style : array();
		$brief = is_scalar( $brief ) ? (string) $brief : '';
		$theme = isset( $style['theme'] ) && is_scalar( $style['theme'] ) ? sanitize_text_field( (string) $style['theme'] ) : 'premium editorial';
		$mood  = isset( $style['mood'] ) && is_scalar( $style['mood'] ) ? sanitize_text_field( (string) $style['mood'] ) : 'confident, modern, useful';
		$art_direction = isset( $style['art_direction'] ) && is_scalar( $style['art_direction'] ) ? sanitize_text_field( (string) $style['art_direction'] ) : $this->options->get( 'visual_art_direction' );
		$exclusions = isset( $style['exclusions'] ) && is_scalar( $style['exclusions'] ) ? sanitize_text_field( (string) $style['exclusions'] ) : $this->options->get( 'generated_image_exclusions' );

		return trim(
			sprintf(
				'Create a %1$s editorial image for this story moment: %2$s. Mood: %3$s. House style: %4$s. Keep the image visually consistent with the rest of this publication. Do not add titles, labels, logos, interface chrome, or decorative copy unless the brief explicitly requires an information diagram with exact supplied labels. Exclusions: %5$s',
				$theme,
				wp_strip_all_tags( (string) $brief ),
				$mood,
				sanitize_text_field( (string) $art_direction ),
				sanitize_text_field( (string) $exclusions )
			)
		);
	}
}
