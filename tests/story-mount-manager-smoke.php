<?php
/**
 * Linked block and shortcode discovery and excerpt smoke test.
 *
 * Run with: php tests/story-mount-manager-smoke.php
 */

define( 'ABSPATH', __DIR__ );
define( 'RSE_POST_TYPE', 'rse_story' );

$rse_test_posts = array(
	10 => (object) array( 'ID' => 10, 'post_type' => 'post', 'post_status' => 'publish', 'post_content' => '[refresh_story id="101"]', 'post_excerpt' => '' ),
	11 => (object) array( 'ID' => 11, 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<!-- wp:refresh/story {"storyId":102} /-->', 'post_excerpt' => '' ),
	12 => (object) array( 'ID' => 12, 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '', 'post_excerpt' => '' ),
	101 => (object) array( 'ID' => 101, 'post_type' => RSE_POST_TYPE, 'post_status' => 'publish', 'post_content' => '', 'post_excerpt' => '' ),
);

$rse_test_meta = array(
	101 => array(
		'_rse_story_schema' => '{"meta":{"summary":"A clean editorial summary."},"modules":[],"assets":[]}',
		'_rse_article_review' => '{"summary":"Fallback review"}',
	),
);

function get_post( $post ) {
	global $rse_test_posts;
	$id = is_object( $post ) ? $post->ID : (int) $post;
	return isset( $rse_test_posts[ $id ] ) ? $rse_test_posts[ $id ] : false;
}

function get_post_type( $post ) {
	$post = get_post( $post );
	return $post ? $post->post_type : false;
}

function get_post_meta( $post_id, $key, $single = false ) {
	global $rse_test_meta;
	unset( $single );
	return isset( $rse_test_meta[ $post_id ][ $key ] ) ? $rse_test_meta[ $post_id ][ $key ] : '';
}

function shortcode_parse_atts( $text ) {
	if ( preg_match( '/\bid=["\']?([0-9]+)/', $text, $match ) ) {
		return array( 'id' => $match[1] );
	}
	return array();
}

function absint( $value ) {
	return abs( (int) $value );
}

function apply_filters( $hook, $value ) {
	unset( $hook );
	return $value;
}

function wp_strip_all_tags( $value ) {
	return strip_tags( $value );
}

function get_bloginfo( $key ) {
	unset( $key );
	return 'UTF-8';
}

function wp_trim_words( $text, $limit, $more = null ) {
	$words = preg_split( '/\s+/', trim( $text ) );
	return count( $words ) > $limit ? implode( ' ', array_slice( $words, 0, $limit ) ) . $more : $text;
}

require dirname( __DIR__ ) . '/includes/Support/Json.php';
require dirname( __DIR__ ) . '/includes/Publishing/StoryMountManager.php';

use Refresh\StoryEngine\Publishing\StoryMountManager;

$expectations = array(
	10 => 101,
	11 => 102,
	12 => 0,
);

foreach ( $expectations as $post_id => $story_id ) {
	$actual = StoryMountManager::primary_story_id_for_post( $post_id );
	if ( $story_id !== $actual ) {
		fwrite( STDERR, "Expected post {$post_id} to mount story {$story_id}; received {$actual}.\n" );
		exit( 1 );
	}
}

$excerpt = StoryMountManager::excerpt_for_story( 101 );
if ( 'A clean editorial summary.' !== $excerpt ) {
	fwrite( STDERR, "Expected schema summary to supply the excerpt.\n" );
	exit( 1 );
}

echo "Story mount manager smoke test passed.\n";
