<?php
/**
 * Minimal LinkedIn article pack mapping smoke test.
 *
 * Run with: php tests/linkedin-article-pack-smoke.php
 */

define( 'ABSPATH', __DIR__ );

function __( $text ) {
	return $text;
}

function absint( $value ) {
	return abs( (int) $value );
}

function sanitize_key( $value ) {
	return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) );
}

function sanitize_title( $value ) {
	$value = strtolower( trim( wp_strip_all_tags( $value ) ) );
	return trim( preg_replace( '/[^a-z0-9]+/', '-', $value ), '-' );
}

function sanitize_file_name( $value ) {
	return preg_replace( '/[^a-zA-Z0-9._-]/', '-', (string) $value );
}

function wp_strip_all_tags( $value ) {
	return strip_tags( (string) $value );
}

function wp_list_pluck( $items, $field ) {
	return array_map( static function ( $item ) use ( $field ) { return isset( $item[ $field ] ) ? $item[ $field ] : null; }, $items );
}

function get_attached_file( $attachment_id ) {
	return 10 === (int) $attachment_id ? '/tmp/hero-image.webp' : ( 11 === (int) $attachment_id ? '/tmp/framework.png' : '' );
}

function wp_get_attachment_url( $attachment_id ) {
	return 'https://example.com/uploads/' . ( 10 === (int) $attachment_id ? 'hero-image.webp' : 'framework.png' );
}

function esc_url_raw( $value ) {
	return $value;
}

function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

function wp_kses( $value ) {
	return $value;
}

function wpautop( $value ) {
	return '<p>' . str_replace( "\n\n", '</p><p>', $value ) . '</p>';
}

function get_bloginfo() {
	return 'UTF-8';
}

require dirname( __DIR__ ) . '/includes/Media/AssetRepository.php';
require dirname( __DIR__ ) . '/includes/Publishing/LinkedInArticlePack.php';

use Refresh\StoryEngine\Publishing\LinkedInArticlePack;

$schema = array(
	'meta'    => array(
		'summary' => 'A concise summary for LinkedIn search and sharing.',
	),
	'source'  => array(
		'paragraphs' => array(
			array( 'id' => 'p1', 'type' => 'heading', 'level' => 1, 'heading' => 'Test article', 'text' => '# Test article', 'html' => '<h3>Test article</h3>' ),
			array( 'id' => 'p2', 'type' => 'heading', 'level' => 2, 'heading' => 'Why this matters', 'text' => '## Why this matters', 'html' => '<h3>Why this matters</h3>' ),
			array( 'id' => 'p3', 'type' => 'paragraph', 'level' => 0, 'text' => 'The complete source paragraph.', 'html' => '<p>The <strong>complete</strong> source paragraph.</p>' ),
			array( 'id' => 'p4', 'type' => 'table', 'level' => 0, 'text' => "Option | Result\n--- | ---\nOld | Slow\nNew | Clear", 'html' => '<table><tr><td>Old</td></tr></table>' ),
		),
	),
	'modules' => array(
		array( 'id' => 'hero', 'type' => 'editorial_hero', 'title' => 'Test article', 'asset_ids' => array( 'hero_asset' ), 'source_paragraph_ids' => array( 'p1' ), 'approval_status' => 'approved' ),
		array( 'id' => 'source_section_001', 'type' => 'editorial_text', 'heading' => 'Why this matters', 'source_preserved' => true, 'source_paragraph_ids' => array( 'p2', 'p3', 'p4' ), 'approval_status' => 'approved' ),
		array( 'id' => 'framework', 'type' => 'framework_cards', 'heading' => 'The framework', 'asset_ids' => array( 'framework_asset' ), 'source_paragraph_ids' => array( 'p3' ), 'approval_status' => 'approved' ),
	),
	'assets'  => array(
		array( 'id' => 'hero_asset', 'type' => 'image', 'status' => 'imported', 'wp_media_id' => 10, 'role' => 'hero image', 'alt' => 'Abstract opening visual.' ),
		array( 'id' => 'framework_asset', 'type' => 'image', 'status' => 'imported', 'wp_media_id' => 11, 'role' => 'framework diagram', 'module_id' => 'framework', 'alt' => 'Three-part framework diagram.' ),
		array( 'id' => 'rejected_asset', 'type' => 'image', 'status' => 'rejected', 'role' => 'unused' ),
	),
);

$pack = LinkedInArticlePack::build( $schema, 'Fallback source', 'A LinkedIn article title' );

if ( 2 !== count( $pack['media'] ) || empty( $pack['cover']['is_cover'] ) || '01-cover.webp' !== $pack['cover']['filename'] ) {
	fwrite( STDERR, "Expected a cover followed by one numbered body image.\n" );
	exit( 1 );
}

if ( false === strpos( $pack['body_html'], '[ADD 02 — FRAMEWORK DIAGRAM HERE]' ) ) {
	fwrite( STDERR, "Expected the body media marker to use the bundle number.\n" );
	exit( 1 );
}

if ( false !== strpos( $pack['body_html'], '<table' ) || false === strpos( $pack['body_html'], '<strong>Option:</strong> Old' ) ) {
	fwrite( STDERR, "Expected unsupported source tables to become LinkedIn-compatible lists.\n" );
	exit( 1 );
}

if ( false !== strpos( $pack['body_html'], '>Test article</h2>' ) ) {
	fwrite( STDERR, "Expected the source H1 to be omitted because LinkedIn has a separate title field.\n" );
	exit( 1 );
}

if ( strlen( $pack['seo_title'] ) > 60 || 'a-linkedin-article-title' !== $pack['slug'] ) {
	fwrite( STDERR, "Expected bounded SEO fields and a clean URL slug.\n" );
	exit( 1 );
}

$no_cover_schema            = $schema;
$no_cover_schema['modules'] = array_values( array_filter( $schema['modules'], static function ( $module ) { return 'editorial_hero' !== $module['type']; } ) );
$no_cover_schema['assets']  = array_values( array_filter( $schema['assets'], static function ( $asset ) { return 'hero_asset' !== $asset['id']; } ) );
$no_cover_pack              = LinkedInArticlePack::build( $no_cover_schema, 'Fallback source', 'A LinkedIn article title' );

if ( null !== $no_cover_pack['cover'] || false === strpos( $no_cover_pack['body_html'], '[ADD 01 — FRAMEWORK DIAGRAM HERE]' ) ) {
	fwrite( STDERR, "Expected a body image to remain in the article when no dedicated hero cover exists.\n" );
	exit( 1 );
}

echo "LinkedIn article pack smoke test passed.\n";
