<?php
/**
 * Lightweight per-user REST rate limiter.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RateLimiter {
	public function check( $bucket, $limit, $window ) {
		$user_id = get_current_user_id();
		$key     = 'rse_rate_' . md5( $bucket . ':' . $user_id );
		$record  = get_transient( $key );

		if ( ! is_array( $record ) ) {
			$record = array(
				'count' => 0,
				'start' => time(),
			);
		}

		$elapsed = time() - (int) $record['start'];
		if ( $elapsed >= $window ) {
			$record = array(
				'count' => 0,
				'start' => time(),
			);
		}

		$record['count']++;
		set_transient( $key, $record, $window );

		if ( $record['count'] > $limit ) {
			return new \WP_Error(
				'rse_rate_limited',
				__( 'StoryEngine is rate limiting this action for a moment. Please wait and try again.', 'refresh-storyengine' ),
				array(
					'status'      => 429,
					'retry_after' => max( 1, $window - $elapsed ),
				)
			);
		}

		return true;
	}
}
