<?php
/**
 * Plugin options.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Options {
	const DEFAULT_TEXT_MODEL = 'gpt-6.3-astra';

	public static function defaults() {
		return array(
			'openai_api_key'                  => '',
			'default_text_model'              => self::DEFAULT_TEXT_MODEL,
			'default_image_model'             => 'gpt-image-2',
			'use_structured_outputs'          => 1,
			'temperature'                     => 0.35,
			'max_article_input_length'        => 120000,
			'max_modules_per_story'           => 14,
			'max_generated_images_per_story'  => 3,
			'max_stock_suggestions_per_module' => 8,
			'enable_ai_planning'              => 1,
			'enable_generated_images'         => 0,
			'search_wp_media_first'           => 1,
			'enable_pexels_images'            => 0,
			'enable_pexels_videos'            => 0,
			'pexels_api_key'                  => '',
			'enable_unsplash_images'          => 0,
			'unsplash_access_key'             => '',
			'magnific_api_key'                => '',
			'import_remote_images'            => 1,
			'media_max_dimension'             => 2560,
			'media_image_quality'             => 82,
			'import_remote_videos'            => 0,
			'require_media_approval'          => 1,
			'default_attribution_display'     => 'visible',
			'enable_uploaded_video'           => 1,
			'enable_manual_youtube'           => 1,
			'enable_manual_vimeo'             => 1,
			'default_video_behaviour'         => 'controls',
			'require_poster_image'            => 1,
			'disable_video_background_mobile' => 1,
			'default_brand_name'              => 'Refresh',
			'default_tone'                    => 'Premium, editorial, confident',
			'default_audience'                => 'B2B decision-makers',
			'visual_art_direction'             => 'Restrained editorial photography, natural light, real environments, confident composition, generous negative space, and no generic technology cliches.',
			'diagram_art_direction'            => 'Crisp editorial information design with a consistent grid, restrained brand palette, clear hierarchy, simple line icons, and no decorative labels.',
			'generated_image_exclusions'       => 'No embedded text, logos, watermarks, fake interfaces, celebrity likenesses, extra fingers, glossy 3D stock art, neon gradients, or generic robots.',
			'default_accent_colour'           => '#ec5b4b',
			'default_secondary_colour'        => '#0c7489',
			'default_background_colour'       => '#ffffff',
			'default_surface_colour'          => '#f3f6f7',
			'default_text_colour'             => '#151719',
			'default_muted_colour'            => '#5d6670',
			'default_highlight_colour'        => '#b98524',
			'default_gradient_start_colour'   => '#ec5b4b',
			'default_gradient_end_colour'     => '#0c7489',
			'font_stack'                      => 'Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'display_font_stack'              => 'Georgia, "Iowan Old Style", "Palatino Linotype", serif',
			'body_font_stack'                 => 'Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif',
			'max_text_width'                  => '760px',
			'max_story_width'                 => '1180px',
			'border_radius'                   => '24px',
			'default_brand_preset'            => 'refresh_default',
			'enable_motion'                   => 1,
			'motion_intensity'                => 'medium',
			'enable_horizontal_scrolly'       => 1,
			'enable_pinned_sections'          => 1,
			'enable_parallax'                 => 1,
			'enable_reduced_motion_fallback'  => 1,
			'mobile_behaviour'                => 'stack',
			'never_auto_publish'              => 1,
			'default_generated_story_status'  => 'draft',
			'default_demo_post_status'        => 'private',
			'add_noindex_to_demo_posts'       => 1,
			'disable_public_previews'         => 1,
			'logging_enabled'                 => 1,
			'debug_mode'                      => 0,
		);
	}

	public function all() {
		$options = get_option( RSE_OPTION_KEY, array() );
		return wp_parse_args( is_array( $options ) ? $options : array(), self::defaults() );
	}

	public function get( $key, $default = null ) {
		$options = $this->all();
		return array_key_exists( $key, $options ) ? $options[ $key ] : $default;
	}

	public function get_secret( $key ) {
		$constant_map = array(
			'openai_api_key'      => 'RSE_OPENAI_API_KEY',
			'pexels_api_key'      => 'RSE_PEXELS_API_KEY',
			'unsplash_access_key' => 'RSE_UNSPLASH_ACCESS_KEY',
			'magnific_api_key'    => 'RSE_MAGNIFIC_API_KEY',
		);

		if ( isset( $constant_map[ $key ] ) && defined( $constant_map[ $key ] ) ) {
			return constant( $constant_map[ $key ] );
		}

		return (string) $this->get( $key, '' );
	}

	public function register_settings() {
		register_setting(
			'rse_settings',
			RSE_OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	public function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$current  = $this->all();
		$defaults = self::defaults();
		$output   = array();
		$boolean_keys = array(
			'use_structured_outputs',
			'enable_ai_planning',
			'enable_generated_images',
			'search_wp_media_first',
			'enable_pexels_images',
			'enable_pexels_videos',
			'enable_unsplash_images',
			'import_remote_images',
			'import_remote_videos',
			'require_media_approval',
			'enable_uploaded_video',
			'enable_manual_youtube',
			'enable_manual_vimeo',
			'require_poster_image',
			'disable_video_background_mobile',
			'enable_motion',
			'enable_horizontal_scrolly',
			'enable_pinned_sections',
			'enable_parallax',
			'enable_reduced_motion_fallback',
			'never_auto_publish',
			'add_noindex_to_demo_posts',
			'disable_public_previews',
			'logging_enabled',
			'debug_mode',
		);
		$colour_keys = array(
			'default_accent_colour',
			'default_secondary_colour',
			'default_background_colour',
			'default_surface_colour',
			'default_text_colour',
			'default_muted_colour',
			'default_highlight_colour',
			'default_gradient_start_colour',
			'default_gradient_end_colour',
		);

		foreach ( $defaults as $key => $default ) {
			// Setup and settings expose different subsets of the same option group.
			// Preserve fields that were not part of the submitted screen.
			$value = array_key_exists( $key, $input ) ? $input[ $key ] : $current[ $key ];

			if ( in_array( $key, array( 'openai_api_key', 'pexels_api_key', 'unsplash_access_key', 'magnific_api_key' ), true ) ) {
				$value = is_string( $value ) ? trim( $value ) : '';
				$output[ $key ] = $this->is_masked_secret( $value ) ? $current[ $key ] : sanitize_text_field( $value );
				continue;
			}

			if ( in_array( $key, $colour_keys, true ) ) {
				$value = is_string( $value ) ? trim( $value ) : '';
				$hex = sanitize_hex_color( $value );
				$output[ $key ] = $hex ? $hex : $default;
				continue;
			}

			if ( in_array( $key, $boolean_keys, true ) ) {
				$output[ $key ] = (int) (bool) $value;
				continue;
			}

			if ( 'temperature' === $key ) {
				$output[ $key ] = max( 0, min( 2, is_scalar( $value ) ? (float) $value : (float) $default ) );
				continue;
			}

			if ( 'max_article_input_length' === $key ) {
				$output[ $key ] = max( 6000, min( 300000, is_scalar( $value ) ? absint( $value ) : absint( $default ) ) );
				continue;
			}

			if ( 'max_modules_per_story' === $key ) {
				$output[ $key ] = max( 4, min( 30, is_scalar( $value ) ? absint( $value ) : absint( $default ) ) );
				continue;
			}

			if ( 'max_generated_images_per_story' === $key ) {
				$output[ $key ] = min( 10, is_scalar( $value ) ? absint( $value ) : absint( $default ) );
				continue;
			}

			if ( 'max_stock_suggestions_per_module' === $key ) {
				$output[ $key ] = max( 3, min( 20, is_scalar( $value ) ? absint( $value ) : absint( $default ) ) );
				continue;
			}

			if ( 'media_max_dimension' === $key ) {
				$output[ $key ] = max( 1200, min( 5000, is_scalar( $value ) ? absint( $value ) : absint( $default ) ) );
				continue;
			}

			if ( 'media_image_quality' === $key ) {
				$output[ $key ] = max( 60, min( 95, is_scalar( $value ) ? absint( $value ) : absint( $default ) ) );
				continue;
			}

			if ( is_numeric( $default ) ) {
				$output[ $key ] = is_scalar( $value ) ? absint( $value ) : absint( $default );
				continue;
			}

			$output[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $default;
		}

		$output['never_auto_publish']       = 1;
		$output['require_media_approval']   = 1;
		$output['default_demo_post_status'] = 'private';

		return $output;
	}

	public function mask_secret( $value ) {
		$value = (string) $value;

		if ( '' === $value ) {
			return '';
		}

		$tail = substr( $value, -4 );
		return str_repeat( '*', 12 ) . $tail;
	}

	private function is_masked_secret( $value ) {
		return is_string( $value ) && preg_match( '/^\*{4,}/', $value );
	}
}
