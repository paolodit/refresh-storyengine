<?php
/**
 * Built-in brand presets.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BrandPresets {
	public static function all() {
		return array(
			'refresh_default' => array(
				'label'            => __( 'Refresh Default', 'refresh-storyengine' ),
				'accent'           => '#ec5b4b',
				'secondary'        => '#0c7489',
				'bg'               => '#ffffff',
				'surface'          => '#f3f6f7',
				'text'             => '#151719',
				'muted'            => '#5d6670',
				'radius'           => '24px',
				'motion_intensity' => 'medium',
			),
			'dark_editorial'  => array(
				'label'            => __( 'Dark Editorial', 'refresh-storyengine' ),
				'accent'           => '#ff6a55',
				'secondary'        => '#68d5c8',
				'bg'               => '#121415',
				'surface'          => '#1d2226',
				'text'             => '#f4f7f7',
				'muted'            => '#aeb8bd',
				'radius'           => '20px',
				'motion_intensity' => 'medium',
			),
			'minimal_premium' => array(
				'label'            => __( 'Minimal Premium', 'refresh-storyengine' ),
				'accent'           => '#2557a7',
				'secondary'        => '#2f8f6b',
				'bg'               => '#ffffff',
				'surface'          => '#f5f5f2',
				'text'             => '#111111',
				'muted'            => '#626262',
				'radius'           => '8px',
				'motion_intensity' => 'low',
			),
		);
	}

	public static function get( $key ) {
		$all = self::all();
		$key = sanitize_key( $key );

		return isset( $all[ $key ] ) ? $all[ $key ] : $all['refresh_default'];
	}
}
