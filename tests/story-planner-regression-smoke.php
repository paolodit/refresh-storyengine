<?php
/**
 * Source-fidelity and review-regeneration regression checks.
 *
 * Run with: php tests/story-planner-regression-smoke.php
 */

define( 'ABSPATH', __DIR__ );

function __( $value ) { return $value; }
function esc_html__( $value ) { return htmlspecialchars( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( strip_tags( (string) $value ) ) ), '-' ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_list_pluck( $items, $field ) { return array_map( static function ( $item ) use ( $field ) { return isset( $item[ $field ] ) ? $item[ $field ] : null; }, $items ); }
function absint( $value ) { return abs( (int) $value ); }
function get_bloginfo( $field ) { return 'UTF-8'; }

require dirname( __DIR__ ) . '/includes/Security/Sanitizer.php';
require dirname( __DIR__ ) . '/includes/AI/StoryPlanner.php';
require dirname( __DIR__ ) . '/includes/Renderer/IconRegistry.php';
require dirname( __DIR__ ) . '/includes/Renderer/StoryTreatments.php';
require dirname( __DIR__ ) . '/includes/Renderer/SceneComposer.php';
require dirname( __DIR__ ) . '/includes/Renderer/Renderer.php';

use Refresh\StoryEngine\AI\StoryPlanner;
use Refresh\StoryEngine\Renderer\IconRegistry;
use Refresh\StoryEngine\Renderer\SceneComposer;
use Refresh\StoryEngine\Renderer\Renderer;
use Refresh\StoryEngine\Security\Sanitizer;

$renderer = ( new ReflectionClass( Renderer::class ) )->newInstanceWithoutConstructor();
$compose = new ReflectionMethod( Renderer::class, 'prepare_modules_for_render' );
$compose->setAccessible( true );
$line = 'The pilot appears to have reduced delays for everyone.';
$source = array(
	'type' => 'editorial_text',
	'source_preserved' => true,
	'source_paragraph_ids' => array( 'p1', 'p2', 'p3', 'p4', 'p5' ),
	'body' => '<p>' . $line . ' But the final review found no change.</p><p>Other context.</p>',
);
$comparison = array( 'type' => 'comparison_split', 'source_treatment' => 'replace', 'source_paragraph_ids' => array( 'p1', 'p2', 'p3' ) );
$quote = array( 'type' => 'pull_quote', 'source_paragraph_ids' => array( 'p1' ), 'quote' => $line );
foreach ( array( $comparison, $quote, $quote + array( 'disabled' => true ) ) as $feature ) {
	$output = $compose->invoke( $renderer, array( $source, $feature ) );
	if ( ( $output[0]['body'] ?? '' ) !== $source['body'] ) {
		fwrite( STDERR, "An overlapping feature removed the original paragraph or its qualification.\n" );
		exit( 1 );
	}
}

$allowed_story_html = Sanitizer::story_allowed_html();
if ( ! isset( $allowed_story_html['div']['class'] ) ) {
	fwrite( STDERR, "Expected editorial grouping wrappers to survive safe story sanitization.\n" );
	exit( 1 );
}

foreach ( array( 'href', 'target', 'rel' ) as $link_attribute ) {
	if ( ! isset( $allowed_story_html['a'][ $link_attribute ] ) ) {
		fwrite( STDERR, "Expected safe source links to retain href, target, and rel attributes.\n" );
		exit( 1 );
	}
}

$legacy = "Sample &amp;amp; Co\n&gt; An editorial statement";
$clean  = Sanitizer::source_text( $legacy );
if ( "Sample & Co\n> An editorial statement" !== $clean || $clean !== Sanitizer::source_text( $clean ) ) {
	fwrite( STDERR, "Expected repeated source saves to be entity-idempotent.\n" );
	exit( 1 );
}

$planner = ( new ReflectionClass( StoryPlanner::class ) )->newInstanceWithoutConstructor();
$invoke = static function ( $name, $args = array() ) use ( $planner ) {
	$method = new ReflectionMethod( StoryPlanner::class, $name );
	$method->setAccessible( true );
	return $method->invokeArgs( $planner, $args );
};

$paragraphs = array(
	array( 'id' => 'p1', 'type' => 'heading', 'level' => 1, 'heading' => 'Document title', 'text' => '# Document title', 'html' => '<h3>Document title</h3>' ),
	array( 'id' => 'p2', 'type' => 'heading', 'level' => 1, 'heading' => 'Visibility', 'text' => '# Visibility', 'html' => '<h3>Visibility</h3>' ),
	array( 'id' => 'p3', 'type' => 'paragraph', 'level' => 0, 'text' => 'Can the organisation see its material AI use?', 'html' => '<p>Can the organisation see its material AI use?</p>' ),
);
$sections = $invoke( 'source_sections', array( $paragraphs, 'Document title' ) );
if ( 1 !== count( $sections ) || 'Visibility' !== $sections[0]['module']['heading'] || array( 'p2', 'p3' ) !== $sections[0]['module']['source_paragraph_ids'] ) {
	fwrite( STDERR, "Expected meaningful level-one headings to survive source composition.\n" );
	exit( 1 );
}

$closing_paragraphs = array(
	array( 'id' => 'p16', 'type' => 'heading', 'level' => 2, 'heading' => 'See the use.', 'text' => '## See the use.', 'html' => '<h4>See the use.</h4>' ),
	array( 'id' => 'p17', 'type' => 'heading', 'level' => 2, 'heading' => 'Shape the path.', 'text' => '## Shape the path.', 'html' => '<h4>Shape the path.</h4>' ),
	array( 'id' => 'p18', 'type' => 'heading', 'level' => 2, 'heading' => 'Test the evidence.', 'text' => '## Test the evidence.', 'html' => '<h4>Test the evidence.</h4>' ),
	array( 'id' => 'p19', 'type' => 'paragraph', 'level' => 0, 'text' => 'That is how governance becomes confidence.', 'html' => '<p>That is how governance becomes confidence.</p>' ),
);
$closing_sections = $invoke( 'source_sections', array( $closing_paragraphs, '' ) );
if ( 1 !== count( $closing_sections ) || 'See the use. Shape the path. Test the evidence.' !== $closing_sections[0]['module']['heading'] || false !== strpos( $closing_sections[0]['module']['body'], 'heading only' ) ) {
	fwrite( STDERR, "Expected consecutive heading-only blocks to merge into the next substantive section.\n" );
	exit( 1 );
}

$scenario_paragraphs = array(
	array( 'id' => 'p1', 'type' => 'heading', 'level' => 2, 'heading' => 'Responsible AI', 'text' => '## Responsible AI', 'html' => '<h4>Responsible AI</h4>' ),
	array( 'id' => 'p2', 'type' => 'paragraph', 'level' => 0, 'text' => 'Organisations need practical routes.', 'html' => '<p>Organisations need practical routes.</p>' ),
	array( 'id' => 'p3', 'type' => 'paragraph', 'level' => 0, 'text' => 'It is Monday morning. A manager has a deadline.', 'html' => '<p><strong>It is Monday morning. A manager has a deadline.</strong></p>' ),
	array( 'id' => 'p4', 'type' => 'paragraph', 'level' => 0, 'text' => 'The organisation has an AI policy.', 'html' => '<p>The organisation has an AI policy.</p>' ),
	array( 'id' => 'p5', 'type' => 'paragraph', 'level' => 0, 'text' => 'So the manager removes the names.', 'html' => '<p>So the manager removes the names.</p>' ),
	array( 'id' => 'p6', 'type' => 'paragraph', 'level' => 0, 'text' => 'They are not trying to evade governance. They are trying to do their job.', 'html' => '<p>They are not trying to evade governance. They are trying to do their job.</p>' ),
	array( 'id' => 'p7', 'type' => 'paragraph', 'level' => 0, 'text' => 'That distinction matters.', 'html' => '<p>That distinction matters.</p>' ),
);
$scenario_sections = $invoke( 'source_sections', array( $scenario_paragraphs, '' ) );
$scenario_body = $scenario_sections[0]['module']['body'];
if ( 1 !== substr_count( $scenario_body, 'rse-source-scenario' ) || false === strpos( $scenario_body, 'The organisation has an AI policy.' ) || false === strpos( $scenario_body, 'They are trying to do their job.' ) || false === strpos( $scenario_body, "</div>\n<p>That distinction matters.</p>" ) ) {
	fwrite( STDERR, "Expected a time-anchored scenario to keep its complete action sequence in one presentation wrapper.\n" );
	exit( 1 );
}

$definition_blocks = $invoke(
	'group_editorial_definition_blocks',
	array(
		array(
			'<p>A better definition is:</p>',
			'<aside class="rse-key-statement"><p>Shadow AI sits outside the organisation\'s line of sight.</p></aside>',
			'<p>The definition changes the assurance question.</p>',
		)
	)
);
if ( 2 !== count( $definition_blocks ) || false === strpos( $definition_blocks[0], 'rse-source-definition-break' ) || false === strpos( $definition_blocks[1], 'changes the assurance question' ) ) {
	fwrite( STDERR, "Expected a definition label and statement to form one source-backed visual chapter.\n" );
	exit( 1 );
}

$intro_byline = $invoke(
	'intro_byline',
	array(
		array(
			array( 'id' => 'p1', 'type' => 'heading', 'text' => '# Title' ),
			array( 'id' => 'p2', 'type' => 'paragraph', 'text' => 'Opening context.' ),
			array( 'id' => 'p3', 'type' => 'byline', 'text' => '**By Alex Example**' ),
		)
	)
);
if ( empty( $intro_byline ) || 'p3' !== $intro_byline['id'] ) {
	fwrite( STDERR, "Expected an introductory byline to move with the opening orientation.\n" );
	exit( 1 );
}

$standfirst_without_duplicate_byline = $invoke(
	'strip_intro_byline_from_standfirst',
	array(
		"By Alex Example, in conjunction with Sample &amp; Co.\n\nThe gap is between policy and usable routes.",
		'By Alex Example, in conjunction with Sample & Co',
	)
);
if ( 'The gap is between policy and usable routes.' !== $standfirst_without_duplicate_byline ) {
	fwrite( STDERR, "Expected a promoted author note to be removed from standfirst copy.\n" );
	exit( 1 );
}

$decorated = $invoke(
	'apply_source_decorations',
	array(
		$sections,
		array(
			array(
				'type'                 => 'editorial_text',
				'heading'              => 'Visibility',
				'source_paragraph_ids' => array( 'p3' ),
				'asset_ids'            => array( 'asset_context' ),
				'surface_tone'         => 'dark',
			),
		)
	)
);
if ( array( 'asset_context' ) !== $decorated[0]['module']['asset_ids'] || 'dark' !== $decorated[0]['module']['surface_tone'] ) {
	fwrite( STDERR, "Expected editorial-text art direction to decorate exact source copy.\n" );
	exit( 1 );
}

$coverage = $invoke(
	'source_coverage',
	array(
		$paragraphs,
		array( array( 'source_paragraph_ids' => array( 'p1', 'p2' ) ) ),
	)
);
if ( array( 'p3' ) !== $coverage['missing_paragraph_ids'] || 66.7 !== $coverage['coverage_percent'] ) {
	fwrite( STDERR, "Expected coverage to report the genuinely omitted source block.\n" );
	exit( 1 );
}

$review_items = array(
	'Does the article introduce a four-layer model or four design principles?',
	'Confirm the CTA destination.',
);
$filtered = $invoke(
	'filter_review_items_resolved_by_notes',
	array( $review_items, 'The article has no four-layer model or four design principles. Disregard any review item suggesting otherwise.' )
);
if ( array( 'Confirm the CTA destination.' ) !== $filtered ) {
	fwrite( STDERR, "Expected an explicitly disproved review question to be removed.\n" );
	exit( 1 );
}

if ( $invoke( 'layout_uses_assets', array( 'framework_cards' ) ) || ! $invoke( 'layout_uses_assets', array( 'key_takeaway' ) ) || ! $invoke( 'layout_uses_assets', array( 'cta_band' ) ) ) {
	fwrite( STDERR, "Expected native cards to reject external assets and earned closing modules to accept a backdrop.\n" );
	exit( 1 );
}

$quote_html = $invoke( 'source_block_html', array( '> Assurance tests whether the review could find the important error.', 'quote', 0 ) );
if ( false === strpos( $quote_html, 'rse-key-statement' ) || false !== strpos( $quote_html, '<blockquote' ) ) {
	fwrite( STDERR, "Expected unattributed source emphasis to render as a statement, not a quotation.\n" );
	exit( 1 );
}

$bold_statement_html = $invoke( 'source_block_html', array( '> **The word “reviewed” describes an activity. Assurance tests whether the review could find the important error.**', 'quote', 0 ) );
if ( false === strpos( $bold_statement_html, 'rse-key-statement' ) || false !== strpos( $bold_statement_html, '<cite' ) || false === strpos( $bold_statement_html, '<strong>' ) ) {
	fwrite( STDERR, "Expected a one-line bold statement to remain statement copy, not become an empty quotation with a citation.\n" );
	exit( 1 );
}

$attributed_quote_html = $invoke( 'source_block_html', array( "> Assurance is a testable claim.\n> **Alex Example**", 'quote', 0 ) );
if ( false === strpos( $attributed_quote_html, '<blockquote' ) || false === strpos( $attributed_quote_html, '<cite>Alex Example</cite>' ) ) {
	fwrite( STDERR, "Expected a separate bold attribution line to remain a genuine quotation citation.\n" );
	exit( 1 );
}

$expected_icons = array(
	'Humans review important outputs'                   => 'users',
	'Sensitive information stays within our environment' => 'key',
	'Our AI supplier is appropriately controlled'      => 'package',
	'The system continues to perform as intended'      => 'chart',
);
foreach ( $expected_icons as $title => $expected_icon ) {
	if ( $expected_icon !== IconRegistry::for_content( $title, 'Examine evidence and test the claim.' ) ) {
		fwrite( STDERR, "Expected distinct semantic icons for assurance-test cards.\n" );
		exit( 1 );
	}
}

if ( 'eye' !== IconRegistry::for_content( 'Visibility', 'Supplier AI identification and staff declarations.' ) || 'clipboard_check' !== IconRegistry::for_content( 'Proof', 'Supplier assurance and independent review.' ) ) {
	fwrite( STDERR, "Expected a card title to take precedence over incidental keywords in its body.\n" );
	exit( 1 );
}

$composed = ( new SceneComposer() )->compose(
	array(
		array(
			'id'               => 'source_dark_media',
			'type'             => 'editorial_text',
			'source_preserved' => true,
			'asset_ids'        => array( 'asset_dark_backdrop' ),
			'surface_tone'     => 'dark',
			'layout_variant'   => 'media-break-wide',
		),
		array(
			'id'           => 'dark_sticky_steps',
			'type'         => 'sticky_steps',
			'asset_ids'    => array( 'asset_steps_backdrop' ),
			'surface_tone' => 'dark',
		),
	),
	'systems_explainer'
);
if ( 'dark' !== $composed[0]['surface_tone'] || 'media-break-wide' !== $composed[0]['layout_variant'] || 'dark' !== $composed[1]['surface_tone'] ) {
	fwrite( STDERR, "Expected an asset-bearing module to retain its saved overlay and media-placement direction.\n" );
	exit( 1 );
}

if ( 'dark' !== $invoke( 'asset_surface_direction', array( array( 'id' => 'asset-review-dark', 'rationale' => 'Use a darkened workplace image.' ) ) ) || 'paper' !== $invoke( 'asset_surface_direction', array( array( 'rationale' => 'Use a faint image under a strong white veil.' ) ) ) ) {
	fwrite( STDERR, "Expected clear asset art direction to set the linked module surface tone.\n" );
	exit( 1 );
}

echo "Story planner regression smoke test passed.\n";
