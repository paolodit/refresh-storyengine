<?php
/**
 * Publication-quality regression checks.
 *
 * Run with: php tests/story-quality-smoke.php
 */

define( 'ABSPATH', __DIR__ );

require dirname( __DIR__ ) . '/includes/AI/StoryQuality.php';

use Refresh\StoryEngine\AI\StoryQuality;

function rse_quality_schema( $module ) {
	return array(
		'modules' => array(
			array(
				'id'              => 'hero',
				'type'            => 'editorial_hero',
				'title'           => 'A concise story title',
				'approval_status' => 'pending',
			),
			$module,
		),
	);
}

$ready = rse_quality_schema(
	array(
		'id'              => 'proof',
		'type'            => 'evidence_band',
		'heading'         => 'The evidence in view',
		'items'           => array( array( 'value' => '49%', 'title' => 'Employees using AI' ) ),
		'approval_status' => 'approved',
	)
);
$result = StoryQuality::audit( $ready, true );
if ( empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected complete approved evidence to be publication-ready.\n" );
	exit( 1 );
}

$legacy_stat = $ready;
unset( $legacy_stat['modules'][1]['items'][0]['value'] );
$legacy_stat['modules'][1]['items'][0]['stat'] = '49%';
$result = StoryQuality::audit( $legacy_stat, true );
if ( empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected a legacy stat alias to remain visibly usable.\n" );
	exit( 1 );
}

$missing_value = $ready;
$missing_value['modules'][1]['items'][0]['value'] = '';
$result = StoryQuality::audit( $missing_value, true );
if ( ! empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected evidence without a visible value to block publication.\n" );
	exit( 1 );
}

$placeholder = $ready;
$placeholder['modules'][1]['items'][0]['note'] = 'Source qualification required beneath figure.';
$result = StoryQuality::audit( $placeholder, true );
if ( ! empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected reader-facing production notes to block publication.\n" );
	exit( 1 );
}

$long_heading = $ready;
$long_heading['modules'][1]['heading'] = str_repeat( 'This heading behaves like a paragraph rather than a display label. ', 4 );
$result = StoryQuality::audit( $long_heading, true );
if ( ! empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected paragraph-length headings to block publication.\n" );
	exit( 1 );
}

$pending = $ready;
$pending['modules'][1]['approval_status'] = 'pending';
$result = StoryQuality::audit( $pending, true );
if ( ! empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected an unreviewed feature module to block publication.\n" );
	exit( 1 );
}

$matrix = rse_quality_schema(
	array(
		'id'              => 'decision_matrix',
		'type'            => 'data_visual',
		'heading'         => 'Four decision shapes',
		'presentation'    => 'decision_paths',
		'points'          => array(
			array( 'decision_shape' => 'Audit', 'human_role' => 'Review exceptions' ),
			array( 'decision_shape' => 'Explore', 'human_role' => 'Lead the decision' ),
		),
		'approval_status' => 'approved',
	)
);
$result = StoryQuality::audit( $matrix, true );
if ( empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected a labelled decision matrix to pass without invented numeric values.\n" );
	exit( 1 );
}

$missing_source = $ready;
$missing_source['plan']['source_coverage'] = array(
	'coverage_percent'     => 50,
	'missing_paragraph_ids' => array( 'p2' ),
);
$result = StoryQuality::audit( $missing_source, true );
if ( ! empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected incomplete source coverage to block publication.\n" );
	exit( 1 );
}

$comparison = rse_quality_schema(
	array(
		'id'              => 'comparison',
		'type'            => 'comparison_split',
		'heading'         => 'Policy and path',
		'left'            => array( 'title' => 'Policy without a path', 'body' => '' ),
		'right'           => array( 'title' => 'A paved AI path', 'body' => 'A controlled route that people can actually use.' ),
		'approval_status' => 'approved',
	)
);
$result = StoryQuality::audit( $comparison, true );
if ( ! empty( $result['ready'] ) ) {
	fwrite( STDERR, "Expected an empty comparison panel to block publication.\n" );
	exit( 1 );
}

echo "Story quality smoke test passed.\n";
