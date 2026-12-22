<?php
/**
 * Publication-level art direction presets.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryTreatments {
	/**
	 * @return array
	 */
	public static function all() {
		return array(
			'systems_explainer'      => array(
				'label'             => __( 'Systems explainer', 'refresh-storyengine' ),
				'description'       => __( 'A precise visual argument for frameworks, processes, decisions, and evidence.', 'refresh-storyengine' ),
				'visual_language'   => __( 'One continuous signal line, calm technical diagrams, numbered chapters, and restrained documentary imagery.', 'refresh-storyengine' ),
				'image_direction'   => __( 'Use real environments and purposeful process details. Generate only diagrams that cannot be photographed.', 'refresh-storyengine' ),
				'typography'        => __( 'Editorial display headings with highly legible body copy and compact technical labels.', 'refresh-storyengine' ),
				'motion_grammar'    => __( 'Progressive reveals, line drawing, active steps, and quiet depth. No ornamental motion.', 'refresh-storyengine' ),
				'transition_style'  => 'signal-line',
				'density'           => 'measured',
			),
			'editorial_archive'      => array(
				'label'             => __( 'Editorial archive', 'refresh-storyengine' ),
				'description'       => __( 'A cultured long-read for history, research, place, people, and primary-source material.', 'refresh-storyengine' ),
				'visual_language'   => __( 'Generous margins, archival captions, tactile image crops, chapter folios, and occasional full-bleed plates.', 'refresh-storyengine' ),
				'image_direction'   => __( 'Prefer authored, documentary, archival, and object photography with clear provenance.', 'refresh-storyengine' ),
				'typography'        => __( 'Expressive editorial display type, quiet sans-serif reading text, and visible captions.', 'refresh-storyengine' ),
				'motion_grammar'    => __( 'Slow fades, image drift, chapter dissolves, and restrained caption reveals.', 'refresh-storyengine' ),
				'transition_style'  => 'folio',
				'density'           => 'spacious',
			),
			'cinematic_visual_essay' => array(
				'label'             => __( 'Cinematic visual essay', 'refresh-storyengine' ),
				'description'       => __( 'An image-led narrative for places, people, culture, campaigns, and emotional transformation.', 'refresh-storyengine' ),
				'visual_language'   => __( 'Large visual chapters, short copy passages, tonal overlays, and recurring image rhythms.', 'refresh-storyengine' ),
				'image_direction'   => __( 'Use a coherent photographic world with consistent light, crop, palette, and point of view.', 'refresh-storyengine' ),
				'typography'        => __( 'Large declarative headings, concise reading passages, and captions integrated with imagery.', 'refresh-storyengine' ),
				'motion_grammar'    => __( 'Cross-fades, cinematic scale changes, layered captions, and paced full-bleed transitions.', 'refresh-storyengine' ),
				'transition_style'  => 'cinematic',
				'density'           => 'immersive',
			),
		);
	}

	public static function exists( $key ) {
		return is_scalar( $key ) && array_key_exists( sanitize_key( (string) $key ), self::all() );
	}

	public static function get( $key ) {
		$key = is_scalar( $key ) ? sanitize_key( (string) $key ) : '';
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : $all['systems_explainer'];
	}

	/**
	 * Choose a useful treatment for legacy plans and incomplete model output.
	 *
	 * @param array $schema Story schema.
	 * @return string
	 */
	public static function infer( $schema ) {
		$modules = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
		$systems = 0;
		$visuals = 0;
		$archive = 0;

		foreach ( $modules as $module ) {
			if ( ! is_array( $module ) ) {
				continue;
			}
			$type = isset( $module['type'] ) && is_scalar( $module['type'] ) ? sanitize_key( (string) $module['type'] ) : '';
			if ( in_array( $type, array( 'sticky_steps', 'horizontal_scrolly', 'scrollpoints', 'timeline', 'comparison_split', 'framework_cards', 'evidence_band', 'data_visual', 'diagram_model', 'callout_overlay' ), true ) ) {
				++$systems;
			}
			if ( in_array( $type, array( 'editorial_hero', 'full_bleed_image', 'image_quote_overlay', 'generated_image_panel', 'video_interlude', 'video_background', 'editorial_gallery', 'motion_layer' ), true ) ) {
				++$visuals;
			}
			if ( in_array( $type, array( 'editorial_text', 'chapter_marker', 'stock_image_panel' ), true ) ) {
				++$archive;
			}
		}

		if ( $visuals >= 3 && $visuals > $systems ) {
			return 'cinematic_visual_essay';
		}
		if ( $systems >= 2 ) {
			return 'systems_explainer';
		}

		return $archive >= 3 ? 'editorial_archive' : 'systems_explainer';
	}

	/**
	 * Normalise the saved art direction and fill its publication-wide brief.
	 *
	 * @param array $art_direction Saved art direction.
	 * @param array $schema Story schema.
	 * @return array
	 */
	public static function normalise( $art_direction, $schema = array() ) {
		$art_direction = is_array( $art_direction ) ? $art_direction : array();
		$key = isset( $art_direction['treatment'] ) && self::exists( $art_direction['treatment'] )
			? sanitize_key( (string) $art_direction['treatment'] )
			: self::infer( $schema );
		$preset = self::get( $key );
		$art_direction['treatment'] = $key;
		foreach ( array( 'visual_language', 'image_direction', 'typography', 'motion_grammar', 'transition_style', 'density' ) as $field ) {
			if ( isset( $art_direction[ $field ] ) && ! is_scalar( $art_direction[ $field ] ) ) {
				unset( $art_direction[ $field ] );
			}
		}

		return wp_parse_args(
			$art_direction,
			array(
				'treatment'       => $key,
				'visual_language' => $preset['visual_language'],
				'image_direction' => $preset['image_direction'],
				'typography'      => $preset['typography'],
				'motion_grammar'  => $preset['motion_grammar'],
				'transition_style' => $preset['transition_style'],
				'density'         => $preset['density'],
			)
		);
	}
}
