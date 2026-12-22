<?php
/**
 * Logs page.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LogsPage {
	public function render() {
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die( esc_html__( 'You do not have permission to view StoryEngine logs.', 'refresh-storyengine' ) );
		}

		$logs = ( new Logger() )->all();
		?>
		<div class="wrap rse-admin">
			<h1><?php esc_html_e( 'StoryEngine Logs', 'refresh-storyengine' ); ?></h1>
			<table class="widefat fixed striped rse-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date/time', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'User ID', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Action', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Context', 'refresh-storyengine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No logs yet.', 'refresh-storyengine' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $logs as $log ) : ?>
						<tr>
							<td><?php echo esc_html( isset( $log['time'] ) ? $log['time'] : '' ); ?></td>
							<td><?php echo esc_html( isset( $log['user_id'] ) ? (string) $log['user_id'] : '' ); ?></td>
							<td><?php echo esc_html( isset( $log['action'] ) ? $log['action'] : '' ); ?></td>
							<td><code><?php echo esc_html( wp_json_encode( isset( $log['context'] ) ? $log['context'] : array() ) ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
