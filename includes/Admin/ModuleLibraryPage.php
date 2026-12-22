<?php
/**
 * Module library and quality guidance.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Renderer\ModuleCatalog;
use Refresh\StoryEngine\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ModuleLibraryPage {
	public function render() {
		if ( ! Capabilities::can_create_story() ) {
			wp_die( esc_html__( 'You do not have permission to view the module library.', 'refresh-storyengine' ) );
		}

		$modules = ModuleCatalog::all();
		?>
		<div class="wrap rse-admin">
			<h1><?php esc_html_e( 'StoryEngine Module Library', 'refresh-storyengine' ); ?></h1>
			<p><?php esc_html_e( 'This catalog is the editorial quality bar for AI planning, manual schema work, and renderer reviews.', 'refresh-storyengine' ); ?></p>

			<div class="rse-module-library">
				<?php foreach ( $modules as $key => $module ) : ?>
					<article class="rse-module-card">
						<header>
							<span><?php echo esc_html( $key ); ?></span>
							<h2><?php echo esc_html( $module['label'] ); ?></h2>
						</header>
						<p><?php echo esc_html( $module['purpose'] ); ?></p>
						<dl>
							<dt><?php esc_html_e( 'Role', 'refresh-storyengine' ); ?></dt>
							<dd><?php echo esc_html( $module['role'] ); ?></dd>
							<dt><?php esc_html_e( 'Best use', 'refresh-storyengine' ); ?></dt>
							<dd><?php echo esc_html( $module['best_use'] ); ?></dd>
							<dt><?php esc_html_e( 'Avoid', 'refresh-storyengine' ); ?></dt>
							<dd><?php echo esc_html( $module['avoid'] ); ?></dd>
							<dt><?php esc_html_e( 'Required fields', 'refresh-storyengine' ); ?></dt>
							<dd><code><?php echo esc_html( implode( ', ', $module['required'] ) ); ?></code></dd>
							<dt><?php esc_html_e( 'Recommended fields', 'refresh-storyengine' ); ?></dt>
							<dd><code><?php echo esc_html( implode( ', ', $module['recommended'] ) ); ?></code></dd>
							<dt><?php esc_html_e( 'Motion guidance', 'refresh-storyengine' ); ?></dt>
							<dd><?php echo esc_html( $module['motion'] ); ?></dd>
						</dl>
					</article>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}
}
