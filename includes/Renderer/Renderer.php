<?php
/**
 * Core story renderer.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

use Refresh\StoryEngine\AI\SchemaValidator;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Renderer {
	/**
	 * @var ModuleRenderer
	 */
	private $modules;

	/**
	 * @var Options
	 */
	private $options;

	public function __construct( ModuleRenderer $modules = null, Options $options = null ) {
		$this->modules = $modules ? $modules : new ModuleRenderer();
		$this->options = $options ? $options : new Options();
	}

	public function render_story( $story_id, $args = array() ) {
		$story_id = absint( $story_id );

		if ( ! $story_id || RSE_POST_TYPE !== get_post_type( $story_id ) ) {
			return $this->notice( __( 'StoryEngine story was not found.', 'refresh-storyengine' ) );
		}

		if ( ! Capabilities::can_view_story( $story_id ) ) {
			return '';
		}

		$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );

		if ( empty( $schema ) ) {
			return $this->notice( __( 'StoryEngine story has no schema yet.', 'refresh-storyengine' ) );
		}

		return $this->render_schema( $schema, $args, $story_id );
	}

	public function render_schema( $schema, $args = array(), $story_id = 0 ) {
		$args = Sanitizer::story_args( $args );

		$validation = SchemaValidator::validate( $schema );
		if ( empty( $validation['valid'] ) ) {
			return $this->notice( __( 'StoryEngine story schema is invalid.', 'refresh-storyengine' ) );
		}

		$this->enqueue_assets();

		$style = isset( $schema['style'] ) && is_array( $schema['style'] ) ? $schema['style'] : array();
		$theme = $args['theme'] ? $args['theme'] : ( isset( $style['theme'] ) ? sanitize_key( $style['theme'] ) : 'light' );
		$motion = $args['motion'] ? $args['motion'] : ( isset( $style['motion_intensity'] ) ? sanitize_key( $style['motion_intensity'] ) : $this->options->get( 'motion_intensity', 'medium' ) );
		$preset_key = isset( $style['brand_preset'] ) ? $style['brand_preset'] : $this->options->get( 'default_brand_preset', 'refresh_default' );
		$art_direction = StoryTreatments::normalise( isset( $schema['art_direction'] ) ? $schema['art_direction'] : array(), $schema );
		$treatment = sanitize_key( $art_direction['treatment'] );

		$classes = array(
			'rse-story',
			'rse-story--theme-' . sanitize_html_class( $theme ),
			'rse-story--motion-' . sanitize_html_class( $motion ),
			'rse-story--treatment-' . sanitize_html_class( str_replace( '_', '-', $treatment ) ),
			'rse-story--density-' . sanitize_html_class( isset( $art_direction['density'] ) ? $art_direction['density'] : 'measured' ),
		);

		if ( $args['class'] ) {
			$classes[] = $args['class'];
		}

		$modules_html = '';
		$render_modules = $this->prepare_modules_for_render( $schema['modules'] );
		$render_modules = ( new SceneComposer() )->compose( $render_modules, $treatment );
		foreach ( $render_modules as $index => $module ) {
			$modules_html .= $this->modules->render( $module, $schema, $index );
		}

		return sprintf(
			'<article class="%1$s" data-rse-story="%2$d" data-rse-motion="%3$s" data-rse-treatment="%4$s" style="%5$s">%6$s</article>',
			esc_attr( implode( ' ', array_filter( $classes ) ) ),
			absint( $story_id ),
			esc_attr( $this->options->get( 'enable_motion', 1 ) ? $motion : 'none' ),
			esc_attr( $treatment ),
			esc_attr( $this->style_vars( $style, $preset_key ) ),
			$modules_html
		);
	}

	/**
	 * Apply a final editorial composition pass without mutating the saved story.
	 * Older plans benefit from the same limits without hiding their source.
	 */
	private function prepare_modules_for_render( $modules ) {
		$modules = is_array( $modules ) ? array_values( $modules ) : array();
		$modules = $this->limit_feature_modules_for_render( $modules, 8 );
		$prepared = array();
		$source_index = 0;
		foreach ( $modules as $module ) {
			$type = isset( $module['type'] ) ? sanitize_key( $module['type'] ) : '';
			if ( ! isset( $module['surface_tone'] ) ) {
				if ( 'editorial_hero' === $type || in_array( $type, array( 'pull_quote', 'image_quote_overlay', 'evidence_band', 'video_background' ), true ) ) {
					$module['surface_tone'] = 'dark';
				} elseif ( 'standfirst' === $type ) {
					$module['surface_tone'] = 'paper';
				} elseif ( ! empty( $module['source_preserved'] ) ) {
					$module['surface_tone'] = 0 === $source_index % 2 ? 'paper' : 'soft';
					++$source_index;
				} elseif ( in_array( $type, array( 'sticky_steps', 'diagram_model', 'data_visual' ), true ) ) {
					$module['surface_tone'] = 'canvas';
				} else {
					$module['surface_tone'] = 'paper';
				}
			}

			$prepared[] = $module;
		}

		return $prepared;
	}

	/**
	 * A reference to a paragraph is not a copy of it. Limit generated features
	 * independently and always keep the authored sections, including citations.
	 */
	private function limit_feature_modules_for_render( $modules, $limit ) {
		$limit = max( 1, absint( $limit ) );
		$candidates = array();
		$horizontal_seen = false;
		foreach ( $modules as $index => $module ) {
			if ( ! is_array( $module ) || ! empty( $module['source_preserved'] ) || ! empty( $module['disabled'] ) || 'rejected' === ( isset( $module['approval_status'] ) ? $module['approval_status'] : '' ) ) {
				continue;
			}
			$type = isset( $module['type'] ) ? sanitize_key( $module['type'] ) : '';
			$presentation = isset( $module['presentation'] ) ? sanitize_key( $module['presentation'] ) : '';
			if ( in_array( $type, array( 'editorial_hero', 'standfirst', 'editorial_text', 'cta_band' ), true ) ) {
				continue;
			}
			if ( 'immersive-definition' === $presentation || 'immersive_definition' === $presentation ) {
				continue;
			}
			if ( 'horizontal_scrolly' === $type ) {
				if ( $horizontal_seen ) {
					continue;
				}
				$horizontal_seen = true;
			}
			$candidates[] = array( 'index' => $index, 'type' => $type );
		}

		if ( count( $candidates ) <= $limit ) {
			return $modules;
		}

		$selected = array_slice( $candidates, 0, $limit );
		$proof_types = array( 'evidence_band', 'data_visual', 'diagram_model' );
		$has_proof = false;
		foreach ( $selected as $entry ) {
			if ( in_array( $entry['type'], $proof_types, true ) ) {
				$has_proof = true;
				break;
			}
		}
		if ( ! $has_proof ) {
			foreach ( array_slice( $candidates, $limit ) as $entry ) {
				if ( in_array( $entry['type'], $proof_types, true ) ) {
					$selected[ count( $selected ) - 1 ] = $entry;
					break;
				}
			}
		}

		$allowed = array();
		foreach ( $selected as $entry ) {
			$allowed[ $entry['index'] ] = true;
		}
		$candidate_indexes = array();
		foreach ( $candidates as $entry ) {
			$candidate_indexes[ $entry['index'] ] = true;
		}

		foreach ( $modules as $index => $module ) {
			if ( isset( $candidate_indexes[ $index ] ) && ! isset( $allowed[ $index ] ) ) {
				unset( $modules[ $index ] );
			}
		}

		return array_values( $modules );
	}

	public function enqueue_assets() {
		if ( ! wp_style_is( 'rse-storyengine', 'registered' ) ) {
			wp_register_style( 'rse-storyengine', RSE_PLUGIN_URL . 'assets/css/storyengine.css', array(), RSE_VERSION );
		}

		if ( ! wp_script_is( 'rse-storyengine', 'registered' ) ) {
			wp_register_script( 'rse-storyengine', RSE_PLUGIN_URL . 'assets/js/storyengine.js', array(), RSE_VERSION, true );
		}

		wp_enqueue_style( 'rse-storyengine' );
		wp_enqueue_script( 'rse-storyengine' );
	}

	private function notice( $message ) {
		if ( Capabilities::can_create_story() ) {
			return '<div class="rse-story rse-story--notice"><p>' . esc_html( $message ) . '</p></div>';
		}

		return '';
	}

	private function style_vars( $style, $preset_key ) {
		$preset = BrandPresets::get( $preset_key );
		$font_stack    = ! empty( $style['font_stack'] ) && is_string( $style['font_stack'] ) ? $style['font_stack'] : $this->options->get( 'font_stack', 'system-ui, sans-serif' );
		$display_stack = ! empty( $style['display_font_stack'] ) && is_string( $style['display_font_stack'] ) ? $style['display_font_stack'] : $this->options->get( 'display_font_stack', $font_stack );
		$body_stack    = ! empty( $style['body_font_stack'] ) && is_string( $style['body_font_stack'] ) ? $style['body_font_stack'] : $this->options->get( 'body_font_stack', $font_stack );

		$vars = array(
			'--rse-accent'        => isset( $style['accent_colour'] ) ? $style['accent_colour'] : $this->options->get( 'default_accent_colour', $preset['accent'] ),
			'--rse-secondary'     => isset( $style['secondary_colour'] ) ? $style['secondary_colour'] : $this->options->get( 'default_secondary_colour', $preset['secondary'] ),
			'--rse-bg'            => isset( $style['background_colour'] ) ? $style['background_colour'] : $this->options->get( 'default_background_colour', $preset['bg'] ),
			'--rse-surface'       => isset( $style['surface_colour'] ) ? $style['surface_colour'] : $this->options->get( 'default_surface_colour', $preset['surface'] ),
			'--rse-text'          => isset( $style['text_colour'] ) ? $style['text_colour'] : $this->options->get( 'default_text_colour', $preset['text'] ),
			'--rse-muted'         => isset( $style['muted_colour'] ) ? $style['muted_colour'] : $this->options->get( 'default_muted_colour', $preset['muted'] ),
			'--rse-gold'          => isset( $style['highlight_colour'] ) ? $style['highlight_colour'] : $this->options->get( 'default_highlight_colour', '#b98524' ),
			'--rse-gradient-start' => isset( $style['gradient_start_colour'] ) ? $style['gradient_start_colour'] : $this->options->get( 'default_gradient_start_colour', $this->options->get( 'default_accent_colour', $preset['accent'] ) ),
			'--rse-gradient-end'   => isset( $style['gradient_end_colour'] ) ? $style['gradient_end_colour'] : $this->options->get( 'default_gradient_end_colour', $this->options->get( 'default_secondary_colour', $preset['secondary'] ) ),
			'--rse-radius'        => isset( $style['border_radius'] ) ? $style['border_radius'] : $this->options->get( 'border_radius', $preset['radius'] ),
			'--rse-content-width' => isset( $style['max_content_width'] ) ? $style['max_content_width'] : $this->options->get( 'max_text_width', '760px' ),
			'--rse-wide-width'    => isset( $style['max_story_width'] ) ? $style['max_story_width'] : $this->options->get( 'max_story_width', '1180px' ),
			'--rse-font-stack'    => $font_stack,
			'--rse-font-display'  => $display_stack,
			'--rse-font-body'     => $body_stack,
			'--rse-font-ui'       => $body_stack,
		);

		$output = array();
		foreach ( $vars as $key => $value ) {
			$sanitized = $this->sanitize_css_var( $key, $value );
			if ( '' !== $sanitized ) {
				$output[] = $key . ':' . $sanitized;
			}
		}

		return implode( ';', $output );
	}

	private function sanitize_css_var( $key, $value ) {
		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '/colour|accent|secondary|bg|surface|text|muted|gold|gradient/i', $key ) ) {
			$hex = sanitize_hex_color( $value );
			return $hex ? strtolower( $hex ) : '';
		}

		if ( preg_match( '/radius|width/i', $key ) ) {
			return preg_match( '/^\d+(?:\.\d+)?(?:px|rem|em|%|vw|vh)$/', $value ) ? $value : '';
		}

		if ( false !== strpos( $key, 'font' ) ) {
			$value = preg_replace( '/[^A-Za-z0-9\\s,\\-_"\\\']/', '', $value );
			$value = trim( preg_replace( '/\\s+/', ' ', $value ) );
			return $value ? $value : '';
		}

		return sanitize_key( $value );
	}
}
