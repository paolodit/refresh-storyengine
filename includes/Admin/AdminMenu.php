<?php
/**
 * Admin menu registration.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminMenu {
	/**
	 * Avoid duplicate admin page registration when WordPress or a host plugin triggers admin_menu more than once.
	 *
	 * @var bool
	 */
	private static $registered = false;

	public function register() {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;
		$stories_page = new StoriesPage();
		$story_cap    = Capabilities::required_capability( 'stories' );
		$settings_cap = Capabilities::required_capability( 'settings' );

		add_menu_page(
			__( 'StoryEngine', 'refresh-storyengine' ),
			__( 'StoryEngine', 'refresh-storyengine' ),
			$story_cap,
			'rse-stories',
			array( $stories_page, 'render' ),
			'dashicons-format-gallery',
			58
		);

		add_submenu_page( 'rse-stories', __( 'Setup & Brand', 'refresh-storyengine' ), __( 'Setup & Brand', 'refresh-storyengine' ), $settings_cap, 'rse-setup', array( new SetupWizardPage(), 'render' ) );
		add_submenu_page( 'rse-stories', __( 'New Story', 'refresh-storyengine' ), __( 'New Story', 'refresh-storyengine' ), $story_cap, 'rse-story-editor', array( new StoryEditorPage(), 'render' ) );
		add_submenu_page( 'rse-stories', __( 'Module Library', 'refresh-storyengine' ), __( 'Module Library', 'refresh-storyengine' ), $story_cap, 'rse-module-library', array( new ModuleLibraryPage(), 'render' ) );
		add_submenu_page( 'rse-stories', __( 'Media Queue', 'refresh-storyengine' ), __( 'Media Queue', 'refresh-storyengine' ), $story_cap, 'rse-media-queue', array( new MediaQueuePage(), 'render' ) );
		add_submenu_page( 'rse-stories', __( 'Prompt Templates', 'refresh-storyengine' ), __( 'Prompt Templates', 'refresh-storyengine' ), $settings_cap, 'rse-prompt-templates', array( new PromptTemplatesPage(), 'render' ) );
		add_submenu_page( 'rse-stories', __( 'Settings', 'refresh-storyengine' ), __( 'Settings', 'refresh-storyengine' ), $settings_cap, 'rse-settings', array( new SettingsPage(), 'render' ) );
		add_submenu_page( 'rse-stories', __( 'Logs', 'refresh-storyengine' ), __( 'Logs', 'refresh-storyengine' ), $settings_cap, 'rse-logs', array( new LogsPage(), 'render' ) );
	}
}
