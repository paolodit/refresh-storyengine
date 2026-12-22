<?php
// Offline boundary tests: use the real library and planner with fake providers.
namespace Refresh\StoryEngine\Security {
	class Capabilities {
		public static $can_upload = true;
		public static function can_import_media() { return self::$can_upload; }
	}
}
namespace Refresh\StoryEngine\Support {
	class Options {
		public static $stock = true;
		public function get( $name ) { return 'import_remote_images' === $name ? self::$stock : true; }
		public function get_secret( $name ) { return 'offline'; }
	}
}
namespace Refresh\StoryEngine\AI {
	class OpenAIClient {
		public function create_structured_response() {
			return array( 'queries' => array( 'hands folding a letter', 'city dusk', 'bad@example.org', 'city dusk', 'paper', 'extra' ) );
		}
	}
}
namespace Refresh\StoryEngine\Media {
	class MediaLibrarySearch {
		public static $calls = 0;
		public function search() { ++self::$calls; return array(); }
	}
	class PexelsClient {
		public static $calls = array();
		public static $fail = false;
		public function search_photos( $query, $args ) {
			$vendor = $this instanceof UnsplashClient ? 'unsplash' : 'pexels';
			self::$calls[] = array( $vendor, $query );
			if ( self::$fail && 'pexels' === $vendor ) {
				return new \WP_Error();
			}
			$list = array();
			for ( $i = 0; $i < 6; $i++ ) {
				$id = md5( $vendor . $query . $i );
				$url = 'https://images.' . $vendor . '.com/' . $id;
				$list[] = array(
					'id' => $id, 'provider' => $vendor, 'url' => $url, 'alt' => '',
					'thumbnail' => 5 === $i ? 'https://example.org/not-allowed' : $url . '?w=400',
					'creator' => 'Example', 'creator_url' => 'https://unsplash.com/@example',
					'download_location' => 'https://api.unsplash.com/photos/' . $id . '/download',
				);
			}
			return $list;
		}
	}
	class UnsplashClient extends PexelsClient {
		public static $tracked = 0;
		public function track_download( $url ) { ++self::$tracked; return array(); }
	}
}
namespace {
	use Refresh\StoryEngine\Media\CinematicLibrary;
	use Refresh\StoryEngine\Media\MediaLibrarySearch;
	use Refresh\StoryEngine\Media\PexelsClient;
	use Refresh\StoryEngine\Media\UnsplashClient;
	use Refresh\StoryEngine\Security\Capabilities;
	use Refresh\StoryEngine\Support\Options;

	if ( PHP_SAPI !== 'cli' ) { exit; }
	define( 'ABSPATH', __DIR__ );
	define( 'HOUR_IN_SECONDS', 3600 );
	class WP_Error {}
	function __( $value ) { return $value; }
	function is_wp_error( $value ) { return $value instanceof WP_Error; }
	function wp_get_upload_dir() { return array( 'basedir' => __DIR__ ); }
	function wp_json_encode( $data ) { return json_encode( $data ); }
	function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
	function sanitize_text_field( $value ) { return strip_tags( $value ); }
	function esc_url_raw( $url ) { return $url; }
	function wp_generate_password() { return str_repeat( 'a', 28 ); }
	function get_current_user_id() { return $GLOBALS['test_user']; }
	function get_transient( $name ) { return $GLOBALS['cache'][ $name ] ?? false; }
	function set_transient( $name, $value ) { $GLOBALS['cache'][ $name ] = $value; return true; }
	function wp_safe_remote_get( $url, $args ) {
		check( ! strpos( $url, 'example.org' ) && 0 === $args['redirection'], 'Unexpected thumbnail host or redirect' );
		// A small synthetic PNG header. The library inspects dimensions and MIME.
		return "\x89PNG\r\n\x1a\n" . pack( 'N', 13 ) . 'IHDR' . pack( 'NN', 400, 225 ) . str_repeat( "\0", 32 );
	}
	function wp_remote_retrieve_body( $body ) { return $body; }
	function wp_remote_retrieve_response_code() { return 200; }
	function check( $test, $message ) { if ( ! $test ) { throw new Exception( $message ); } }

	require dirname( __DIR__ ) . '/includes/Media/CinematicLibrary.php';
	$test_user = 7;
	$library = new CinematicLibrary();
	$library->source( '', array(), 'stock' );
	$report = $library->report();
	check( 0 === MediaLibrarySearch::$calls, 'Stock mode searched the library' );
	check( 6 === count( PexelsClient::$calls ), 'Expected both providers for each query' );
	check( array( 'hands folding a letter', 'city dusk', 'paper' ) === $report['queries'], 'Invalid query filtering' );
	check( 16 === count( $library->frames() ) && 8 === $report['candidates']['unsplash'], 'Unbalanced contact sheet' );
	check( null === $library->resolve( 'https://example.org/', '' ), 'Arbitrary URL accepted' );
	$img = $library->resolve( 'f2', 'An illustration' );
	check( 'unsplash' === $img['provider'] && ! empty( $img['pending'] ) && ! UnsplashClient::$tracked, 'Preview tracked or imported a photo' );
	$test_user = 9;
	check( is_wp_error( $library->approve( $img['pending'] ) ), 'Owner check missing' );
	$test_user = 7;
	$approved = $library->approve( $img['pending'] );
	check( $approved['remote'] && $approved['url'] === $img['url'], 'Unsplash URL changed' );
	$library->approve( $img['pending'] );
	check( 1 === UnsplashClient::$tracked, 'Approval was not idempotent' );
	Options::$stock = false;
	check( is_wp_error( $library->approve( $img['pending'] ) ), 'Disabled provider approval' );
	$empty = new CinematicLibrary();
	$empty->source( '', array(), 'stock' );
	check( ! $empty->frames() && ! MediaLibrarySearch::$calls && $empty->notices(), 'Silent stock fallback' );
	Options::$stock = true;
	PexelsClient::$fail = true;
	$mixed = new CinematicLibrary();
	$mixed->source( '', array(), 'mixed' );
	check( $mixed->notices() && $mixed->frames() && MediaLibrarySearch::$calls, 'Partial provider failure' );
	PexelsClient::$calls = array();
	( new CinematicLibrary() )->source( '', array(), 'library' );
	check( ! PexelsClient::$calls, 'Stock leaked into library mode' );
	Capabilities::$can_upload = false;
	( new CinematicLibrary() )->source( '', array(), 'stock' );
	check( ! PexelsClient::$calls, 'Upload capability ignored' );
	echo "Photographic source and approval checks passed.\n";
}
