<?php
/**
 * Main plugin coordinator.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine;

use Refresh\StoryEngine\Admin\AdminMenu;
use Refresh\StoryEngine\CPT\StoryPostType;
use Refresh\StoryEngine\Integrations\GutenbergBlock;
use Refresh\StoryEngine\Integrations\Shortcode;
use Refresh\StoryEngine\Publishing\LinkedInArticlePack;
use Refresh\StoryEngine\Publishing\StoryPackageTransfer;
use Refresh\StoryEngine\Publishing\StoryMountManager;
use Refresh\StoryEngine\Renderer\Renderer;
use Refresh\StoryEngine\REST\Routes;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {
	/**
	 * Options repository.
	 *
	 * @var Options
	 */
	private $options;

	/**
	 * Front-end renderer.
	 *
	 * @var Renderer
	 */
	private $renderer;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private $booted = false;

	public function __construct() {
		$this->options  = new Options();
		$this->renderer = new Renderer();
	}

	public function boot() {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		load_plugin_textdomain( 'refresh-storyengine', false, dirname( plugin_basename( RSE_PLUGIN_FILE ) ) . '/languages' );

		add_action( 'init', array( new StoryPostType(), 'register' ) );
		add_action( 'init', array( new Shortcode( $this->renderer ), 'register' ) );
		add_action( 'init', array( new GutenbergBlock( $this->renderer ), 'register' ) );
		( new StoryMountManager() )->register();
		add_action( 'rest_api_init', array( new Routes( $this->renderer ), 'register' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_frontend_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'register_admin_assets' ) );
		add_filter( 'wp_robots', array( $this, 'filter_robots' ) );
		add_filter( 'body_class', array( $this, 'filter_body_classes' ) );

		if ( is_admin() ) {
			( new LinkedInArticlePack() )->register();
			( new StoryPackageTransfer() )->register();
			add_action( 'admin_menu', array( new AdminMenu(), 'register' ) );
			add_action( 'admin_init', array( $this, 'maybe_upgrade' ), 5 );
			add_action( 'admin_init', array( $this->options, 'register_settings' ) );
			add_action( 'admin_notices', array( $this, 'setup_notice' ) );
			add_filter( 'option_page_capability_rse_settings', array( $this, 'settings_capability' ) );
		}
	}

	public function get_renderer() {
		return $this->renderer;
	}

	public function register_frontend_assets() {
		wp_register_style(
			'rse-storyengine',
			RSE_PLUGIN_URL . 'assets/css/storyengine.css',
			array(),
			RSE_VERSION
		);

		wp_register_script(
			'rse-storyengine',
			RSE_PLUGIN_URL . 'assets/js/storyengine.js',
			array(),
			RSE_VERSION,
			true
		);
	}

	public function register_admin_assets( $hook ) {
		$is_storyengine_screen = false !== strpos( (string) $hook, 'storyengine' ) || false !== strpos( (string) $hook, 'rse-' );
		if ( ! $is_storyengine_screen ) {
			return;
		}

		if ( ! Capabilities::can_create_story() && ! Capabilities::can_manage_settings() ) {
			return;
		}

		wp_enqueue_style(
			'rse-admin',
			RSE_PLUGIN_URL . 'assets/css/admin.css',
			array( 'wp-color-picker' ),
			RSE_VERSION
		);

		wp_enqueue_style(
			'rse-storyengine',
			RSE_PLUGIN_URL . 'assets/css/storyengine.css',
			array(),
			RSE_VERSION
		);

		wp_enqueue_script(
			'rse-admin',
			RSE_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-api-fetch', 'wp-color-picker' ),
			RSE_VERSION,
			true
		);

		wp_localize_script(
			'rse-admin',
			'RefreshStoryEngineAdmin',
			array(
				'restRoot' => esc_url_raw( rest_url( Routes::NAMESPACE . '/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'strings'  => array(
					'testing' => __( 'Testing...', 'refresh-storyengine' ),
					'ok'      => __( 'Connection OK.', 'refresh-storyengine' ),
					'failed'  => __( 'Connection failed.', 'refresh-storyengine' ),
				),
			)
		);

		wp_enqueue_script(
			'rse-storyengine',
			RSE_PLUGIN_URL . 'assets/js/storyengine.js',
			array(),
			RSE_VERSION,
			true
		);
	}

	public function settings_capability() {
		return Capabilities::required_capability( 'settings' );
	}

	public function filter_robots( $robots ) {
		if ( is_singular() && get_post_meta( get_queried_object_id(), '_rse_noindex', true ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}

		return $robots;
	}

	public function filter_body_classes( $classes ) {
		if ( ! is_singular() ) {
			return $classes;
		}

		$post = get_queried_object();
		if ( is_object( $post ) && StoryMountManager::story_ids_for_post( $post ) ) {
			$classes[] = 'rse-story-mounted';
		}

		return $classes;
	}

	public function setup_notice() {
		if ( ! Capabilities::can_manage_settings() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && false !== strpos( (string) $screen->id, 'rse-setup' ) ) {
			return;
		}

		if ( get_option( 'rse_setup_complete' ) || get_option( 'rse_setup_dismissed' ) ) {
			return;
		}

		printf(
			'<div class="notice notice-info"><p><strong>%1$s</strong> %2$s <a class="button button-primary" href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Refresh StoryEngine is installed.', 'refresh-storyengine' ),
			esc_html__( 'Run the setup wizard to configure provider keys, brand defaults, motion, safety, and a demo story.', 'refresh-storyengine' ),
			esc_url( admin_url( 'admin.php?page=rse-setup' ) ),
			esc_html__( 'Open setup wizard', 'refresh-storyengine' )
		);
	}

	public function maybe_upgrade() {
		$installed_version = (string) get_option( 'rse_version', '0.0.0' );
		if ( ! version_compare( $installed_version, RSE_VERSION, '<' ) ) {
			return;
		}

		$options  = get_option( RSE_OPTION_KEY, array() );
		$defaults = Options::defaults();
		$options  = is_array( $options ) ? $options : array();

		if ( empty( $options['max_article_input_length'] ) || 18000 === absint( $options['max_article_input_length'] ) ) {
			$options['max_article_input_length'] = $defaults['max_article_input_length'];
		}

		if ( empty( $options['max_modules_per_story'] ) ) {
			$options['max_modules_per_story'] = $defaults['max_modules_per_story'];
		}

		if ( empty( $options['media_max_dimension'] ) ) {
			$options['media_max_dimension'] = $defaults['media_max_dimension'];
		}

		if ( empty( $options['media_image_quality'] ) ) {
			$options['media_image_quality'] = $defaults['media_image_quality'];
		}

		if ( empty( $options['display_font_stack'] ) ) {
			$options['display_font_stack'] = $defaults['display_font_stack'];
		}

		if ( empty( $options['body_font_stack'] ) ) {
			$options['body_font_stack'] = ! empty( $options['font_stack'] ) ? $options['font_stack'] : $defaults['body_font_stack'];
		}

		update_option( RSE_OPTION_KEY, $options, false );
		update_option( 'rse_version', RSE_VERSION, false );
	}

	public static function deactivate() {
		// The private story post type has no rewrite rules to flush.
	}
}
