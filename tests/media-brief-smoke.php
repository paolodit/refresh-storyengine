<?php
/**
 * Media brief language regression checks.
 *
 * Run with: php tests/media-brief-smoke.php
 */

define( 'ABSPATH', __DIR__ );

function __( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }

require dirname( __DIR__ ) . '/includes/Media/MediaBrief.php';

use Refresh\StoryEngine\Media\MediaBrief;

$asset = array(
	'role'  => 'heroimageform01_hero_winter_begins',
	'type'  => 'image',
	'query' => 'heroatmosphere man operating laptop on top of',
	'alt'   => 'A man operating a laptop in an office.',
);

if ( 'Hero image' !== MediaBrief::role_label( $asset ) ) {
	fwrite( STDERR, "Expected a human hero label.\n" );
	exit( 1 );
}

if ( 'man operating laptop' !== MediaBrief::stock_query( $asset ) ) {
	fwrite( STDERR, "Expected planner jargon and dangling prepositions to be removed from stock search.\n" );
	exit( 1 );
}

$role_prefixed = array(
	'role'  => 'conceptualimageform07_mountain_pass_concept',
	'type'  => 'image',
	'query' => 'mountain pass concept a lone car on a foggy curved road',
	'alt'   => 'A lone car on a foggy curved road.',
);
if ( 'lone car on a foggy curved road' !== MediaBrief::stock_query( $role_prefixed ) ) {
	fwrite( STDERR, "Expected the editorial role phrase to be removed before limiting provider terms.\n" );
	exit( 1 );
}

$truncated = array(
	'role'  => 'frameworkbackgroundimageform08_four_moments_scrolly',
	'type'  => 'image',
	'query' => 'four moments scrolly a leadership team reviews printed evidence around a table',
	'alt'   => 'A leadership team reviews printed evidence around a table.',
);
if ( 'leadership team reviews printed evidence' !== MediaBrief::stock_query( $truncated ) ) {
	fwrite( STDERR, "Expected word limiting to remove newly exposed dangling prepositions.\n" );
	exit( 1 );
}

$fallback = $asset;
$fallback['query'] = 'Not recommended. Use approved client imagery.';
$fallback['alt'] = 'Professional businesswoman in elegant attire looks thoughtfully out a large office window.';
if ( 'businesswoman attire office window' !== MediaBrief::stock_query( $fallback ) ) {
	fwrite( STDERR, "Expected an unusable workflow note to fall back to concrete alt-text terms.\n" );
	exit( 1 );
}

if ( ! MediaBrief::generation_is_discouraged( 'Not recommended. Use stock photography.' ) ) {
	fwrite( STDERR, "Expected a stock-only instruction to disable image generation.\n" );
	exit( 1 );
}

echo "Media brief smoke test passed.\n";
