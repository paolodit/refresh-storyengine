<?php
/**
 * Editorial module catalog.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ModuleCatalog {
	public static function all() {
		return array(
			'editorial_hero'        => self::def( 'Editorial Hero', 'opener', 'Make the subject, promise, and visual tone unmistakable in the first viewport.', 'Use for every story unless the host template already supplies a strong hero.', 'Do not bury the thesis behind decorative media.', array( 'id', 'type', 'title', 'source_paragraph_ids' ), array( 'eyebrow', 'subtitle', 'asset_ids', 'motion' ), 'slow_zoom or fade_up, low intensity' ),
			'standfirst'            => self::def( 'Standfirst', 'opener', 'Give the reader a concise promise and reason to continue.', 'Use after the hero to orient readers before richer modules.', 'Do not duplicate the hero subtitle word for word.', array( 'id', 'type', 'body', 'source_paragraph_ids' ), array( 'approval_status' ), 'none or fade_up' ),
			'editorial_text'        => self::def( 'Editorial Text', 'context', 'Preserve readable, authoritative article flow.', 'Use frequently; at least half the story should remain normal editorial text. On a long story, an occasional faint documentary backdrop can create an intentional rhythm break.', 'Do not fragment every paragraph into visual blocks, place backdrops on consecutive sections, or add unrelated decoration.', array( 'id', 'type', 'body', 'source_paragraph_ids' ), array( 'heading', 'asset_ids' ), 'none' ),
			'chapter_marker'        => self::def( 'Chapter Marker', 'shift', 'Signal a major turn in the argument.', 'Use at narrative pivots, especially before a framework or proof section.', 'Do not use as generic decoration between short paragraphs.', array( 'id', 'type', 'heading', 'source_paragraph_ids' ), array( 'eyebrow', 'body' ), 'fade_up, low intensity' ),
			'pull_quote'            => self::def( 'Pull Quote', 'quote_candidate', 'Elevate a genuinely strong sentence.', 'Use only when the source article contains a crisp, quotable line. In cinematic stories one pull quote may use a quiet image or ambient video backdrop.', 'Do not invent quotes, quote weak generic claims, or use moving media behind dense copy.', array( 'id', 'type', 'quote', 'source_paragraph_ids' ), array( 'source', 'asset_ids' ), 'fade_up' ),
			'image_quote_overlay'   => self::def( 'Image Quote Overlay', 'visual_metaphor', 'Combine an emotional statement with an approved image.', 'Use for a high-level, resonant line that benefits from atmosphere.', 'Do not use for dense facts, legal claims, or unsupported assertions.', array( 'id', 'type', 'quote', 'source_paragraph_ids' ), array( 'asset_ids', 'eyebrow' ), 'slow_zoom, low intensity' ),
			'full_bleed_image'      => self::def( 'Full Bleed Image', 'visual_metaphor', 'Create an editorial pause and sense of scale.', 'Use when an approved image carries context or emotional weight.', 'Do not use stock-like imagery just to fill space.', array( 'id', 'type', 'asset_ids', 'source_paragraph_ids' ), array( 'caption' ), 'parallax_soft when allowed' ),
			'image_text_split'      => self::def( 'Image/Text Split', 'example', 'Pair an example or explanation with relevant visual evidence.', 'Use for case examples, scenarios, or concept explanations.', 'Do not place unrelated stock imagery beside strategic copy.', array( 'id', 'type', 'body', 'source_paragraph_ids' ), array( 'heading', 'asset_ids' ), 'fade_up' ),
			'sticky_steps'          => self::def( 'Sticky Steps', 'process', 'Hold context while the reader moves through a process.', 'Use for 3-6 sequential steps that need explanation. A single restrained ambient video can turn an earned checklist into a cinematic chapter.', 'Do not pin long prose, one-step ideas, or busy video that competes with the text.', array( 'id', 'type', 'heading', 'steps', 'source_paragraph_ids' ), array( 'body', 'asset_ids' ), 'pinned, disabled on mobile' ),
			'horizontal_scrolly'    => self::def( 'Horizontal Scrolly', 'framework', 'Turn 3-6 related panels into a paced sequence.', 'Use for principles, conditions, or side-by-side concepts.', 'Use at most once per story unless explicitly justified.', array( 'id', 'type', 'heading', 'panels', 'source_paragraph_ids' ), array( 'asset_ids', 'mobile', 'motion' ), 'scrub_x, medium max' ),
			'scrollpoints'          => self::def( 'Scrollpoints', 'process', 'Reveal compact points in a vertical reading flow.', 'Use as a lower-motion alternative to pinned scrolly.', 'Do not use where a normal list is clearer.', array( 'id', 'type', 'points', 'source_paragraph_ids' ), array( 'heading' ), 'fade_up stagger' ),
			'timeline'              => self::def( 'Timeline', 'process', 'Make chronology central and scannable.', 'Use only when sequence over time matters.', 'Do not force non-chronological frameworks into a timeline.', array( 'id', 'type', 'items', 'source_paragraph_ids' ), array( 'heading' ), 'fade_up' ),
			'comparison_split'      => self::def( 'Comparison Split', 'comparison', 'Clarify before/after, old/new, or misconception/reality.', 'Use when contrast is central to the article argument. One restrained full-width backdrop may support an earned visual metaphor.', 'Do not use for two unrelated ideas or add imagery by default.', array( 'id', 'type', 'left', 'right', 'source_paragraph_ids' ), array( 'heading', 'asset_ids', 'backdrop_tone' ), 'none or fade_up' ),
			'framework_cards'       => self::def( 'Framework Cards', 'framework', 'Make a model, pillars, or principles easy to scan.', 'Use for 3-6 non-sequential framework items. A single subdued backdrop may create a deliberate chapter break when card legibility is protected.', 'Do not use as generic card clutter or create an image slot for every framework.', array( 'id', 'type', 'cards', 'source_paragraph_ids' ), array( 'heading', 'asset_ids', 'backdrop_tone' ), 'fade_up stagger' ),
			'evidence_band'         => self::def( 'Evidence Band', 'evidence', 'Cluster proof points without interrupting the article.', 'Use for stats, observations, or article-supported proof. A quiet contextual backdrop may unify a compact evidence chapter.', 'Do not invent external evidence or let imagery compete with values.', array( 'id', 'type', 'items', 'source_paragraph_ids' ), array( 'heading', 'asset_ids' ), 'fade_up' ),
			'data_visual'           => self::def( 'Data Visual', 'data_point', 'Render a small number of factual data points clearly.', 'Use only when the article contains concrete numbers or a source-backed decision matrix. A faint contextual image may support a cinematic matrix.', 'Do not imply precision where the source is qualitative or let the backdrop reduce legibility.', array( 'id', 'type', 'points', 'source_paragraph_ids' ), array( 'heading', 'notes', 'asset_ids' ), 'none' ),
			'diagram_model'         => self::def( 'Diagram / Model', 'framework', 'Explain relationships, loops, layers, or systems.', 'Use when a visual model makes the argument easier to understand.', 'Do not use for linear lists.', array( 'id', 'type', 'nodes', 'source_paragraph_ids' ), array( 'heading', 'relationships' ), 'fade_up, low intensity' ),
			'callout_overlay'       => self::def( 'Callout Overlay', 'example', 'Annotate an image or model with editor-approved callouts.', 'Use when specific regions or details matter.', 'Do not hide essential information behind hover-only interactions.', array( 'id', 'type', 'callouts', 'source_paragraph_ids' ), array( 'asset_ids' ), 'fade_up, no hover dependency' ),
			'motion_layer'          => self::def( 'Motion Layer', 'visual_metaphor', 'Add subtle layered motion to a visual concept.', 'Use sparingly for high-value editorial moments.', 'Do not use where reduced motion or mobile fallback would remove the meaning.', array( 'id', 'type', 'body', 'source_paragraph_ids' ), array( 'heading', 'asset_ids' ), 'parallax_soft, disabled on reduce' ),
			'video_interlude'       => self::def( 'Video Interlude', 'video_moment', 'Use video as a meaningful break or proof moment.', 'Use with poster, caption, and clear relevance.', 'Do not autoplay with audio.', array( 'id', 'type', 'asset_ids', 'source_paragraph_ids' ), array( 'heading', 'body' ), 'none' ),
			'video_background'      => self::def( 'Video Background', 'video_moment', 'Create a cinematic but readable section.', 'Use only for muted looping ambient video with fallback poster.', 'Disable on mobile unless explicitly approved.', array( 'id', 'type', 'asset_ids', 'source_paragraph_ids' ), array( 'heading', 'body' ), 'background_loop muted' ),
			'stock_image_panel'     => self::def( 'Stock Image Panel', 'visual_metaphor', 'Render approved stock imagery with attribution.', 'Use for approved Pexels/Unsplash assets where client-owned media is unavailable.', 'Do not render unapproved search results.', array( 'id', 'type', 'asset_ids', 'source_paragraph_ids' ), array( 'heading', 'body' ), 'fade_up' ),
			'generated_image_panel' => self::def( 'Generated Image Panel', 'visual_metaphor', 'Use an approved AI-generated image for abstract concepts.', 'Use after explicit generation approval and editorial review.', 'Do not generate people, brands, logos, or factual scenes without approval.', array( 'id', 'type', 'asset_ids', 'source_paragraph_ids' ), array( 'heading', 'body', 'prompt' ), 'fade_up' ),
			'editorial_gallery'     => self::def( 'Editorial Gallery', 'example', 'Show a curated set of approved images.', 'Use for multiple related visuals where comparison or breadth matters.', 'Do not use as a dumping ground for search results.', array( 'id', 'type', 'asset_ids', 'source_paragraph_ids' ), array( 'heading' ), 'fade_up stagger' ),
			'key_takeaway'          => self::def( 'Key Takeaway', 'conclusion', 'Crystallize the point the reader should remember.', 'Use near the end or after a complex framework. A single quiet backdrop can make an earned closing thesis feel deliberate.', 'Do not introduce new unsupported claims or use decorative imagery that weakens the point.', array( 'id', 'type', 'body', 'source_paragraph_ids' ), array( 'heading', 'asset_ids' ), 'fade_up' ),
			'cta_band'              => self::def( 'CTA Band', 'cta', 'Invite the next action without breaking editorial trust.', 'Use at the end of every commercially oriented story.', 'Do not make the CTA louder than the story promise.', array( 'id', 'type', 'heading', 'source_paragraph_ids' ), array( 'asset_ids', 'body', 'button_text', 'button_url' ), 'none' ),
		);
	}

	public static function keys() {
		return array_keys( self::all() );
	}

	public static function get( $key ) {
		$all = self::all();
		$key = sanitize_key( $key );

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function starter_module( $key, $source_paragraph_ids = array() ) {
		$key = sanitize_key( $key );
		$source_paragraph_ids = is_array( $source_paragraph_ids ) && ! empty( $source_paragraph_ids ) ? array_values( $source_paragraph_ids ) : array( 'p1' );
		$module = array(
			'id'                   => wp_unique_id( 'module_' ),
			'type'                 => $key,
			'source_paragraph_ids' => $source_paragraph_ids,
			'approval_status'      => 'pending',
		);

		switch ( $key ) {
			case 'editorial_hero':
				return array_merge( $module, array( 'eyebrow' => 'Story', 'title' => 'Working story title', 'subtitle' => 'A concise promise for the reader.' ) );
			case 'standfirst':
				return array_merge( $module, array( 'body' => 'A short standfirst that tells readers why this story is worth their time.' ) );
			case 'editorial_text':
				return array_merge( $module, array( 'heading' => 'Editorial section', 'body' => 'Plain editorial text remains the spine of the story.' ) );
			case 'chapter_marker':
				return array_merge( $module, array( 'eyebrow' => 'Chapter', 'heading' => 'A meaningful shift', 'body' => 'Use chapter markers only when the argument turns.' ) );
			case 'pull_quote':
				return array_merge( $module, array( 'quote' => 'A strong sourced line belongs here.', 'source' => 'Source article' ) );
			case 'image_quote_overlay':
				return array_merge( $module, array( 'eyebrow' => 'Overlay', 'quote' => 'A visual quote should sharpen the idea.', 'asset_ids' => array( 'asset_placeholder' ) ) );
			case 'full_bleed_image':
				return array_merge( $module, array( 'asset_ids' => array( 'asset_placeholder' ), 'caption' => 'Approved image caption.' ) );
			case 'image_text_split':
				return array_merge( $module, array( 'heading' => 'Image and explanation', 'body' => 'Pair a specific idea with relevant visual evidence.', 'asset_ids' => array( 'asset_placeholder' ) ) );
			case 'sticky_steps':
				return array_merge( $module, array( 'heading' => 'Sticky process', 'body' => 'Keep the context visible while the reader moves through steps.', 'steps' => self::starter_items( array( 'Analyse', 'Plan', 'Approve' ) ) ) );
			case 'horizontal_scrolly':
				return array_merge( $module, array( 'heading' => 'Paced sequence', 'panels' => self::starter_items( array( 'Context', 'Shift', 'Proof' ) ), 'mobile' => array( 'fallback' => 'stack' ) ) );
			case 'scrollpoints':
				return array_merge( $module, array( 'heading' => 'Scrollpoints', 'points' => self::starter_items( array( 'First point', 'Second point', 'Third point' ) ) ) );
			case 'timeline':
				return array_merge( $module, array( 'heading' => 'Timeline', 'items' => array( array( 'date' => 'Step 1', 'title' => 'Start', 'body' => 'The sequence begins.' ), array( 'date' => 'Step 2', 'title' => 'Change', 'body' => 'The situation evolves.' ), array( 'date' => 'Step 3', 'title' => 'Outcome', 'body' => 'The result becomes clear.' ) ) ) );
			case 'comparison_split':
				return array_merge( $module, array( 'heading' => 'Before and after', 'left' => array( 'title' => 'Before', 'body' => 'The old state.' ), 'right' => array( 'title' => 'After', 'body' => 'The improved state.' ) ) );
			case 'framework_cards':
				return array_merge( $module, array( 'heading' => 'Framework', 'cards' => self::starter_items( array( 'Principle one', 'Principle two', 'Principle three' ) ) ) );
			case 'evidence_band':
				return array_merge( $module, array( 'heading' => 'Evidence', 'items' => array( array( 'value' => '3', 'title' => 'Proof points', 'body' => 'Use only source-supported evidence.' ), array( 'value' => '1', 'title' => 'Clear claim', 'body' => 'Keep proof attached to the argument.' ), array( 'value' => '0', 'title' => 'Invented stats', 'body' => 'Do not add unsupported numbers.' ) ) ) );
			case 'data_visual':
				return array_merge( $module, array( 'heading' => 'Data visual', 'points' => array( array( 'value' => '3', 'label' => 'Data points' ), array( 'value' => '2', 'label' => 'Comparisons' ), array( 'value' => '1', 'label' => 'Main takeaway' ) ), 'notes' => 'Use source-backed numbers only.' ) );
			case 'diagram_model':
				return array_merge( $module, array( 'heading' => 'Model', 'nodes' => self::starter_items( array( 'Input', 'System', 'Output' ) ), 'relationships' => array( array( 'from' => 'Input', 'to' => 'System' ), array( 'from' => 'System', 'to' => 'Output' ) ) ) );
			case 'callout_overlay':
				return array_merge( $module, array( 'heading' => 'Callouts', 'asset_ids' => array( 'asset_placeholder' ), 'callouts' => self::starter_items( array( 'Detail one', 'Detail two', 'Detail three' ) ) ) );
			case 'motion_layer':
				return array_merge( $module, array( 'heading' => 'Motion layer', 'body' => 'Subtle motion should support the point and fall back cleanly.', 'asset_ids' => array( 'asset_placeholder' ), 'motion' => array( 'preset' => 'parallax_soft', 'intensity' => 'low' ) ) );
			case 'video_interlude':
				return array_merge( $module, array( 'heading' => 'Video interlude', 'body' => 'Use video only when it adds context, evidence, or atmosphere.', 'asset_ids' => array( 'asset_video_placeholder' ) ) );
			case 'video_background':
				return array_merge( $module, array( 'heading' => 'Video background', 'body' => 'Muted ambient video needs readable copy and a fallback.', 'asset_ids' => array( 'asset_video_placeholder' ) ) );
			case 'stock_image_panel':
				return array_merge( $module, array( 'heading' => 'Stock image panel', 'body' => 'Approved stock imagery should carry attribution metadata.', 'asset_ids' => array( 'asset_placeholder' ) ) );
			case 'generated_image_panel':
				return array_merge( $module, array( 'heading' => 'Generated image panel', 'body' => 'Generated imagery stays behind approval.', 'asset_ids' => array( 'asset_generated_placeholder' ), 'prompt' => 'Abstract editorial image, no text, no logos.' ) );
			case 'editorial_gallery':
				return array_merge( $module, array( 'heading' => 'Editorial gallery', 'asset_ids' => array( 'asset_gallery_1', 'asset_gallery_2', 'asset_gallery_3' ) ) );
			case 'key_takeaway':
				return array_merge( $module, array( 'heading' => 'Key takeaway', 'body' => 'State the useful idea the reader should remember.' ) );
			case 'cta_band':
				return array_merge( $module, array( 'heading' => 'Next step', 'body' => 'Invite a relevant action without overwhelming the editorial story.', 'button_text' => 'Continue', 'button_url' => '#' ) );
			default:
				return array_merge( $module, array( 'heading' => 'Story module', 'body' => 'Module body copy.' ) );
		}
	}

	public static function planner_guidance() {
		$lines = array();

		foreach ( self::all() as $key => $module ) {
			$lines[] = sprintf(
				'%1$s: role=%2$s; required=%5$s; recommended=%6$s; best use=%3$s; avoid=%4$s',
				$key,
				$module['role'],
				$module['best_use'],
				$module['avoid'],
				implode( ', ', $module['required'] ),
				implode( ', ', $module['recommended'] )
			);
		}

		return implode( "\n", $lines );
	}

	private static function def( $label, $role, $purpose, $best_use, $avoid, $required, $recommended, $motion ) {
		return array(
			'label'       => $label,
			'role'        => $role,
			'purpose'     => $purpose,
			'best_use'    => $best_use,
			'avoid'       => $avoid,
			'required'    => $required,
			'recommended' => $recommended,
			'motion'      => $motion,
		);
	}

	private static function starter_items( $titles ) {
		$items = array();

		foreach ( $titles as $title ) {
			$items[] = array(
				'title' => $title,
				'body'  => 'Replace this placeholder with source-backed copy.',
			);
		}

		return $items;
	}
}
