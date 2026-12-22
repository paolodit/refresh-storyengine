<?php
/**
 * Article analysis and story planning service.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\AI;

use Refresh\StoryEngine\Media\MediaBrief;
use Refresh\StoryEngine\Renderer\ModuleCatalog;
use Refresh\StoryEngine\Renderer\SceneComposer;
use Refresh\StoryEngine\Renderer\StoryTreatments;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryPlanner {
	/**
	 * @var Options
	 */
	private $options;

	/**
	 * @var OpenAIClient
	 */
	private $client;

	/**
	 * @var PromptBuilder
	 */
	private $prompt_builder;

	/**
	 * @var string
	 */
	private $active_treatment = 'systems_explainer';

	public function __construct( Options $options = null, OpenAIClient $client = null, PromptBuilder $prompt_builder = null ) {
		$this->options        = $options ? $options : new Options();
		$this->client         = $client ? $client : new OpenAIClient( $this->options );
		$this->prompt_builder = $prompt_builder ? $prompt_builder : new PromptBuilder( $this->options );
	}

	public function generate_plan( $input ) {
		$input = is_array( $input ) ? $input : array();
		if ( ! $this->options->get( 'enable_ai_planning', 1 ) ) {
			return new \WP_Error( 'rse_ai_disabled', __( 'AI planning is disabled in StoryEngine settings.', 'refresh-storyengine' ) );
		}

		$prepared = $this->prepare_input( $input );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$input_analysis = isset( $input['analysis'] ) && is_array( $input['analysis'] ) ? $input['analysis'] : array();
		if ( ! empty( $input_analysis ) ) {
			$analysis_limits = SchemaValidator::validate_resource_limits( $input_analysis );
			if ( empty( $analysis_limits['valid'] ) ) {
				return new \WP_Error(
					'rse_unsafe_article_review',
					__( 'The supplied article review exceeded StoryEngine safety limits.', 'refresh-storyengine' ),
					$analysis_limits
				);
			}
		}
		$prepared['analysis'] = ! empty( $input_analysis ) ? $this->normalise_article_review( $input_analysis, $prepared ) : array();

		$schema = $this->client->create_structured_response(
			$this->prompt_builder->story_planner_system_prompt(),
			$this->prompt_builder->story_planner_user_prompt( $prepared ),
			SchemaValidator::json_schema(),
			'refresh_story_schema',
			'',
			150,
			array(
				'max_output_tokens' => 10000,
			)
		);

		if ( is_wp_error( $schema ) ) {
			return $schema;
		}

		$resource_validation = SchemaValidator::validate_resource_limits( $schema );
		if ( empty( $resource_validation['valid'] ) ) {
			return new \WP_Error(
				'rse_unsafe_story_response',
				__( 'The generated story plan exceeded StoryEngine safety limits and was not processed.', 'refresh-storyengine' ),
				$resource_validation
			);
		}

		$schema = $this->normalise_generated_schema( $schema, $prepared );
		$validation = SchemaValidator::validate( $schema );

		if ( empty( $validation['valid'] ) ) {
			return new \WP_Error(
				'rse_invalid_story_schema',
				__( 'The generated story plan did not pass schema validation.', 'refresh-storyengine' ),
				$validation
			);
		}

		if ( ! empty( $prepared['analysis'] ) && empty( $schema['plan']['editorial_review'] ) ) {
			$schema['plan']['editorial_review'] = $this->plan_review_summary( $prepared['analysis'] );
		}

		return $schema;
	}

	/**
	 * Reframe a feature module around the exact source paragraphs it already cites.
	 * This is deliberately local and deterministic: changing a layout should not
	 * silently spend an API call or introduce unsupported claims.
	 *
	 * @param array  $module Existing feature module.
	 * @param string $layout Target module type.
	 * @param array  $paragraphs Preserved source paragraphs.
	 * @return array|\WP_Error
	 */
	public function adapt_module_to_layout( $module, $layout, $paragraphs ) {
		$module = is_array( $module ) ? $module : array();
		$layout = is_scalar( $layout ) ? sanitize_key( (string) $layout ) : '';
		$paragraphs = is_array( $paragraphs ) ? $paragraphs : array();
		if ( ! in_array( $layout, SchemaValidator::allowed_modules(), true ) ) {
			return new \WP_Error( 'rse_invalid_module_layout', __( 'That layout is not available.', 'refresh-storyengine' ) );
		}

		$source_ids = isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? $this->scalar_id_list( $module['source_paragraph_ids'] ) : array();
		$replacement = ModuleCatalog::starter_module( $layout, $source_ids );
		$replacement['id'] = isset( $module['id'] ) && is_scalar( $module['id'] ) ? sanitize_key( (string) $module['id'] ) : $replacement['id'];
		$replacement['rationale'] = isset( $module['rationale'] ) && is_scalar( $module['rationale'] ) ? (string) $module['rationale'] : '';
		$replacement['approval_status'] = 'approved';
		$replacement['source_paragraph_ids'] = $source_ids;
		if ( ! empty( $module['asset_ids'] ) && is_array( $module['asset_ids'] ) && $this->layout_uses_assets( $layout ) ) {
			$replacement['asset_ids'] = array_values( $module['asset_ids'] );
		}

		$source_items = $this->source_items_for_module( $replacement, $paragraphs );
		if ( empty( $source_items ) ) {
			return new \WP_Error( 'rse_module_source_missing', __( 'This module has no readable linked source blocks to adapt. Keep the current layout or update its source anchors first.', 'refresh-storyengine' ) );
		}

		$first = $source_items[0];
		$replacement['heading'] = isset( $first['title'] ) ? $first['title'] : '';
		$replacement['body'] = $this->source_summary( $source_items, 70 );

		$collection_map = array(
			'sticky_steps'       => 'steps',
			'horizontal_scrolly' => 'panels',
			'scrollpoints'       => 'points',
			'framework_cards'    => 'cards',
			'callout_overlay'    => 'callouts',
			'diagram_model'      => 'nodes',
		);
		if ( isset( $collection_map[ $layout ] ) ) {
			$replacement[ $collection_map[ $layout ] ] = $source_items;
		}

		if ( 'timeline' === $layout ) {
			$replacement['items'] = array();
			foreach ( $source_items as $index => $item ) {
				$replacement['items'][] = array(
					'date'  => sprintf( __( 'Sequence %02d', 'refresh-storyengine' ), $index + 1 ),
					'title' => isset( $item['title'] ) ? $item['title'] : '',
					'body'  => isset( $item['body'] ) ? $item['body'] : '',
				);
			}
		}

		if ( 'comparison_split' === $layout ) {
			$replacement['left'] = $source_items[0];
			$replacement['right'] = isset( $source_items[1] ) ? $source_items[1] : array(
				'title' => __( 'The next implication', 'refresh-storyengine' ),
				'body'  => $this->source_summary( $source_items, 42 ),
			);
		}

		if ( in_array( $layout, array( 'pull_quote', 'image_quote_overlay' ), true ) ) {
			$replacement['quote'] = $this->source_quote( $source_items );
			if ( 'pull_quote' === $layout && ! empty( $module['source'] ) && is_scalar( $module['source'] ) ) {
				$replacement['source'] = sanitize_text_field( (string) $module['source'] );
			}
		}

		if ( 'full_bleed_image' === $layout ) {
			$replacement['caption'] = $this->source_summary( $source_items, 24 );
		}

		if ( 'evidence_band' === $layout ) {
			$replacement['items'] = $this->source_evidence_items( $source_items );
		}

		if ( 'data_visual' === $layout ) {
			$points = $this->source_metric_points( $source_items );
			if ( empty( $points ) ) {
				return new \WP_Error( 'rse_module_source_numbers_missing', __( 'The linked source does not contain clear numerical evidence for a data visual. Choose another layout or enter source-backed figures manually.', 'refresh-storyengine' ) );
			}
			$replacement['points'] = $points;
			$replacement['notes'] = __( 'Values extracted from the linked source blocks. Review the labels before publishing.', 'refresh-storyengine' );
		}

		$replacement['adapted_from_source'] = true;
		$replacement['adaptation_note'] = __( 'Draft rebuilt from this module\'s linked source blocks. Review and refine the wording before publishing.', 'refresh-storyengine' );

		return $this->complete_module_content( $replacement, $paragraphs );
	}

	/**
	 * Use the configured text model to improve one feature after an editor has
	 * chosen its layout. Source anchors, media links, and numerical values remain
	 * under StoryEngine's control; the model only proposes tighter editorial copy.
	 *
	 * @param array $module Existing feature module.
	 * @param array $paragraphs Preserved source paragraphs.
	 * @param array $context Story-level editorial context.
	 * @return array|\WP_Error
	 */
	public function refine_module_with_ai( $module, $paragraphs, $context = array() ) {
		if ( ! $this->options->get( 'enable_ai_planning', 1 ) ) {
			return new \WP_Error( 'rse_ai_disabled', __( 'AI planning is disabled in StoryEngine settings.', 'refresh-storyengine' ) );
		}

		$module = is_array( $module ) ? $module : array();
		$paragraphs = is_array( $paragraphs ) ? $paragraphs : array();
		$type = isset( $module['type'] ) && is_scalar( $module['type'] ) ? sanitize_key( (string) $module['type'] ) : '';
		if ( ! $type || ! in_array( $type, SchemaValidator::allowed_modules(), true ) ) {
			return new \WP_Error( 'rse_invalid_module_layout', __( 'This module has an unsupported layout.', 'refresh-storyengine' ) );
		}

		$source_paragraphs = $this->linked_source_paragraphs( $module, $paragraphs );
		if ( empty( $source_paragraphs ) ) {
			return new \WP_Error( 'rse_module_source_missing', __( 'This module has no readable linked source blocks to refine. Update its source anchors before using AI polish.', 'refresh-storyengine' ) );
		}

		$module = $this->complete_module_content( $module, $paragraphs );
		$prompt_module = $this->module_refinement_prompt_module( $module );
		$input = array(
			'title'             => isset( $context['title'] ) && is_scalar( $context['title'] ) ? sanitize_text_field( (string) $context['title'] ) : '',
			'planning_notes'    => isset( $context['planning_notes'] ) && is_scalar( $context['planning_notes'] ) ? wp_strip_all_tags( (string) $context['planning_notes'] ) : '',
			'brand'             => isset( $context['brand'] ) && is_scalar( $context['brand'] ) ? sanitize_text_field( (string) $context['brand'] ) : '',
			'audience'          => isset( $context['audience'] ) && is_scalar( $context['audience'] ) ? sanitize_text_field( (string) $context['audience'] ) : '',
			'tone'              => isset( $context['tone'] ) && is_scalar( $context['tone'] ) ? sanitize_text_field( (string) $context['tone'] ) : '',
			'module'            => $prompt_module,
			'source_paragraphs' => $source_paragraphs,
		);

		$refinement = $this->client->create_structured_response(
			$this->prompt_builder->module_refinement_system_prompt(),
			$this->prompt_builder->module_refinement_user_prompt( $input ),
			$this->prompt_builder->module_refinement_schema(),
			'refresh_module_refinement',
			'',
			75,
			array(
				'max_output_tokens' => 3200,
				'strict'            => true,
			)
		);

		if ( is_wp_error( $refinement ) ) {
			return $refinement;
		}

		$resource_validation = SchemaValidator::validate_resource_limits( $refinement );
		if ( empty( $resource_validation['valid'] ) ) {
			return new \WP_Error(
				'rse_unsafe_module_response',
				__( 'The AI refinement exceeded StoryEngine safety limits and was not applied.', 'refresh-storyengine' ),
				$resource_validation
			);
		}

		return $this->apply_module_refinement( $module, $refinement, $paragraphs );
	}

	private function module_refinement_prompt_module( $module ) {
		$payload = array(
			'type'      => isset( $module['type'] ) ? $module['type'] : '',
			'heading'   => isset( $module['heading'] ) ? wp_strip_all_tags( $module['heading'] ) : '',
			'body'      => isset( $module['body'] ) ? wp_strip_all_tags( $module['body'] ) : '',
			'quote'     => isset( $module['quote'] ) ? wp_strip_all_tags( $module['quote'] ) : '',
			'caption'   => isset( $module['caption'] ) ? wp_strip_all_tags( $module['caption'] ) : '',
			'rationale' => isset( $module['rationale'] ) ? wp_strip_all_tags( $module['rationale'] ) : '',
			'items'     => $this->module_item_candidates( $module ),
		);

		if ( isset( $module['points'] ) && is_array( $module['points'] ) ) {
			$payload['items'] = $module['points'];
		}
		if ( isset( $module['left'], $module['right'] ) ) {
			$payload['left']  = $module['left'];
			$payload['right'] = $module['right'];
		}

		return $payload;
	}

	private function linked_source_paragraphs( $module, $paragraphs ) {
		$source_ids = isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? array_flip( $this->scalar_id_list( $module['source_paragraph_ids'] ) ) : array();
		$linked = array();
		foreach ( $paragraphs as $paragraph ) {
			if ( ! is_array( $paragraph ) || empty( $paragraph['id'] ) || ! is_scalar( $paragraph['id'] ) || ( $source_ids && ! isset( $source_ids[ sanitize_key( (string) $paragraph['id'] ) ] ) ) ) {
				continue;
			}

			$text = isset( $paragraph['text'] ) && is_scalar( $paragraph['text'] ) ? trim( wp_strip_all_tags( (string) $paragraph['text'] ) ) : '';
			if ( '' === $text ) {
				continue;
			}

			$linked[] = array(
				'id'   => sanitize_key( (string) $paragraph['id'] ),
				'text' => wp_trim_words( $text, 180, '...' ),
			);
			if ( 8 === count( $linked ) ) {
				break;
			}
		}

		return $linked;
	}

	private function apply_module_refinement( $module, $refinement, $paragraphs ) {
		$refinement = is_array( $refinement ) ? $refinement : array();
		$type = isset( $module['type'] ) ? $module['type'] : '';

		if ( ! empty( $refinement['heading'] ) ) {
			$module['heading'] = $this->refinement_text( $refinement['heading'], 16 );
		}
		if ( ! empty( $refinement['body'] ) ) {
			$module['body'] = $this->refinement_text( $refinement['body'], 110 );
		}
		if ( ! empty( $refinement['rationale'] ) ) {
			$module['rationale'] = $this->refinement_text( $refinement['rationale'], 42 );
		}
		if ( in_array( $type, array( 'pull_quote', 'image_quote_overlay' ), true ) && ! empty( $refinement['quote'] ) ) {
			$module['quote'] = $this->refinement_text( $refinement['quote'], 44 );
		}
		if ( 'full_bleed_image' === $type && ! empty( $refinement['caption'] ) ) {
			$module['caption'] = $this->refinement_text( $refinement['caption'], 36 );
		}
		if ( 'comparison_split' === $type ) {
			foreach ( array( 'left', 'right' ) as $side ) {
				if ( empty( $refinement[ $side ] ) || ! is_array( $refinement[ $side ] ) ) {
					continue;
				}
				$module[ $side ] = array(
					'title' => $this->refinement_text( isset( $refinement[ $side ]['title'] ) ? $refinement[ $side ]['title'] : '', 12 ),
					'body'  => $this->refinement_text( isset( $refinement[ $side ]['body'] ) ? $refinement[ $side ]['body'] : '', 58 ),
				);
			}
		}

		if ( 'data_visual' === $type ) {
			$module['points'] = $this->refinement_data_points( $module, isset( $refinement['items'] ) ? $refinement['items'] : array() );
		} else {
			$this->apply_refinement_items( $module, isset( $refinement['items'] ) ? $refinement['items'] : array() );
		}

		$module['adapted_from_ai'] = true;
		$module['adaptation_note'] = __( 'AI polish is grounded in this module\'s linked source blocks. Review the wording and source context before publishing.', 'refresh-storyengine' );

		return $this->complete_module_content( $module, $paragraphs );
	}

	private function refinement_text( $value, $word_limit ) {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $value ) );
		return trim( wp_trim_words( trim( $value ), absint( $word_limit ), '...' ) );
	}

	private function apply_refinement_items( &$module, $items ) {
		$contracts = array(
			'sticky_steps'       => 'steps',
			'horizontal_scrolly' => 'panels',
			'scrollpoints'       => 'points',
			'timeline'           => 'items',
			'framework_cards'    => 'cards',
			'evidence_band'      => 'items',
			'diagram_model'      => 'nodes',
			'callout_overlay'    => 'callouts',
		);
		$type = isset( $module['type'] ) ? $module['type'] : '';
		if ( empty( $contracts[ $type ] ) || ! is_array( $items ) ) {
			return;
		}

		$existing = isset( $module[ $contracts[ $type ] ] ) && is_array( $module[ $contracts[ $type ] ] ) ? $module[ $contracts[ $type ] ] : array();
		$refined = array();
		foreach ( array_slice( $items, 0, 6 ) as $index => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$current = isset( $existing[ $index ] ) && is_array( $existing[ $index ] ) ? $existing[ $index ] : array();
			$row = array(
				'title' => $this->refinement_text( isset( $item['title'] ) ? $item['title'] : ( isset( $item['label'] ) ? $item['label'] : '' ), 12 ),
				'body'  => $this->refinement_text( isset( $item['body'] ) ? $item['body'] : ( isset( $item['context'] ) ? $item['context'] : '' ), 48 ),
			);
			if ( 'timeline' === $type ) {
				$row['date'] = $this->refinement_text( isset( $item['date'] ) ? $item['date'] : ( isset( $current['date'] ) ? $current['date'] : '' ), 8 );
			}
			if ( 'evidence_band' === $type && isset( $current['value'] ) ) {
				$row['value'] = $this->refinement_text( $current['value'], 8 );
			}
			if ( ! empty( $current['source_paragraph_ids'] ) && is_array( $current['source_paragraph_ids'] ) ) {
				$row['source_paragraph_ids'] = $current['source_paragraph_ids'];
			}
			if ( $row['title'] || $row['body'] || ( isset( $row['value'] ) && $row['value'] ) ) {
				$refined[] = $row;
			}
		}

		if ( ! empty( $refined ) ) {
			$module[ $contracts[ $type ] ] = $refined;
		}
	}

	private function refinement_data_points( $module, $items ) {
		$current = isset( $module['points'] ) && is_array( $module['points'] ) ? $module['points'] : array();
		if ( empty( $current ) || ! is_array( $items ) ) {
			return $current;
		}

		$points = array();
		foreach ( array_slice( $current, 0, 6 ) as $index => $point ) {
			if ( ! is_array( $point ) || empty( $point['value'] ) ) {
				continue;
			}
			$item = isset( $items[ $index ] ) && is_array( $items[ $index ] ) ? $items[ $index ] : array();
			$points[] = array(
				'value'   => $this->refinement_text( $point['value'], 8 ),
				'label'   => $this->refinement_text( isset( $item['label'] ) ? $item['label'] : ( isset( $item['title'] ) ? $item['title'] : ( isset( $point['label'] ) ? $point['label'] : '' ) ), 12 ),
				'context' => $this->refinement_text( isset( $item['context'] ) ? $item['context'] : ( isset( $item['body'] ) ? $item['body'] : ( isset( $point['context'] ) ? $point['context'] : '' ) ), 48 ),
			);
		}

		return ! empty( $points ) ? $points : $current;
	}

	private function layout_uses_assets( $layout ) {
		return in_array(
			$layout,
			array( 'editorial_hero', 'editorial_text', 'pull_quote', 'image_quote_overlay', 'full_bleed_image', 'image_text_split', 'sticky_steps', 'evidence_band', 'data_visual', 'callout_overlay', 'motion_layer', 'video_interlude', 'video_background', 'stock_image_panel', 'generated_image_panel', 'editorial_gallery', 'key_takeaway', 'cta_band' ),
			true
		);
	}

	private function source_summary( $items, $word_limit ) {
		$parts = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['body'] ) ) {
				$parts[] = wp_strip_all_tags( $item['body'] );
			}
		}

		return wp_trim_words( implode( ' ', $parts ), absint( $word_limit ), '...' );
	}

	private function source_quote( $items ) {
		$text = $this->source_summary( $items, 52 );
		$sentences = preg_split( '/(?<=[.!?])\s+/', $text );
		$quote = ! empty( $sentences[0] ) ? $sentences[0] : $text;

		return trim( wp_trim_words( $quote, 38, '...' ), ' "' );
	}

	private function source_evidence_items( $items ) {
		$metrics = $this->source_metric_points( $items );
		if ( ! empty( $metrics ) ) {
			return array_map(
				static function ( $metric ) {
					return array(
						'value' => $metric['value'],
						'title' => $metric['label'],
						'body'  => isset( $metric['context'] ) ? $metric['context'] : '',
					);
				},
				$metrics
			);
		}

		return array_map(
			static function ( $item ) {
				return array(
					'value' => __( 'Source', 'refresh-storyengine' ),
					'title' => isset( $item['title'] ) ? $item['title'] : '',
					'body'  => isset( $item['body'] ) ? $item['body'] : '',
				);
			},
			array_slice( $items, 0, 4 )
		);
	}

	private function source_metric_points( $items ) {
		$points = array();
		$seen = array();
		foreach ( $items as $item ) {
			$body = isset( $item['body'] ) ? wp_strip_all_tags( $item['body'] ) : '';
			if ( ! preg_match_all( '/\b\d[\d,]*(?:\.\d+)?(?:\s?%|\+)?(?![\dA-Za-z])/', $body, $matches ) ) {
				continue;
			}
			foreach ( $matches[0] as $value ) {
				$value = trim( $value );
				if ( isset( $seen[ $value ] ) ) {
					continue;
				}
				$seen[ $value ] = true;
				$points[] = array(
					'value'   => $value,
					'label'   => isset( $item['title'] ) ? $item['title'] : __( 'Source figure', 'refresh-storyengine' ),
					'context' => wp_trim_words( $body, 18, '...' ),
				);
				if ( 4 === count( $points ) ) {
					return $points;
				}
			}
		}

		return $points;
	}

	private function normalise_generated_schema( $schema, $prepared ) {
		$schema = is_array( $schema ) ? $schema : array();
		$paragraphs = isset( $prepared['paragraphs'] ) && is_array( $prepared['paragraphs'] ) ? $prepared['paragraphs'] : array();
		$source_ids = array();

		foreach ( $paragraphs as $paragraph ) {
			if ( is_array( $paragraph ) && ! empty( $paragraph['id'] ) && is_scalar( $paragraph['id'] ) ) {
				$source_ids[] = (string) $paragraph['id'];
			}
		}

		if ( empty( $source_ids ) ) {
			$source_ids = array( 'p1' );
		}

		$schema['version'] = isset( $schema['version'] ) && is_scalar( $schema['version'] ) && '' !== trim( (string) $schema['version'] ) ? (string) $schema['version'] : SchemaValidator::VERSION;
		$schema['meta'] = isset( $schema['meta'] ) && is_array( $schema['meta'] ) ? $schema['meta'] : array();
		$schema['meta']['title'] = isset( $schema['meta']['title'] ) && is_scalar( $schema['meta']['title'] ) && '' !== trim( (string) $schema['meta']['title'] ) ? (string) $schema['meta']['title'] : $prepared['title'];
		$schema['meta']['summary'] = isset( $schema['meta']['summary'] ) && is_scalar( $schema['meta']['summary'] ) ? (string) $schema['meta']['summary'] : '';
		$schema['meta']['reader_promise'] = isset( $schema['meta']['reader_promise'] ) && is_scalar( $schema['meta']['reader_promise'] ) ? (string) $schema['meta']['reader_promise'] : '';

		$schema['source'] = isset( $schema['source'] ) && is_array( $schema['source'] ) ? $schema['source'] : array();
		$schema['source']['title'] = isset( $schema['source']['title'] ) && is_scalar( $schema['source']['title'] ) && '' !== trim( (string) $schema['source']['title'] ) ? (string) $schema['source']['title'] : $prepared['title'];
		// The model may summarize source.paragraphs. The editor's exact source blocks
		// remain authoritative and are always restored before the plan is saved.
		$schema['source']['paragraphs'] = $paragraphs;

		$schema['plan'] = isset( $schema['plan'] ) && is_array( $schema['plan'] ) ? $schema['plan'] : array();
		$schema['art_direction'] = StoryTreatments::normalise( isset( $schema['art_direction'] ) ? $schema['art_direction'] : array(), $schema );
		$this->active_treatment = sanitize_key( (string) $schema['art_direction']['treatment'] );
		$schema['assets'] = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		$schema['style'] = isset( $schema['style'] ) && is_array( $schema['style'] ) ? $schema['style'] : array();

		$schema['style'] = wp_parse_args(
			$schema['style'],
			array(
				'theme'            => 'mixed',
				'brand_preset'     => (string) $this->options->get( 'default_brand_preset', 'refresh_default' ),
				'motion_intensity' => (string) $this->options->get( 'motion_intensity', 'medium' ),
				'accent_colour'    => (string) $this->options->get( 'default_accent_colour', '#ec5b4b' ),
				'secondary_colour' => (string) $this->options->get( 'default_secondary_colour', '#0c7489' ),
			)
		);

		$schema['safety'] = array(
			'requires_editor_approval' => true,
			'allow_public_publish'     => false,
			'noindex_demo'             => true,
		);

		$modules = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
		$normalised_modules = array();
		$count = 1;

		foreach ( $modules as $module ) {
			if ( ! is_array( $module ) || empty( $module['type'] ) || ! is_string( $module['type'] ) || ! in_array( $module['type'], SchemaValidator::allowed_modules(), true ) ) {
				continue;
			}

			$module_source_ids = array_values( array_intersect( $source_ids, $this->scalar_id_list( $module['source_paragraph_ids'] ?? array() ) ) );
			if ( empty( $module_source_ids ) ) {
				if ( ! in_array( $module['type'], array( 'editorial_hero', 'standfirst' ), true ) ) {
					continue;
				}
				$module_source_ids = array_slice( $source_ids, 0, min( 3, count( $source_ids ) ) );
			}
			$module = array_merge(
				array(
					'id'                   => sprintf( 'module_%03d', $count ),
					'type'                 => $module['type'],
					'source_paragraph_ids' => $module_source_ids,
					'approval_status'      => 'pending',
				),
				$module
			);
			$module = $this->normalise_module_content( $module );
			$module['id'] = isset( $module['id'] ) && is_scalar( $module['id'] ) && $module['id'] ? sanitize_key( (string) $module['id'] ) : sprintf( 'module_%03d', $count );
			$module['source_paragraph_ids'] = $module_source_ids;
			$module['approval_status'] = 'pending';
			$normalised_modules[] = $module;
			++$count;
		}

		if ( empty( $normalised_modules ) ) {
			$normalised_modules = array(
				ModuleCatalog::starter_module( 'editorial_hero', array_slice( $source_ids, 0, 1 ) ),
				ModuleCatalog::starter_module( 'standfirst', array_slice( $source_ids, 0, 1 ) ),
				ModuleCatalog::starter_module( 'editorial_text', array_slice( $source_ids, 0, min( 3, count( $source_ids ) ) ) ),
			);
		}

		$schema['assets'] = $this->normalise_assets( $schema['assets'] );
		$normalised_modules = $this->link_assets_to_modules( $normalised_modules, $schema['assets'] );
		foreach ( $normalised_modules as $module_index => $module ) {
			$normalised_modules[ $module_index ] = $this->complete_module_content( $module, $paragraphs );
		}
		$schema['modules'] = $this->compose_source_preserving_modules( $normalised_modules, $paragraphs, $prepared );
		$schema['assets']  = $this->prune_unreferenced_assets( $schema['assets'], $schema['modules'] );
		$schema['plan']['source_coverage'] = $this->source_coverage( $paragraphs, $schema['modules'] );

		return $schema;
	}

	/**
	 * Measure source IDs in the final composed schema rather than claiming a
	 * hard-coded 100 percent before composition has finished.
	 */
	private function source_coverage( $paragraphs, $modules ) {
		$received  = $this->scalar_id_list( wp_list_pluck( is_array( $paragraphs ) ? $paragraphs : array(), 'id' ) );
		$preserved = array();
		foreach ( is_array( $modules ) ? $modules : array() as $module ) {
			foreach ( isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? $module['source_paragraph_ids'] : array() as $source_id ) {
				if ( is_scalar( $source_id ) ) {
					$preserved[] = sanitize_key( (string) $source_id );
				}
			}
		}

		$preserved = array_values( array_intersect( $received, array_unique( $preserved ) ) );
		$missing   = array_values( array_diff( $received, $preserved ) );
		$total     = count( $received );

		return array(
			'paragraphs_received'   => $total,
			'paragraphs_preserved'  => count( $preserved ),
			'coverage_percent'      => $total ? round( count( $preserved ) * 100 / $total, 1 ) : 100,
			'missing_paragraph_ids' => $missing,
			'mode'                  => 'exact_source_spine',
		);
	}

	private function scalar_id_list( $values ) {
		$ids = array();
		foreach ( is_array( $values ) ? $values : array() as $value ) {
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = sanitize_key( (string) $value );
			if ( '' !== $value ) {
				$ids[] = $value;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	private function normalise_assets( $assets ) {
		$normalised = array();
		$seen = array();
		$count = 1;

		foreach ( $assets as $asset ) {
			if ( ! is_array( $asset ) ) {
				continue;
			}

			$original_type = isset( $asset['type'] ) && is_scalar( $asset['type'] ) ? sanitize_key( (string) $asset['type'] ) : '';
			$asset['id'] = isset( $asset['id'] ) && is_scalar( $asset['id'] ) && $asset['id'] ? sanitize_key( (string) $asset['id'] ) : sprintf( 'asset_%03d', $count );
			if ( isset( $seen[ $asset['id'] ] ) ) {
				$asset['id'] = sprintf( '%s_%03d', $asset['id'], $count );
			}
			$seen[ $asset['id'] ] = true;
			$asset['type'] = isset( $asset['type'] ) && is_scalar( $asset['type'] ) && $asset['type'] ? sanitize_key( (string) $asset['type'] ) : 'image';
			if ( in_array( $asset['type'], array( 'stock_image', 'generated_image', 'editorial_graphic', 'photo' ), true ) ) {
				$asset['type'] = 'image';
			}
			if ( ! in_array( $asset['type'], array( 'image', 'video' ), true ) ) {
				$asset['type'] = 'image';
			}

			$asset['role'] = isset( $asset['role'] ) && is_scalar( $asset['role'] ) && $asset['role'] ? sanitize_key( (string) $asset['role'] ) : 'suggested_media';
			$asset['media_strategy'] = isset( $asset['media_strategy'] ) && is_scalar( $asset['media_strategy'] ) ? sanitize_key( (string) $asset['media_strategy'] ) : '';
			if ( ! in_array( $asset['media_strategy'], array( 'stock', 'generated', 'diagram', 'none' ), true ) ) {
				$asset['media_strategy'] = in_array( $original_type, array( 'generated_image', 'editorial_graphic' ), true ) ? 'generated' : ( 'video' === $original_type ? 'stock' : 'stock' );
			}
			$is_native_icon = false !== strpos( $asset['role'], 'icon' );

			// A planner may suggest media, but only the editor-facing media queue can
			// approve or import a provider result.
			$asset['status'] = $is_native_icon ? 'rejected' : 'suggested';
			if ( $is_native_icon ) {
				$asset['provider'] = 'storyengine';
				$asset['native_icon_set'] = 'lucide';
			}
			$asset['alt'] = isset( $asset['alt'] ) && is_scalar( $asset['alt'] ) && $asset['alt'] ? (string) $asset['alt'] : str_replace( '_', ' ', $asset['role'] );
			$asset['module_id'] = isset( $asset['module_id'] ) && is_scalar( $asset['module_id'] ) ? sanitize_key( (string) $asset['module_id'] ) : '';
			$asset['rationale'] = isset( $asset['rationale'] ) && is_scalar( $asset['rationale'] ) && $asset['rationale'] ? (string) $asset['rationale'] : __( 'Suggested visual role from the editorial plan. Choose or reject it before preview.', 'refresh-storyengine' );
			$asset['label'] = MediaBrief::role_label( $asset );
			$asset['query'] = MediaBrief::stock_query( $asset );
			$normalised[] = $asset;
			++$count;
		}

		return $normalised;
	}

	private function normalise_module_content( $module ) {
		foreach ( array( 'id', 'type', 'heading', 'title', 'body', 'eyebrow', 'subtitle', 'quote', 'source', 'rationale', 'source_treatment', 'surface_tone', 'layout_variant', 'presentation', 'scene_role', 'scene_energy', 'transition_in', 'transition_out', 'previous_scene_role', 'next_scene_role', 'quote_position', 'caption', 'prompt', 'notes', 'button_text', 'button_url', 'approval_status', 'data_mode' ) as $field ) {
			if ( isset( $module[ $field ] ) && ! is_scalar( $module[ $field ] ) ) {
				unset( $module[ $field ] );
			}
		}

		foreach ( array( 'source_paragraph_ids', 'asset_ids' ) as $field ) {
			if ( isset( $module[ $field ] ) ) {
				$module[ $field ] = $this->scalar_id_list( $module[ $field ] );
			}
		}

		foreach ( array( 'steps', 'panels', 'points', 'items', 'cards', 'nodes', 'callouts' ) as $field ) {
			if ( empty( $module[ $field ] ) || ! is_array( $module[ $field ] ) ) {
				continue;
			}

			foreach ( $module[ $field ] as $index => $item ) {
				$module[ $field ][ $index ] = $this->normalise_module_item( $item );
			}
		}

		foreach ( array( 'left', 'right' ) as $field ) {
			if ( isset( $module[ $field ] ) && is_array( $module[ $field ] ) ) {
				$module[ $field ] = $this->normalise_module_item( $module[ $field ] );
			}
		}

		foreach ( array( 'mobile', 'motion' ) as $field ) {
			if ( ! isset( $module[ $field ] ) || ! is_array( $module[ $field ] ) ) {
				continue;
			}
			foreach ( $module[ $field ] as $key => $value ) {
				if ( ! is_scalar( $value ) ) {
					unset( $module[ $field ][ $key ] );
				}
			}
		}

		foreach ( array( 'body', 'subtitle', 'quote' ) as $field ) {
			if ( ! empty( $module[ $field ] ) && is_scalar( $module[ $field ] ) && $this->is_placeholder_copy( $module[ $field ] ) ) {
				$module[ $field ] = '';
			}
		}

		return $module;
	}

	private function complete_module_content( $module, $paragraphs ) {
		$type = isset( $module['type'] ) ? $module['type'] : '';
		if ( 'data_visual' === $type ) {
			$module = $this->normalise_data_visual_contract( $module );
			$type   = isset( $module['type'] ) ? $module['type'] : $type;
		}

		$contracts = array(
			'sticky_steps'       => 'steps',
			'horizontal_scrolly' => 'panels',
			'scrollpoints'       => 'points',
			'timeline'           => 'items',
			'framework_cards'    => 'cards',
			'evidence_band'      => 'items',
			'diagram_model'      => 'nodes',
			'callout_overlay'    => 'callouts',
		);

		if ( isset( $contracts[ $type ] ) ) {
			$target = $contracts[ $type ];
			$candidates = ! empty( $module[ $target ] ) && is_array( $module[ $target ] ) ? $module[ $target ] : array();
			if ( empty( $candidates ) ) {
				foreach ( array( 'items', 'steps', 'panels', 'points', 'cards', 'nodes', 'callouts' ) as $field ) {
					if ( $field !== $target && ! empty( $module[ $field ] ) && is_array( $module[ $field ] ) ) {
						$candidates = $module[ $field ];
						break;
					}
				}

			}

			$normalised = array();
			foreach ( $candidates as $candidate ) {
				$candidate = $this->normalise_module_item( $candidate );
				if ( $this->module_item_has_content( $candidate ) ) {
					$normalised[] = $candidate;
				}
			}

			if ( empty( $normalised ) ) {
				$normalised = $this->source_items_for_module( $module, $paragraphs );
			}

			if ( ! empty( $normalised ) ) {
				$module[ $target ] = array_slice( $normalised, 0, 6 );
			}
		}

		if ( 'comparison_split' === $type ) {
			foreach ( array( 'left', 'right' ) as $index => $field ) {
				if ( isset( $module[ $field ] ) && is_scalar( $module[ $field ] ) && '' !== trim( (string) $module[ $field ] ) ) {
					$module[ $field ] = array(
						'title' => 0 === $index ? __( 'First perspective', 'refresh-storyengine' ) : __( 'Second perspective', 'refresh-storyengine' ),
						'body'  => trim( (string) $module[ $field ] ),
					);
				} elseif ( isset( $module[ $field ] ) && is_array( $module[ $field ] ) ) {
					$module[ $field ] = $this->normalise_module_item( $module[ $field ] );
				}

				if ( empty( $module[ $field ] ) || ! $this->module_item_has_content( $module[ $field ] ) ) {
					$module[ $field ] = array();
				}
			}

			$candidates = $this->module_item_candidates( $module );
			if ( count( $candidates ) < 2 ) {
				$candidates = $this->source_items_for_module( $module, $paragraphs );
			}
			if ( empty( $module['left'] ) && ! empty( $candidates[0] ) ) {
				$module['left'] = $this->normalise_module_item( $candidates[0] );
			}
			if ( empty( $module['right'] ) && ! empty( $candidates[1] ) ) {
				$module['right'] = $this->normalise_module_item( $candidates[1] );
			}
		}

		if ( 'diagram_model' === $type && ! empty( $module['nodes'] ) ) {
			$relationships = $this->normalise_diagram_relationships(
				isset( $module['relationships'] ) && is_array( $module['relationships'] ) ? $module['relationships'] : array(),
				$module['nodes']
			);

			if ( empty( $relationships ) ) {
			for ( $index = 0; $index < count( $module['nodes'] ) - 1; ++$index ) {
				$from = isset( $module['nodes'][ $index ]['title'] ) ? $module['nodes'][ $index ]['title'] : '';
				$to   = isset( $module['nodes'][ $index + 1 ]['title'] ) ? $module['nodes'][ $index + 1 ]['title'] : '';
				if ( $from && $to ) {
					$relationships[] = array(
						'from' => $from,
						'to'   => $to,
					);
				}
			}
			}

			$module['relationships'] = $relationships;
		}

		return $this->normalise_module_content( $module );
	}

	/**
	 * Keep qualitative matrices from silently disappearing in the numerical data renderer.
	 *
	 * Models sometimes return table-shaped objects for a data visual even though the
	 * numerical contract uses value, label, and optional context fields. Preserve those
	 * rows and mark them as a matrix so the renderer can present an accessible table.
	 *
	 * @param array $module Planned module.
	 * @return array
	 */
	private function normalise_data_visual_contract( $module ) {
		$points = isset( $module['points'] ) && is_array( $module['points'] ) ? $module['points'] : array();
		if ( empty( $points ) ) {
			return $module;
		}

		$valid_points = array();
		foreach ( $points as $point ) {
			if ( ! is_array( $point ) || ! isset( $point['value'], $point['label'] ) || ! is_scalar( $point['value'] ) || ! is_scalar( $point['label'] ) ) {
				continue;
			}
			$value = trim( wp_strip_all_tags( (string) $point['value'] ) );
			$label = trim( wp_strip_all_tags( (string) $point['label'] ) );
			if ( '' === $value || '' === $label ) {
				continue;
			}
			$valid_points[] = array(
				'value'   => $value,
				'label'   => $label,
				'context' => isset( $point['context'] ) && is_scalar( $point['context'] ) ? (string) $point['context'] : '',
			);
		}

		if ( count( $valid_points ) === count( $points ) ) {
			$module['points'] = $valid_points;
			return $module;
		}

		$module['data_mode'] = 'matrix';

		return $module;
	}

	private function module_item_candidates( $module ) {
		foreach ( array( 'items', 'steps', 'panels', 'points', 'cards', 'nodes', 'callouts' ) as $field ) {
			if ( ! empty( $module[ $field ] ) && is_array( $module[ $field ] ) ) {
				$candidates = array();
				foreach ( $module[ $field ] as $candidate ) {
					$candidate = $this->normalise_module_item( $candidate );
					if ( $this->module_item_has_content( $candidate ) ) {
						$candidates[] = $candidate;
					}
				}

				if ( $candidates ) {
					return $candidates;
				}
			}
		}

		return array();
	}

	private function source_items_for_module( $module, $paragraphs ) {
		$ids      = isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? array_flip( $this->scalar_id_list( $module['source_paragraph_ids'] ) ) : array();
		$items    = array();
		$heading  = '';

		foreach ( $paragraphs as $paragraph ) {
			if ( ! is_array( $paragraph ) || empty( $paragraph['id'] ) || ! is_scalar( $paragraph['id'] ) || ( $ids && ! isset( $ids[ sanitize_key( (string) $paragraph['id'] ) ] ) ) ) {
				continue;
			}

			if ( isset( $paragraph['type'] ) && 'heading' === $paragraph['type'] ) {
				$heading = ! empty( $paragraph['heading'] ) ? $paragraph['heading'] : preg_replace( '/^#+\s*/', '', isset( $paragraph['text'] ) ? $paragraph['text'] : '' );
				continue;
			}

			$text = isset( $paragraph['text'] ) ? trim( wp_strip_all_tags( $paragraph['text'] ) ) : '';
			if ( '' === $text ) {
				continue;
			}

			$title = $heading ? $heading : wp_trim_words( $text, 7, '' );
			$items[] = array(
				'title'                => $title,
				'body'                 => wp_trim_words( $text, 42, '...' ),
				'source_paragraph_ids' => array( sanitize_key( (string) $paragraph['id'] ) ),
			);
			$heading = '';

			if ( 6 <= count( $items ) ) {
				break;
			}
		}

		return $items;
	}

	private function normalise_diagram_relationships( $relationships, $nodes ) {
		$node_names = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}

			$title = '';
			foreach ( array( 'title', 'label', 'name' ) as $field ) {
				if ( ! empty( $node[ $field ] ) && is_scalar( $node[ $field ] ) ) {
					$title = trim( (string) $node[ $field ] );
					break;
				}
			}
			if ( ! $title ) {
				continue;
			}

			foreach ( array( 'id', 'title', 'label', 'name' ) as $field ) {
				if ( ! empty( $node[ $field ] ) && is_scalar( $node[ $field ] ) ) {
					$node_names[ strtolower( trim( (string) $node[ $field ] ) ) ] = $title;
				}
			}
		}

		$normalised = array();
		$seen       = array();
		foreach ( $relationships as $relationship ) {
			if ( ! is_array( $relationship ) ) {
				continue;
			}

			$from_key = ! empty( $relationship['from'] ) && is_scalar( $relationship['from'] ) ? strtolower( trim( (string) $relationship['from'] ) ) : '';
			$to_key   = ! empty( $relationship['to'] ) && is_scalar( $relationship['to'] ) ? strtolower( trim( (string) $relationship['to'] ) ) : '';
			if ( ! isset( $node_names[ $from_key ], $node_names[ $to_key ] ) || $node_names[ $from_key ] === $node_names[ $to_key ] ) {
				continue;
			}

			$item = array(
				'from' => $node_names[ $from_key ],
				'to'   => $node_names[ $to_key ],
			);
			if ( ! empty( $relationship['label'] ) && is_scalar( $relationship['label'] ) ) {
				$item['label'] = trim( (string) $relationship['label'] );
			}

			$key = strtolower( $item['from'] . '|' . $item['to'] . '|' . ( isset( $item['label'] ) ? $item['label'] : '' ) );
			if ( ! isset( $seen[ $key ] ) ) {
				$normalised[] = $item;
				$seen[ $key ] = true;
			}
		}

		return $normalised;
	}

	private function normalise_module_item( $item ) {
		if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
			$item = array( 'body' => trim( (string) $item ) );
		} else {
			$item = is_array( $item ) ? $item : array();
		}
		foreach ( array( 'id', 'title', 'heading', 'label', 'value', 'stat', 'metric', 'number', 'body', 'description', 'details', 'detail', 'explanation', 'summary', 'text', 'source', 'source_context', 'note', 'notes', 'eyebrow', 'date', 'context', 'from', 'to', 'icon', 'type', 'rationale', 'reason', 'why', 'prompt', 'role', 'query', 'name', 'stage' ) as $field ) {
			if ( isset( $item[ $field ] ) && ! is_scalar( $item[ $field ] ) ) {
				unset( $item[ $field ] );
			}
		}

		// Models use these familiar aliases even though the renderer contract is
		// deliberately canonical. Normalise once so saved and refined modules use
		// the same visible `value` field.
		if ( empty( $item['value'] ) ) {
			foreach ( array( 'stat', 'metric', 'number' ) as $alias ) {
				if ( isset( $item[ $alias ] ) && is_scalar( $item[ $alias ] ) && '' !== trim( (string) $item[ $alias ] ) ) {
					$item['value'] = trim( (string) $item[ $alias ] );
					break;
				}
			}
		}
		unset( $item['stat'], $item['metric'], $item['number'] );

		if ( empty( $item['title'] ) ) {
			foreach ( array( 'label', 'name', 'stage' ) as $key ) {
				if ( ! empty( $item[ $key ] ) && is_scalar( $item[ $key ] ) ) {
					$item['title'] = $item[ $key ];
					break;
				}
			}
		}

		if ( empty( $item['body'] ) ) {
			foreach ( array( 'description', 'details', 'detail', 'explanation', 'summary', 'text' ) as $key ) {
				if ( ! empty( $item[ $key ] ) && is_scalar( $item[ $key ] ) ) {
					$item['body'] = $item[ $key ];
					break;
				}
			}
		}

		if ( ! empty( $item['body'] ) && is_scalar( $item['body'] ) && $this->is_placeholder_copy( $item['body'] ) ) {
			$item['body'] = '';
		}

		return $item;
	}

	private function module_item_has_content( $item ) {
		if ( ! is_array( $item ) ) {
			return false;
		}

		foreach ( array( 'title', 'body', 'label', 'value', 'stat', 'date', 'heading', 'text', 'description', 'quote', 'metric', 'number' ) as $field ) {
			if ( ! array_key_exists( $field, $item ) || ! is_scalar( $item[ $field ] ) ) {
				continue;
			}

			$value = trim( wp_strip_all_tags( (string) $item[ $field ] ) );
			if ( '' !== $value && ! $this->is_placeholder_copy( $value ) ) {
				return true;
			}
		}

		return false;
	}

	private function is_placeholder_copy( $value ) {
		return (bool) preg_match(
			'/replace this placeholder|concise promise for the reader|short standfirst|strong sourced line belongs here|fixture placeholder/i',
			(string) $value
		);
	}

	private function link_assets_to_modules( $modules, &$assets ) {
		$planned_asset_ids = array();
		foreach ( $assets as $asset ) {
			if ( is_array( $asset ) && ! empty( $asset['id'] ) && is_scalar( $asset['id'] ) ) {
				$planned_asset_ids[ sanitize_key( (string) $asset['id'] ) ] = true;
			}
		}

		// Treat the asset record as authoritative. Model responses sometimes attach
		// the same brief to an unrelated module as well as setting module_id.
		foreach ( $modules as $module_index => $module ) {
			if ( empty( $module['asset_ids'] ) || ! is_array( $module['asset_ids'] ) ) {
				continue;
			}
			$modules[ $module_index ]['asset_ids'] = array_values(
				array_filter(
					$module['asset_ids'],
					function ( $asset_id ) use ( $planned_asset_ids ) {
						return is_scalar( $asset_id ) && ! isset( $planned_asset_ids[ sanitize_key( (string) $asset_id ) ] );
					}
				)
			);
		}

		foreach ( $assets as $asset_index => $asset ) {
			$target_index = $this->asset_target_module_index( $modules, $asset );
			if ( null === $target_index ) {
				continue;
			}

			$target_type = isset( $modules[ $target_index ]['type'] ) && is_scalar( $modules[ $target_index ]['type'] ) ? sanitize_key( (string) $modules[ $target_index ]['type'] ) : '';
			if ( ! $this->layout_uses_assets( $target_type ) ) {
				// Diagrams, cards and comparisons are rendered natively. Their icons
				// and structure must not become stock-photo approval decisions.
				continue;
			}

			$asset_id = isset( $asset['id'] ) && is_scalar( $asset['id'] ) ? sanitize_key( (string) $asset['id'] ) : '';
			if ( ! $asset_id ) {
				continue;
			}

			$modules[ $target_index ]['asset_ids'] = isset( $modules[ $target_index ]['asset_ids'] ) && is_array( $modules[ $target_index ]['asset_ids'] ) ? $modules[ $target_index ]['asset_ids'] : array();
			if ( ! in_array( $asset_id, $modules[ $target_index ]['asset_ids'], true ) ) {
				$modules[ $target_index ]['asset_ids'][] = $asset_id;
			}

			$surface_direction = $this->asset_surface_direction( $asset );
			if ( $surface_direction ) {
				$modules[ $target_index ]['surface_tone'] = $surface_direction;
			}

			$assets[ $asset_index ]['module_id'] = $modules[ $target_index ]['id'];
		}

		return $modules;
	}

	/**
	 * Keep explicit backdrop lighting in sync with the module surface. This is
	 * deliberately narrow: only clear dark/veil language affects composition.
	 */
	private function asset_surface_direction( $asset ) {
		$asset = is_array( $asset ) ? $asset : array();
		$explicit = isset( $asset['surface_tone'] ) && is_scalar( $asset['surface_tone'] ) ? sanitize_key( (string) $asset['surface_tone'] ) : '';
		if ( in_array( $explicit, array( 'dark', 'paper', 'soft', 'canvas' ), true ) ) {
			return $explicit;
		}

		$copy = array();
		foreach ( array( 'id', 'role', 'label', 'rationale', 'query', 'generation_prompt' ) as $field ) {
			if ( isset( $asset[ $field ] ) && is_scalar( $asset[ $field ] ) ) {
				$copy[] = (string) $asset[ $field ];
			}
		}
		$direction = implode( ' ', $copy );
		if ( preg_match( '/\b(?:dark|darkened|dark-overlay|dark overlay)\b/i', $direction ) ) {
			return 'dark';
		}
		if ( preg_match( '/\b(?:white veil|light veil|faint image)\b/i', $direction ) ) {
			return 'paper';
		}

		return '';
	}

	private function asset_target_module_index( $modules, $asset ) {
		$asset = is_array( $asset ) ? $asset : array();
		$target_module_id = isset( $asset['target_module_id'] ) && is_scalar( $asset['target_module_id'] ) ? sanitize_key( (string) $asset['target_module_id'] ) : '';
		if ( $target_module_id ) {
			foreach ( $modules as $index => $module ) {
				if ( isset( $module['id'] ) && is_scalar( $module['id'] ) && $target_module_id === sanitize_key( (string) $module['id'] ) ) {
					return $index;
				}
			}
		}

		$module_id = isset( $asset['module_id'] ) && is_scalar( $asset['module_id'] ) ? sanitize_key( (string) $asset['module_id'] ) : '';
		$explicit_index = null;
		if ( $module_id ) {
			foreach ( $modules as $index => $module ) {
				if ( isset( $module['id'] ) && $module_id === $module['id'] ) {
					$explicit_index = $index;
					break;
				}
			}
		}

		$role = strtolower(
			implode(
				' ',
				array_filter(
					array(
						isset( $asset['role'] ) && is_scalar( $asset['role'] ) ? (string) $asset['role'] : '',
						isset( $asset['rationale'] ) && is_scalar( $asset['rationale'] ) ? (string) $asset['rationale'] : '',
						isset( $asset['query'] ) && is_scalar( $asset['query'] ) ? (string) $asset['query'] : '',
						isset( $asset['alt'] ) && is_scalar( $asset['alt'] ) ? (string) $asset['alt'] : '',
					)
				)
			)
		);
		$preferred = array();

		if ( false !== strpos( $role, 'hero' ) || false !== strpos( $role, 'opening' ) ) {
			$preferred = array( 'editorial_hero' );
		} elseif ( false !== strpos( $role, 'icon' ) || false !== strpos( $role, 'hidden layer' ) ) {
			$preferred = array( 'framework_cards', 'diagram_model' );
		} elseif ( false !== strpos( $role, 'example' ) || false !== strpos( $role, 'panel system' ) ) {
			$preferred = array( 'horizontal_scrolly', 'framework_cards', 'editorial_gallery' );
		} elseif ( false !== strpos( $role, 'score' ) || false !== strpos( $role, 'checklist' ) || false !== strpos( $role, 'toolkit' ) ) {
			$preferred = array( 'framework_cards', 'evidence_band', 'data_visual' );
		} elseif ( false !== strpos( $role, 'diagram' ) || false !== strpos( $role, 'model' ) || false !== strpos( $role, 'layer' ) ) {
			$preferred = array( 'diagram_model', 'callout_overlay' );
		} elseif ( false !== strpos( $role, 'ladder' ) || false !== strpos( $role, 'step' ) || false !== strpos( $role, 'process' ) ) {
			$preferred = array( 'sticky_steps', 'timeline', 'scrollpoints' );
		} elseif ( false !== strpos( $role, 'quote' ) ) {
			$preferred = array( 'image_quote_overlay', 'full_bleed_image' );
		} elseif ( false !== strpos( $role, 'evidence' ) || false !== strpos( $role, 'proof' ) ) {
			$preferred = array( 'evidence_band', 'data_visual' );
		} elseif ( false !== strpos( $role, 'gallery' ) ) {
			$preferred = array( 'editorial_gallery' );
		} elseif ( false !== strpos( $role, 'background' ) || 'video' === ( isset( $asset['type'] ) ? $asset['type'] : '' ) ) {
			$preferred = array( 'sticky_steps', 'pull_quote', 'video_background', 'video_interlude' );
		}

		if ( $preferred ) {
			$best_index = $this->best_asset_module_index( $modules, $preferred, $role );
			if ( null !== $best_index ) {
				if ( null === $explicit_index || ! in_array( $modules[ $explicit_index ]['type'], $preferred, true ) ) {
					return $best_index;
				}

				$best_score     = $this->module_relevance_score( $modules[ $best_index ], $role );
				$explicit_score = $this->module_relevance_score( $modules[ $explicit_index ], $role ) + 1;
				return $best_score > $explicit_score ? $best_index : $explicit_index;
			}
		}

		if ( null !== $explicit_index ) {
			return $explicit_index;
		}

		$best_index = $this->best_asset_module_index(
			$modules,
			array( 'stock_image_panel', 'generated_image_panel', 'image_text_split', 'full_bleed_image', 'editorial_hero' ),
			$role
		);
		if ( null !== $best_index ) {
			return $best_index;
		}

		return null;
	}

	private function best_asset_module_index( $modules, $types, $context ) {
		$best_index = null;
		$best_score = -1;
		foreach ( $modules as $index => $module ) {
			if ( empty( $module['type'] ) || ! in_array( $module['type'], $types, true ) ) {
				continue;
			}

			$score = $this->module_relevance_score( $module, $context );
			if ( $score > $best_score ) {
				$best_index = $index;
				$best_score = $score;
			}
		}

		return $best_index;
	}

	private function module_relevance_score( $module, $context ) {
		$module_text = strtolower(
			implode(
				' ',
				array_filter(
					array(
						isset( $module['heading'] ) ? $module['heading'] : '',
						isset( $module['title'] ) ? $module['title'] : '',
						isset( $module['body'] ) ? wp_strip_all_tags( $module['body'] ) : '',
						isset( $module['rationale'] ) ? $module['rationale'] : '',
					)
				)
			)
		);
		$stop_words = array_flip( array( 'about', 'after', 'before', 'being', 'better', 'could', 'every', 'first', 'from', 'have', 'into', 'more', 'should', 'their', 'there', 'these', 'this', 'through', 'using', 'visual', 'while', 'with' ) );
		$tokens = preg_split( '/[^a-z0-9]+/', strtolower( (string) $context ) );
		$score  = 0;
		foreach ( array_unique( $tokens ) as $token ) {
			if ( strlen( $token ) < 4 || isset( $stop_words[ $token ] ) ) {
				continue;
			}
			if ( false !== strpos( $module_text, $token ) ) {
				++$score;
			}
		}

		return $score;
	}

	private function compose_source_preserving_modules( $modules, $paragraphs, $prepared ) {
		$hero       = null;
		$standfirst = null;
		$cta        = null;
		$features   = array();
		$source_decorations = array();

		foreach ( $modules as $module ) {
			$type = isset( $module['type'] ) ? $module['type'] : '';
			if ( 'editorial_hero' === $type && null === $hero ) {
				$hero = $module;
				continue;
			}
			if ( 'standfirst' === $type && null === $standfirst ) {
				$standfirst = $module;
				continue;
			}
			if ( 'cta_band' === $type ) {
				$cta = $module;
				continue;
			}
			if ( 'editorial_text' === $type ) {
				// Generated editorial-text modules do not replace the deterministic source
				// spine. Their media and surface choices are useful art direction, though,
				// so carry those choices onto the exact source section they reference.
				if ( ! empty( $module['asset_ids'] ) && is_array( $module['asset_ids'] ) ) {
					$source_decorations[] = $module;
				}
				continue;
			}

			if ( 'editorial_text' !== $type ) {
				$module['source_treatment'] = 'complement';
				if ( in_array( $type, array( 'pull_quote', 'image_quote_overlay' ), true ) && empty( $module['quote'] ) ) {
					$quote = $this->first_source_quote( $paragraphs );
					if ( $quote ) {
						$module['quote'] = $quote['quote'];
						if ( 'pull_quote' === $type && empty( $module['source'] ) ) {
							$module['source'] = $quote['source'];
						}
					}
				}

				if ( ! $this->module_has_required_content( $module ) ) {
					continue;
				}
				$features[] = $module;
			}
		}

		$features = $this->limit_feature_modules( $features, 8 );

		$source_ids = wp_list_pluck( $paragraphs, 'id' );
		$first_ids  = array_slice( $source_ids, 0, min( 4, count( $source_ids ) ) );
		$first_copy = $this->first_source_paragraph( $paragraphs );

		if ( null === $hero ) {
			$hero = ModuleCatalog::starter_module( 'editorial_hero', $first_ids );
		}
		$hero['title'] = $prepared['title'];
		if ( empty( $hero['subtitle'] ) || ! is_string( $hero['subtitle'] ) || $this->is_placeholder_copy( $hero['subtitle'] ) || $hero['subtitle'] === $first_copy ) {
			$hero['subtitle'] = '';
		}
		$hero['approval_status'] = isset( $hero['approval_status'] ) ? $hero['approval_status'] : 'pending';

		if ( null === $standfirst ) {
			$standfirst = ModuleCatalog::starter_module( 'standfirst', $first_ids );
		}
		if ( empty( $standfirst['body'] ) || ! is_string( $standfirst['body'] ) || $this->is_placeholder_copy( $standfirst['body'] ) ) {
			$standfirst['body'] = '';
		}
		$standfirst['approval_status'] = isset( $standfirst['approval_status'] ) ? $standfirst['approval_status'] : 'pending';

		$source_paragraphs = $paragraphs;
		$byline = $this->intro_byline( $paragraphs );
		if ( $byline ) {
			$byline_text = trim( preg_replace( '/^\*\*|\*\*$/', '', trim( (string) $byline['text'] ) ) );
			$standfirst['author_note'] = $this->inline_markdown( $byline_text );
			$standfirst['body'] = $this->strip_intro_byline_from_standfirst( isset( $standfirst['body'] ) ? $standfirst['body'] : '', $byline_text );
			$standfirst['source_paragraph_ids'] = array_values(
				array_unique(
					array_merge(
						isset( $standfirst['source_paragraph_ids'] ) && is_array( $standfirst['source_paragraph_ids'] ) ? $standfirst['source_paragraph_ids'] : array(),
						array( $byline['id'] )
					)
				)
			);
			$source_paragraphs = array_values(
				array_filter(
					$paragraphs,
					static function ( $paragraph ) use ( $byline ) {
						return ! isset( $paragraph['id'] ) || $paragraph['id'] !== $byline['id'];
					}
				)
			);
		}

		$sections = $this->source_sections( $source_paragraphs, isset( $prepared['title'] ) ? $prepared['title'] : '' );
		$sections = $this->apply_source_decorations( $sections, $source_decorations );
		$buckets  = array_fill( 0, count( $sections ), array() );
		$unplaced = array();

		foreach ( $features as $feature ) {
			$anchor = $this->first_source_number( isset( $feature['source_paragraph_ids'] ) ? $feature['source_paragraph_ids'] : array() );
			$placed = false;
			foreach ( $sections as $index => $section ) {
				if ( $anchor && $anchor >= $section['start'] && $anchor <= $section['end'] ) {
					$buckets[ $index ][] = $feature;
					$placed = true;
					break;
				}
			}
			if ( ! $placed ) {
				$unplaced[] = $feature;
			}
		}

		$output = array( $hero );
		$opening = trim( wp_strip_all_tags( (string) $standfirst['body'] ) );
		if ( $byline || ( '' !== $opening && $opening !== $first_copy && $opening !== $hero['subtitle'] ) ) {
			$output[] = $standfirst;
		}
		foreach ( $sections as $index => $section ) {
			$output[] = $section['module'];
			foreach ( $buckets[ $index ] as $feature ) {
				$output[] = $feature;
			}
		}

		foreach ( $unplaced as $feature ) {
			$output[] = $feature;
		}

		if ( ! empty( $prepared['cta_goal'] ) && ! empty( $cta['button_text'] ) && ! empty( $cta['button_url'] ) && is_string( $cta['button_url'] ) ) {
			$url = $cta['button_url'];
			$source = $prepared['cta_goal'] . "\n" . ( $prepared['article_body'] ?? '' );
			if ( preg_match( '~^https?://~i', $url ) && preg_match( '~' . preg_quote( $url, '~' ) . '(?=$|[\s)\]])~', $source ) ) {
				$cta['approval_status'] = 'pending';
				$output[] = $cta;
			}
		}

		return $this->apply_composition_rhythm( array_values( $output ) );
	}

	/**
	 * Find an introductory byline that belongs with the opening orientation rather
	 * than the first long source section. Restrict the search to the opening blocks
	 * so later contributor notes stay in their authored position.
	 */
	private function intro_byline( $paragraphs ) {
		foreach ( array_slice( is_array( $paragraphs ) ? $paragraphs : array(), 0, 12 ) as $paragraph ) {
			if ( isset( $paragraph['type'] ) && 'byline' === $paragraph['type'] && ! empty( $paragraph['id'] ) && ! empty( $paragraph['text'] ) ) {
				return $paragraph;
			}
		}

		return null;
	}

	/**
	 * Remove a copied byline paragraph after promoting it to the author note.
	 */
	private function strip_intro_byline_from_standfirst( $body, $byline ) {
		$body = is_scalar( $body ) ? trim( (string) $body ) : '';
		$byline = is_scalar( $byline ) ? trim( (string) $byline ) : '';
		if ( '' === $body || '' === $byline ) {
			return $body;
		}

		$parts = preg_split( '/\R\s*\R/', $body );
		if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
			return $body;
		}

		$charset = get_bloginfo( 'charset' ) ? get_bloginfo( 'charset' ) : 'UTF-8';
		$first = trim( html_entity_decode( wp_strip_all_tags( $parts[0] ), ENT_QUOTES | ENT_HTML5, $charset ), " \t\n\r\0\x0B." );
		$expected = trim( html_entity_decode( wp_strip_all_tags( $byline ), ENT_QUOTES | ENT_HTML5, $charset ), " \t\n\r\0\x0B." );
		if ( 0 !== strcasecmp( $first, $expected ) ) {
			return $body;
		}

		array_shift( $parts );
		return trim( implode( "\n\n", $parts ) );
	}

	/**
	 * Apply AI art direction to deterministic source sections without replacing or
	 * rewriting their copy. This makes occasional source-spine backdrops possible
	 * while source fidelity and paragraph coverage remain exact.
	 */
	private function apply_source_decorations( $sections, $decorations ) {
		foreach ( is_array( $decorations ) ? $decorations : array() as $decoration ) {
			$decoration_ids = isset( $decoration['source_paragraph_ids'] ) && is_array( $decoration['source_paragraph_ids'] ) ? $decoration['source_paragraph_ids'] : array();
			$context = isset( $decoration['heading'] ) ? $decoration['heading'] : ( isset( $decoration['title'] ) ? $decoration['title'] : '' );
			$target_index = null;
			$target_score = 0;
			foreach ( $sections as $index => $section ) {
				$section_ids = isset( $section['module']['source_paragraph_ids'] ) && is_array( $section['module']['source_paragraph_ids'] ) ? $section['module']['source_paragraph_ids'] : array();
				$overlap = count( array_intersect( $decoration_ids, $section_ids ) );
				$heading_score = '' !== trim( (string) $context ) ? $this->module_relevance_score( $section['module'], $context ) : 0;
				$score = $overlap + ( 4 * $heading_score );
				if ( $score > $target_score ) {
					$target_score = $score;
					$target_index = $index;
				}
			}

			if ( null === $target_index ) {
				continue;
			}

			$current_assets = isset( $sections[ $target_index ]['module']['asset_ids'] ) && is_array( $sections[ $target_index ]['module']['asset_ids'] ) ? $sections[ $target_index ]['module']['asset_ids'] : array();
			$sections[ $target_index ]['module']['asset_ids'] = array_values( array_unique( array_merge( $current_assets, $decoration['asset_ids'] ) ) );
			foreach ( array( 'surface_tone', 'layout_variant' ) as $field ) {
				if ( ! empty( $decoration[ $field ] ) && is_scalar( $decoration[ $field ] ) ) {
					$sections[ $target_index ]['module'][ $field ] = sanitize_key( (string) $decoration[ $field ] );
				}
			}
		}

		return $sections;
	}

	/**
	 * Keep generated features selective. Exact source sections are added later, so
	 * an over-eager model must not turn a long article into a widget catalogue.
	 */
	private function limit_feature_modules( $features, $limit ) {
		$features = is_array( $features ) ? array_values( $features ) : array();
		$limit    = max( 1, absint( $limit ) );
		if ( count( $features ) <= $limit ) {
			return $features;
		}

		$candidates = array();
		$required   = array();
		$horizontal_seen = false;
		foreach ( $features as $index => $feature ) {
			$type = isset( $feature['type'] ) ? sanitize_key( $feature['type'] ) : '';
			$presentation = isset( $feature['presentation'] ) ? sanitize_key( $feature['presentation'] ) : '';
			if ( 'immersive-definition' === $presentation || 'immersive_definition' === $presentation ) {
				$required[] = array( 'index' => $index, 'module' => $feature );
				continue;
			}
			if ( 'horizontal_scrolly' === $type ) {
				if ( $horizontal_seen ) {
					continue;
				}
				$horizontal_seen = true;
			}
			$candidates[] = array( 'index' => $index, 'module' => $feature );
		}

		$selected = array_slice( $candidates, 0, $limit );
		$proof_types = array( 'evidence_band', 'data_visual', 'diagram_model' );
		$has_proof = false;
		foreach ( $selected as $entry ) {
			$type = isset( $entry['module']['type'] ) ? sanitize_key( $entry['module']['type'] ) : '';
			if ( in_array( $type, $proof_types, true ) ) {
				$has_proof = true;
				break;
			}
		}

		if ( ! $has_proof ) {
			foreach ( array_slice( $candidates, $limit ) as $entry ) {
				$type = isset( $entry['module']['type'] ) ? sanitize_key( $entry['module']['type'] ) : '';
				if ( in_array( $type, $proof_types, true ) ) {
					$selected[ count( $selected ) - 1 ] = $entry;
					break;
				}
			}
		}

		$selected = array_merge( $selected, $required );
		usort(
			$selected,
			static function ( $left, $right ) {
				return $left['index'] <=> $right['index'];
			}
		);

		return array_values( array_map( static function ( $entry ) { return $entry['module']; }, $selected ) );
	}

	/**
	 * Remove media briefs whose target module was discarded by the feature-density
	 * guard. Editors should never be asked to approve an image the story cannot use.
	 */
	private function prune_unreferenced_assets( $assets, $modules ) {
		$assets = is_array( $assets ) ? $assets : array();
		$asset_ids = array();
		foreach ( is_array( $modules ) ? $modules : array() as $module ) {
			if ( ! is_array( $module ) ) {
				continue;
			}
			foreach ( isset( $module['asset_ids'] ) && is_array( $module['asset_ids'] ) ? $module['asset_ids'] : array() as $asset_id ) {
				if ( is_scalar( $asset_id ) && '' !== trim( (string) $asset_id ) ) {
					$asset_ids[ sanitize_key( (string) $asset_id ) ] = true;
				}
			}
		}

		return array_values(
			array_filter(
				$assets,
				static function ( $asset ) use ( $asset_ids ) {
					if ( ! is_array( $asset ) || empty( $asset['id'] ) ) {
						return false;
					}
					$id = sanitize_key( (string) $asset['id'] );
					return isset( $asset_ids[ $id ] );
				}
			)
		);
	}

	private function apply_composition_rhythm( $modules ) {
		return ( new SceneComposer() )->compose( $modules, $this->active_treatment );
	}

	/**
	 * Turn paragraph-like Markdown headings into a real display heading plus body
	 * continuation. No source wording is dropped.
	 */
	private function source_heading_parts( $heading ) {
		$heading = is_scalar( $heading ) ? trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $heading ) ) ) : '';
		$words   = '' === $heading ? array() : preg_split( '/\s+/u', $heading );
		$length  = function_exists( 'mb_strlen' ) ? mb_strlen( $heading, 'UTF-8' ) : strlen( $heading );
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

	private function source_sections( $paragraphs, $document_title = '' ) {
		$sections = array();
		$pending  = array(
			'headings' => array(),
			'ids'      => array(),
		);
		$current  = array(
			'heading' => '',
			'blocks'  => array(),
			'ids'     => array(),
		);

		foreach ( $paragraphs as $paragraph ) {
			$type  = isset( $paragraph['type'] ) ? $paragraph['type'] : 'paragraph';
			$level = isset( $paragraph['level'] ) ? absint( $paragraph['level'] ) : 0;

			if ( 'heading' === $type && 1 === $level ) {
				$heading = isset( $paragraph['heading'] ) ? $paragraph['heading'] : preg_replace( '/^#+\s*/', '', $paragraph['text'] );
				$is_document_title = empty( $sections ) && empty( $current['blocks'] ) && empty( $current['heading'] ) && $document_title && sanitize_title( $heading ) === sanitize_title( $document_title );
				if ( $is_document_title ) {
					// The hero already carries the document title. Its source ID remains
					// referenced by the framing modules, so it is not lost from coverage.
					continue;
				}

				$this->append_source_section( $sections, $current, $pending );
				$current = array(
					'heading' => $heading,
					'blocks'  => array(),
					'ids'     => array( $paragraph['id'] ),
				);
				continue;
			}

			if ( 'heading' === $type && 2 === $level ) {
				$this->append_source_section( $sections, $current, $pending );
				$current = array(
					'heading' => isset( $paragraph['heading'] ) ? $paragraph['heading'] : preg_replace( '/^#+\s*/', '', $paragraph['text'] ),
					'blocks'  => array(),
					'ids'     => array( $paragraph['id'] ),
				);
				continue;
			}

			$current['ids'][] = $paragraph['id'];
			$current['blocks'][] = isset( $paragraph['html'] ) ? $paragraph['html'] : '<p>' . esc_html( $paragraph['text'] ) . '</p>';
		}

		$this->append_source_section( $sections, $current, $pending );
		if ( ! empty( $pending['headings'] ) ) {
			$sections[] = $this->make_source_section(
				array(
					'heading' => implode( ' ', $pending['headings'] ),
					'blocks'  => array(),
					'ids'     => array_values( array_unique( $pending['ids'] ) ),
				),
				count( $sections ) + 1
			);
		}

		if ( empty( $sections ) && ! empty( $paragraphs ) ) {
			$sections[] = $this->make_source_section(
				array(
					'heading' => '',
					'blocks'  => wp_list_pluck( $paragraphs, 'html' ),
					'ids'     => wp_list_pluck( $paragraphs, 'id' ),
				),
				1
			);
		}

		return $sections;
	}

	/**
	 * Merge consecutive heading-only source blocks into the next substantive
	 * section. This preserves the authored cadence without emitting repair-loop
	 * placeholders such as "This source section contains a heading only."
	 */
	private function append_source_section( &$sections, $current, &$pending ) {
		if ( empty( $current['blocks'] ) && empty( $current['heading'] ) ) {
			return;
		}

		if ( empty( $current['blocks'] ) && ! empty( $current['heading'] ) ) {
			$pending['headings'][] = trim( (string) $current['heading'] );
			$pending['ids'] = array_merge( $pending['ids'], isset( $current['ids'] ) ? $current['ids'] : array() );
			return;
		}

		if ( ! empty( $pending['headings'] ) ) {
			$current['heading'] = trim( implode( ' ', array_merge( $pending['headings'], array( isset( $current['heading'] ) ? $current['heading'] : '' ) ) ) );
			$current['ids'] = array_values( array_unique( array_merge( $pending['ids'], isset( $current['ids'] ) ? $current['ids'] : array() ) ) );
			$pending = array( 'headings' => array(), 'ids' => array() );
		}

		$sections[] = $this->make_source_section( $current, count( $sections ) + 1 );
	}

	private function make_source_section( $section, $number ) {
		$ids   = array_values( array_filter( isset( $section['ids'] ) ? $section['ids'] : array() ) );
		$start = $this->first_source_number( $ids );
		$end   = $start;
		foreach ( $ids as $id ) {
			$end = max( $end, $this->source_number( $id ) );
		}

		$blocks = isset( $section['blocks'] ) && is_array( $section['blocks'] ) ? $section['blocks'] : array();
		foreach ( $blocks as $block_index => $block ) {
			if ( preg_match( '/^\s*<p>/i', $block ) ) {
				$blocks[ $block_index ] = preg_replace( '/^\s*<p>/i', '<p class="rse-source-section__lede">', $block, 1 );
				break;
			}
		}
		$blocks = $this->group_editorial_scenario_blocks( $blocks );
		$blocks = $this->group_editorial_definition_blocks( $blocks );
		$body = trim( implode( "\n", $blocks ) );

		$heading_parts = $this->source_heading_parts( isset( $section['heading'] ) ? $section['heading'] : '' );
		if ( '' !== $heading_parts['remainder'] ) {
			$body = '<p class="rse-source-section__lead">' . esc_html( $heading_parts['remainder'] ) . '</p>' . $body;
		}

		return array(
			'start'  => $start,
			'end'    => $end,
			'module' => array(
				'id'                   => sprintf( 'source_section_%03d', absint( $number ) ),
				'type'                 => 'editorial_text',
				'heading'              => $heading_parts['heading'],
				'body'                 => $body,
				'source_paragraph_ids' => $ids,
				'source_preserved'     => true,
				'source_section_number' => absint( $number ),
				'source_heading_only'  => '' === $body,
				'approval_status'      => 'pending',
				'rationale'            => __( 'Exact source copy retained as the readable editorial spine.', 'refresh-storyengine' ),
			),
		);
	}

	/**
	 * Keep a time-anchored real-world scenario together instead of styling only
	 * its first sentence. The source copy and paragraph IDs remain untouched;
	 * this wrapper is presentation-only and therefore coverage stays exact.
	 *
	 * @param array $blocks Sanitized source HTML blocks.
	 * @return array
	 */
	private function group_editorial_scenario_blocks( $blocks ) {
		$blocks = is_array( $blocks ) ? array_values( $blocks ) : array();
		$count  = count( $blocks );
		for ( $start = 0; $start < $count; ++$start ) {
			$text = trim( html_entity_decode( wp_strip_all_tags( $blocks[ $start ] ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
			if ( ! preg_match( '/^(?:it is|it\'s)\s+(?:[a-z]+\s+)?(?:morning|afternoon|evening)\b/iu', $text ) ) {
				continue;
			}

			$end = $start;
			for ( $cursor = $start; $cursor < min( $count, $start + 5 ); ++$cursor ) {
				$candidate = trim( html_entity_decode( wp_strip_all_tags( $blocks[ $cursor ] ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
				$end = $cursor;
				if ( $cursor > $start && preg_match( '/^(?:they|he|she|the team|the manager)\s+(?:are|is)\s+not\b.*\b(?:they|he|she|the team|the manager)\s+(?:are|is)\b/iu', $candidate ) ) {
					break;
				}
			}

			if ( $end <= $start ) {
				continue;
			}

			$scenario = '<div class="rse-source-scenario">' . implode( "\n", array_slice( $blocks, $start, $end - $start + 1 ) ) . '</div>';
			array_splice( $blocks, $start, $end - $start + 1, array( $scenario ) );
			break;
		}

		return $blocks;
	}

	/**
	 * Pair a definition label with its emphasized definition so a relevant image
	 * can turn that exact authored moment into a full-width visual chapter.
	 *
	 * @param array $blocks Sanitized source HTML blocks.
	 * @return array
	 */
	private function group_editorial_definition_blocks( $blocks ) {
		$blocks = is_array( $blocks ) ? array_values( $blocks ) : array();
		for ( $index = 0; $index < count( $blocks ) - 1; ++$index ) {
			$label = trim( html_entity_decode( wp_strip_all_tags( $blocks[ $index ] ), ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ) );
			if ( ! preg_match( '/^(?:a|the)\s+(?:better|working|practical)\s+definition\s+(?:is\b|:)/iu', $label ) ) {
				continue;
			}
			if ( false === strpos( $blocks[ $index + 1 ], 'rse-key-statement' ) ) {
				continue;
			}

			$definition = '<div class="rse-source-definition-break">' . $blocks[ $index ] . "\n" . $blocks[ $index + 1 ] . '</div>';
			array_splice( $blocks, $index, 2, array( $definition ) );
			break;
		}

		return $blocks;
	}

	private function first_source_number( $ids ) {
		$numbers = array_filter( array_map( array( $this, 'source_number' ), is_array( $ids ) ? $ids : array() ) );
		return empty( $numbers ) ? 0 : min( $numbers );
	}

	private function source_number( $id ) {
		return preg_match( '/(\d+)/', (string) $id, $match ) ? absint( $match[1] ) : 0;
	}

	private function first_source_paragraph( $paragraphs ) {
		foreach ( $paragraphs as $paragraph ) {
			if ( isset( $paragraph['type'] ) && 'heading' === $paragraph['type'] ) {
				continue;
			}
			if ( ! empty( $paragraph['text'] ) ) {
				return wp_strip_all_tags( $paragraph['text'] );
			}
		}
		return '';
	}

	private function first_source_quote( $paragraphs ) {
		foreach ( $paragraphs as $paragraph ) {
			if ( empty( $paragraph['type'] ) || 'quote' !== $paragraph['type'] || empty( $paragraph['text'] ) ) {
				continue;
			}

			$lines = array_values( array_filter( array_map( 'trim', preg_split( '/\n/', $paragraph['text'] ) ), 'strlen' ) );
			$lines = array_map(
				static function ( $line ) {
					return trim( preg_replace( '/^>\s?/', '', $line ) );
				},
				$lines
			);
			$source = '';
			if ( ! empty( $lines ) && preg_match( '/^\*\*(.+)\*\*$/', end( $lines ), $match ) ) {
				$source = $match[1];
				array_pop( $lines );
			}

			return array(
				'quote'  => trim( implode( ' ', $lines ), " \t\n\r\0\x0B\"" ),
				'source' => $source,
			);
		}

		return array();
	}

	private function module_has_required_content( $module ) {
		if ( empty( $module['type'] ) ) {
			return false;
		}

		$definition = ModuleCatalog::get( $module['type'] );
		if ( empty( $definition['required'] ) ) {
			return true;
		}

		foreach ( $definition['required'] as $field ) {
			if ( ! array_key_exists( $field, $module ) || '' === $module[ $field ] || array() === $module[ $field ] ) {
				return false;
			}
		}

		return true;
	}

	private function excerpt( $text, $words ) {
		return wp_trim_words( wp_strip_all_tags( (string) $text ), absint( $words ), '...' );
	}

	public function analyse_with_ai( $input ) {
		if ( ! $this->options->get( 'enable_ai_planning', 1 ) ) {
			return new \WP_Error( 'rse_ai_disabled', __( 'AI planning is disabled in StoryEngine settings.', 'refresh-storyengine' ) );
		}

		$prepared = $this->prepare_input( $input );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$analysis = $this->client->create_structured_response(
			$this->prompt_builder->article_analysis_system_prompt(),
			$this->prompt_builder->article_analysis_user_prompt( $prepared ),
			$this->prompt_builder->article_analysis_schema(),
			'refresh_story_article_review',
			'',
			150,
			array(
				'max_output_tokens' => 8000,
				'strict'            => true,
			)
		);

		if ( is_wp_error( $analysis ) ) {
			return $analysis;
		}

		$resource_validation = SchemaValidator::validate_resource_limits( $analysis );
		if ( empty( $resource_validation['valid'] ) ) {
			return new \WP_Error(
				'rse_unsafe_analysis_response',
				__( 'The AI article review exceeded StoryEngine safety limits and was not processed.', 'refresh-storyengine' ),
				$resource_validation
			);
		}

		return $this->normalise_article_review( $analysis, $prepared );
	}

	public function analyse_locally( $input ) {
		$prepared = $this->prepare_input( $input );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		return array(
			'title'            => $prepared['title'],
			'paragraph_count'  => count( $prepared['paragraphs'] ),
			'estimated_words'  => str_word_count( wp_strip_all_tags( $prepared['article_body'] ) ),
			'estimated_minutes' => max( 1, (int) ceil( str_word_count( wp_strip_all_tags( $prepared['article_body'] ) ) / 220 ) ),
			'recommended_flow' => array( 'Context', 'Problem', 'Shift', 'Framework', 'Evidence', 'Action' ),
		);
	}

	public function prepare_input( $input ) {
		$input = is_array( $input ) ? $input : array();
		// Request adapters normalise slashes before calling the planner. Keeping the
		// service layer slash-agnostic prevents valid source characters being altered.
		$title = isset( $input['title'] ) && is_scalar( $input['title'] ) ? sanitize_text_field( (string) $input['title'] ) : '';
		$body  = isset( $input['article_body'] ) ? Sanitizer::source_text( $input['article_body'] ) : '';

		if ( '' === trim( wp_strip_all_tags( $body ) ) ) {
			return new \WP_Error( 'rse_missing_article', __( 'Paste article text before generating a story plan.', 'refresh-storyengine' ) );
		}

		$max_length  = absint( $this->options->get( 'max_article_input_length', 120000 ) );
		$body_length = function_exists( 'mb_strlen' ) ? mb_strlen( $body ) : strlen( $body );
		if ( $max_length && $body_length > $max_length ) {
			return new \WP_Error(
				'rse_article_too_long',
				sprintf(
					/* translators: 1: source character count, 2: configured character limit. */
					__( 'This article contains %1$s characters, above the configured %2$s-character limit. Increase the limit in StoryEngine settings; the article has not been silently shortened.', 'refresh-storyengine' ),
					number_format_i18n( $body_length ),
					number_format_i18n( $max_length )
				)
			);
		}

		return array(
			'title'        => $title ? $title : __( 'Untitled story', 'refresh-storyengine' ),
			'article_body' => $body,
			'audience'     => isset( $input['audience'] ) && is_scalar( $input['audience'] ) ? sanitize_text_field( (string) $input['audience'] ) : '',
			'brand'        => isset( $input['brand'] ) && is_scalar( $input['brand'] ) ? sanitize_text_field( (string) $input['brand'] ) : '',
			'tone'         => isset( $input['tone'] ) && is_scalar( $input['tone'] ) ? sanitize_text_field( (string) $input['tone'] ) : '',
			'cta_goal'     => isset( $input['cta_goal'] ) && is_scalar( $input['cta_goal'] ) ? sanitize_text_field( (string) $input['cta_goal'] ) : '',
			'planning_notes' => isset( $input['planning_notes'] ) ? Sanitizer::source_text( $input['planning_notes'] ) : '',
			'paragraphs'   => $this->paragraphs( $body ),
		);
	}

	private function normalise_article_review( $analysis, $prepared ) {
		$analysis = is_array( $analysis ) ? Sanitizer::recursive( $analysis ) : array();
		$defaults = array(
			'title'               => $prepared['title'],
			'summary'             => '',
			'reader_promise'      => '',
			'thesis'              => '',
			'audience_fit'        => '',
			'narrative_arc'       => array(),
			'section_map'         => array(),
			'module_strategy'     => array(),
			'media_opportunities' => array(),
			'risks'               => array(),
			'questions'           => array(),
			'cta_recommendation'  => '',
			'editor_note'         => '',
			'paragraph_count'     => count( $prepared['paragraphs'] ),
			'estimated_words'     => str_word_count( wp_strip_all_tags( $prepared['article_body'] ) ),
		);

		$analysis = wp_parse_args( $analysis, $defaults );

		foreach ( array( 'narrative_arc', 'section_map', 'module_strategy', 'media_opportunities', 'risks', 'questions' ) as $key ) {
			if ( ! isset( $analysis[ $key ] ) || ! is_array( $analysis[ $key ] ) ) {
				$analysis[ $key ] = array();
			} else {
				$analysis[ $key ] = array_slice( $analysis[ $key ], 0, 100 );
			}
		}

		foreach ( array( 'title', 'summary', 'reader_promise', 'thesis', 'audience_fit', 'cta_recommendation', 'editor_note', 'paragraph_count', 'estimated_words' ) as $key ) {
			if ( isset( $analysis[ $key ] ) && ! is_scalar( $analysis[ $key ] ) ) {
				$analysis[ $key ] = '';
			}
		}
		$analysis['title'] = ! empty( $analysis['title'] ) ? sanitize_text_field( (string) $analysis['title'] ) : $prepared['title'];
		$analysis['risks'] = $this->filter_review_items_resolved_by_notes( $analysis['risks'], isset( $prepared['planning_notes'] ) ? $prepared['planning_notes'] : '' );
		$analysis['questions'] = $this->filter_review_items_resolved_by_notes( $analysis['questions'], isset( $prepared['planning_notes'] ) ? $prepared['planning_notes'] : '' );
		return $analysis;
	}

	/**
	 * Remove regenerated questions that a human planning note explicitly negates.
	 * This is deliberately conservative: at least three meaningful terms must
	 * overlap a note sentence that contains correction language.
	 */
	private function filter_review_items_resolved_by_notes( $items, $notes ) {
		$notes = Sanitizer::source_text( $notes );
		if ( ! is_array( $items ) || '' === trim( $notes ) ) {
			return is_array( $items ) ? $items : array();
		}

		$corrections = array_filter(
			preg_split( '/(?<=[.!?;])\s+|\R+/u', $notes ),
			static function ( $sentence ) {
				return preg_match( '/\b(?:no|not|without|incorrect|wrong|disregard|ignore|do not|does not|isn\'t|is not)\b/i', (string) $sentence );
			}
		);
		if ( empty( $corrections ) ) {
			return $items;
		}

		return array_values(
			array_filter(
				$items,
				function ( $item ) use ( $corrections ) {
					$item_text   = is_scalar( $item ) ? (string) $item : wp_json_encode( $item );
					$item_tokens = $this->review_tokens( $item_text );
					if ( count( $item_tokens ) < 3 ) {
						return true;
					}

					foreach ( $corrections as $correction ) {
						$overlap = array_intersect( $item_tokens, $this->review_tokens( $correction ) );
						if ( count( $overlap ) >= 3 && count( $overlap ) / min( 8, count( $item_tokens ) ) >= 0.45 ) {
							return false;
						}
					}
					return true;
				}
			)
		);
	}

	private function review_tokens( $value ) {
		$stop = array_flip( array( 'about', 'after', 'again', 'article', 'before', 'being', 'could', 'does', 'from', 'have', 'into', 'notes', 'question', 'review', 'should', 'that', 'their', 'there', 'these', 'this', 'through', 'what', 'when', 'where', 'which', 'with', 'would' ) );
		$tokens = preg_split( '/[^a-z0-9]+/', strtolower( wp_strip_all_tags( (string) $value ) ), -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_unique( array_filter( $tokens, static function ( $token ) use ( $stop ) { return strlen( $token ) >= 3 && ! isset( $stop[ $token ] ); } ) ) );
	}

	private function plan_review_summary( $analysis ) {
		return array(
			'summary'             => isset( $analysis['summary'] ) ? $analysis['summary'] : '',
			'reader_promise'      => isset( $analysis['reader_promise'] ) ? $analysis['reader_promise'] : '',
			'thesis'              => isset( $analysis['thesis'] ) ? $analysis['thesis'] : '',
			'narrative_arc'       => isset( $analysis['narrative_arc'] ) ? $analysis['narrative_arc'] : array(),
			'module_strategy'     => isset( $analysis['module_strategy'] ) ? $analysis['module_strategy'] : array(),
			'media_opportunities' => isset( $analysis['media_opportunities'] ) ? $analysis['media_opportunities'] : array(),
			'risks'               => isset( $analysis['risks'] ) ? $analysis['risks'] : array(),
			'questions'           => isset( $analysis['questions'] ) ? $analysis['questions'] : array(),
			'cta_recommendation'  => isset( $analysis['cta_recommendation'] ) ? $analysis['cta_recommendation'] : '',
		);
	}

	public static function demo_schema() {
		return array(
			'version' => SchemaValidator::VERSION,
			'meta'    => array(
				'title'          => 'Why ordinary blog posts are no longer enough for premium B2B brands',
				'summary'        => 'A demonstration story showing how a standard thought-leadership article can become a richer editorial experience.',
				'reader_promise' => 'See how structure, media, and motion make expertise easier to feel and remember.',
			),
			'source'  => array(
				'title'      => 'Why ordinary blog posts are no longer enough for premium B2B brands',
				'paragraphs' => array(
					array(
						'id'   => 'p1',
						'text' => 'Premium B2B brands are often asking ordinary blog templates to do extraordinary strategic work.',
					),
				),
			),
			'plan'    => array(
				'story_type'    => 'premium_editorial',
				'narrative_arc' => array( 'Opener', 'Problem', 'Shift', 'Framework', 'Action' ),
			),
			'modules' => array(
				array(
					'id'                   => 'module_001',
					'type'                 => 'editorial_hero',
					'source_paragraph_ids' => array( 'p1' ),
					'eyebrow'              => 'Refresh StoryEngine',
					'title'                => 'Ordinary posts are no longer enough',
					'subtitle'             => 'Premium brands need editorial experiences that make strategy visible.',
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_002',
					'type'                 => 'standfirst',
					'source_paragraph_ids' => array( 'p1' ),
					'body'                 => 'A strong story layout gives the reader a clear path through context, tension, proof, and action without turning the page into a gimmick.',
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_003',
					'type'                 => 'editorial_text',
					'source_paragraph_ids' => array( 'p1' ),
					'heading'              => 'The template is doing too much work',
					'body'                 => 'A conventional article page can carry expertise, but it rarely gives the reader enough structure, pacing, or visual memory. The job is not to make every paragraph theatrical. The job is to decide which moments need plain reading, which need emphasis, and which deserve a richer treatment.',
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_004',
					'type'                 => 'image_quote_overlay',
					'source_paragraph_ids' => array( 'p1' ),
					'eyebrow'              => 'Editorial shift',
					'quote'                => 'Premium content should feel designed around the reader, not poured into a template.',
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_005',
					'type'                 => 'horizontal_scrolly',
					'source_paragraph_ids' => array( 'p1' ),
					'heading'              => 'What changes in a premium story',
					'panels'               => array(
						array(
							'title' => 'Structure',
							'body'  => 'The article becomes a deliberate path, not a single wall of text.',
						),
						array(
							'title' => 'Media',
							'body'  => 'Images and video are assigned editorial jobs instead of decorative slots.',
						),
						array(
							'title' => 'Motion',
							'body'  => 'Animation supports pacing and attention, then gets out of the way.',
						),
					),
					'mobile'               => array(
						'fallback' => 'stack',
					),
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_006',
					'type'                 => 'framework_cards',
					'source_paragraph_ids' => array( 'p1' ),
					'heading'              => 'A practical editorial system',
					'cards'                => array(
						array(
							'title' => 'Reader promise',
							'body'  => 'Name the transformation the story gives the reader.',
						),
						array(
							'title' => 'Module roles',
							'body'  => 'Choose modules because the content calls for them.',
						),
						array(
							'title' => 'Safety controls',
							'body'  => 'Keep generated content private until an editor approves it.',
						),
					),
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_007',
					'type'                 => 'video_interlude',
					'source_paragraph_ids' => array( 'p1' ),
					'asset_ids'            => array( 'asset_video_placeholder' ),
					'heading'              => 'Motion should earn its place',
					'body'                 => 'Video and movement work best when they clarify pacing, atmosphere, or evidence. If they do not improve understanding, the story should fall back to strong typography and structure.',
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_008',
					'type'                 => 'callout_overlay',
					'source_paragraph_ids' => array( 'p1' ),
					'heading'              => 'What the editor controls',
					'callouts'             => array(
						array(
							'title' => 'Source fidelity',
							'body'  => 'Every module references source paragraphs.',
						),
						array(
							'title' => 'Approval state',
							'body'  => 'Suggested assets do not become public media automatically.',
						),
						array(
							'title' => 'Fallback behavior',
							'body'  => 'Motion and media degrade into readable editorial sections.',
						),
					),
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_009',
					'type'                 => 'key_takeaway',
					'source_paragraph_ids' => array( 'p1' ),
					'heading'              => 'The takeaway',
					'body'                 => 'A premium content engine should enhance editorial judgement, not replace it.',
					'approval_status'      => 'approved',
				),
				array(
					'id'                   => 'module_010',
					'type'                 => 'cta_band',
					'source_paragraph_ids' => array( 'p1' ),
					'heading'              => 'Ready to reshape your next article?',
					'body'                 => 'Use Refresh StoryEngine to turn long-form expertise into a guided story experience.',
					'button_text'          => 'Plan a story',
					'button_url'           => '#',
					'approval_status'      => 'approved',
				),
			),
			'assets'  => array(
				array(
					'id'          => 'asset_video_placeholder',
					'type'        => 'video',
					'status'      => 'approved',
					'provider'    => 'manual',
					'role'        => 'video_interlude_placeholder',
					'alt'         => '',
					'title'       => 'Placeholder video slot',
					'caption'     => 'Add an approved video asset to complete this interlude.',
					'attribution' => '',
				),
			),
			'style'   => array(
				'theme'            => 'mixed',
				'brand_preset'     => 'refresh_default',
				'motion_intensity' => 'medium',
				'accent_colour'    => '#ec5b4b',
			),
			'safety'  => array(
				'requires_editor_approval' => true,
				'allow_public_publish'     => false,
				'noindex_demo'             => true,
			),
		);
	}

	public static function all_modules_schema() {
		$source_ids = array( 'p1' );
		$approved   = 'approved';

		return array(
			'version' => SchemaValidator::VERSION,
			'meta'    => array(
				'title'          => 'Refresh StoryEngine all-module QA story',
				'summary'        => 'A private fixture story that renders every v0.3 module type for editorial, visual, motion, and API workflow testing.',
				'reader_promise' => 'Inspect every content type in one mounted story before using the engine on live material.',
			),
			'source'  => array(
				'title'      => 'Refresh StoryEngine all-module QA story',
				'paragraphs' => array(
					array(
						'id'   => 'p1',
						'text' => 'This QA story is synthetic fixture content for testing every module type, rendering fallback, media approval state, motion behavior, and private demo mounting.',
					),
				),
			),
			'plan'    => array(
				'story_type'    => 'all_module_fixture',
				'narrative_arc' => array( 'Open', 'Orient', 'Demonstrate', 'Compare', 'Evidence', 'Media', 'Action' ),
				'risk_notes'    => array( 'Fixture content only. Do not publish publicly.' ),
			),
			'modules' => array(
				array( 'id' => 'qa_001', 'type' => 'editorial_hero', 'source_paragraph_ids' => $source_ids, 'eyebrow' => 'All-module QA', 'title' => 'Every StoryEngine module in one private story', 'subtitle' => 'A fixture for testing editorial roles, rendering, motion, media fallbacks, and approvals.', 'asset_ids' => array( 'asset_hero_placeholder' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_002', 'type' => 'standfirst', 'source_paragraph_ids' => $source_ids, 'body' => 'Use this private story to inspect every content type quickly, from plain editorial text through scrollytelling, diagrams, video, generated-image slots, and CTAs.', 'approval_status' => $approved ),
				array( 'id' => 'qa_003', 'type' => 'editorial_text', 'source_paragraph_ids' => $source_ids, 'heading' => 'Readable editorial text remains the spine', 'body' => 'This module proves the engine can still behave like a polished article. Premium storytelling should add clarity and pacing without turning every thought into a widget.', 'approval_status' => $approved ),
				array( 'id' => 'qa_004', 'type' => 'chapter_marker', 'source_paragraph_ids' => $source_ids, 'eyebrow' => 'Chapter', 'heading' => 'From article to experience', 'body' => 'A chapter marker should signal a genuine shift in the argument.', 'approval_status' => $approved ),
				array( 'id' => 'qa_005', 'type' => 'pull_quote', 'source_paragraph_ids' => $source_ids, 'quote' => 'The best modules earn attention by making the source idea easier to understand.', 'source' => 'Fixture copy', 'approval_status' => $approved ),
				array( 'id' => 'qa_006', 'type' => 'image_quote_overlay', 'source_paragraph_ids' => $source_ids, 'eyebrow' => 'Overlay', 'quote' => 'Visual drama should sharpen the point, not hide it.', 'asset_ids' => array( 'asset_overlay_placeholder' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_007', 'type' => 'full_bleed_image', 'source_paragraph_ids' => $source_ids, 'asset_ids' => array( 'asset_full_bleed_placeholder' ), 'caption' => 'A full-bleed visual pause with attribution-ready metadata.', 'approval_status' => $approved ),
				array( 'id' => 'qa_008', 'type' => 'image_text_split', 'source_paragraph_ids' => $source_ids, 'heading' => 'Pair visual context with explanation', 'body' => 'The split module is useful for examples, scenarios, and complex ideas that benefit from a clear visual anchor.', 'asset_ids' => array( 'asset_split_placeholder' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_009', 'type' => 'sticky_steps', 'source_paragraph_ids' => $source_ids, 'heading' => 'A process with persistent context', 'body' => 'Sticky steps hold the big idea while the reader moves through a sequence.', 'steps' => array( array( 'title' => 'Analyse', 'body' => 'Find the article structure and key reader promise.' ), array( 'title' => 'Plan', 'body' => 'Choose modules because the content needs them.' ), array( 'title' => 'Approve', 'body' => 'Keep media and generated content under editor control.' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_010', 'type' => 'horizontal_scrolly', 'source_paragraph_ids' => $source_ids, 'heading' => 'A paced sequence', 'panels' => array( array( 'title' => 'Context', 'body' => 'Set up why the topic matters.' ), array( 'title' => 'Shift', 'body' => 'Name the real change in perspective.' ), array( 'title' => 'Proof', 'body' => 'Make evidence easy to compare.' ), array( 'title' => 'Action', 'body' => 'Show what the reader should do next.' ) ), 'mobile' => array( 'fallback' => 'stack' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_011', 'type' => 'scrollpoints', 'source_paragraph_ids' => $source_ids, 'heading' => 'Vertical reveal points', 'points' => array( array( 'title' => 'Low motion', 'body' => 'A quieter alternative to pinned sections.' ), array( 'title' => 'Readable', 'body' => 'Each point remains understandable without JavaScript.' ), array( 'title' => 'Scoped', 'body' => 'The layout stays inside the story root.' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_012', 'type' => 'timeline', 'source_paragraph_ids' => $source_ids, 'heading' => 'Timeline module', 'items' => array( array( 'date' => 'Step 1', 'title' => 'Source article', 'body' => 'The editor provides long-form source material.' ), array( 'date' => 'Step 2', 'title' => 'Story plan', 'body' => 'The engine recommends modules and media opportunities.' ), array( 'date' => 'Step 3', 'title' => 'Private demo', 'body' => 'The story is mounted privately for review.' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_013', 'type' => 'comparison_split', 'source_paragraph_ids' => $source_ids, 'heading' => 'Old article page vs story engine', 'left' => array( 'title' => 'Ordinary post', 'body' => 'One continuous page with limited pacing or media strategy.' ), 'right' => array( 'title' => 'StoryEngine layout', 'body' => 'Structured modules with explicit editorial roles and safety controls.' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_014', 'type' => 'framework_cards', 'source_paragraph_ids' => $source_ids, 'heading' => 'Framework cards', 'cards' => array( array( 'title' => 'Structure', 'body' => 'Map the article into an intentional sequence.' ), array( 'title' => 'Media', 'body' => 'Suggest assets without silently importing them.' ), array( 'title' => 'Motion', 'body' => 'Enhance pacing only where it helps.' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_015', 'type' => 'evidence_band', 'source_paragraph_ids' => $source_ids, 'heading' => 'Evidence band', 'asset_ids' => array( 'asset_evidence_backdrop' ), 'items' => array( array( 'value' => '26', 'title' => 'Module types', 'body' => 'Recognized by the schema catalog.' ), array( 'value' => '0', 'title' => 'Auto-published posts', 'body' => 'Generated content remains draft or private.' ), array( 'value' => '1', 'title' => 'Shared renderer', 'body' => 'The block and shortcode share one renderer.' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_016', 'type' => 'data_visual', 'source_paragraph_ids' => $source_ids, 'heading' => 'Data visual', 'points' => array( array( 'value' => '3', 'label' => 'Provider families' ), array( 'value' => '2', 'label' => 'Mounting methods' ), array( 'value' => '100%', 'label' => 'Private QA intent' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_017', 'type' => 'diagram_model', 'source_paragraph_ids' => $source_ids, 'heading' => 'Diagram model', 'nodes' => array( array( 'title' => 'Source', 'body' => 'Article paragraphs and goals.' ), array( 'title' => 'Plan', 'body' => 'Schema, modules, assets, style.' ), array( 'title' => 'Render', 'body' => 'Gutenberg or shortcode.' ) ), 'relationships' => array( array( 'from' => 'Source', 'to' => 'Plan' ), array( 'from' => 'Plan', 'to' => 'Render' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_018', 'type' => 'callout_overlay', 'source_paragraph_ids' => $source_ids, 'heading' => 'Callout overlay', 'asset_ids' => array( 'asset_callout_placeholder' ), 'callouts' => array( array( 'title' => 'Approval', 'body' => 'Only approved assets render.' ), array( 'title' => 'Attribution', 'body' => 'Provider metadata stays attached.' ), array( 'title' => 'Fallback', 'body' => 'Placeholders keep QA visible.' ) ), 'approval_status' => $approved ),
				array( 'id' => 'qa_019', 'type' => 'motion_layer', 'source_paragraph_ids' => $source_ids, 'heading' => 'Motion layer', 'body' => 'This module should be subtle, readable, and completely safe under reduced-motion preferences.', 'asset_ids' => array( 'asset_motion_placeholder' ), 'motion' => array( 'preset' => 'parallax_soft', 'intensity' => 'low' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_020', 'type' => 'video_interlude', 'source_paragraph_ids' => $source_ids, 'heading' => 'Video interlude', 'body' => 'A controlled video slot with poster/fallback expectations.', 'asset_ids' => array( 'asset_video_interlude_placeholder' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_021', 'type' => 'video_background', 'source_paragraph_ids' => $source_ids, 'heading' => 'Video background', 'body' => 'Muted ambient video belongs only where it improves the editorial moment.', 'asset_ids' => array( 'asset_video_background_placeholder' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_022', 'type' => 'stock_image_panel', 'source_paragraph_ids' => $source_ids, 'heading' => 'Stock image panel', 'body' => 'Approved stock media should render with attribution-ready metadata.', 'asset_ids' => array( 'asset_stock_placeholder' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_023', 'type' => 'generated_image_panel', 'source_paragraph_ids' => $source_ids, 'heading' => 'Generated image panel', 'body' => 'Generated imagery remains an approved asset, not a silent public insertion.', 'asset_ids' => array( 'asset_generated_placeholder' ), 'prompt' => 'Premium abstract editorial image about story structure and reader confidence. No text or logos.', 'approval_status' => $approved ),
				array( 'id' => 'qa_024', 'type' => 'editorial_gallery', 'source_paragraph_ids' => $source_ids, 'heading' => 'Editorial gallery', 'asset_ids' => array( 'asset_gallery_1', 'asset_gallery_2', 'asset_gallery_3' ), 'approval_status' => $approved ),
				array( 'id' => 'qa_025', 'type' => 'key_takeaway', 'source_paragraph_ids' => $source_ids, 'heading' => 'Key takeaway', 'body' => 'If this fixture renders cleanly, the next step is to replace placeholders with real approved media and test API-backed generation.', 'approval_status' => $approved ),
				array( 'id' => 'qa_026', 'type' => 'cta_band', 'source_paragraph_ids' => $source_ids, 'heading' => 'End of all-module QA story', 'body' => 'Use this mounted page to review module quality, API behavior, mobile fallbacks, and reduced-motion behavior.', 'button_text' => 'Review module library', 'button_url' => '#', 'approval_status' => $approved ),
			),
			'assets'  => self::fixture_assets(),
			'style'   => array(
				'theme'            => 'mixed',
				'brand_preset'     => 'refresh_default',
				'motion_intensity' => 'medium',
				'accent_colour'    => '#ec5b4b',
				'secondary_colour' => '#0c7489',
			),
			'safety'  => array(
				'requires_editor_approval' => true,
				'allow_public_publish'     => false,
				'noindex_demo'             => true,
			),
		);
	}

	private static function fixture_assets() {
		$assets = array();
		$image_ids = array(
			'asset_hero_placeholder'       => 'Hero image slot',
			'asset_overlay_placeholder'    => 'Quote overlay image slot',
			'asset_full_bleed_placeholder' => 'Full bleed image slot',
			'asset_split_placeholder'      => 'Image text split slot',
			'asset_callout_placeholder'    => 'Callout image slot',
			'asset_motion_placeholder'     => 'Motion layer image slot',
			'asset_evidence_backdrop'      => 'Evidence background image slot',
			'asset_stock_placeholder'      => 'Approved stock image slot',
			'asset_generated_placeholder'  => 'Approved generated image slot',
			'asset_gallery_1'              => 'Gallery image one',
			'asset_gallery_2'              => 'Gallery image two',
			'asset_gallery_3'              => 'Gallery image three',
		);

		foreach ( $image_ids as $id => $title ) {
			$assets[] = array(
				'id'          => $id,
				'type'        => 'image',
				'status'      => 'approved',
				'provider'    => 'fixture',
				'role'        => $id,
				'title'       => $title,
				'alt'         => $title,
				'caption'     => 'Fixture placeholder. Replace with approved media during QA.',
				'attribution' => 'StoryEngine fixture',
			);
		}

		foreach ( array( 'asset_video_interlude_placeholder' => 'Video interlude slot', 'asset_video_background_placeholder' => 'Video background slot' ) as $id => $title ) {
			$assets[] = array(
				'id'          => $id,
				'type'        => 'video',
				'status'      => 'approved',
				'provider'    => 'fixture',
				'role'        => $id,
				'title'       => $title,
				'alt'         => '',
				'caption'     => 'Fixture placeholder. Replace with approved video during QA.',
				'attribution' => 'StoryEngine fixture',
			);
		}

		return $assets;
	}

	private function paragraphs( $body ) {
		$body = preg_replace_callback(
			'~<h([1-6])[^>]*>(.*?)</h\1>~is',
			static function ( $match ) {
				return "\n\n" . str_repeat( '#', absint( $match[1] ) ) . ' ' . trim( wp_strip_all_tags( $match[2] ) ) . "\n\n";
			},
			$body
		);
		$body = preg_replace_callback(
			'~<blockquote[^>]*>(.*?)</blockquote>~is',
			static function ( $match ) {
				$quote = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[1] ) ) );
				return "\n\n> " . $quote . "\n\n";
			},
			$body
		);
		$body = preg_replace_callback(
			'~<li[^>]*>(.*?)</li>~is',
			static function ( $match ) {
				return "\n- " . trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[1] ) ) );
			},
			$body
		);
		$body = preg_replace( '~</(p|div|li|h[1-6])>~i', "</$1>\n\n", $body );
		$body = preg_replace( '~<br\s*/?>~i', "\n", $body );
		$plain = wp_strip_all_tags( $body );
		$plain = preg_replace( "/\r\n?|\x{2028}|\x{2029}/u", "\n", $plain );
		// A Markdown heading can sit directly against the text on either side.
		$plain = preg_replace( '/^(#{1,6}[ \t]+[^\n]+)$/m', "\n\n$1\n\n", $plain );
		$plain = preg_replace( '/^(?![>*-]|\d+[.)] )([^\n]+)\n(?=>[ \t]|[-*][ \t]|\d+[.)][ \t])/m', "$1\n\n", $plain );
		$plain = preg_replace( '/\n{3,}/', "\n\n", $plain );
		$parts = preg_split( '/\n\s*\n/', trim( $plain ) );
		$parts = $this->merge_source_quote_parts( $parts );
		$paragraphs = array();
		$count = 1;

		foreach ( $parts as $part ) {
			$part = trim( preg_replace( '/[ \t]+/', ' ', $part ) );
			if ( '' === $part ) {
				continue;
			}

			$type  = $this->source_block_type( $part );
			$level = 0;
			$heading = '';
			if ( 'heading' === $type && preg_match( '/^(#{1,6})\s+(.+)$/', $part, $heading_match ) ) {
				$level   = strlen( $heading_match[1] );
				$heading = trim( $heading_match[2] );
			}

			$paragraphs[] = array(
				'id'      => 'p' . $count,
				'text'    => $part,
				'type'    => $type,
				'level'   => $level,
				'heading' => $heading,
				'html'    => $this->source_block_html( $part, $type, $level ),
			);
			$count++;
		}

		return $paragraphs;
	}

	private function merge_source_quote_parts( $parts ) {
		$merged = array();
		$quotes = array();

		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			if ( preg_match( '/^>\s*/', trim( $part ) ) ) {
				$quotes[] = trim( $part );
				continue;
			}

			if ( ! empty( $quotes ) ) {
				$merged[] = implode( "\n", $quotes );
				$quotes = array();
			}
			$merged[] = $part;
		}

		if ( ! empty( $quotes ) ) {
			$merged[] = implode( "\n", $quotes );
		}

		return $merged;
	}

	private function source_block_type( $text ) {
		if ( preg_match( '/^#{1,6}\s+/', $text ) ) {
			return 'heading';
		}

		if ( preg_match( '/^\s*\*{0,2}by\s+.+\*{0,2}\s*$/isu', $text ) ) {
			return 'byline';
		}

		if ( preg_match( '/^>\s*/', $text ) ) {
			return 'quote';
		}

		$lines = preg_split( '/\n/', $text );
		if ( count( $lines ) >= 2 && false !== strpos( $lines[0], '|' ) && preg_match( '/^\s*\|?\s*:?-{3,}/', $lines[1] ) ) {
			return 'table';
		}

		if ( preg_match( '/^(?:[-*]\s+|\d+[.)]\s+)/', $text ) ) {
			return 'list';
		}

		return 'paragraph';
	}

	private function source_block_html( $text, $type, $level ) {
		if ( 'heading' === $type ) {
			$heading = preg_replace( '/^#{1,6}\s+/', '', $text );
			$tag = $level <= 2 ? 'h3' : ( $level >= 5 ? 'h5' : 'h4' );
			return '<' . $tag . '>' . $this->inline_markdown( $heading ) . '</' . $tag . '>';
		}

		if ( 'quote' === $type ) {
			$lines = preg_split( '/\n/', $text );
			$lines = array_values(
				array_filter(
					array_map(
						static function ( $line ) {
							return trim( preg_replace( '/^>\s?/', '', $line ) );
						},
						$lines
					),
					'strlen'
				)
			);

			$cite = '';
			if ( count( $lines ) > 1 && preg_match( '/^\*\*(.+)\*\*$/', end( $lines ), $cite_match ) ) {
				$cite = array_pop( $lines );
				$cite = preg_replace( '/^\*\*|\*\*$/', '', $cite );
			} elseif ( count( $lines ) > 1 && $this->looks_like_quote_attribution( end( $lines ) ) ) {
				$cite = array_pop( $lines );
				$cite = trim( preg_replace( '/^(?:[-\x{2013}\x{2014}]\s*|by\s+)/iu', '', $cite ) );
			}

			$statement = $this->inline_markdown( implode( ' ', $lines ) );
			if ( ! $cite ) {
				return '<aside class="rse-key-statement"><p>' . $statement . '</p></aside>';
			}

			$html = '<blockquote><p>' . $statement . '</p>';
			if ( $cite ) {
				$html .= '<cite>' . esc_html( $cite ) . '</cite>';
			}
			return $html . '</blockquote>';
		}

		if ( 'byline' === $type ) {
			$byline = trim( preg_replace( '/^\*\*|\*\*$/', '', trim( $text ) ) );
			return '<aside class="rse-author-note"><span class="rse-author-note__label">' . esc_html__( 'Author note', 'refresh-storyengine' ) . '</span><p>' . $this->inline_markdown( $byline ) . '</p></aside>';
		}

		if ( 'table' === $type ) {
			return $this->source_table_html( $text );
		}

		if ( 'list' === $type ) {
			$lines   = array_values( array_filter( preg_split( '/\n/', $text ), 'strlen' ) );
			$ordered = ! empty( $lines ) && preg_match( '/^\d+[.)]\s+/', trim( $lines[0] ) );
			$tag     = $ordered ? 'ol' : 'ul';
			$html    = '<' . $tag . '>';
			foreach ( $lines as $line ) {
				$line = preg_replace( '/^(?:[-*]\s+|\d+[.)]\s+)/', '', trim( $line ) );
				$html .= '<li>' . $this->inline_markdown( $line ) . '</li>';
			}
			return $html . '</' . $tag . '>';
		}

		$lines = preg_split( '/\n/', $text );
		$lines = array_map( array( $this, 'inline_markdown' ), $lines );
		return '<p>' . implode( '<br>', $lines ) . '</p>';
	}

	private function looks_like_quote_attribution( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(?:[-\x{2013}\x{2014}]\s*|by\s+)/iu', $value ) ) {
			return true;
		}

		return strlen( $value ) <= 160
			&& preg_match( '/\b(?:author|chief|co-founder|director|editor|founder|professor|president|refresh|writer)\b/iu', $value );
	}

	private function source_table_html( $text ) {
		$lines = array_values( array_filter( preg_split( '/\n/', trim( $text ) ), 'strlen' ) );
		if ( count( $lines ) < 2 ) {
			return '<p>' . $this->inline_markdown( $text ) . '</p>';
		}

		$rows = array();
		foreach ( $lines as $index => $line ) {
			if ( 1 === $index && preg_match( '/^\s*\|?\s*:?-{3,}/', $line ) ) {
				continue;
			}
			$line = trim( $line );
			$line = trim( $line, '|' );
			$rows[] = array_map( 'trim', explode( '|', $line ) );
		}

		if ( empty( $rows ) ) {
			return '';
		}

		$header = array_shift( $rows );
		$html   = '<table><thead><tr>';
		foreach ( $header as $cell ) {
			$html .= '<th scope="col">' . $this->inline_markdown( $cell ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( $row as $cell ) {
				$html .= '<td>' . $this->inline_markdown( $cell ) . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</tbody></table>';
	}

	private function inline_markdown( $text ) {
		// Format link text separately so emphasis cannot change an href.
		$html = '';
		$offset = 0;
		preg_match_all( '~\[([^\]\n]+)\]\((https?://[^\s()<>]+)\)~i', $text, $links, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		foreach ( $links as $link ) {
			$html .= $this->format_inline( substr( $text, $offset, $link[0][1] - $offset ) );
			$html .= '<a href="' . esc_url( $link[2][0] ) . '">' . $this->format_inline( $link[1][0] ) . '</a>';
			$offset = $link[0][1] + strlen( $link[0][0] );
		}
		return $html . $this->format_inline( substr( $text, $offset ) );
	}

	private function format_inline( $text ) {
		$text = esc_html( (string) $text );
		$text = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $text );
		$text = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text );
		return $text;
	}
}
