<?php
/**
 * Minimal schema validator smoke test.
 *
 * Run with: php tests/schema-validator-smoke.php
 */

define( 'ABSPATH', __DIR__ );

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $value ) {
		$value = strtolower( (string) $value );
		return preg_replace( '/[^a-z0-9_\-]/', '', $value );
	}
}

require dirname( __DIR__ ) . '/includes/Renderer/ModuleCatalog.php';
require dirname( __DIR__ ) . '/includes/Renderer/StoryTreatments.php';
require dirname( __DIR__ ) . '/includes/AI/SchemaValidator.php';
require dirname( __DIR__ ) . '/includes/AI/StoryPlanner.php';

use Refresh\StoryEngine\AI\SchemaValidator;
use Refresh\StoryEngine\AI\StoryPlanner;
use Refresh\StoryEngine\Renderer\StoryTreatments;

$schema = StoryPlanner::demo_schema();
$result = SchemaValidator::validate( $schema );

if ( empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected demo schema to be valid.\n" . implode( "\n", $result['errors'] ) . "\n" );
	exit( 1 );
}

$schema['modules'][0]['type'] = 'unsupported_module';
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected unsupported module type to fail validation.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
$schema['modules'][0]['heading'] = array( 'not', 'scalar' );
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected malformed module fields to fail validation.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
$schema['modules'][0]['motion'] = array( 'preset' => array( 'not', 'scalar' ) );
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected malformed nested motion fields to fail validation.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
if ( empty( $schema['assets'] ) ) {
	$schema['assets'][] = array(
		'id'     => 'smoke_asset',
		'type'   => 'image',
		'status' => 'suggested',
		'role'   => 'hero',
		'alt'    => '',
	);
}
$schema['assets'][0]['id'] = array( 'not', 'an', 'id' );
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected a non-scalar asset ID to fail validation without a PHP error.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
if ( empty( $schema['assets'] ) ) {
	$schema['assets'][] = array(
		'id'     => 'legacy_asset',
		'type'   => 'image',
		'status' => 'suggested',
		'role'   => 'hero',
		'alt'    => '',
	);
}
$schema['assets'][0]['optimisation'] = '';
$schema['assets'][0]['wp_media_id'] = '';
$schema['plan']['editorial_review'] = 'Legacy narrative editorial review.';
$result = SchemaValidator::validate( $schema );

if ( empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected legacy empty asset metadata and string editorial reviews to remain valid.\n" . implode( "\n", $result['errors'] ) . "\n" );
	exit( 1 );
}

$schema['assets'][0]['optimisation'] = 'unexpected non-empty metadata';
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected non-empty scalar optimisation metadata to fail validation.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
$duplicate = $schema['modules'][0];
$duplicate['id'] = strtoupper( $schema['modules'][0]['id'] );
$schema['modules'][] = $duplicate;
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected canonically duplicated module IDs to fail validation.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
$schema['modules'] = array_fill( 0, SchemaValidator::MAX_MODULES + 1, $schema['modules'][0] );
foreach ( $schema['modules'] as $index => $module ) {
	$schema['modules'][ $index ]['id'] = 'limit_module_' . $index;
}
$result = SchemaValidator::validate( $schema );

if ( ! empty( $result['valid'] ) ) {
	fwrite( STDERR, "Expected the hard module limit to fail validation.\n" );
	exit( 1 );
}

$limits = SchemaValidator::validate_resource_limits( $schema );
if ( ! empty( $limits['valid'] ) ) {
	fwrite( STDERR, "Expected oversized provider module collections to fail before normalization.\n" );
	exit( 1 );
}

$nested = array( 'value' => 'safe' );
for ( $depth = 0; $depth <= SchemaValidator::MAX_TREE_DEPTH; ++$depth ) {
	$nested = array( 'child' => $nested );
}
$limits = SchemaValidator::validate_resource_limits( $nested );
if ( ! empty( $limits['valid'] ) ) {
	fwrite( STDERR, "Expected deeply nested provider data to fail resource validation.\n" );
	exit( 1 );
}

$schema = StoryPlanner::demo_schema();
$schema['modules'][] = array(
	'id'                   => 'smoke_diagram',
	'type'                 => 'diagram_model',
	'heading'              => 'A model',
	'nodes'                => array( array( 'title' => 'Start', 'body' => 'Begin here.' ) ),
	'source_paragraph_ids' => array( 'p1' ),
	'approval_status'      => 'approved',
);
$schema['modules'][] = array(
	'id'                   => 'smoke_steps',
	'type'                 => 'sticky_steps',
	'heading'              => 'A process',
	'steps'                => array( array( 'title' => 'Start', 'body' => 'Begin here.' ) ),
	'source_paragraph_ids' => array( 'p1' ),
	'approval_status'      => 'approved',
);

if ( 'systems_explainer' !== StoryTreatments::infer( $schema ) ) {
	fwrite( STDERR, "Expected process-heavy stories to use the systems explainer treatment.\n" );
	exit( 1 );
}

echo "Schema validator smoke test passed.\n";
