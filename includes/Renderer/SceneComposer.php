<?php
/**
 * Composes modules into a continuous publication-level sequence.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SceneComposer {
	/**
	 * Add scene semantics without mutating the saved story.
	 *
	 * @param array  $modules Modules ready for rendering.
	 * @param string $treatment Story treatment key.
	 * @return array
	 */
	public function compose( $modules, $treatment ) {
		$modules = is_array( $modules ) ? array_values( $modules ) : array();
		$treatment = StoryTreatments::exists( $treatment ) ? sanitize_key( $treatment ) : 'systems_explainer';
		$source_index = 0;
		$previous_role = '';
		$previous_surface = '';

		foreach ( $modules as $index => $module ) {
			$type = isset( $module['type'] ) ? sanitize_key( $module['type'] ) : '';
			$role = ! empty( $module['scene_role'] ) ? sanitize_key( $module['scene_role'] ) : $this->role_for( $type, $module );
			$energy = ! empty( $module['scene_energy'] ) ? sanitize_key( $module['scene_energy'] ) : $this->energy_for( $role, $type );
			$composition_locked = ! empty( $module['composition_locked'] );
			$media_surface_locked = ! empty( $module['asset_ids'] ) && ! empty( $module['surface_tone'] );
			$media_layout_locked = ! empty( $module['asset_ids'] ) && ! empty( $module['layout_variant'] );
			$surface = ( $composition_locked || $media_surface_locked ) && ! empty( $module['surface_tone'] ) ? sanitize_key( $module['surface_tone'] ) : $this->surface_for( $treatment, $role, $source_index );
			$variant = ( $composition_locked || $media_layout_locked ) && ! empty( $module['layout_variant'] ) ? sanitize_key( $module['layout_variant'] ) : $this->variant_for( $treatment, $type, $role, $source_index );

			if ( ! empty( $module['source_preserved'] ) ) {
				++$source_index;
			}

			$module['scene_index'] = $index + 1;
			$module['scene_role'] = $role;
			$module['scene_energy'] = $energy;
			$module['surface_tone'] = $surface;
			$module['layout_variant'] = $variant;
			$module['transition_in'] = ! empty( $module['transition_in'] ) ? sanitize_key( $module['transition_in'] ) : $this->transition_for( $index, $role, $previous_role, $surface, $previous_surface );
			$module['motion'] = $this->normalise_motion( isset( $module['motion'] ) ? $module['motion'] : array(), $role, $energy );

			$modules[ $index ] = $module;
			$previous_role = $role;
			$previous_surface = $surface;
		}

		$module_count = count( $modules );
		foreach ( $modules as $index => $module ) {
			$previous = $index > 0 ? $modules[ $index - 1 ] : array();
			$next = $index + 1 < $module_count ? $modules[ $index + 1 ] : array();
			$previous_surface = isset( $previous['surface_tone'] ) ? sanitize_key( $previous['surface_tone'] ) : '';
			$next_surface = isset( $next['surface_tone'] ) ? sanitize_key( $next['surface_tone'] ) : '';
			$current_surface = isset( $module['surface_tone'] ) ? sanitize_key( $module['surface_tone'] ) : '';
			$transition_in = isset( $module['transition_in'] ) ? sanitize_key( $module['transition_in'] ) : '';
			$transition_out = isset( $next['transition_in'] ) ? sanitize_key( $next['transition_in'] ) : 'none';

			$module['previous_scene_role'] = isset( $previous['scene_role'] ) ? sanitize_key( $previous['scene_role'] ) : '';
			$module['next_scene_role'] = isset( $next['scene_role'] ) ? sanitize_key( $next['scene_role'] ) : '';
			$module['previous_surface_tone'] = $previous_surface;
			$module['next_surface_tone'] = $next_surface;
			$module['transition_out'] = $transition_out;
			$module['joins_previous'] = $index > 0 && $current_surface === $previous_surface && in_array( $transition_in, array( 'continue', 'flow' ), true );
			$module['joins_next'] = ! empty( $next ) && $current_surface === $next_surface && in_array( $transition_out, array( 'continue', 'flow' ), true );
			$module['closing_reading'] = 'cinematic_visual_essay' === $treatment
				&& ! empty( $module['source_preserved'] )
				&& isset( $next['scene_role'] )
				&& 'action' === sanitize_key( $next['scene_role'] );
			$modules[ $index ] = $module;
		}

		return $modules;
	}

	private function role_for( $type, $module ) {
		if ( ! empty( $module['source_preserved'] ) ) {
			return 'reading';
		}

		$roles = array(
			'editorial_hero'      => 'opener',
			'standfirst'          => 'orientation',
			'chapter_marker'      => 'transition',
			'pull_quote'          => 'emphasis',
			'image_quote_overlay' => 'immersion',
			'full_bleed_image'    => 'immersion',
			'image_text_split'    => 'explain',
			'sticky_steps'        => 'guided-model',
			'horizontal_scrolly' => 'guided-model',
			'scrollpoints'        => 'guided-model',
			'timeline'            => 'guided-model',
			'comparison_split'    => 'contrast',
			'framework_cards'     => 'framework',
			'evidence_band'       => 'evidence',
			'data_visual'        => 'evidence',
			'diagram_model'       => 'model',
			'callout_overlay'     => 'explain',
			'motion_layer'        => 'immersion',
			'video_interlude'     => 'immersion',
			'video_background'    => 'immersion',
			'stock_image_panel'   => 'visual-pause',
			'generated_image_panel' => 'visual-pause',
			'editorial_gallery'   => 'visual-sequence',
			'key_takeaway'        => 'resolution',
			'cta_band'            => 'action',
		);

		return isset( $roles[ $type ] ) ? $roles[ $type ] : 'reading';
	}

	private function energy_for( $role, $type ) {
		if ( in_array( $role, array( 'opener', 'immersion', 'guided-model', 'model', 'resolution' ), true ) ) {
			return 'signature';
		}
		if ( in_array( $type, array( 'comparison_split', 'framework_cards', 'evidence_band', 'data_visual', 'editorial_gallery' ), true ) ) {
			return 'medium';
		}

		return 'quiet';
	}

	private function surface_for( $treatment, $role, $source_index ) {
		if ( in_array( $role, array( 'opener', 'immersion', 'emphasis', 'action' ), true ) ) {
			return 'dark';
		}
		if ( 'systems_explainer' === $treatment && in_array( $role, array( 'guided-model', 'model', 'framework' ), true ) ) {
			return 'canvas';
		}
		if ( 'cinematic_visual_essay' === $treatment && in_array( $role, array( 'transition', 'visual-pause', 'visual-sequence' ), true ) ) {
			return 'dark';
		}
		if ( 'editorial_archive' === $treatment && in_array( $role, array( 'visual-pause', 'visual-sequence', 'evidence' ), true ) ) {
			return 'soft';
		}
		if ( 'reading' === $role ) {
			return 0 === $source_index % 2 ? 'paper' : 'soft';
		}

		return 'paper';
	}

	private function variant_for( $treatment, $type, $role, $source_index ) {
		if ( 'reading' === $role ) {
			return 0 === $source_index % 2 ? 'reading-offset' : 'reading-wide';
		}

		$variants = array(
			'editorial_hero'      => 'publication-cover',
			'standfirst'          => 'manifesto',
			'pull_quote'          => 'statement',
			'image_quote_overlay' => 'cinematic-quote',
			'full_bleed_image'    => 'visual-chapter',
			'image_text_split'    => 'editorial-split',
			'sticky_steps'        => 'guided-ladder',
			'horizontal_scrolly' => 'paced-sequence',
			'scrollpoints'        => 'vertical-narrative',
			'timeline'            => 'chronology',
			'comparison_split'    => 'decisive-contrast',
			'framework_cards'     => 'connected-framework',
			'evidence_band'       => 'proof-ribbon',
			'data_visual'        => 'editorial-data',
			'diagram_model'       => 'system-map',
			'callout_overlay'     => 'annotated-scene',
			'key_takeaway'        => 'closing-thesis',
			'cta_band'            => 'editorial-action',
		);

		$variant = isset( $variants[ $type ] ) ? $variants[ $type ] : str_replace( '_', '-', $role );
		return $variant . '--' . str_replace( '_', '-', $treatment );
	}

	private function transition_for( $index, $role, $previous_role, $surface, $previous_surface ) {
		if ( 0 === $index ) {
			return 'none';
		}
		if ( 'transition' === $role ) {
			return 'chapter';
		}
		if ( $surface !== $previous_surface && in_array( $role, array( 'immersion', 'emphasis', 'model', 'resolution', 'action' ), true ) ) {
			return 'contrast';
		}
		if ( $role === $previous_role ) {
			return 'continue';
		}

		return 'flow';
	}

	private function normalise_motion( $motion, $role, $energy ) {
		$motion = is_array( $motion ) ? $motion : array();
		if ( empty( $motion['preset'] ) ) {
			$motion['preset'] = in_array( $role, array( 'immersion', 'visual-pause' ), true ) ? 'slow_zoom' : ( 'guided-model' === $role ? 'fade_up_stagger' : 'fade_up' );
		}
		if ( empty( $motion['intensity'] ) ) {
			$motion['intensity'] = 'signature' === $energy ? 'medium' : 'low';
		}

		return $motion;
	}
}
