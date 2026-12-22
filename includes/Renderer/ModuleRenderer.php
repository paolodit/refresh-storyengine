<?php
/**
 * Module rendering.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

use Refresh\StoryEngine\Security\Sanitizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ModuleRenderer {
	/**
	 * @var AssetRenderer
	 */
	private $assets;

	/**
	 * @var MotionRenderer
	 */
	private $motion;

	public function __construct( AssetRenderer $assets = null, MotionRenderer $motion = null ) {
		$this->assets = $assets ? $assets : new AssetRenderer();
		$this->motion = $motion ? $motion : new MotionRenderer();
	}

	public function render( $module, $schema, $index = 0 ) {
		if ( ! is_array( $module ) || empty( $module['type'] ) ) {
			return '';
		}

		if ( ! empty( $module['disabled'] ) || ( isset( $module['approval_status'] ) && 'rejected' === $module['approval_status'] ) ) {
			return '';
		}

		$type = sanitize_key( $module['type'] );
		$method = 'render_' . $type;

		if ( method_exists( $this, $method ) ) {
			return $this->$method( $module, $schema, $index );
		}

		return $this->render_generic( $module, $schema, $index );
	}

	private function section( $module, $type, $content, $extra_class = '' ) {
		if ( '' === trim( $content ) ) {
			return '';
		}

		$classes = array_filter(
			array(
				'rse-module',
				'rse-module--' . str_replace( '_', '-', sanitize_key( $type ) ),
				! empty( $module['surface_tone'] ) ? 'rse-surface--' . sanitize_html_class( $module['surface_tone'] ) : '',
				! empty( $module['layout_variant'] ) ? 'rse-layout--' . sanitize_html_class( $module['layout_variant'] ) : '',
				! empty( $module['presentation'] ) ? 'rse-presentation--' . sanitize_html_class( $module['presentation'] ) : '',
				! empty( $module['scene_role'] ) ? 'rse-scene--' . sanitize_html_class( $module['scene_role'] ) : '',
				! empty( $module['scene_energy'] ) ? 'rse-scene-energy--' . sanitize_html_class( $module['scene_energy'] ) : '',
				! empty( $module['transition_in'] ) ? 'rse-transition--' . sanitize_html_class( $module['transition_in'] ) : '',
				! empty( $module['joins_previous'] ) ? 'rse-joins-previous' : '',
				! empty( $module['joins_next'] ) ? 'rse-joins-next' : '',
				! empty( $module['closing_reading'] ) ? 'rse-module--closing-reading' : '',
				! empty( $module['previous_scene_role'] ) ? 'rse-after--' . sanitize_html_class( $module['previous_scene_role'] ) : '',
				! empty( $module['next_scene_role'] ) ? 'rse-before--' . sanitize_html_class( $module['next_scene_role'] ) : '',
				$extra_class,
			)
		);
		$scene_attrs = sprintf(
			' data-rse-scene="%1$d" data-rse-scene-role="%2$s" data-rse-transition="%3$s" data-rse-previous-role="%4$s" data-rse-next-role="%5$s" data-rse-transition-out="%6$s"',
			isset( $module['scene_index'] ) ? absint( $module['scene_index'] ) : 0,
			esc_attr( isset( $module['scene_role'] ) ? sanitize_key( $module['scene_role'] ) : '' ),
			esc_attr( isset( $module['transition_in'] ) ? sanitize_key( $module['transition_in'] ) : '' ),
			esc_attr( isset( $module['previous_scene_role'] ) ? sanitize_key( $module['previous_scene_role'] ) : '' ),
			esc_attr( isset( $module['next_scene_role'] ) ? sanitize_key( $module['next_scene_role'] ) : '' ),
			esc_attr( isset( $module['transition_out'] ) ? sanitize_key( $module['transition_out'] ) : '' )
		);

		return sprintf(
			'<section id="%1$s" class="%2$s"%3$s>%4$s</section>',
			esc_attr( isset( $module['id'] ) ? $module['id'] : wp_unique_id( 'rse-module-' ) ),
			esc_attr( implode( ' ', $classes ) ),
			$this->motion->attrs( $module ) . $scene_attrs,
			$content
		);
	}

	private function render_editorial_hero( $module, $schema ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-hero__media' ) : '';
		$hero_class = $asset ? 'rse-hero rse-hero--has-media' : 'rse-hero rse-hero--typographic';

		$content = sprintf(
			'<div class="%1$s">%2$s<div class="rse-hero__content">%3$s%4$s%5$s</div></div>',
			esc_attr( $hero_class ),
			$media,
			$this->field( $module, 'eyebrow', 'p', 'rse-eyebrow' ),
			$this->field( $module, 'title', 'h1', 'rse-hero__title' ),
			$this->field( $module, 'subtitle', 'p', 'rse-hero__subtitle' )
		);

		return $this->section( $module, 'editorial_hero', $content );
	}

	private function render_standfirst( $module ) {
		$content = $this->field( $module, 'body', 'p', 'rse-standfirst rse-reveal-text' );
		if ( ! empty( $module['author_note'] ) ) {
			$content .= '<aside class="rse-author-note rse-author-note--intro"><span class="rse-author-note__label">' . esc_html__( 'Author note', 'refresh-storyengine' ) . '</span><p>' . Sanitizer::story_html( $module['author_note'] ) . '</p></aside>';
		}
		return $this->section( $module, 'standfirst', $content, ! empty( $module['author_note'] ) ? 'rse-module--standfirst-has-author' : '' );
	}

	private function render_editorial_text( $module, $schema = array(), $index = 0 ) {
		if ( ! empty( $module['source_preserved'] ) ) {
			$section_number = isset( $module['source_section_number'] ) ? absint( $module['source_section_number'] ) : max( 1, absint( $index ) );
			$heading_module = $module;
			$heading_text = isset( $heading_module['heading'] ) ? (string) $heading_module['heading'] : '';
			// The source spine owns the visible ordinal. Strip author-supplied section
			// numbers from the heading so readers never see conflicting sequences.
			$heading_text = preg_replace( '/^\s*(?:section\s+)?\d{1,3}[\.)]\s*/i', '', $heading_text );
			$is_reference_section = 1 === preg_match( '/^\s*(?:sources?|references?|bibliography)(?:\s|$)/i', $heading_text );
			$heading_parts = $this->display_heading_parts( $heading_text );
			$heading_module['heading'] = $heading_parts['heading'];
			$heading_continuation = $heading_parts['remainder'] ? '<p class="rse-source-section__lead">' . esc_html( $heading_parts['remainder'] ) . '</p>' : '';
			$asset = $this->assets->first_for_module( $module, $schema );
			$media = $this->render_asset( $asset, 'rse-source-section__media' );
			$has_media = '' !== $media;
			$layout_variant = isset( $module['layout_variant'] ) ? sanitize_key( (string) $module['layout_variant'] ) : '';
			$inline_media = $media && in_array( $layout_variant, array( 'media-break-wide', 'media_break_wide', 'media-break-split', 'media_break_split', 'definition-break-dark', 'definition_break_dark' ), true );
			$body = $this->body( $module, 'rse-prose rse-source-section__body' );
			if ( $inline_media ) {
				$body = in_array( $layout_variant, array( 'definition-break-dark', 'definition_break_dark' ), true ) ? $this->insert_source_definition_media( $body, $media ) : $this->insert_source_media_break( $body, $media );
				$media = '';
			}
			$content = '<div class="rse-container rse-container--wide"><div class="rse-source-section"><header class="rse-source-section__header"><span class="rse-source-section__number">' . esc_html( sprintf( '%02d', $section_number ) ) . '</span>' . $this->heading( $heading_module ) . '</header><div class="rse-source-section__main">' . $media . $heading_continuation . $body . '</div></div></div>';
			return $this->section( $module, 'editorial_text', $content, 'rse-module--source-spine' . ( $is_reference_section ? ' rse-module--source-references' : '' ) . ( $has_media ? ' rse-module--source-has-media' : '' ) . ( ! empty( $module['source_heading_only'] ) ? ' rse-module--source-heading-only' : '' ) );
		}

		$content = $this->heading( $module ) . $this->body( $module, 'rse-prose' );
		return $this->section( $module, 'editorial_text', '<div class="rse-container rse-container--text">' . $content . '</div>' );
	}

	private function render_chapter_marker( $module ) {
		$content = '<div class="rse-chapter">' . $this->field( $module, 'eyebrow', 'p', 'rse-eyebrow' ) . $this->heading( $module, 'h2' ) . $this->body( $module, 'rse-chapter__body' ) . '</div>';
		return $this->section( $module, 'chapter_marker', $content );
	}

	private function render_pull_quote( $module, $schema = array() ) {
		$quote = isset( $module['quote'] ) ? $module['quote'] : ( isset( $module['body'] ) ? $module['body'] : '' );
		$source = isset( $module['source'] ) ? $module['source'] : '';
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $this->render_asset( $asset, 'rse-pullquote__media', true );
		$is_video = $media && isset( $asset['type'] ) && 'video' === sanitize_key( $asset['type'] );
		$statement = $source
			? '<blockquote class="rse-pullquote"><p>' . Sanitizer::story_html( $quote ) . '</p><cite>' . esc_html( $source ) . '</cite></blockquote>'
			: '<aside class="rse-pullquote rse-pullquote--statement"><p>' . Sanitizer::story_html( $quote ) . '</p></aside>';
		$content = '<div class="rse-pullquote-wrap' . ( $media ? ' rse-pullquote-wrap--has-media' : '' ) . ( $is_video ? ' rse-pullquote-wrap--has-video' : '' ) . '">' . $media . $statement . '</div>';
		return $this->section( $module, 'pull_quote', $content );
	}

	private function render_image_quote_overlay( $module, $schema ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-overlay__media' ) : '';
		$quote = isset( $module['quote'] ) ? $module['quote'] : ( isset( $module['body'] ) ? $module['body'] : '' );
		$position = isset( $module['quote_position'] ) ? sanitize_key( $module['quote_position'] ) : 'left';
		if ( ! in_array( $position, array( 'left', 'center', 'right' ), true ) ) {
			$position = 'left';
		}
		$content = sprintf(
			'<div class="rse-overlay rse-overlay--%4$s">%1$s<div class="rse-overlay__content">%2$s%3$s</div></div>',
			$media,
			$this->field( $module, 'eyebrow', 'p', 'rse-eyebrow' ),
			$quote ? '<blockquote>' . Sanitizer::story_html( $quote ) . '</blockquote>' : '',
			esc_attr( $position )
		);
		return $this->section( $module, 'image_quote_overlay', $content );
	}

	private function render_full_bleed_image( $module, $schema ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-fullbleed__media' ) : '';
		$note = $this->heading( $module ) . $this->body( $module, 'rse-fullbleed__body' );

		if ( ! empty( $module['caption'] ) ) {
			$note .= '<p class="rse-fullbleed__caption">' . Sanitizer::story_html( $module['caption'] ) . '</p>';
		}

		$content = $note ? '<div class="rse-fullbleed">' . $media . '<div class="rse-fullbleed__note">' . $note . '</div></div>' : $media;

		return $this->section( $module, 'full_bleed_image', $content );
	}

	private function render_image_text_split( $module, $schema ) {
		return $this->render_media_text_panel( $module, $schema, 'image_text_split' );
	}

	private function render_media_text_panel( $module, $schema, $type ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-split__media' ) : '';
		$text = '<div class="rse-split__copy">' . $this->heading( $module ) . $this->body( $module, 'rse-prose' ) . '</div>';
		return $this->section( $module, $type, '<div class="rse-split">' . $media . $text . '</div>' );
	}

	private function render_sticky_steps( $module, $schema ) {
		$steps = isset( $module['steps'] ) && is_array( $module['steps'] ) ? $module['steps'] : array();
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $this->render_asset( $asset, 'rse-sticky__backdrop', true );
		$is_video = $media && isset( $asset['type'] ) && 'video' === sanitize_key( $asset['type'] );
		$content = '<div class="rse-sticky' . ( $media ? ' rse-sticky--has-backdrop' : '' ) . ( $is_video ? ' rse-sticky--has-video' : '' ) . '">' . $media . '<div class="rse-sticky__intro">' . $this->heading( $module ) . $this->body( $module, 'rse-prose' ) . '</div><div class="rse-sticky__steps">';
		foreach ( $steps as $step ) {
			$content .= '<article class="rse-step">' . $this->item_title_body( $step ) . '</article>';
		}
		$content .= '</div></div>';
		return $this->section( $module, 'sticky_steps', $content, $media ? 'rse-module--has-backdrop' : '' );
	}

	private function render_horizontal_scrolly( $module, $schema ) {
		$panels = isset( $module['panels'] ) && is_array( $module['panels'] ) ? $module['panels'] : array();
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-feature-visual rse-feature-visual--photo rse-hscroll__visual' ) : '';
		$content = '<div class="rse-container rse-container--wide">' . $this->heading( $module ) . $this->body( $module, 'rse-prose rse-feature-intro' ) . $media . '</div><div class="rse-hscroll" data-rse-horizontal-scrolly><div class="rse-hscroll__track">';
		foreach ( $panels as $panel ) {
			$content .= '<article class="rse-hscroll__panel">' . $this->item_title_body( $panel ) . '</article>';
		}
		$content .= '</div></div>';
		return $this->section( $module, 'horizontal_scrolly', $content );
	}

	private function render_scrollpoints( $module ) {
		$points = isset( $module['points'] ) && is_array( $module['points'] ) ? $module['points'] : array();
		$content = '<div class="rse-scrollpoints">' . $this->heading( $module );
		foreach ( $points as $point ) {
			$content .= '<article class="rse-scrollpoint">' . $this->item_title_body( $point ) . '</article>';
		}
		$content .= '</div>';
		return $this->section( $module, 'scrollpoints', $content );
	}

	private function render_timeline( $module ) {
		$items = isset( $module['items'] ) && is_array( $module['items'] ) ? $module['items'] : array();
		$content = '<div class="rse-container rse-container--text">' . $this->heading( $module ) . '<ol class="rse-timeline">';
		foreach ( $items as $item ) {
			$content .= '<li class="rse-timeline__item">' . $this->item_title_body( $item ) . '</li>';
		}
		$content .= '</ol></div>';
		return $this->section( $module, 'timeline', $content );
	}

	private function render_comparison_split( $module, $schema = array() ) {
		$left = isset( $module['left'] ) && is_array( $module['left'] ) ? $module['left'] : array();
		$right = isset( $module['right'] ) && is_array( $module['right'] ) ? $module['right'] : array();
		$asset = $this->assets->first_for_module( $module, $schema );
		$backdrop = $asset ? $this->assets->image( $asset, 'rse-information-backdrop' ) : '';
		$tone = isset( $module['backdrop_tone'] ) ? sanitize_key( $module['backdrop_tone'] ) : 'light';
		$tone = in_array( $tone, array( 'light', 'dark' ), true ) ? $tone : 'light';
		$content = $backdrop . '<div class="rse-container rse-container--wide">' . $this->heading( $module ) . $this->body( $module, 'rse-prose rse-feature-intro' ) . '<div class="rse-comparison"><article class="rse-comparison__panel rse-comparison__panel--first">' . $this->item_title_body( $left ) . '</article><article class="rse-comparison__panel rse-comparison__panel--second">' . $this->item_title_body( $right ) . '</article></div></div>';
		$extra_class = $backdrop ? 'rse-module--information-backdrop rse-backdrop--' . $tone : '';
		return $this->section( $module, 'comparison_split', $content, $extra_class );
	}

	private function render_framework_cards( $module, $schema ) {
		$cards = isset( $module['cards'] ) && is_array( $module['cards'] ) ? $module['cards'] : array();
		$cards = array_values( array_filter( $cards, array( $this, 'has_item_content' ) ) );
		if ( ! $cards ) {
			return '';
		}
		$asset = $this->assets->first_for_module( $module, $schema );
		$use_backdrop = $asset && ! empty( $module['backdrop_tone'] );
		$media = $asset && ! $use_backdrop ? $this->assets->image( $asset, 'rse-feature-visual rse-feature-visual--diagram rse-framework__visual' ) : '';
		$backdrop = $use_backdrop ? $this->assets->image( $asset, 'rse-information-backdrop' ) : '';
		$tone = isset( $module['backdrop_tone'] ) ? sanitize_key( $module['backdrop_tone'] ) : 'light';
		$tone = in_array( $tone, array( 'light', 'dark' ), true ) ? $tone : 'light';
		$primary_cards = array();
		$summary_cards = array();
		foreach ( $cards as $card ) {
			if ( $this->is_summary_card( $card ) && count( $cards ) > 2 ) {
				$summary_cards[] = $card;
			} else {
				$primary_cards[] = $card;
			}
		}

		$content = $backdrop . '<div class="rse-container rse-container--wide">' . $this->heading( $module ) . $this->body( $module, 'rse-prose rse-feature-intro' ) . $media . '<div class="rse-cardgrid">';
		foreach ( $primary_cards as $card_index => $card ) {
			$icon = isset( $card['icon'] ) ? $card['icon'] : IconRegistry::for_content( isset( $card['title'] ) ? $card['title'] : '', isset( $card['body'] ) ? $card['body'] : '', $card_index );
			$content .= '<article class="rse-card">' . IconRegistry::render( $icon ) . $this->item_title_body( $card ) . '</article>';
		}
		$content .= '</div>';
		if ( $summary_cards ) {
			$content .= '<div class="rse-cardgrid__summary">';
			foreach ( $summary_cards as $summary_card ) {
				$content .= '<article class="rse-card rse-card--summary">' . IconRegistry::render( 'compass' ) . '<div>' . $this->item_title_body( $summary_card ) . '</div></article>';
			}
			$content .= '</div>';
		}
		$content .= '</div>';
		$extra_class = $backdrop ? 'rse-module--information-backdrop rse-backdrop--' . $tone : '';
		return $this->section( $module, 'framework_cards', $content, $extra_class );
	}

	private function render_evidence_band( $module, $schema = array() ) {
		$items = isset( $module['items'] ) && is_array( $module['items'] ) ? $module['items'] : array();
		$items = array_values( array_filter( $items, array( $this, 'has_item_content' ) ) );
		if ( ! $items ) {
			return '';
		}
		$asset = $this->assets->first_for_module( $module, $schema );
		$backdrop = $asset ? $this->assets->image( $asset, 'rse-evidence__backdrop' ) : '';
		$content = '<div class="rse-evidence rse-evidence--count-' . absint( count( $items ) ) . ( $backdrop ? ' rse-evidence--has-backdrop' : '' ) . '">' . $backdrop . $this->heading( $module );
		foreach ( $items as $item ) {
			$content .= '<article class="rse-evidence__item">' . $this->item_title_body( $item ) . '</article>';
		}
		$content .= '</div>';
		return $this->section( $module, 'evidence_band', $content );
	}

	private function render_data_visual( $module, $schema = array() ) {
		$points = isset( $module['points'] ) && is_array( $module['points'] ) ? array_values( $module['points'] ) : array();
		$has_metric_contract = false;
		foreach ( $points as $point ) {
			if ( is_array( $point ) && isset( $point['value'], $point['label'] ) && '' !== trim( (string) $point['value'] ) && '' !== trim( (string) $point['label'] ) ) {
				$has_metric_contract = true;
				break;
			}
		}

		if ( $points && ( ! $has_metric_contract || ( isset( $module['data_mode'] ) && 'matrix' === sanitize_key( $module['data_mode'] ) ) ) ) {
			return $this->render_data_matrix( $module, $points, $schema );
		}

		$points = array_values( array_filter( $points, array( $this, 'has_item_content' ) ) );
		if ( ! $points ) {
			return '';
		}
		$content = '<div class="rse-container rse-container--wide">' . $this->heading( $module ) . $this->body( $module, 'rse-prose rse-feature-intro' ) . '<div class="rse-data">';
		foreach ( $points as $point ) {
			$value = isset( $point['value'] ) ? $point['value'] : '';
			$label = isset( $point['label'] ) ? $point['label'] : '';
			$content .= '<article class="rse-data__point"><strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span>' . $this->item_context( $point ) . '</article>';
		}
		$content .= '</div></div>';
		return $this->section( $module, 'data_visual', $content );
	}

	private function render_data_matrix( $module, $rows, $schema = array() ) {
		$headers = array();
		$clean_rows = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean = array();
			foreach ( $row as $key => $value ) {
				$key = sanitize_key( $key );
				if ( in_array( $key, array( 'id', 'source_paragraph_ids' ), true ) || ! is_scalar( $value ) ) {
					continue;
				}
				$value = trim( wp_strip_all_tags( (string) $value ) );
				if ( '' === $value ) {
					continue;
				}
				$clean[ $key ] = $value;
				if ( ! in_array( $key, $headers, true ) ) {
					$headers[] = $key;
				}
			}
			if ( $clean ) {
				$clean_rows[] = $clean;
			}
		}

		if ( ! $headers || ! $clean_rows ) {
			return '';
		}

		$presentation = isset( $module['presentation'] ) ? sanitize_key( $module['presentation'] ) : '';
		if ( ! in_array( $presentation, array( 'principle_cards', 'decision_paths', 'editorial_matrix' ), true ) ) {
			$presentation = count( $headers ) <= 2 ? 'principle_cards' : ( count( $headers ) >= 4 ? 'decision_paths' : 'editorial_matrix' );
		}

		$heading = isset( $module['heading'] ) ? wp_strip_all_tags( (string) $module['heading'] ) : __( 'Data table', 'refresh-storyengine' );
		$asset = ! empty( $module['show_backdrop'] ) ? $this->assets->first_for_module( $module, $schema ) : null;
		$backdrop = $asset ? $this->assets->image( $asset, 'rse-data-matrix__backdrop' ) : '';
		$content = '<div class="rse-container rse-container--wide">' . $backdrop . '<div class="rse-data-matrix__content">' . $this->heading( $module ) . $this->body( $module, 'rse-prose rse-feature-intro' );
		$content .= '<div class="rse-data-matrix-wrap rse-data-matrix-wrap--' . esc_attr( $presentation ) . '" role="region" aria-label="' . esc_attr( $heading ) . '" tabindex="0"><table class="rse-data-matrix"><thead><tr>';
		foreach ( $headers as $header ) {
			$content .= '<th scope="col">' . esc_html( ucwords( str_replace( array( '_', '-' ), ' ', $header ) ) ) . '</th>';
		}
		$content .= '</tr></thead><tbody>';
		foreach ( $clean_rows as $row ) {
			$content .= '<tr>';
			foreach ( $headers as $index => $header ) {
				$value = isset( $row[ $header ] ) ? $row[ $header ] : '';
				$label = ucwords( str_replace( array( '_', '-' ), ' ', $header ) );
				$content .= 0 === $index
					? '<th scope="row" data-label="' . esc_attr( $label ) . '">' . esc_html( $value ) . '</th>'
					: '<td data-label="' . esc_attr( $label ) . '">' . esc_html( $value ) . '</td>';
			}
			$content .= '</tr>';
		}
		$content .= '</tbody></table></div>';
		$content .= '</div></div>';

		return $this->section( $module, 'data_visual', $content, 'rse-module--data-matrix rse-matrix--' . $presentation );
	}

	private function render_diagram_model( $module, $schema ) {
		$nodes = isset( $module['nodes'] ) && is_array( $module['nodes'] ) ? $module['nodes'] : array();
		$nodes = array_values( array_filter( $nodes, array( $this, 'has_item_content' ) ) );
		$module_relationships = isset( $module['relationships'] ) && is_array( $module['relationships'] ) ? $module['relationships'] : array();
		$asset                = $this->assets->first_for_module( $module, $schema );
		$media                = $asset ? $this->assets->image( $asset, 'rse-feature-visual rse-feature-visual--diagram rse-diagram__visual' ) : '';
		if ( ! $nodes && ! $media ) {
			return '';
		}
		$content = '<div class="rse-container rse-container--wide">' . $this->heading( $module ) . $this->body( $module, 'rse-prose rse-feature-intro' ) . $media;
		$show_fallback = ! $media || ! empty( $module['show_supporting_nodes'] );
		if ( ! $show_fallback ) {
			$content .= '</div>';
			return $this->section( $module, 'diagram_model', $content, 'rse-module--visual-model' );
		}
		$content .= '<div class="rse-diagram">';
		foreach ( $nodes as $node_index => $node ) {
			$relationships  = $module_relationships ? array() : ( isset( $node['relationships'] ) && is_array( $node['relationships'] ) ? $node['relationships'] : ( isset( $node['relations'] ) && is_array( $node['relations'] ) ? $node['relations'] : array() ) );
			$relation_markup = '';
			foreach ( $relationships as $relationship ) {
				if ( is_array( $relationship ) ) {
					$relationship = isset( $relationship['label'] ) ? $relationship['label'] : ( isset( $relationship['to'] ) ? $relationship['to'] : '' );
				}
				if ( '' !== trim( (string) $relationship ) ) {
					$relation_markup .= '<li>' . esc_html( $relationship ) . '</li>';
				}
			}
			$relation_markup = $relation_markup ? '<div class="rse-diagram__relationships"><span>' . esc_html__( 'Leads to', 'refresh-storyengine' ) . '</span><ul>' . $relation_markup . '</ul></div>' : '';
			$icon = isset( $node['icon'] ) ? $node['icon'] : IconRegistry::for_content( isset( $node['title'] ) ? $node['title'] : '', isset( $node['body'] ) ? $node['body'] : '', $node_index );
			$content .= '<article class="rse-diagram__node" data-node-index="' . esc_attr( $node_index ) . '">' . IconRegistry::render( $icon ) . $this->item_title_body( $node ) . $relation_markup . '</article>';
		}
		$content .= '</div>';

		$relationship_items = '';
		foreach ( $module_relationships as $relationship ) {
			if ( is_array( $relationship ) ) {
				$from  = isset( $relationship['from'] ) ? trim( (string) $relationship['from'] ) : '';
				$to    = isset( $relationship['to'] ) ? trim( (string) $relationship['to'] ) : '';
				$label = isset( $relationship['label'] ) ? trim( (string) $relationship['label'] ) : '';
				if ( ! $from && ! $to && ! $label ) {
					continue;
				}
				$path = '';
				if ( $from ) {
					$path .= '<strong class="rse-diagram__relationship-from">' . esc_html( $from ) . '</strong>';
				}
				if ( $from && $to ) {
					$path .= '<span class="rse-diagram__relationship-arrow" aria-hidden="true">&rarr;</span>';
				}
				if ( $to ) {
					$path .= '<strong class="rse-diagram__relationship-to">' . esc_html( $to ) . '</strong>';
				}
				if ( $label ) {
					$path .= '<span class="rse-diagram__relationship-label">' . esc_html( $label ) . '</span>';
				}
				$relationship_items .= '<li>' . $path . '</li>';
				continue;
			}

			if ( '' !== trim( (string) $relationship ) ) {
				$relationship_items .= '<li><span class="rse-diagram__relationship-label">' . esc_html( $relationship ) . '</span></li>';
			}
		}

		if ( $relationship_items ) {
			$content .= '<div class="rse-diagram__relationships rse-diagram__relationships--model" aria-label="' . esc_attr__( 'How the model connects', 'refresh-storyengine' ) . '"><ol class="rse-diagram__flow">' . $relationship_items . '</ol></div>';
		}

		$content .= '</div>';
		return $this->section( $module, 'diagram_model', $content );
	}

	private function render_callout_overlay( $module, $schema ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-callout__media' ) : '';
		$callouts = isset( $module['callouts'] ) && is_array( $module['callouts'] ) ? $module['callouts'] : array();
		$content = '<div class="rse-callout">' . $this->heading( $module ) . $media . '<div class="rse-callout__items">';
		foreach ( $callouts as $callout_index => $callout ) {
			$icon = isset( $callout['icon'] ) ? $callout['icon'] : IconRegistry::for_content( isset( $callout['title'] ) ? $callout['title'] : '', isset( $callout['body'] ) ? $callout['body'] : '', $callout_index );
			$content .= '<article class="rse-callout__item">' . IconRegistry::render( $icon ) . $this->item_title_body( $callout ) . '</article>';
		}
		$content .= '</div></div>';
		return $this->section( $module, 'callout_overlay', $content );
	}

	private function render_motion_layer( $module, $schema ) {
		return $this->render_media_text_panel( $module, $schema, 'motion_layer' );
	}

	private function render_video_interlude( $module, $schema ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->video( $asset, 'rse-video__media' ) : '';
		if ( ! $media ) { return ''; }
		return $this->section( $module, 'video_interlude', '<figure class="rse-video-block">' . $media . '<figcaption>' . $this->heading( $module ) . $this->body( $module, 'rse-prose' ) . '</figcaption></figure>' );
	}

	private function render_video_background( $module, $schema ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->video( $asset, 'rse-video-bg__media', true ) : '';
		if ( ! $media ) { return ''; }
		return $this->section( $module, 'video_background', '<div class="rse-video-bg">' . $media . '<div class="rse-video-bg__copy">' . $this->heading( $module ) . $this->body( $module, 'rse-prose' ) . '</div></div>' );
	}

	private function render_stock_image_panel( $module, $schema ) {
		return $this->render_media_text_panel( $module, $schema, 'stock_image_panel' );
	}

	private function render_generated_image_panel( $module, $schema ) {
		return $this->render_media_text_panel( $module, $schema, 'generated_image_panel' );
	}

	private function render_editorial_gallery( $module, $schema ) {
		$images = '';
		$ids = isset( $module['asset_ids'] ) && is_array( $module['asset_ids'] ) ? $module['asset_ids'] : array();
		foreach ( $ids as $asset_id ) {
			$asset = $this->assets->find( $schema, $asset_id );
			$image = $this->assets->image( $asset, 'rse-gallery__item' );
			if ( $image ) { $images .= $image; }
		}
		if ( ! $images ) { return ''; }
		$content = '<div class="rse-container rse-container--wide">' . $this->heading( $module ) . '<div class="rse-gallery">' . $images . '</div></div>';
		return $this->section( $module, 'editorial_gallery', $content );
	}

	private function render_key_takeaway( $module, $schema = array() ) {
		$asset = $this->assets->first_for_module( $module, $schema );
		$media = $asset ? $this->assets->image( $asset, 'rse-takeaway__media' ) : '';
		$content = '<div class="rse-takeaway' . ( $media ? ' rse-takeaway--has-media' : '' ) . '">' . $media . '<div class="rse-takeaway__copy">' . $this->heading( $module ) . $this->body( $module, 'rse-takeaway__body' ) . '</div></div>';
		return $this->section( $module, 'key_takeaway', $content, $media ? 'rse-module--has-backdrop' : '' );
	}

	private function render_cta_band( $module, $schema ) {
		$button_text = isset( $module['button_text'] ) ? $module['button_text'] : '';
		$button_url  = isset( $module['button_url'] ) ? $module['button_url'] : '';
		$button      = $button_text && $button_url ? '<a class="rse-button" href="' . esc_url( $button_url ) . '">' . esc_html( $button_text ) . '</a>' : '';
		$asset       = $this->assets->first_for_module( $module, $schema );
		$media       = $asset ? $this->assets->image( $asset, 'rse-cta__media' ) : '';
		$content     = '<div class="rse-cta' . ( $media ? ' rse-cta--has-media' : '' ) . '">' . $media . '<div class="rse-cta__copy">' . $this->heading( $module ) . $this->cta_body( $module ) . $button . '</div></div>';
		return $this->section( $module, 'cta_band', $content, $media ? 'rse-module--has-backdrop' : '' );
	}

	/**
	 * Place a source-section image after its opening lede so it reads as an
	 * editorial pause inside the article rather than as a card backdrop.
	 *
	 * @param string $body  Rendered source body wrapper.
	 * @param string $media Rendered media figure.
	 * @return string
	 */
	private function insert_source_media_break( $body, $media ) {
		if ( '' === trim( (string) $body ) || '' === trim( (string) $media ) ) {
			return $body;
		}

		$updated = preg_replace( '/(<\/p>)/i', '$1' . $media, $body, 1 );
		return is_string( $updated ) && '' !== $updated ? $updated : $body . $media;
	}

	private function insert_source_definition_media( $body, $media ) {
		if ( false === strpos( (string) $body, 'rse-source-definition-break' ) ) {
			return $this->insert_source_media_break( $body, $media );
		}

		$updated = preg_replace( '/(<div\s+class="rse-source-definition-break">)/i', '$1' . $media, $body, 1 );
		return is_string( $updated ) && '' !== $updated ? $updated : $body;
	}

	/**
	 * Keep closing actions decisive. Long generated CTA paragraphs compete with
	 * the heading and button, so retain at most the first two complete sentences.
	 * Short editor-written copy keeps its permitted inline markup.
	 *
	 * @param array $module CTA module data.
	 * @return string
	 */
	private function cta_body( $module ) {
		if ( empty( $module['body'] ) ) {
			return '';
		}

		$source = (string) $module['body'];
		$plain  = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $source ) ) );
		$words  = preg_split( '/\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
		$body   = Sanitizer::story_html( $source );

		if ( is_array( $words ) && count( $words ) > 36 ) {
			$sentences = preg_split( '/(?<=[.!?])\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY );
			$body      = esc_html( implode( ' ', array_slice( is_array( $sentences ) ? $sentences : array( $plain ), 0, 2 ) ) );
		}

		return '<div class="rse-cta__body">' . wpautop( $body ) . '</div>';
	}

	private function render_asset( $asset, $class, $background = false ) {
		if ( ! is_array( $asset ) ) {
			return '';
		}

		return isset( $asset['type'] ) && 'video' === sanitize_key( $asset['type'] )
			? $this->assets->video( $asset, $class, $background )
			: $this->assets->image( $asset, $class );
	}

	private function render_generic( $module ) {
		$content = '<div class="rse-container rse-container--text">' . $this->heading( $module ) . $this->body( $module, 'rse-prose' ) . '</div>';
		return $this->section( $module, $module['type'], $content );
	}

	private function heading( $module, $tag = 'h2' ) {
		$text = '';
		if ( ! empty( $module['heading'] ) ) {
			$text = $module['heading'];
		} elseif ( ! empty( $module['title'] ) ) {
			$text = $module['title'];
		}

		if ( ! $text ) {
			return '';
		}
		if ( empty( $module['source_preserved'] ) && ( empty( $module['type'] ) || 'chapter_marker' !== $module['type'] ) ) {
			$text = preg_replace( '/^\s*0?\d{1,2}[.)]\s+/u', '', (string) $text );
		}

		$plain = trim( wp_strip_all_tags( (string) $text ) );
		$word_count = '' === $plain ? 0 : count( preg_split( '/\s+/u', $plain ) );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $plain, 'UTF-8' ) : strlen( $plain );
		$class = 'rse-module__heading' . ( $word_count > 18 || $length > 120 ? ' rse-module__heading--long' : '' );

		return sprintf( '<%1$s class="%2$s">%3$s</%1$s>', tag_escape( $tag ), esc_attr( $class ), esc_html( $text ) );
	}

	private function body( $module, $class ) {
		if ( empty( $module['body'] ) ) {
			return '';
		}

		$html = wpautop( Sanitizer::story_html( $module['body'] ) );
		$html = $this->normalise_editorial_quotes( $html );

		return '<div class="' . esc_attr( $class ) . '">' . $html . '</div>';
	}

	/**
	 * Repair legacy source copy where Markdown quote markers were stored as
	 * paragraphs. New stories are normalised by StoryPlanner, but rendering the
	 * repair here also fixes existing stories without rewriting their source.
	 *
	 * @param string $html Sanitized and paragraph-formatted story HTML.
	 * @return string
	 */
	private function normalise_editorial_quotes( $html ) {
		if ( false === strpos( $html, '&gt;' ) && ! preg_match( '/<p\b[^>]*>\s*>/i', $html ) ) {
			return $html;
		}

		return preg_replace_callback(
			'~(?:<p\b[^>]*>\s*(?:&gt;|>)\s*.*?</p>\s*)+~is',
			function ( $match ) {
				preg_match_all( '~<p\b[^>]*>(.*?)</p>~is', $match[0], $paragraphs );
				$parts = array();

				foreach ( isset( $paragraphs[1] ) ? $paragraphs[1] : array() as $paragraph ) {
					$paragraph = preg_replace( '~<br\s*/?>~i', "\n", $paragraph );
					$text = html_entity_decode( wp_strip_all_tags( $paragraph ), ENT_QUOTES, get_bloginfo( 'charset' ) );
					$lines = preg_split( '/\R/u', $text );

					foreach ( is_array( $lines ) ? $lines : array( $text ) as $line ) {
						$line = trim( preg_replace( '/^>+\s*/u', '', trim( $line ) ) );
						if ( '' !== $line ) {
							$parts[] = $line;
						}
					}
				}

				if ( empty( $parts ) ) {
					return '';
				}

				$cite = '';
				if ( count( $parts ) > 1 && $this->looks_like_quote_attribution( end( $parts ) ) ) {
					$cite = array_pop( $parts );
					$cite = trim( preg_replace( '/^(?:[-\x{2013}\x{2014}]\s*|by\s+)/iu', '', $cite ) );
				}

				$quote = implode( ' ', $parts );
				$quote = preg_replace( '/^[\x{201C}"]\s*/u', '', $quote );
				$quote = preg_replace( '/\s*[\x{201D}"]$/u', '', $quote );

				if ( '' === $cite ) {
					return '<aside class="rse-key-statement"><p>' . esc_html( $quote ) . '</p></aside>';
				}

				return '<blockquote><p>' . esc_html( $quote ) . '</p><cite>' . esc_html( $cite ) . '</cite></blockquote>';
			},
			$html
		);
	}

	private function looks_like_quote_attribution( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(?:[-\x{2013}\x{2014}]\s*|by\s+)/iu', $value ) ) {
			return true;
		}

		return strlen( $value ) <= 160
			&& preg_match( '/\b(?:author|chief|co-founder|director|editor|founder|professor|president|refresh|writer)\b/iu', $value );
	}

	private function field( $module, $key, $tag, $class ) {
		if ( empty( $module[ $key ] ) ) {
			return '';
		}

		return sprintf(
			'<%1$s class="%2$s">%3$s</%1$s>',
			tag_escape( $tag ),
			esc_attr( $class ),
			Sanitizer::story_html( $module[ $key ] )
		);
	}

	private function item_title_body( $item ) {
		$item = is_array( $item ) ? $item : array();
		$meta = '';
		if ( ! empty( $item['eyebrow'] ) ) {
			$meta = '<span class="rse-item__meta">' . esc_html( $item['eyebrow'] ) . '</span>';
		} elseif ( ! empty( $item['date'] ) ) {
			$meta = '<span class="rse-item__meta">' . esc_html( $item['date'] ) . '</span>';
		} else {
			foreach ( array( 'value', 'stat', 'metric', 'number' ) as $value_key ) {
				if ( isset( $item[ $value_key ] ) && is_scalar( $item[ $value_key ] ) && '' !== trim( (string) $item[ $value_key ] ) ) {
					$meta = '<span class="rse-item__value">' . esc_html( $this->display_metric_value( $item[ $value_key ] ) ) . '</span>';
					break;
				}
			}
		}

		$title_text = isset( $item['title'] ) ? $item['title'] : ( isset( $item['heading'] ) ? $item['heading'] : '' );
		$title = $title_text ? '<h3>' . esc_html( $title_text ) . '</h3>' : '';
		$body_text = '';
		foreach ( array( 'body', 'description', 'details', 'detail', 'explanation', 'summary', 'text' ) as $key ) {
			if ( ! empty( $item[ $key ] ) ) {
				$body_text = $item[ $key ];
				break;
			}
		}
		$body = $body_text ? '<div class="rse-item__body">' . wpautop( Sanitizer::story_html( $body_text ) ) . '</div>' : '';
		$source = isset( $item['source'] ) && '' !== trim( (string) $item['source'] ) ? '<cite class="rse-item__source">' . esc_html( $item['source'] ) . '</cite>' : '';

		if ( isset( $item['label'] ) && ! $title ) {
			$title = '<h3>' . esc_html( $item['label'] ) . '</h3>';
		}

		return $meta . $title . $body . $source . $this->item_context( $item );
	}

	private function display_metric_value( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^([+-]?\d+(?:\.\d+)?)\s+percentage\s+points?$/i', $value, $match ) ) {
			$number = $match[1];
			return ( 0 !== strpos( $number, '-' ) && 0 !== strpos( $number, '+' ) ? '+' : '' ) . $number . 'pp';
		}
		return $value;
	}

	private function is_summary_card( $card ) {
		if ( ! is_array( $card ) ) {
			return false;
		}
		if ( ! empty( $card['role'] ) && 'summary' === sanitize_key( (string) $card['role'] ) ) {
			return true;
		}
		$title = isset( $card['title'] ) ? (string) $card['title'] : ( isset( $card['heading'] ) ? (string) $card['heading'] : '' );
		return (bool) preg_match( '/\b(?:shared direction|what this means|overall|summary|common direction|takeaway|implication)\b/i', $title );
	}

	private function has_item_content( $item ) {
		if ( ! is_array( $item ) ) { return false; }
		foreach ( array( 'title', 'heading', 'label', 'value', 'stat', 'metric', 'number', 'body', 'description', 'details', 'detail', 'explanation', 'summary', 'text', 'source', 'note', 'notes' ) as $key ) {
			if ( isset( $item[ $key ] ) && is_scalar( $item[ $key ] ) && '' !== trim( (string) $item[ $key ] ) ) { return true; }
		}
		return false;
	}

	private function item_context( $item ) {
		$note = isset( $item['note'] ) ? $item['note'] : ( isset( $item['notes'] ) ? $item['notes'] : '' );
		$source = isset( $item['source_context'] ) ? $item['source_context'] : '';
		$note = $this->is_placeholder_copy( $note ) ? '' : $note;
		$source = $this->is_placeholder_copy( $source ) ? '' : $source;
		return ( $note ? '<p class="rse-item__note">' . esc_html( $note ) . '</p>' : '' ) . ( $source ? '<p class="rse-item__source-context">' . esc_html( $source ) . '</p>' : '' );
	}

	private function display_heading_parts( $heading ) {
		$heading = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $heading ) ) );
		$words = '' === $heading ? array() : preg_split( '/\s+/u', $heading );
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $heading, 'UTF-8' ) : strlen( $heading );
		if ( count( $words ) <= 18 && $length <= 120 ) {
			return array( 'heading' => $heading, 'remainder' => '' );
		}
		if ( preg_match( '/^(.{20,120}?[.!?])(?:\s+)(.+)$/u', $heading, $match ) && count( preg_split( '/\s+/u', $match[1] ) ) <= 18 ) {
			return array( 'heading' => trim( $match[1] ), 'remainder' => trim( $match[2] ) );
		}
		return array(
			'heading'   => implode( ' ', array_slice( $words, 0, 14 ) ),
			'remainder' => implode( ' ', array_slice( $words, 14 ) ),
		);
	}

	private function is_placeholder_copy( $value ) {
		$value = strtolower( trim( wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '' ) ) );
		return '' !== $value && (bool) preg_match( '/(?:\blorem ipsum\b|\bplaceholder\b|\breplace this\b|\bsource qualification required\b|\bproduction note\b|\bapproved image slot\b|^(?:todo|tbc|tk)\b)/i', $value );
	}
}
