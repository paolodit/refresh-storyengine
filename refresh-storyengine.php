<?php
/**
 * Plugin Name: Refresh StoryEngine
 * Plugin URI: https://github.com/paolodit/refresh-storyengine
 * Description: Compose cinematic articles in editable WordPress blocks or share one story across pages by shortcode.
 * Version: 0.12.1
 * Author: Refresh Creative & TwoGuysOneCat
 * Text Domain: refresh-storyengine
 * Requires at least: 6.2
 * Requires PHP: 7.4
 *
 * @package RefreshStoryEngine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

defined( 'RSE_VERSION' ) || define( 'RSE_VERSION', '0.12.1' );
defined( 'RSE_PLUGIN_FILE' ) || define( 'RSE_PLUGIN_FILE', __FILE__ );
defined( 'RSE_PLUGIN_DIR' ) || define( 'RSE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
defined( 'RSE_PLUGIN_URL' ) || define( 'RSE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
defined( 'RSE_POST_TYPE' ) || define( 'RSE_POST_TYPE', 'rse_story' );
defined( 'RSE_OPTION_KEY' ) || define( 'RSE_OPTION_KEY', 'rse_settings' );

add_action(
	'admin_init',
	static function () {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$upload = wp_upload_dir();

		foreach ( array( 'rse-activation-error.json', 'rse-activation-error.html' ) as $filename ) {
			$path = trailingslashit( $upload['basedir'] ) . $filename;

			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}
);

require_once RSE_PLUGIN_DIR . 'includes/Autoloader.php';

$rse_autoloader = new Refresh\StoryEngine\Autoloader(
	'Refresh\\StoryEngine\\',
	RSE_PLUGIN_DIR . 'includes/'
);
$rse_autoloader->register();

add_action(
	'plugins_loaded',
	static function () {
		static $plugin = null;

		if ( null === $plugin ) {
			$plugin = new Refresh\StoryEngine\Plugin();
		}

		$plugin->boot();
	}
);

register_deactivation_hook( __FILE__, array( 'Refresh\\StoryEngine\\Plugin', 'deactivate' ) );
