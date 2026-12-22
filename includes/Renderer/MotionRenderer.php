<?php
/**
 * Motion attributes.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MotionRenderer {
	public function attrs( $module ) {
		$module = is_array( $module ) ? $module : array();
		$motion = isset( $module['motion'] ) && is_array( $module['motion'] ) ? $module['motion'] : array();
		$preset = isset( $motion['preset'] ) ? sanitize_key( $motion['preset'] ) : 'none';
		$intensity = isset( $motion['intensity'] ) ? sanitize_key( $motion['intensity'] ) : '';

		return sprintf(
			' data-rse-motion="%1$s"%2$s',
			esc_attr( $preset ),
			$intensity ? ' data-rse-motion-intensity="' . esc_attr( $intensity ) . '"' : ''
		);
	}
}
