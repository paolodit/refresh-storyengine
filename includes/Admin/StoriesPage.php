<?php
/**
 * Stories list.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Publishing\DemoPostCreator;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Media\AssetRepository;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoriesPage {
	/**
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * @var array
	 */
	private $notices = array();

	public function render() {
		if ( ! Capabilities::can_create_story() ) {
			wp_die( esc_html__( 'You do not have permission to view StoryEngine stories.', 'refresh-storyengine' ) );
		}

		if ( self::$rendered ) {
			return;
		}

		self::$rendered = true;
		$this->handle_delete_request();
		$this->load_transfer_notice();

		$stories = get_posts(
			array(
				'post_type'      => RSE_POST_TYPE,
				'post_status'    => array( 'draft', 'private', 'publish' ),
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$new_url = admin_url( 'admin.php?page=rse-story-editor' );
		$rows = array();
		$counts = array( 'attention' => 0, 'media' => 0, 'preview' => 0, 'published' => 0 );
		$demo_creator = new DemoPostCreator();

		foreach ( $stories as $story ) {
			$schema = Json::decode( get_post_meta( $story->ID, '_rse_story_schema', true ) );
			$modules = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
			$assets = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
			$source_sections = count( array_filter( $modules, static function ( $module ) { return is_array( $module ) && ! empty( $module['source_preserved'] ); } ) );
			$feature_count = max( 0, count( $modules ) - $source_sections - 3 );
			$pending_assets = count( AssetRepository::pending_assets( $assets ) );
			$has_source = '' !== trim( wp_strip_all_tags( (string) get_post_meta( $story->ID, '_rse_source_article', true ) ) );
			$has_review = '' !== trim( (string) get_post_meta( $story->ID, '_rse_article_review', true ) );
			$has_plan = ! empty( $modules );
			$demo_post_id = $demo_creator->find_for_story( $story->ID );
			$public_mount_id = $demo_creator->find_public_mount( $story->ID );
			$is_published = 'publish' === $story->post_status;
			$progress = $is_published ? 100 : ( ! $has_source ? 0 : ( ! $has_review ? 20 : ( ! $has_plan ? 40 : ( $pending_assets ? 60 : ( $demo_post_id ? 90 : 80 ) ) ) ) );

			if ( $is_published ) {
				++$counts['published'];
			} elseif ( ! $has_source || ! $has_review || ! $has_plan ) {
				++$counts['attention'];
			} elseif ( $pending_assets ) {
				++$counts['media'];
			} else {
				++$counts['preview'];
			}

			$rows[] = compact( 'story', 'schema', 'modules', 'assets', 'source_sections', 'feature_count', 'pending_assets', 'has_source', 'has_review', 'has_plan', 'demo_post_id', 'public_mount_id', 'is_published', 'progress' );
		}
		?>
		<div class="wrap rse-admin">
			<div class="rse-admin-heading">
				<div><h1><?php esc_html_e( 'StoryEngine', 'refresh-storyengine' ); ?></h1><p class="rse-admin-lede"><?php esc_html_e( 'Turn finished thinking into an editorial story, decide every visual, inspect a private mounted preview, then publish deliberately.', 'refresh-storyengine' ); ?></p></div>
				<div class="rse-button-row rse-button-row--compact"><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-setup' ) ); ?>"><?php esc_html_e( 'Setup & Brand', 'refresh-storyengine' ); ?></a><a class="button button-primary" href="<?php echo esc_url( $new_url ); ?>"><?php esc_html_e( 'New Story', 'refresh-storyengine' ); ?></a></div>
			</div>
			<?php $this->render_notices(); ?>

			<div class="rse-admin-card rse-story-transfer">
				<div>
					<h2><?php esc_html_e( 'Move a story between sites', 'refresh-storyengine' ); ?></h2>
					<p><?php esc_html_e( 'Import a StoryEngine package to create a new draft with its source, design, credits, and local media. Provider keys and publishing state are never transferred.', 'refresh-storyengine' ); ?></p>
				</div>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data" class="rse-transfer-form">
					<input type="hidden" name="action" value="rse_import_story_package">
					<?php wp_nonce_field( 'rse_import_story_package', 'rse_import_story_package_nonce' ); ?>
					<label class="screen-reader-text" for="rse-story-package"><?php esc_html_e( 'StoryEngine package', 'refresh-storyengine' ); ?></label>
					<input id="rse-story-package" type="file" name="rse_story_package" accept=".zip,application/zip" required>
					<button type="submit" class="button"><?php esc_html_e( 'Import story package', 'refresh-storyengine' ); ?></button>
				</form>
			</div>

			<div class="rse-dashboard-summary" aria-label="<?php esc_attr_e( 'Story pipeline', 'refresh-storyengine' ); ?>">
				<div><strong><?php echo esc_html( number_format_i18n( count( $stories ) ) ); ?></strong><span><?php esc_html_e( 'All stories', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( $counts['attention'] ) ); ?></strong><span><?php esc_html_e( 'Needs editorial work', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( $counts['media'] ) ); ?></strong><span><?php esc_html_e( 'Needs media decisions', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( $counts['preview'] ) ); ?></strong><span><?php esc_html_e( 'Ready to preview', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( $counts['published'] ) ); ?></strong><span><?php esc_html_e( 'Published', 'refresh-storyengine' ); ?></span></div>
			</div>

			<?php $this->render_readiness_notice(); ?>

			<table class="widefat fixed striped rse-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Progress', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Build', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Next step', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Shortcode', 'refresh-storyengine' ); ?></th>
						<th><?php esc_html_e( 'Mounted preview', 'refresh-storyengine' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $stories ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'No StoryEngine stories yet.', 'refresh-storyengine' ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $rows as $row ) : ?>
						<?php
						$story           = $row['story'];
						$schema          = $row['schema'];
						$assets          = $row['assets'];
						$source_sections = $row['source_sections'];
						$feature_count   = $row['feature_count'];
						$pending_assets  = $row['pending_assets'];
						$has_source      = $row['has_source'];
						$has_review      = $row['has_review'];
						$has_plan        = $row['has_plan'];
						$demo_post_id    = $row['demo_post_id'];
						$public_mount_id = $row['public_mount_id'];
						$is_published    = $row['is_published'];
						$progress        = $row['progress'];
						$coverage_percent = isset( $schema['plan']['source_coverage']['coverage_percent'] ) && is_scalar( $schema['plan']['source_coverage']['coverage_percent'] ) ? $schema['plan']['source_coverage']['coverage_percent'] : null;
						$edit_url      = admin_url( 'admin.php?page=rse-story-editor&story_id=' . $story->ID );
						$media_url     = admin_url( 'admin.php?page=rse-media-queue&story_id=' . $story->ID );
						if ( ! $has_source || ! $has_review ) {
							$next_label = __( 'Generate editorial review', 'refresh-storyengine' );
							$next_url   = $edit_url . '#rse-source';
						} elseif ( ! $has_plan ) {
							$next_label = __( 'Build story', 'refresh-storyengine' );
							$next_url   = $edit_url . '#rse-source';
						} elseif ( $pending_assets ) {
							$next_label = __( 'Choose media', 'refresh-storyengine' );
							$next_url   = $media_url;
						} elseif ( $is_published && $public_mount_id ) {
							$next_label = __( 'Review live story', 'refresh-storyengine' );
							$next_url   = get_permalink( $public_mount_id );
						} else {
							$next_label = $demo_post_id ? __( 'Open private preview', 'refresh-storyengine' ) : __( 'Create private preview', 'refresh-storyengine' );
							$next_url   = $demo_post_id ? get_preview_post_link( $demo_post_id ) : $edit_url . '#rse-publish';
						}
						?>
						<tr>
							<td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( get_the_title( $story ) ); ?></a></strong><div class="rse-story-row-actions"><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'refresh-storyengine' ); ?></a><?php if ( $has_plan && Capabilities::can_edit_story( $story->ID ) ) : ?><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rse_export_story_package&story_id=' . $story->ID ), 'rse_export_story_package_' . $story->ID ) ); ?>"><?php esc_html_e( 'Export package', 'refresh-storyengine' ); ?></a><?php endif; ?><?php if ( Capabilities::can_delete_story( $story->ID ) ) : ?><form method="post"><input type="hidden" name="rse_delete_story" value="<?php echo esc_attr( (string) $story->ID ); ?>"><?php wp_nonce_field( 'rse_delete_story_' . $story->ID, 'rse_delete_story_nonce' ); ?><button type="submit" class="button-link-delete rse-delete-story" data-rse-story-title="<?php echo esc_attr( get_the_title( $story ) ); ?>"><?php esc_html_e( 'Delete', 'refresh-storyengine' ); ?></button></form><?php endif; ?></div></td>
							<td><div class="rse-progress"><span style="width:<?php echo esc_attr( (string) $progress ); ?>%"></span></div><small><?php echo esc_html( $progress . '% - ' . ucfirst( $story->post_status ) ); ?></small></td>
							<td><strong><?php echo esc_html( $has_plan ? sprintf( __( '%1$d source / %2$d features', 'refresh-storyengine' ), $source_sections, $feature_count ) : __( 'Source draft', 'refresh-storyengine' ) ); ?></strong><br><small><?php echo esc_html( null !== $coverage_percent ? $coverage_percent . '% source coverage' : ( $has_review ? __( 'Editorial review ready', 'refresh-storyengine' ) : __( 'Awaiting editorial review', 'refresh-storyengine' ) ) ); ?><?php if ( count( $assets ) ) : ?> - <?php echo esc_html( sprintf( __( '%d media pending', 'refresh-storyengine' ), $pending_assets ) ); ?><?php endif; ?></small></td>
							<td><a class="button button-small" href="<?php echo esc_url( $next_url ); ?>"><?php echo esc_html( $next_label ); ?></a></td>
							<td><code>[refresh_story id="<?php echo esc_attr( (string) $story->ID ); ?>"]</code></td>
							<td><?php if ( $public_mount_id ) : ?><a href="<?php echo esc_url( get_permalink( $public_mount_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open live page', 'refresh-storyengine' ); ?></a><br><small><a href="<?php echo esc_url( get_edit_post_link( $public_mount_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit mount', 'refresh-storyengine' ); ?></a></small><?php elseif ( $demo_post_id ) : ?><a href="<?php echo esc_url( get_preview_post_link( $demo_post_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open preview', 'refresh-storyengine' ); ?></a><br><small><a href="<?php echo esc_url( get_edit_post_link( $demo_post_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit mount', 'refresh-storyengine' ); ?></a></small><?php else : ?><small><?php esc_html_e( 'Not created yet', 'refresh-storyengine' ); ?></small><?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function render_readiness_notice() {
		$options = new Options();
		$missing_openai = ! $options->get_secret( 'openai_api_key' );
		$missing_media = ! $options->get_secret( 'pexels_api_key' ) && ! $options->get_secret( 'unsplash_access_key' );
		if ( ! $missing_openai && ! $missing_media ) {
			return;
		}
		?>
		<div class="rse-readiness-notice"><strong><?php esc_html_e( 'Configuration needs attention', 'refresh-storyengine' ); ?></strong><span><?php echo esc_html( $missing_openai ? __( 'Add an OpenAI key to enable editorial planning.', 'refresh-storyengine' ) : __( 'Add a stock media provider for a stronger visual workflow.', 'refresh-storyengine' ) ); ?></span><a href="<?php echo esc_url( admin_url( 'admin.php?page=rse-settings#connections' ) ); ?>"><?php esc_html_e( 'Review connections', 'refresh-storyengine' ); ?></a></div>
		<?php
	}

	private function handle_delete_request() {
		if ( empty( $_POST['rse_delete_story'] ) ) {
			return;
		}

		$story_id = is_scalar( $_POST['rse_delete_story'] ) && is_numeric( $_POST['rse_delete_story'] ) ? absint( $_POST['rse_delete_story'] ) : 0;
		$nonce = isset( $_POST['rse_delete_story_nonce'] ) && is_scalar( $_POST['rse_delete_story_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rse_delete_story_nonce'] ) ) : '';
		if ( ! $story_id || ! wp_verify_nonce( $nonce, 'rse_delete_story_' . $story_id ) ) {
			$this->notices[] = array( 'error', __( 'Security check failed. The story was not deleted.', 'refresh-storyengine' ) );
			return;
		}

		if ( ! Capabilities::can_delete_story( $story_id ) ) {
			$this->notices[] = array( 'error', __( 'You do not have permission to delete this story.', 'refresh-storyengine' ) );
			return;
		}

		if ( ! wp_trash_post( $story_id ) ) {
			$this->notices[] = array( 'error', __( 'Story could not be moved to Trash.', 'refresh-storyengine' ) );
			return;
		}

		$this->notices[] = array( 'success', __( 'Story moved to Trash. Any page that mounted it is left untouched.', 'refresh-storyengine' ) );
	}

	private function load_transfer_notice() {
		$status = isset( $_GET['rse_transfer'] ) && is_scalar( $_GET['rse_transfer'] ) ? sanitize_key( wp_unslash( (string) $_GET['rse_transfer'] ) ) : '';
		$messages = array(
			'upload_failed'     => array( 'error', __( 'The story package upload failed. Choose the exported ZIP and try again.', 'refresh-storyengine' ) ),
			'package_too_large' => array( 'error', __( 'The story package is empty or exceeds the 150 MB import limit.', 'refresh-storyengine' ) ),
			'invalid_package'   => array( 'error', __( 'That ZIP is not a valid StoryEngine story package.', 'refresh-storyengine' ) ),
			'extract_failed'    => array( 'error', __( 'WordPress could not unpack the story package.', 'refresh-storyengine' ) ),
			'story_failed'      => array( 'error', __( 'WordPress could not create the imported story draft.', 'refresh-storyengine' ) ),
			'imported'          => array( 'success', __( 'Story package imported as a new draft. Its local media and attribution were copied into this site.', 'refresh-storyengine' ) ),
			'imported_partial'  => array( 'warning', __( 'The story draft was imported, but one or more media files could not be copied. Review its Media Queue before previewing.', 'refresh-storyengine' ) ),
		);

		if ( isset( $messages[ $status ] ) ) {
			$this->notices[] = $messages[ $status ];
		}
	}

	private function render_notices() {
		foreach ( $this->notices as $notice ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}
	}
}
