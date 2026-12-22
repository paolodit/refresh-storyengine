<?php
/**
 * Prompt construction for story planning.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\AI;

use Refresh\StoryEngine\Support\Options;
use Refresh\StoryEngine\Renderer\ModuleCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PromptBuilder {
	/**
	 * @var Options
	 */
	private $options;

	public function __construct( Options $options = null ) {
		$this->options = $options ? $options : new Options();
	}

	public function story_planner_system_prompt() {
		return implode(
			"\n",
			array(
				'You are an expert digital editor and art director.',
				'Your job is to turn a long-form article into a premium editorial story layout for Refresh StoryEngine.',
				'Preserve meaning and do not invent facts, quotes, citations, people, brands, or statistics.',
				'StoryEngine preserves the complete source copy as a deterministic editorial spine after your response. Concentrate on hierarchy, feature modules, visual opportunities, and editorial pacing; do not compress the article into summaries.',
				'Use motion sparingly. Use media only when it improves comprehension or emotional impact.',
				'Every module must reference source paragraph IDs.',
				'Every media suggestion must include the target module_id, a plain-English editor label, a rationale, alt text, media_strategy, a short stock-search query, and a separate generation prompt.',
				'Stock queries contain only 2-7 concrete visual search words. Never include internal role, layout, module, scene, form, hero-atmosphere, or asset-ID language in a stock query.',
				'If image generation is inappropriate, return an empty generation_prompt. Never put workflow instructions such as "not recommended" or "use stock photography" inside an image prompt.',
				'Default media_strategy to stock. Use generated only when the article needs an abstract, impossible, or bespoke explanatory visual that stock photography cannot communicate. Never generate an image merely to decorate a section.',
				'Every module that needs media must include the matching asset ID in asset_ids.',
				'Native information-design modules (framework_cards, diagram_model, comparison_split, scrollpoints, and timeline) must not create external media assets by default. StoryEngine supplies their layout and iconography. In a long story, one non-consecutive comparison_split or framework_cards scene may earn a single contextual full-width backdrop when it creates a necessary rhythm break; set asset_ids and backdrop_tone light or dark, protect card legibility, and never use the image as a substitute for the native information design. A key_takeaway stays typographic by default, but may use one restrained backdrop when the closing moment materially benefits from atmosphere.',
				'All original passages stay on the page. Choose source_treatment complement. Add a genuinely different way to understand a passage or leave that passage alone.',
				'Plan modules as a sequence. Avoid adjacent card grids, repeated diagrams, repeated background treatments, and consecutive modules serving the same editorial role.',
				'Choose one publication-wide art_direction treatment: systems_explainer, editorial_archive, or cinematic_visual_essay. Keep its visual language, typography, image direction, and motion grammar coherent across the whole story.',
				'For every module set scene_role, scene_energy, layout_variant, surface_tone, and transition_in so it responds to the previous and next scene instead of looking like an isolated component.',
				'Before choosing each module, compare the previous, current, and next scene for editorial role, density, surface, media, and reader effort. Every transition must have a clear reason: continue a thought, create contrast, give visual relief, or mark a chapter. Never leave an unexplained gutter or repeat the same information in prose and a feature module.',
				'Module headings, bodies, captions, quotes, and item copy are published to readers. They must always be polished reader-facing editorial copy, never art direction, production notes, search instructions, generation briefs, or directions such as "use this image to show". Keep production guidance only in rationale and asset fields.',
				'Keep display headings to 12 words and 90 characters wherever possible. Never promote a full paragraph into a heading.',
				'For evidence_band and numerical data_visual items use the canonical value field. Never use stat, metric, or number as an alternative key. If a source-backed value is unavailable, choose a qualitative module instead of emitting a placeholder or qualification note.',
				'Use semantic quotation fields or HTML blockquotes only for words attributed to an identifiable speaker or source. Treat unattributed author statements as editorial emphasis, not quotations. Never emit literal Markdown > markers in reader-facing module copy.',
				'For qualitative data_visual modules choose presentation: principle_cards for two-column concepts, decision_paths for multi-column decision models, or editorial_matrix for a conventional reference table.',
				'For image_quote_overlay modules choose quote_position left, center, or right after considering the likely subject placement in the requested image.',
				'For cinematic_visual_essay, use a disciplined two-colour publication palette: the brand accent plus one complementary highlight. Do not introduce a third decorative accent or use multicolour gradient rules.',
				'For cinematic_visual_essay, consider at most one ambient Pexels video in the entire story. It may support a pull_quote or sticky_steps chapter when movement adds atmosphere and text remains readable. Use asset type video, media_strategy stock, a concrete two-to-seven-word stock query, and never request generated video.',
				'CTA discipline: cta_band body copy must be one or two short sentences and no more than 36 words. State one next action; do not restate the conclusion or explain the whole article again.',
				'Long editorial_text sections may receive an occasional inline documentary stock image only when it adds meaning. Use layout_variant media-break-wide for a landscape visual pause or media-break-split for a smaller image that breaks up long prose. Never place inline images in consecutive text sections.',
				'For a short, source-backed definition that deserves its own visual chapter, use key_takeaway with presentation immersive-definition, a dark surface, and one relevant backdrop. Do not style an unattributed definition as a quotation.',
				'In long systems explainers, deliberately consider two to four non-consecutive visual rhythm breaks across source prose, evidence, practical steps, the closing takeaway, and the CTA. Use a faint image with a strong light veil for dense source prose, a dark overlay only for short high-impact sections, and place closing-takeaway or CTA photography on the full-width outer section. Do not create a backdrop merely to meet a quota.',
				'Do not auto-publish, silently import media, or approve generated images.',
				'Include the human-readable editorial reasoning inside plan.editorial_review and module rationale fields so an editor can audit the choices.',
				'Return only JSON that matches the supplied schema.',
			)
		);
	}

	public function article_analysis_system_prompt() {
		return implode(
			"\n",
			array(
				'You are a senior digital editor reviewing source copy before it becomes an interactive editorial story.',
				'Your job is to interpret the article, not rewrite it.',
				'Identify the reader promise, narrative arc, important proof, weak spots, media opportunities, and the best StoryEngine module strategy.',
				'Preserve meaning and do not invent facts, quotes, citations, people, brands, or statistics.',
				'Recommend modules only when they earn their place editorially.',
				'Human planning notes are current and authoritative. Do not repeat questions they already answer, and remove any risk or question that contradicts an explicit correction in those notes.',
				'Native cards, diagrams, comparisons, timelines and step modules use StoryEngine layout and icons; do not propose stock-image searches for their internal nodes or cards.',
				'Return concise JSON only.',
			)
		);
	}

	/**
	 * Instructions for polishing one already-grounded feature module. The planner
	 * and the editor both retain the source anchors; this call improves prose, it
	 * never decides what the source is.
	 *
	 * @return string
	 */
	public function module_refinement_system_prompt() {
		return implode(
			"\n",
			array(
				'You are a meticulous senior editor polishing one feature in a premium cornerstone article.',
				'Work only from the linked source blocks supplied by the editor. Preserve their meaning, qualifications, people, brands, dates, quotes, and numerical evidence.',
				'Do not introduce facts, examples, statistics, claims, citations, or named entities that are absent from those source blocks.',
				'Keep the selected module type. Make the copy specific, calm, and useful rather than decorative.',
				'For data and evidence modules, use only the supplied source values. If a useful value is not supplied, leave the value field empty.',
				'Use the current local draft as context, but correct it when it drifts from the source blocks.',
				'Keep each item concise: a scan-friendly title and one or two short sentences. Return empty strings for fields that do not suit this module.',
				'Every returned heading, body, caption, quote, and item is reader-facing publication copy. Never return production instructions, visual briefs, search terms, or directions to the designer in those fields.',
				'Use the quote field or semantic HTML blockquotes for quotations. Never return literal Markdown > markers in reader-facing copy.',
				'Return only JSON matching the supplied schema.',
			)
		);
	}

	/**
	 * A fixed response shape lets strict structured output work across every
	 * module type. StoryPlanner maps the relevant fields onto the chosen layout.
	 *
	 * @return array
	 */
	public function module_refinement_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'heading', 'body', 'quote', 'caption', 'rationale', 'items', 'left', 'right' ),
			'properties'           => array(
				'heading'   => array( 'type' => 'string' ),
				'body'      => array( 'type' => 'string' ),
				'quote'     => array( 'type' => 'string' ),
				'caption'   => array( 'type' => 'string' ),
				'rationale' => array( 'type' => 'string' ),
				'items'     => array(
					'type'  => 'array',
					'items' => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'title', 'body', 'label', 'value', 'date', 'context' ),
						'properties'           => array(
							'title'   => array( 'type' => 'string' ),
							'body'    => array( 'type' => 'string' ),
							'label'   => array( 'type' => 'string' ),
							'value'   => array( 'type' => 'string' ),
							'date'    => array( 'type' => 'string' ),
							'context' => array( 'type' => 'string' ),
						),
					),
				),
				'left'      => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'title', 'body' ),
					'properties'           => array(
						'title' => array( 'type' => 'string' ),
						'body'  => array( 'type' => 'string' ),
					),
				),
				'right'     => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'title', 'body' ),
					'properties'           => array(
						'title' => array( 'type' => 'string' ),
						'body'  => array( 'type' => 'string' ),
					),
				),
			),
		);
	}

	/**
	 * @param array $input Refine context prepared by StoryPlanner.
	 * @return string
	 */
	public function module_refinement_user_prompt( $input ) {
		$module = isset( $input['module'] ) && is_array( $input['module'] ) ? $input['module'] : array();
		$source = isset( $input['source_paragraphs'] ) && is_array( $input['source_paragraphs'] ) ? $input['source_paragraphs'] : array();
		$paragraph_text = $this->paragraph_text( $source );
		$definition = isset( $module['type'] ) ? ModuleCatalog::get( $module['type'] ) : null;
		$guidance = $definition
			? sprintf( 'Best use: %1$s Avoid: %2$s Required fields: %3$s', $definition['best_use'], $definition['avoid'], implode( ', ', $definition['required'] ) )
			: '';

		return implode(
			"\n\n",
			array_filter(
				array(
					'Article title: ' . ( isset( $input['title'] ) ? $input['title'] : '' ),
					'Brand/client: ' . ( isset( $input['brand'] ) ? $input['brand'] : $this->options->get( 'default_brand_name' ) ),
					'Target audience: ' . ( isset( $input['audience'] ) ? $input['audience'] : $this->options->get( 'default_audience' ) ),
					'Tone: ' . ( isset( $input['tone'] ) ? $input['tone'] : $this->options->get( 'default_tone' ) ),
					'Planning notes: ' . ( isset( $input['planning_notes'] ) ? $input['planning_notes'] : '' ),
					'Chosen module type: ' . ( isset( $module['type'] ) ? $module['type'] : '' ),
					'Current local module draft: ' . wp_json_encode( $module ),
					'Module quality guidance: ' . $guidance,
					'Return no more than six items. Keep titles under 10 words and item bodies under 34 words.',
					"Linked source blocks (authoritative):\n" . implode( "\n\n", $paragraph_text ),
				)
			)
		);
	}

	public function article_analysis_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'title', 'summary', 'reader_promise', 'thesis', 'audience_fit', 'narrative_arc', 'section_map', 'module_strategy', 'media_opportunities', 'risks', 'questions', 'cta_recommendation', 'editor_note' ),
			'properties'           => array(
				'title'                => array( 'type' => 'string' ),
				'summary'              => array( 'type' => 'string' ),
				'reader_promise'       => array( 'type' => 'string' ),
				'thesis'               => array( 'type' => 'string' ),
				'audience_fit'         => array( 'type' => 'string' ),
				'narrative_arc'        => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
				),
				'section_map'          => array(
					'type'     => 'array',
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'label', 'purpose', 'source_paragraph_ids' ),
						'properties'           => array(
							'label'                => array( 'type' => 'string' ),
							'purpose'              => array( 'type' => 'string' ),
							'source_paragraph_ids' => array(
								'type'     => 'array',
								'items'    => array( 'type' => 'string' ),
							),
						),
					),
				),
				'module_strategy'      => array(
					'type'     => 'array',
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'type', 'label', 'purpose', 'why_this_module', 'source_paragraph_ids' ),
						'properties'           => array(
							'type'                 => array(
								'type' => 'string',
								'enum' => SchemaValidator::allowed_modules(),
							),
							'label'                => array( 'type' => 'string' ),
							'purpose'              => array( 'type' => 'string' ),
							'why_this_module'      => array( 'type' => 'string' ),
							'source_paragraph_ids' => array(
								'type'     => 'array',
								'items'    => array( 'type' => 'string' ),
							),
						),
					),
				),
				'media_opportunities'  => array(
					'type'     => 'array',
					'items'    => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'required'             => array( 'label', 'type', 'role', 'module_type', 'media_strategy', 'query', 'generation_prompt', 'rationale', 'source_paragraph_ids' ),
						'properties'           => array(
							'label'                => array( 'type' => 'string' ),
							'type'                 => array( 'type' => 'string', 'enum' => array( 'stock_image', 'generated_image', 'editorial_graphic', 'video', 'none' ) ),
							'role'                 => array( 'type' => 'string' ),
							'module_type'          => array( 'type' => 'string' ),
							'media_strategy'       => array( 'type' => 'string', 'enum' => array( 'stock', 'generated', 'diagram', 'none' ) ),
							'query'                => array( 'type' => 'string' ),
							'generation_prompt'    => array( 'type' => 'string' ),
							'rationale'            => array( 'type' => 'string' ),
							'source_paragraph_ids' => array(
								'type'     => 'array',
								'items'    => array( 'type' => 'string' ),
							),
						),
					),
				),
				'risks'                => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
				),
				'questions'            => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'string' ),
				),
				'cta_recommendation'   => array( 'type' => 'string' ),
				'editor_note'          => array( 'type' => 'string' ),
			),
		);
	}

	public function article_analysis_user_prompt( $input ) {
		$title          = isset( $input['title'] ) ? $input['title'] : '';
		$audience       = isset( $input['audience'] ) ? $input['audience'] : $this->options->get( 'default_audience' );
		$brand          = isset( $input['brand'] ) ? $input['brand'] : $this->options->get( 'default_brand_name' );
		$tone           = isset( $input['tone'] ) ? $input['tone'] : $this->options->get( 'default_tone' );
		$cta_goal       = isset( $input['cta_goal'] ) ? $input['cta_goal'] : '';
		$planning_notes = isset( $input['planning_notes'] ) ? $input['planning_notes'] : '';
		$paragraphs     = isset( $input['paragraphs'] ) && is_array( $input['paragraphs'] ) ? $input['paragraphs'] : array();

		$paragraph_text = $this->paragraph_text( $paragraphs );

		return implode(
			"\n\n",
			array_filter(
				array(
					'Article title: ' . $title,
					'Brand/client: ' . $brand,
					'Target audience: ' . $audience,
					'Tone: ' . $tone,
					'Commercial / CTA goal: ' . $cta_goal,
					$planning_notes ? 'Human planning notes or constraints: ' . $planning_notes : '',
					'Allowed module types: ' . implode( ', ', SchemaValidator::allowed_modules() ),
					"Module quality guidance:\n" . ModuleCatalog::planner_guidance(),
					'Keep the review bounded: at most 8 narrative beats, 24 section-map entries, 14 module recommendations, 8 media opportunities, 8 risks, and 8 questions. Use no more than 24 selective source paragraph IDs per item.',
					'Review goal: explain how the complete article should become a cohesive cornerstone story. Recommend a selective set of feature modules with reasons, identify the exact source sections each one supports, say whether the feature replaces or complements that prose, and propose concise stock searches separately from generation briefs. Prefer stock or no image; reserve generation for bespoke explanatory visuals. Human planning notes override earlier interpretations: never retain a question or risk that those notes answer or disprove. Native diagrams, cards, comparisons, timelines and steps do not need external image briefs. Keep the plan commercially useful, readable, and realistic for WordPress.',
					"Source paragraphs:\n" . implode( "\n\n", $paragraph_text ),
				)
			)
		);
	}

	public function story_planner_user_prompt( $input ) {
		$title       = isset( $input['title'] ) ? $input['title'] : '';
		$audience    = isset( $input['audience'] ) ? $input['audience'] : $this->options->get( 'default_audience' );
		$brand       = isset( $input['brand'] ) ? $input['brand'] : $this->options->get( 'default_brand_name' );
		$tone        = isset( $input['tone'] ) ? $input['tone'] : $this->options->get( 'default_tone' );
		$cta_goal    = isset( $input['cta_goal'] ) ? $input['cta_goal'] : '';
		$planning_notes = isset( $input['planning_notes'] ) ? $input['planning_notes'] : '';
		$analysis    = isset( $input['analysis'] ) && is_array( $input['analysis'] ) ? $input['analysis'] : array();
		$paragraphs  = isset( $input['paragraphs'] ) && is_array( $input['paragraphs'] ) ? $input['paragraphs'] : array();
		$max_modules = absint( $this->options->get( 'max_modules_per_story', 14 ) );

		$paragraph_text = $this->paragraph_text( $paragraphs );

		return implode(
			"\n\n",
			array_filter(
				array(
				'Article title: ' . $title,
				'Brand/client: ' . $brand,
				'Target audience: ' . $audience,
				'Tone: ' . $tone,
				'Commercial / CTA goal: ' . $cta_goal,
				$planning_notes ? 'Human planning notes or constraints: ' . $planning_notes : '',
				'Maximum modules: ' . $max_modules,
				! empty( $analysis ) ? "Editorial interpretation already reviewed by the editor:\n" . wp_json_encode( $analysis ) : '',
				'Allowed module types: ' . implode( ', ', SchemaValidator::allowed_modules() ),
				"Module quality guidance:\n" . ModuleCatalog::planner_guidance(),
				'Open with editorial_hero and standfirst. Give them different jobs: a precise promise, then the stakes for this reader. Do not repeat the first paragraph. StoryEngine retains all source prose.',
				'Read for the turning point, the hardest explanation and the strongest evidence. Choose a feature only if it helps the reader there. A short essay may need none. Never exceed 8. Reference only real source IDs. Never invent facts, attribution, metrics, quotes or destinations.',
				'Hard limits: maximum one horizontal_scrolly, maximum two pinned sections, maximum three generated image suggestions, maximum eight stock image suggestions.',
				'Media policy: prefer existing WordPress media and stock photography. Use generated images only for bespoke abstract concepts or explanatory graphics. Stock query must be 2-7 concrete visual nouns, not a scene-generation prompt, and must never contain internal role names, layout names, module IDs, form IDs, or words such as hero-atmosphere.',
				'Native-media boundary: do not emit assets for framework_cards, diagram_model, comparison_split, scrollpoints, or timeline. Their information design and icons are rendered by StoryEngine. Background imagery is allowed only for an explicitly image-capable module such as pull_quote, evidence_band, data_visual, editorial_text, sticky_steps, key_takeaway, or cta_band, and only when it materially helps the section.',
				'Rhythm for long systems explainers: assess whether two to four non-consecutive sections deserve a visual backdrop. Dense editorial_text needs a faint documentary image under a strong light veil; short practical, takeaway, or CTA sections may use a dark overlay. Vary the surface intentionally and never request an image for every module.',
				'For every non-text module, include a concise rationale field explaining why that module is better than normal prose.',
				'Do not plan duplicate representations of the same list, table, quote, process, or diagram. Always use source_treatment complement.',
				'Consider the previous and next module. Avoid adjacent card grids, repeated diagrams, and more than two consecutive light or dark sections.',
				'Closing cadence: when the final source-backed conclusion leads into the CTA, let it resolve the opening promise at a larger, calmer reading scale. Do not introduce a new framework there; make it feel like a deliberate closing thesis rather than another numbered section.',
				'End on the author’s conclusion. Only include a cta_band when the editor asks for one and supplies an explicit destination URL. Copy the exact URL. Keep its body under 36 words.',
				'Art-direction decision: choose exactly one treatment for art_direction.treatment: systems_explainer for processes and frameworks, editorial_archive for research and history, or cinematic_visual_essay for image-led human and place narratives. Describe one recurring visual motif and one motion grammar for the entire publication.',
				'Generated visual house style: ' . $this->options->get( 'visual_art_direction', 'restrained editorial photography and crisp information design' ) . '. Diagram style: ' . $this->options->get( 'diagram_art_direction', 'clean editorial diagrams, consistent line weight, no decorative text' ) . '.',
				'Use non-overlapping, ascending source paragraph ranges wherever possible. Do not omit the article conclusion or commercial CTA.',
				"Source paragraphs:\n" . implode( "\n\n", $paragraph_text ),
				)
			)
		);
	}

	private function paragraph_text( $paragraphs ) {
		$paragraph_text = array();
		foreach ( $paragraphs as $paragraph ) {
			if ( empty( $paragraph['id'] ) || empty( $paragraph['text'] ) ) {
				continue;
			}
			$text = preg_replace( '/\s+/', ' ', (string) $paragraph['text'] );
			$paragraph_text[] = $paragraph['id'] . ': ' . trim( $text );
		}

		return $paragraph_text;
	}
}
