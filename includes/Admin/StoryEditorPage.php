<?php
/**
 * Story editor page.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\AI\SchemaValidator;
use Refresh\StoryEngine\AI\StoryPlanner;
use Refresh\StoryEngine\AI\StoryQuality;
use Refresh\StoryEngine\Publishing\DemoPostCreator;
use Refresh\StoryEngine\Publishing\LinkedInArticlePack;
use Refresh\StoryEngine\Publishing\StoryMountManager;
use Refresh\StoryEngine\Renderer\ModuleCatalog;
use Refresh\StoryEngine\Renderer\Renderer;
use Refresh\StoryEngine\Renderer\StoryTreatments;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Media\AssetRepository;
use Refresh\StoryEngine\Support\Logger;
use Refresh\StoryEngine\Support\RateLimiter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryEditorPage {
	/**
	 * @var array
	 */
	private $notices = array();

	/**
	 * @var array
	 */
	private $article_review = array();

	public function render() {
		$story_id = isset( $_GET['story_id'] ) && is_scalar( $_GET['story_id'] ) && is_numeric( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
		if ( $story_id && ! Capabilities::can_edit_story( $story_id ) ) {
			wp_die( esc_html__( 'You do not have permission to edit this StoryEngine story.', 'refresh-storyengine' ) );
		}

		if ( ! $story_id && ! Capabilities::can_create_story() ) {
			wp_die( esc_html__( 'You do not have permission to create StoryEngine stories.', 'refresh-storyengine' ) );
		}

		$story_id = $this->handle_post( $story_id );
		$story    = $story_id ? get_post( $story_id ) : null;
		$schema   = $story_id ? Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) ) : array();
		$title    = $story ? get_the_title( $story ) : '';
		$source   = $story_id ? get_post_meta( $story_id, '_rse_source_article', true ) : '';
		$notes    = $story_id ? get_post_meta( $story_id, '_rse_planning_notes', true ) : '';
		$review   = $this->current_article_review( $story_id, $schema );
		$posted   = $this->posted_source_values();
		$cta_goal = isset( $_POST['cta_goal'] ) ? $posted['cta_goal'] : get_post_meta( $story_id, '_rse_cta_goal', true );
		$raw_json = $this->posted_scalar( 'story_schema' );
		if ( strlen( $raw_json ) > Json::MAX_DECODE_BYTES ) {
			$raw_json = '';
		}

		if ( ! empty( $posted['title'] ) ) {
			$title  = $posted['title'];
		}

		if ( ! empty( $posted['source_article'] ) ) {
			$source = $posted['source_article'];
		}

		if ( ! empty( $posted['planning_notes'] ) ) {
			$notes  = $posted['planning_notes'];
		}

		if ( '' !== trim( (string) $raw_json ) ) {
			$posted_schema = json_decode( $raw_json, true );
			if ( is_array( $posted_schema ) ) {
				$schema = $posted_schema;
			}
		}

		$json     = '' !== trim( (string) $raw_json ) ? $raw_json : ( ! empty( $schema ) ? Json::encode( $schema ) : '' );
		$excerpt  = isset( $_POST['story_excerpt'] ) && is_scalar( $_POST['story_excerpt'] ) ? sanitize_textarea_field( $this->posted_scalar( 'story_excerpt' ) ) : $this->schema_excerpt( $schema );
		$action   = admin_url( 'admin.php?page=rse-story-editor' . ( $story_id ? '&story_id=' . $story_id : '' ) );
		$has_source = '' !== trim( wp_strip_all_tags( (string) $source ) );
		$has_review = ! empty( $review );
		$has_plan   = $story_id && ! empty( $schema['modules'] ) && $has_source;
		$assets     = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		$pending_assets = AssetRepository::pending_assets( $assets );
		$quality = $has_plan ? StoryQuality::audit( $schema, true ) : array( 'ready' => false, 'blockers' => array(), 'warnings' => array() );
		$is_published = $story && 'publish' === $story->post_status;
		$demo_post_id = $story_id ? ( new DemoPostCreator() )->find_for_story( $story_id ) : 0;
		$public_mount_id = $story_id ? ( new DemoPostCreator() )->find_public_mount( $story_id ) : 0;
		$linkedin_pack = $is_published && $has_plan && empty( $pending_assets ) && ! empty( $quality['ready'] ) && SchemaValidator::is_valid( $schema ) ? LinkedInArticlePack::build( $schema, $source, $title ) : array();
		?>
		<div class="wrap rse-admin">
			<div class="rse-admin-heading">
				<div><h1><?php echo esc_html( $story_id ? __( 'Edit Story', 'refresh-storyengine' ) : __( 'New Story', 'refresh-storyengine' ) ); ?></h1><?php if ( $story_id ) : ?><p class="rse-admin-lede"><?php echo esc_html( $title ); ?></p><?php endif; ?></div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-stories' ) ); ?>"><?php esc_html_e( 'All stories', 'refresh-storyengine' ); ?></a>
			</div>
			<?php $this->render_notices(); ?>
			<?php if ( ! $story_id && ! $has_source && current_user_can( 'edit_posts' ) ) : ?>
				<section class="rse-panel">
					<h2><?php esc_html_e( 'Write in WordPress', 'refresh-storyengine' ); ?></h2>
					<p><?php esc_html_e( 'Add a Refresh Story block to a post, paste your article and preview it as editable WordPress blocks. No API key needed. For a reusable story with a shortcode, continue below.', 'refresh-storyengine' ); ?></p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php' ) ); ?>"><?php esc_html_e( 'Open the block editor', 'refresh-storyengine' ); ?></a>
				</section>
			<?php endif; ?>
			<?php $this->render_workflow_steps( $has_source, $has_review, $has_plan, (bool) ( $demo_post_id || $public_mount_id ), $is_published ); ?>
			<?php $this->render_editor_command_bar( $story_id, $has_review, $has_plan, count( $pending_assets ), count( $quality['blockers'] ), $demo_post_id, $public_mount_id, $is_published ); ?>

			<form method="post" action="<?php echo esc_url( $action ); ?>" class="rse-editor">
				<?php wp_nonce_field( 'rse_save_story', 'rse_nonce' ); ?>
				<input type="hidden" name="rse_action" value="save_story">
				<input type="hidden" name="story_id" value="<?php echo esc_attr( (string) $story_id ); ?>">

				<div class="rse-editor__main">
					<section id="rse-source" class="rse-panel rse-source-panel">
						<p class="rse-eyebrow-admin"><?php esc_html_e( 'Step 1', 'refresh-storyengine' ); ?></p>
						<h2><?php esc_html_e( 'Source article', 'refresh-storyengine' ); ?></h2>
						<p class="description"><?php esc_html_e( 'Paste the finished article. StoryEngine preserves the complete source copy, then uses AI to choose a smaller number of earned visual and interactive moments.', 'refresh-storyengine' ); ?></p>
						<label>
							<span><?php esc_html_e( 'Story title', 'refresh-storyengine' ); ?></span>
							<input type="text" name="story_title" class="large-text" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Untitled story', 'refresh-storyengine' ); ?>">
						</label>
						<label>
							<span><?php esc_html_e( 'Source article body', 'refresh-storyengine' ); ?></span>
							<textarea name="source_article" rows="14" class="large-text rse-source-editor"><?php echo esc_textarea( $source ); ?></textarea>
						</label>
						<label>
							<span><?php esc_html_e( 'Planning brief / constraints', 'refresh-storyengine' ); ?></span>
							<textarea name="planning_notes" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Optional: audience, visual direction, key proof to preserve.', 'refresh-storyengine' ); ?>"><?php echo esc_textarea( $notes ); ?></textarea>
						</label>
						<label>
							<?php esc_html_e( 'Optional closing action and destination URL', 'refresh-storyengine' ); ?>
							<input class="large-text" name="cta_goal" value="<?php echo esc_attr( $cta_goal ); ?>">
						</label>
						<div class="rse-button-row">
							<button type="submit" name="rse_action" value="analyse_article" class="button button-small"><?php esc_html_e( 'Quick scan', 'refresh-storyengine' ); ?></button>
							<button type="submit" name="rse_action" value="generate_review" class="button <?php echo $has_review ? '' : 'button-primary'; ?>"><?php esc_html_e( 'Generate editorial review', 'refresh-storyengine' ); ?></button>
							<button type="submit" name="rse_action" value="generate_plan" class="button <?php echo $has_review ? 'button-primary' : ''; ?>"><?php echo esc_html( $has_review ? __( 'Build story from this review', 'refresh-storyengine' ) : __( 'Generate story plan', 'refresh-storyengine' ) ); ?></button>
						</div>
					</section>

					<?php $this->render_article_review( $review ); ?>
					<textarea name="story_review_json" hidden><?php echo esc_textarea( ! empty( $review ) ? Json::encode( $review ) : '' ); ?></textarea>
					<?php if ( $has_plan ) : ?>
						<?php $this->render_story_plan_review( $schema, $story_id ); ?>
						<?php $this->render_story_media_summary( $schema, $story_id ); ?>
					<?php endif; ?>

					<?php if ( $has_plan ) : ?>
						<details class="rse-panel rse-advanced-panel">
							<summary><?php esc_html_e( 'Advanced: story JSON', 'refresh-storyengine' ); ?></summary>
							<p class="description"><?php esc_html_e( 'The visual review above is the normal editing surface. This schema remains available for advanced inspection, export, or precise manual edits.', 'refresh-storyengine' ); ?></p>
							<textarea name="story_schema" rows="24" class="large-text code rse-json-editor"><?php echo esc_textarea( $json ); ?></textarea>
						</details>
					<?php else : ?>
						<textarea name="story_schema" hidden></textarea>
					<?php endif; ?>

					<section id="rse-preview" class="rse-panel rse-preview-panel">
						<p class="rse-eyebrow-admin"><?php esc_html_e( 'Step 4', 'refresh-storyengine' ); ?></p>
						<h2><?php esc_html_e( 'Preview', 'refresh-storyengine' ); ?></h2>
						<?php if ( $has_plan ) : ?>
							<div class="rse-preview-frame">
								<?php echo ( new Renderer() )->render_schema( $schema, array( 'preview' => true ), $story_id ); ?>
							</div>
						<?php else : ?>
							<div class="rse-preview-empty"><strong><?php esc_html_e( 'Preview appears after the story plan is built.', 'refresh-storyengine' ); ?></strong><span><?php esc_html_e( 'Start with the editorial review so the plan has a clear, inspectable rationale.', 'refresh-storyengine' ); ?></span></div>
						<?php endif; ?>
					</section>

					<?php if ( ! empty( $linkedin_pack ) ) : ?>
						<?php $this->render_linkedin_article_pack( $linkedin_pack, $story_id ); ?>
					<?php endif; ?>
				</div>

				<aside class="rse-editor__side">
					<?php $this->render_next_step_panel( $story_id, $has_review, $has_plan, count( $pending_assets ), count( $quality['blockers'] ), $is_published ); ?>
					<?php if ( $has_plan ) : ?>
						<div class="rse-panel rse-publishing-summary">
							<h2><?php esc_html_e( 'Excerpt and sharing', 'refresh-storyengine' ); ?></h2>
							<label for="rse-story-excerpt">
								<span><?php esc_html_e( 'Excerpt / social summary', 'refresh-storyengine' ); ?></span>
								<textarea id="rse-story-excerpt" name="story_excerpt" rows="5"><?php echo esc_textarea( $excerpt ); ?></textarea>
							</label>
							<p class="description"><?php esc_html_e( 'Used for WordPress archive excerpts when the mounted post has no manual excerpt. Image captions and credits are never used.', 'refresh-storyengine' ); ?></p>
						</div>
					<?php endif; ?>
					<div id="rse-publish" class="rse-panel">
						<h2><?php echo esc_html( $has_plan ? __( 'Save and preview', 'refresh-storyengine' ) : __( 'Save draft', 'refresh-storyengine' ) ); ?></h2>
						<?php if ( $story_id ) : ?>
							<p><span class="rse-status-pill rse-status-pill--<?php echo esc_attr( $is_published ? 'published' : 'draft' ); ?>"><?php echo esc_html( $is_published ? __( 'Published', 'refresh-storyengine' ) : __( 'Draft', 'refresh-storyengine' ) ); ?></span></p>
						<?php endif; ?>
						<?php if ( $story_id ) : ?>
							<p><code>[refresh_story id="<?php echo esc_attr( (string) $story_id ); ?>"]</code></p>
						<?php else : ?>
							<p><?php esc_html_e( 'Save the story to get a shortcode.', 'refresh-storyengine' ); ?></p>
						<?php endif; ?>
						<p>
							<button type="submit" class="button button-primary"><?php echo esc_html( $has_plan ? __( 'Save story', 'refresh-storyengine' ) : __( 'Save source draft', 'refresh-storyengine' ) ); ?></button>
						</p>
						<?php if ( $story_id && $has_plan ) : ?>
							<?php if ( $is_published && $public_mount_id ) : ?>
								<p><a class="button" href="<?php echo esc_url( get_permalink( $public_mount_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open live story', 'refresh-storyengine' ); ?></a></p>
								<p class="description"><a href="<?php echo esc_url( get_edit_post_link( $public_mount_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit the WordPress mount', 'refresh-storyengine' ); ?></a></p>
							<?php elseif ( $demo_post_id ) : ?>
								<p><a class="button" href="<?php echo esc_url( get_preview_post_link( $demo_post_id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open private preview', 'refresh-storyengine' ); ?></a></p>
								<p class="description"><a href="<?php echo esc_url( get_edit_post_link( $demo_post_id, 'raw' ) ); ?>"><?php esc_html_e( 'Edit the WordPress mount', 'refresh-storyengine' ); ?></a></p>
							<?php else : ?>
								<p><button type="submit" name="rse_action" value="create_demo_post" class="button"><?php esc_html_e( 'Create private preview', 'refresh-storyengine' ); ?></button></p>
							<?php endif; ?>
							<?php if ( $is_published ) : ?>
								<p><button type="submit" name="rse_action" value="unpublish_story" class="button"><?php esc_html_e( 'Return story to draft', 'refresh-storyengine' ); ?></button></p>
							<?php elseif ( empty( $pending_assets ) && ! empty( $quality['ready'] ) ) : ?>
								<p><button type="submit" name="rse_action" value="publish_story" class="button button-primary"><?php esc_html_e( 'Publish story', 'refresh-storyengine' ); ?></button></p>
								<p class="description"><?php esc_html_e( 'Save any edits first. Publishing makes this story visible anywhere its shortcode is mounted.', 'refresh-storyengine' ); ?></p>
							<?php elseif ( ! empty( $pending_assets ) ) : ?>
								<p class="description"><?php echo esc_html( sprintf( _n( 'Decide the remaining %d media brief before publishing.', 'Decide the remaining %d media briefs before publishing.', count( $pending_assets ), 'refresh-storyengine' ), count( $pending_assets ) ) ); ?></p>
							<?php else : ?>
								<p class="description"><?php echo esc_html( sprintf( _n( 'Resolve the remaining %d publication-quality issue before publishing.', 'Resolve the remaining %d publication-quality issues before publishing.', count( $quality['blockers'] ), 'refresh-storyengine' ), count( $quality['blockers'] ) ) ); ?></p>
							<?php endif; ?>
						<?php endif; ?>
					</div>

					<details class="rse-panel rse-side-details">
						<summary><?php esc_html_e( 'Developer tools', 'refresh-storyengine' ); ?></summary>
						<p><?php esc_html_e( 'Load test fixtures or inspect the advanced JSON editor.', 'refresh-storyengine' ); ?></p>
						<p>
							<button type="submit" name="rse_action" value="create_demo_schema" class="button"><?php esc_html_e( 'Load demo schema', 'refresh-storyengine' ); ?></button>
							<button type="submit" name="rse_action" value="create_all_modules_schema" class="button"><?php esc_html_e( 'Load all-module QA schema', 'refresh-storyengine' ); ?></button>
						</p>
					</details>

					<details class="rse-panel rse-side-details">
						<summary><?php esc_html_e( 'Publishing safeguards', 'refresh-storyengine' ); ?></summary>
						<ul class="rse-checklist">
							<li><?php esc_html_e( 'Generated stories save as drafts and require an explicit publish action.', 'refresh-storyengine' ); ?></li>
							<li><?php esc_html_e( 'Demo posts are private and noindex.', 'refresh-storyengine' ); ?></li>
							<li><?php esc_html_e( 'Media import requires approval.', 'refresh-storyengine' ); ?></li>
							<li><?php esc_html_e( 'API keys are never output on the front end.', 'refresh-storyengine' ); ?></li>
						</ul>
					</details>
				</aside>
			</form>
		</div>
		<?php
	}

	private function handle_post( $story_id ) {
		$posted_action = $this->posted_scalar( 'rse_action' );
		if ( '' === $posted_action ) {
			return $story_id;
		}

		if ( $story_id && ! Capabilities::can_edit_story( $story_id ) ) {
			$this->notices[] = array( 'error', __( 'You do not have permission to edit this StoryEngine story.', 'refresh-storyengine' ) );
			return $story_id;
		}

		if ( ! $story_id && ! Capabilities::can_create_story() ) {
			$this->notices[] = array( 'error', __( 'You do not have permission to create StoryEngine stories.', 'refresh-storyengine' ) );
			return 0;
		}

		$nonce = sanitize_text_field( $this->posted_scalar( 'rse_nonce' ) );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'rse_save_story' ) ) {
			$this->notices[] = array( 'error', __( 'Security check failed.', 'refresh-storyengine' ) );
			return $story_id;
		}

		$module_action = sanitize_text_field( $this->posted_scalar( 'rse_module_action' ) );
		if ( $story_id && $module_action ) {
			return $this->handle_module_action( $story_id, $module_action );
		}

		$action = sanitize_key( $posted_action );

		if ( 'save_art_direction' === $action ) {
			$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
			$treatment = sanitize_key( $this->posted_scalar( 'story_treatment' ) );
			$validation = SchemaValidator::validate( $schema );
			if ( empty( $validation['valid'] ) || ! StoryTreatments::exists( $treatment ) ) {
				$this->notices[] = array( 'error', __( 'Choose a valid StoryEngine art direction.', 'refresh-storyengine' ) );
				return $story_id;
			}

			$schema['art_direction'] = StoryTreatments::normalise( array( 'treatment' => $treatment ), $schema );
			$schema['version'] = SchemaValidator::VERSION;
			$schema = $this->apply_posted_excerpt( $schema );
			$schema = Sanitizer::story_schema( $schema );
			update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
			update_post_meta( $story_id, '_rse_story_version', SchemaValidator::VERSION );
			StoryMountManager::sync_story_mounts( $story_id );
			$_POST['story_schema'] = wp_slash( Json::encode( $schema ) );
			$this->notices[] = array( 'success', __( 'Art direction saved. The storyboard and every module now share this treatment.', 'refresh-storyengine' ) );
			return $story_id;
		}

		if ( 'approve_story_build' === $action ) {
			$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
			$validation = SchemaValidator::validate( $schema );
			$quality = StoryQuality::audit( $schema, false );
			if ( empty( $validation['valid'] ) || empty( $quality['ready'] ) ) {
				$this->notices[] = array( 'error', __( 'Resolve the structural publication issues before approving the feature build.', 'refresh-storyengine' ) );
				return $story_id;
			}

			foreach ( $schema['modules'] as $index => $module ) {
				$type = is_array( $module ) && isset( $module['type'] ) ? sanitize_key( $module['type'] ) : '';
				if ( is_array( $module ) && empty( $module['source_preserved'] ) && empty( $module['disabled'] ) && 'rejected' !== ( isset( $module['approval_status'] ) ? $module['approval_status'] : '' ) && ! in_array( $type, array( 'editorial_hero', 'standfirst', 'editorial_text', 'cta_band' ), true ) ) {
					$schema['modules'][ $index ]['approval_status'] = 'approved';
				}
			}

			$schema = Sanitizer::story_schema( $schema );
			update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
			update_post_meta( $story_id, '_rse_approval_status', 'pending' );
			StoryMountManager::sync_story_mounts( $story_id );
			$_POST['story_schema'] = wp_slash( Json::encode( $schema ) );
			$this->notices[] = array( 'success', __( 'Feature build approved. Publication checks will now focus on content completeness and media decisions.', 'refresh-storyengine' ) );
			return $story_id;
		}

		if ( in_array( $action, array( 'publish_story', 'unpublish_story' ), true ) ) {
			return $this->change_publication_status( $story_id, 'publish_story' === $action );
		}

		if ( 'create_demo_schema' === $action ) {
			$_POST['story_schema'] = wp_slash( Json::encode( StoryPlanner::demo_schema() ) );
			$_POST['story_title']  = 'Why ordinary blog posts are no longer enough for premium B2B brands';
			$action = 'save_story';
		}

		if ( 'create_all_modules_schema' === $action ) {
			$_POST['story_schema'] = wp_slash( Json::encode( StoryPlanner::all_modules_schema() ) );
			$_POST['story_title']  = 'Refresh StoryEngine all-module QA story';
			$action = 'save_story';
		}

		if ( 'analyse_article' === $action ) {
			$analysis = ( new StoryPlanner() )->analyse_locally(
				$this->posted_source_values()
			);

			if ( is_wp_error( $analysis ) ) {
				$this->notices[] = array( 'error', $analysis->get_error_message() );
			} else {
				$this->notices[] = array( 'success', sprintf( __( 'Quick scan complete: %1$d paragraphs, about %2$d words, roughly %3$d minutes of reading.', 'refresh-storyengine' ), $analysis['paragraph_count'], $analysis['estimated_words'], $analysis['estimated_minutes'] ) );
			}

			return $story_id;
		}

		if ( 'generate_review' === $action ) {
			$saved_story_id = $this->save_source_draft( $story_id );
			if ( is_wp_error( $saved_story_id ) ) {
				$this->notices[] = array( 'error', $saved_story_id->get_error_message() );
				return $story_id;
			}

			$story_id = $saved_story_id;
			delete_post_meta( $story_id, '_rse_article_review' );
			delete_post_meta( $story_id, '_rse_story_schema' );
			$this->article_review = array();

			$review = ( new StoryPlanner() )->analyse_with_ai( $this->posted_source_values() );

			if ( is_wp_error( $review ) ) {
				$this->notices[] = array( 'error', $review->get_error_message() . ' ' . __( 'Your new source draft was saved and the previous review and plan were cleared.', 'refresh-storyengine' ) );
				return $story_id;
			}

			$this->article_review = $review;
			$_POST['story_review_json'] = wp_slash( Json::encode( $review ) );
			update_post_meta( $story_id, '_rse_article_review', wp_slash( Json::encode( Sanitizer::recursive( $review ) ) ) );
			$this->notices[] = array( 'success', __( 'Editorial review ready. Check the interpretation, then generate the story plan when it feels right.', 'refresh-storyengine' ) );
			return $story_id;
		}

		if ( 'generate_plan' === $action ) {
			$review = $this->posted_article_review();
			$plan = ( new StoryPlanner() )->generate_plan(
				array_merge(
					$this->posted_source_values(),
					array(
						'analysis' => $review,
					)
				)
			);

			if ( is_wp_error( $plan ) ) {
				$this->notices[] = array( 'error', $plan->get_error_message() );
				return $story_id;
			}

			if ( empty( $review ) ) {
				$review = $this->article_review_from_schema( $plan );
			}

			$this->article_review = $review;
			$_POST['story_schema'] = wp_slash( Json::encode( $plan ) );
			$_POST['story_review_json'] = ! empty( $review ) ? wp_slash( Json::encode( $review ) ) : '';
			$_POST['rse_generation_status'] = 'generated';
			$this->notices[] = array( 'success', __( 'Story plan built with complete source coverage. Review the selected feature modules, then choose or reject each media brief.', 'refresh-storyengine' ) );
			$action = 'save_story';
		}

		if ( 'create_demo_post' === $action ) {
			$result = $this->create_demo_post( $story_id );
			if ( is_wp_error( $result ) ) {
				$this->notices[] = array( 'error', $result->get_error_message() );
			} else {
				$this->notices[] = array( 'success', sprintf( __( 'Private demo post created. Edit it here: %s', 'refresh-storyengine' ), get_edit_post_link( $result, 'raw' ) ) );
			}
			return $story_id;
		}

		if ( 'save_story' !== $action ) {
			return $story_id;
		}

		$title = sanitize_text_field( $this->posted_scalar( 'story_title' ) );
		$title = $title ? $title : __( 'Untitled StoryEngine Story', 'refresh-storyengine' );
		$raw_schema = $this->posted_scalar( 'story_schema' );
		if ( strlen( $raw_schema ) > Json::MAX_DECODE_BYTES ) {
			$this->notices[] = array( 'error', __( 'Story JSON exceeded the 16 MB safety limit.', 'refresh-storyengine' ) );
			return $story_id;
		}
		if ( '' === trim( (string) $raw_schema ) ) {
			$saved_story_id = $this->save_source_draft( $story_id, $this->posted_article_review() );
			if ( is_wp_error( $saved_story_id ) ) {
				$this->notices[] = array( 'error', $saved_story_id->get_error_message() );
				return $story_id;
			}
			$this->notices[] = array( 'success', __( 'Source draft saved. Generate the editorial review when you are ready.', 'refresh-storyengine' ) );
			return $saved_story_id;
		}
		$schema = json_decode( $raw_schema, true );

		if ( ! is_array( $schema ) ) {
			$this->notices[] = array( 'error', __( 'Story JSON is not valid JSON.', 'refresh-storyengine' ) );
			return $story_id;
		}
		$limits = SchemaValidator::validate_resource_limits( $schema );
		if ( empty( $limits['valid'] ) ) {
			$this->notices[] = array( 'error', __( 'Story JSON exceeded StoryEngine structure or content limits.', 'refresh-storyengine' ) );
			return $story_id;
		}

		$schema = $this->apply_posted_excerpt( Sanitizer::story_schema( $schema ) );
		$validation = SchemaValidator::validate( $schema );

		if ( empty( $validation['valid'] ) ) {
			$this->notices[] = array( 'error', __( 'Story JSON did not pass validation: ', 'refresh-storyengine' ) . implode( ' ', $validation['errors'] ) );
			return $story_id;
		}

		if ( $story_id ) {
			wp_update_post(
				array(
					'ID'         => $story_id,
					'post_title' => $title,
				)
			);
		} else {
			$story_id = wp_insert_post(
				array(
					'post_type'   => RSE_POST_TYPE,
					'post_status' => 'draft',
					'post_title'  => $title,
					'post_author' => get_current_user_id(),
				)
			);
		}

		if ( is_wp_error( $story_id ) || ! $story_id ) {
			$this->notices[] = array( 'error', __( 'Story could not be saved.', 'refresh-storyengine' ) );
			return 0;
		}

		update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
		update_post_meta( $story_id, '_rse_story_version', isset( $schema['version'] ) ? sanitize_text_field( $schema['version'] ) : SchemaValidator::VERSION );
		$generation_status = sanitize_key( $this->posted_scalar( 'rse_generation_status' ) );
		$generation_status = $generation_status ? $generation_status : 'manual';
		update_post_meta( $story_id, '_rse_generation_status', 'generated' === $generation_status ? 'generated' : 'manual' );
		update_post_meta( $story_id, '_rse_approval_status', 'generated' === $generation_status ? 'pending' : 'draft' );
		update_post_meta( $story_id, '_rse_source_article', isset( $_POST['source_article'] ) ? Sanitizer::source_text( wp_unslash( $_POST['source_article'] ) ) : '' );
		update_post_meta( $story_id, '_rse_planning_notes', isset( $_POST['planning_notes'] ) ? Sanitizer::source_text( wp_unslash( $_POST['planning_notes'] ) ) : '' );
		update_post_meta( $story_id, '_rse_cta_goal', sanitize_text_field( $this->posted_scalar( 'cta_goal' ) ) );

		$review = $this->posted_article_review();
		if ( ! empty( $review ) ) {
			update_post_meta( $story_id, '_rse_article_review', wp_slash( Json::encode( $review ) ) );
		}

		StoryMountManager::sync_story_mounts( $story_id );

		( new Logger() )->log( 'story_saved', array( 'story_id' => $story_id ) );

		$this->notices[] = array( 'success', __( 'Story saved.', 'refresh-storyengine' ) );
		return absint( $story_id );
	}

	private function create_demo_post( $story_id ) {
		return ( new DemoPostCreator() )->create_for_story( $story_id );
	}

	private function save_source_draft( $story_id, $review = array() ) {
		$values = $this->posted_source_values();
		$title  = sanitize_text_field( $values['title'] );
		$title  = $title ? $title : __( 'Untitled StoryEngine Story', 'refresh-storyengine' );

		if ( $story_id ) {
			$result = wp_update_post(
				array(
					'ID'         => $story_id,
					'post_title' => $title,
				),
				true
			);
		} else {
			$result = wp_insert_post(
				array(
					'post_type'   => RSE_POST_TYPE,
					'post_status' => 'draft',
					'post_title'  => $title,
					'post_author' => get_current_user_id(),
				),
				true
			);
		}

		if ( is_wp_error( $result ) || ! $result ) {
			return is_wp_error( $result ) ? $result : new \WP_Error( 'rse_story_draft_failed', __( 'The source draft could not be saved.', 'refresh-storyengine' ) );
		}

		$story_id = absint( $result );
		update_post_meta( $story_id, '_rse_source_article', Sanitizer::source_text( $values['source_article'] ) );
		update_post_meta( $story_id, '_rse_planning_notes', Sanitizer::source_text( $values['planning_notes'] ) );
		update_post_meta( $story_id, '_rse_cta_goal', sanitize_text_field( $values['cta_goal'] ) );
		update_post_meta( $story_id, '_rse_generation_status', 'source_draft' );
		update_post_meta( $story_id, '_rse_approval_status', 'draft' );

		if ( ! empty( $review ) ) {
			update_post_meta( $story_id, '_rse_article_review', wp_slash( Json::encode( Sanitizer::recursive( $review ) ) ) );
		}

		return $story_id;
	}

	private function change_publication_status( $story_id, $publish ) {
		if ( ! $story_id || ! Capabilities::can_edit_story( $story_id ) ) {
			$this->notices[] = array( 'error', __( 'You do not have permission to change this story status.', 'refresh-storyengine' ) );
			return $story_id;
		}

		if ( $publish ) {
			$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
			$validation = SchemaValidator::validate( $schema );
			if ( empty( $validation['valid'] ) ) {
				$this->notices[] = array( 'error', __( 'The saved story schema must be valid before publishing.', 'refresh-storyengine' ) );
				return $story_id;
			}

			$pending_assets = AssetRepository::pending_assets( isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array() );
			if ( $pending_assets ) {
				$this->notices[] = array( 'error', __( 'Choose, import, or reject every media brief before publishing.', 'refresh-storyengine' ) );
				return $story_id;
			}

			$quality = StoryQuality::audit( $schema, true );
			if ( empty( $quality['ready'] ) ) {
				$messages = array();
				foreach ( array_slice( $quality['blockers'], 0, 3 ) as $issue ) {
					$messages[] = isset( $issue['message'] ) ? $issue['message'] : '';
				}
				$this->notices[] = array( 'error', __( 'Publication quality checks failed: ', 'refresh-storyengine' ) . implode( ' ', array_filter( $messages ) ) );
				return $story_id;
			}
		}

		$result = wp_update_post(
			array(
				'ID'          => $story_id,
				'post_status' => $publish ? 'publish' : 'draft',
			),
			true
		);

		if ( is_wp_error( $result ) ) {
			$this->notices[] = array( 'error', $result->get_error_message() );
			return $story_id;
		}

		update_post_meta( $story_id, '_rse_approval_status', $publish ? 'approved' : 'pending' );
		StoryMountManager::sync_story_mounts( $story_id );
		$this->notices[] = array(
			'success',
			$publish
				? __( 'Story published. Pages containing its shortcode can now show it to visitors.', 'refresh-storyengine' )
				: __( 'Story returned to draft. Its shortcode is now visible only to authorised editors.', 'refresh-storyengine' ),
		);

		return $story_id;
	}

	private function posted_source_values() {
		$title = $this->posted_scalar( 'story_title' );
		$body  = $this->posted_scalar( 'source_article' );
		$notes = $this->posted_scalar( 'planning_notes' );

		return array(
			'title'          => $title,
			'article_body'   => $body,
			'source_article' => $body,
			'cta_goal'       => $this->posted_scalar( 'cta_goal' ),
			'planning_notes' => $notes,
		);
	}

	private function schema_excerpt( $schema ) {
		if ( ! is_array( $schema ) || empty( $schema['meta'] ) || ! is_array( $schema['meta'] ) ) {
			return '';
		}

		if ( ! empty( $schema['meta']['summary'] ) ) {
			return sanitize_textarea_field( wp_strip_all_tags( $schema['meta']['summary'] ) );
		}

		return ! empty( $schema['meta']['reader_promise'] ) ? sanitize_textarea_field( wp_strip_all_tags( $schema['meta']['reader_promise'] ) ) : '';
	}

	private function apply_posted_excerpt( $schema ) {
		if ( ! is_array( $schema ) || ! array_key_exists( 'story_excerpt', $_POST ) ) {
			return $schema;
		}

		if ( empty( $schema['meta'] ) || ! is_array( $schema['meta'] ) ) {
			$schema['meta'] = array();
		}

		$schema['meta']['summary'] = sanitize_textarea_field( $this->posted_scalar( 'story_excerpt' ) );
		return $schema;
	}

	private function posted_article_review() {
		if ( empty( $_POST['story_review_json'] ) ) {
			return array();
		}

		$raw_review = $this->posted_scalar( 'story_review_json' );
		if ( strlen( $raw_review ) > Json::MAX_DECODE_BYTES ) {
			return array();
		}
		$review = json_decode( $raw_review, true );
		return is_array( $review ) ? Sanitizer::recursive( $review ) : array();
	}

	private function current_article_review( $story_id, $schema ) {
		if ( ! empty( $this->article_review ) ) {
			return $this->article_review;
		}

		$posted = $this->posted_article_review();
		if ( ! empty( $posted ) ) {
			return $posted;
		}

		if ( $story_id ) {
			$stored = Json::decode( get_post_meta( $story_id, '_rse_article_review', true ) );
			if ( ! empty( $stored ) ) {
				return $stored;
			}
		}

		if ( ! $story_id ) {
			return array();
		}

		return $this->article_review_from_schema( $schema );
	}

	private function article_review_from_schema( $schema ) {
		if ( ! empty( $schema['plan']['editorial_review'] ) && is_array( $schema['plan']['editorial_review'] ) ) {
			return $schema['plan']['editorial_review'];
		}

		if ( empty( $schema['meta'] ) || empty( $schema['modules'] ) || ! is_array( $schema['modules'] ) ) {
			return array();
		}

		$module_strategy = array();
		foreach ( array_slice( $schema['modules'], 0, 12 ) as $module ) {
			if ( empty( $module['type'] ) ) {
				continue;
			}

			$module_strategy[] = array(
				'type'                 => $module['type'],
				'label'                => isset( $module['heading'] ) ? $module['heading'] : ( isset( $module['title'] ) ? $module['title'] : $module['type'] ),
				'why_this_module'      => isset( $module['rationale'] ) ? $module['rationale'] : __( 'Included in the generated story schema.', 'refresh-storyengine' ),
				'source_paragraph_ids' => isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? $module['source_paragraph_ids'] : array(),
			);
		}

		return array(
			'title'            => isset( $schema['meta']['title'] ) ? $schema['meta']['title'] : '',
			'summary'          => isset( $schema['meta']['summary'] ) ? $schema['meta']['summary'] : '',
			'reader_promise'   => isset( $schema['meta']['reader_promise'] ) ? $schema['meta']['reader_promise'] : '',
			'module_strategy'  => $module_strategy,
			'narrative_arc'    => isset( $schema['plan']['narrative_arc'] ) && is_array( $schema['plan']['narrative_arc'] ) ? $schema['plan']['narrative_arc'] : array(),
			'risks'            => isset( $schema['plan']['risk_notes'] ) && is_array( $schema['plan']['risk_notes'] ) ? $schema['plan']['risk_notes'] : array(),
			'questions'        => array(),
		);
	}

	private function render_workflow_steps( $has_source, $has_review, $has_plan, $ready_to_preview, $is_published ) {
		$steps = array(
			array( __( 'Source', 'refresh-storyengine' ), __( 'Paste the complete article', 'refresh-storyengine' ), $has_source ),
			array( __( 'Editorial review', 'refresh-storyengine' ), __( 'Check the AI interpretation', 'refresh-storyengine' ), $has_review ),
			array( __( 'Story and media', 'refresh-storyengine' ), __( 'Review modules and choose visuals', 'refresh-storyengine' ), $has_plan ),
			array( __( 'Private preview', 'refresh-storyengine' ), __( 'Inspect before publishing', 'refresh-storyengine' ), $ready_to_preview ),
			array( __( 'Publish', 'refresh-storyengine' ), __( 'Make mounted stories public', 'refresh-storyengine' ), $is_published ),
		);
		?>
		<ol class="rse-story-workflow" aria-label="<?php esc_attr_e( 'Story workflow', 'refresh-storyengine' ); ?>">
			<?php foreach ( $steps as $index => $step ) : ?>
				<li class="<?php echo esc_attr( $step[2] ? 'is-complete' : '' ); ?>">
					<span><?php echo esc_html( (string) ( $index + 1 ) ); ?></span>
					<div><strong><?php echo esc_html( $step[0] ); ?></strong><small><?php echo esc_html( $step[1] ); ?></small></div>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
	}

	private function render_editor_command_bar( $story_id, $has_review, $has_plan, $pending_assets, $quality_blockers, $demo_post_id, $public_mount_id, $is_published ) {
		if ( ! $story_id ) {
			return;
		}
		if ( ! $has_review ) {
			$next_label = __( 'Generate editorial review', 'refresh-storyengine' );
			$next_url = '#rse-source';
		} elseif ( ! $has_plan ) {
			$next_label = __( 'Build story', 'refresh-storyengine' );
			$next_url = '#rse-source';
		} elseif ( $pending_assets ) {
			$next_label = sprintf( _n( 'Decide %d visual', 'Decide %d visuals', $pending_assets, 'refresh-storyengine' ), $pending_assets );
			$next_url = admin_url( 'admin.php?page=rse-media-queue&story_id=' . absint( $story_id ) );
		} elseif ( $quality_blockers ) {
			$next_label = sprintf( _n( 'Fix %d build issue', 'Fix %d build issues', $quality_blockers, 'refresh-storyengine' ), $quality_blockers );
			$next_url = '#rse-story-plan';
		} elseif ( $is_published && $public_mount_id ) {
			$next_label = __( 'Review live story', 'refresh-storyengine' );
			$next_url = get_permalink( $public_mount_id );
		} elseif ( $demo_post_id ) {
			$next_label = __( 'Open private preview', 'refresh-storyengine' );
			$next_url = get_preview_post_link( $demo_post_id );
		} else {
			$next_label = __( 'Create private preview', 'refresh-storyengine' );
			$next_url = '#rse-publish';
		}
		?>
		<nav class="rse-editor-command" aria-label="<?php esc_attr_e( 'Story review navigation', 'refresh-storyengine' ); ?>">
			<div class="rse-editor-command__links">
				<a href="#rse-source"><?php esc_html_e( 'Source', 'refresh-storyengine' ); ?></a>
				<?php if ( $has_review ) : ?><a href="#rse-editorial-review"><?php esc_html_e( 'Editorial review', 'refresh-storyengine' ); ?></a><?php endif; ?>
				<?php if ( $has_plan ) : ?><a href="#rse-story-plan"><?php esc_html_e( 'Story build', 'refresh-storyengine' ); ?></a><a href="<?php echo esc_url( admin_url( 'admin.php?page=rse-media-queue&story_id=' . absint( $story_id ) ) ); ?>"><?php esc_html_e( 'Media', 'refresh-storyengine' ); ?><?php if ( $pending_assets ) : ?> <span><?php echo esc_html( (string) $pending_assets ); ?></span><?php endif; ?></a><a href="#rse-preview"><?php esc_html_e( 'Preview', 'refresh-storyengine' ); ?></a><?php endif; ?>
				<?php if ( $is_published && $has_plan && 0 === $pending_assets ) : ?><a href="#rse-linkedin-pack"><?php esc_html_e( 'LinkedIn', 'refresh-storyengine' ); ?></a><?php endif; ?>
			</div>
			<div class="rse-editor-command__status"><span class="rse-status-pill rse-status-pill--<?php echo esc_attr( $is_published ? 'published' : 'draft' ); ?>"><?php echo esc_html( $is_published ? __( 'Published', 'refresh-storyengine' ) : __( 'Draft', 'refresh-storyengine' ) ); ?></span><a class="button button-primary" href="<?php echo esc_url( $next_url ); ?>"<?php echo ( $public_mount_id || $demo_post_id ) && 0 === $pending_assets ? ' target="_blank" rel="noopener"' : ''; ?>><?php echo esc_html( $next_label ); ?></a></div>
		</nav>
		<?php
	}

	private function render_story_plan_review( $schema, $story_id ) {
		$modules = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
		$assets  = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		$paragraphs = isset( $schema['source']['paragraphs'] ) && is_array( $schema['source']['paragraphs'] ) ? $schema['source']['paragraphs'] : array();
		$coverage = isset( $schema['plan']['source_coverage'] ) && is_array( $schema['plan']['source_coverage'] ) ? $schema['plan']['source_coverage'] : array();
		$coverage_percent = isset( $coverage['coverage_percent'] ) && is_scalar( $coverage['coverage_percent'] ) ? $coverage['coverage_percent'] : 100;
		$source_sections = array_filter(
			$modules,
			static function ( $module ) {
				return is_array( $module ) && ! empty( $module['source_preserved'] );
			}
		);
		$features = array_values( array_filter(
			$modules,
			static function ( $module ) {
				return is_array( $module ) && empty( $module['source_preserved'] ) && ! in_array( isset( $module['type'] ) ? $module['type'] : '', array( 'editorial_hero', 'standfirst', 'cta_band' ), true );
			}
		) );
		?>
		<section id="rse-story-plan" class="rse-panel rse-plan-review">
			<div class="rse-plan-review__header">
				<div>
					<p class="rse-eyebrow-admin"><?php esc_html_e( 'Step 3', 'refresh-storyengine' ); ?></p>
					<h2><?php esc_html_e( 'Story build review', 'refresh-storyengine' ); ?></h2>
					<p><?php esc_html_e( 'The source article remains the readable spine. These are the additional editorial moments StoryEngine has chosen to make the argument easier to understand and remember.', 'refresh-storyengine' ); ?></p>
				</div>
				<?php if ( $story_id ) : ?><code>[refresh_story id="<?php echo esc_attr( (string) $story_id ); ?>"]</code><?php endif; ?>
			</div>

			<div class="rse-plan-metrics">
				<div><strong><?php echo esc_html( $coverage_percent . '%' ); ?></strong><span><?php esc_html_e( 'source coverage', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( count( $source_sections ) ) ); ?></strong><span><?php esc_html_e( 'source sections', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( count( $features ) ) ); ?></strong><span><?php esc_html_e( 'feature modules', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( number_format_i18n( count( $assets ) ) ); ?></strong><span><?php esc_html_e( 'media decisions', 'refresh-storyengine' ); ?></span></div>
			</div>

			<?php $this->render_art_direction_review( $schema ); ?>

			<?php $this->render_cornerstone_readiness( $modules, $features, $assets ); ?>
			<?php $this->render_publication_quality( $schema ); ?>
			<?php $this->render_source_map( $paragraphs ); ?>

			<?php if ( ! empty( $features ) ) : ?>
				<ol class="rse-plan-list">
					<?php foreach ( $features as $feature_index => $module ) : ?>
						<?php
						$type = isset( $module['type'] ) ? $module['type'] : 'module';
						$label = isset( $module['heading'] ) && $module['heading'] ? $module['heading'] : ( isset( $module['title'] ) && $module['title'] ? $module['title'] : str_replace( '_', ' ', $type ) );
						$sources = isset( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ? $module['source_paragraph_ids'] : array();
						$source_list = implode( ', ', array_filter( array_map( 'sanitize_key', $sources ) ) );
						$module_assets = isset( $module['asset_ids'] ) && is_array( $module['asset_ids'] ) ? $module['asset_ids'] : array();
						$module_id = isset( $module['id'] ) ? sanitize_key( $module['id'] ) : '';
						$is_rejected = isset( $module['approval_status'] ) && 'rejected' === $module['approval_status'];
						$items_text = $this->module_items_to_text( $module );
						$definition = ModuleCatalog::get( $type );
						$previous_label = $feature_index > 0 ? $this->module_primary_text( $features[ $feature_index - 1 ] ) : __( 'Article opening', 'refresh-storyengine' );
						$next_label = isset( $features[ $feature_index + 1 ] ) ? $this->module_primary_text( $features[ $feature_index + 1 ] ) : __( 'Article close', 'refresh-storyengine' );
						$source_treatment = isset( $module['source_treatment'] ) && 'complement' === $module['source_treatment'] ? 'complement' : 'replace';
						?>
						<li id="rse-module-<?php echo esc_attr( $module_id ); ?>" class="<?php echo $is_rejected ? 'is-rejected' : ''; ?>">
							<span class="rse-plan-list__type"><?php echo esc_html( str_replace( '_', ' ', $type ) ); ?></span>
							<div class="rse-module-review">
								<h3><?php echo esc_html( $label ); ?></h3>
								<?php if ( ! empty( $module['rationale'] ) ) : ?><p><?php echo esc_html( $module['rationale'] ); ?></p><?php endif; ?>
								<?php if ( $definition ) : ?>
									<div class="rse-module-fit-check">
										<strong><?php esc_html_e( 'Is this the best module?', 'refresh-storyengine' ); ?></strong>
										<span><?php echo esc_html( $definition['best_use'] ); ?></span>
										<small><?php echo esc_html( sprintf( __( 'Flow context: after "%1$s", before "%2$s". Source treatment: %3$s.', 'refresh-storyengine' ), $previous_label, $next_label, $source_treatment ) ); ?></small>
									</div>
								<?php endif; ?>
								<?php if ( ! empty( $module['adaptation_note'] ) ) : ?><p class="rse-module-review__source-note"><?php echo esc_html( $module['adaptation_note'] ); ?></p><?php endif; ?>
								<small><?php echo esc_html( sprintf( __( '%1$d source blocks - %2$d linked assets', 'refresh-storyengine' ), count( $sources ), count( $module_assets ) ) ); ?></small>
								<details class="rse-module-editor">
									<summary><?php esc_html_e( 'Review best fit, rework content, or change layout', 'refresh-storyengine' ); ?></summary>
									<div class="rse-module-editor__grid">
										<label><span><?php esc_html_e( 'Layout', 'refresh-storyengine' ); ?></span><select name="module_edit[<?php echo esc_attr( $module_id ); ?>][type]">
											<?php foreach ( $this->editable_module_types() as $choice => $choice_label ) : ?><option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $type, $choice ); ?>><?php echo esc_html( $choice_label ); ?></option><?php endforeach; ?>
										</select></label>
										<label><span><?php esc_html_e( 'Source treatment', 'refresh-storyengine' ); ?></span><select name="module_edit[<?php echo esc_attr( $module_id ); ?>][source_treatment]"><option value="replace" <?php selected( $source_treatment, 'replace' ); ?>><?php esc_html_e( 'Replace repeated source prose', 'refresh-storyengine' ); ?></option><option value="complement" <?php selected( $source_treatment, 'complement' ); ?>><?php esc_html_e( 'Complement and keep source prose', 'refresh-storyengine' ); ?></option></select><small><?php esc_html_e( 'Choose Replace when this module fully presents the linked list, table, process, or model.', 'refresh-storyengine' ); ?></small></label>
										<label class="rse-module-editor__wide rse-module-adapt-toggle"><input type="hidden" name="module_edit[<?php echo esc_attr( $module_id ); ?>][adapt_source]" value="0"><input type="checkbox" name="module_edit[<?php echo esc_attr( $module_id ); ?>][adapt_source]" value="1" checked> <span><?php esc_html_e( 'When the layout changes, rebuild a draft from this module\'s linked source blocks.', 'refresh-storyengine' ); ?></span><small><?php esc_html_e( 'This preserves the original article as the source of truth. Review the new draft after saving.', 'refresh-storyengine' ); ?></small></label>
										<label class="rse-module-editor__wide rse-module-source-input"><span><?php esc_html_e( 'Linked source blocks', 'refresh-storyengine' ); ?></span><input class="rse-module-source-ids" type="text" name="module_edit[<?php echo esc_attr( $module_id ); ?>][source_ids]" value="<?php echo esc_attr( $source_list ); ?>" aria-describedby="rse-source-help-<?php echo esc_attr( $module_id ); ?>"><small id="rse-source-help-<?php echo esc_attr( $module_id ); ?>"><?php esc_html_e( 'Use the source map below to choose paragraph IDs. Separate IDs with commas. Saving rebuilds this module from any changed source selection.', 'refresh-storyengine' ); ?></small></label>
										<?php $this->render_module_source_context( $sources, $paragraphs ); ?>
										<label><span><?php esc_html_e( 'Heading / main statement', 'refresh-storyengine' ); ?></span><input type="text" name="module_edit[<?php echo esc_attr( $module_id ); ?>][heading]" value="<?php echo esc_attr( $this->module_primary_text( $module ) ); ?>"></label>
										<label class="rse-module-editor__wide"><span><?php esc_html_e( 'Supporting copy', 'refresh-storyengine' ); ?></span><textarea rows="3" name="module_edit[<?php echo esc_attr( $module_id ); ?>][body]"><?php echo esc_textarea( isset( $module['body'] ) ? $module['body'] : '' ); ?></textarea></label>
										<?php if ( '' !== $items_text ) : ?><label class="rse-module-editor__wide"><span><?php esc_html_e( 'Repeated content', 'refresh-storyengine' ); ?></span><textarea rows="5" name="module_edit[<?php echo esc_attr( $module_id ); ?>][items]"><?php echo esc_textarea( $items_text ); ?></textarea><small><?php esc_html_e( 'One item per line. Separate fields with |. The exact format is preserved when compatible layouts are changed.', 'refresh-storyengine' ); ?></small></label><?php endif; ?>
									</div>
									<div class="rse-button-row rse-button-row--compact">
										<button type="submit" name="rse_module_action" value="update|<?php echo esc_attr( $module_id ); ?>" class="button button-primary rse-module-action" data-rse-module-focus="<?php echo esc_attr( $module_id ); ?>"><?php esc_html_e( 'Save and review this module', 'refresh-storyengine' ); ?></button>
										<button type="submit" name="rse_module_action" value="refine|<?php echo esc_attr( $module_id ); ?>" class="button rse-module-action" data-rse-module-focus="<?php echo esc_attr( $module_id ); ?>"><?php esc_html_e( 'Refine from source with AI', 'refresh-storyengine' ); ?></button>
										<?php if ( $is_rejected ) : ?>
											<button type="submit" name="rse_module_action" value="restore|<?php echo esc_attr( $module_id ); ?>" class="button rse-module-action" data-rse-module-focus="<?php echo esc_attr( $module_id ); ?>"><?php esc_html_e( 'Restore module', 'refresh-storyengine' ); ?></button>
										<?php else : ?>
											<button type="submit" name="rse_module_action" value="reject|<?php echo esc_attr( $module_id ); ?>" class="button button-link-delete rse-module-action" data-rse-module-focus="<?php echo esc_attr( $module_id ); ?>"><?php esc_html_e( 'Remove from story', 'refresh-storyengine' ); ?></button>
										<?php endif; ?>
									</div>
									<p class="description rse-module-editor__ai-note"><?php esc_html_e( 'Uses your configured text model. A changed source selection is rebuilt first; AI can improve the copy but cannot change the selected source blocks or chosen media.', 'refresh-storyengine' ); ?></p>
								</details>
							</div>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
		<?php
	}

	private function render_art_direction_review( $schema ) {
		$art_direction = StoryTreatments::normalise( isset( $schema['art_direction'] ) ? $schema['art_direction'] : array(), $schema );
		$current = sanitize_key( $art_direction['treatment'] );
		?>
		<section class="rse-art-direction" aria-labelledby="rse-art-direction-title">
			<div class="rse-art-direction__intro">
				<div>
					<p class="rse-eyebrow-admin"><?php esc_html_e( 'Publication art direction', 'refresh-storyengine' ); ?></p>
					<h3 id="rse-art-direction-title"><?php esc_html_e( 'Choose one visual world for the whole story', 'refresh-storyengine' ); ?></h3>
				</div>
				<p><?php esc_html_e( 'This controls scene rhythm, typography, image behaviour, transitions, and how adjacent modules relate. It does not change the source copy or chosen media.', 'refresh-storyengine' ); ?></p>
			</div>
			<div class="rse-treatment-grid">
				<?php foreach ( StoryTreatments::all() as $key => $treatment ) : ?>
					<label class="rse-treatment-card<?php echo $current === $key ? ' is-selected' : ''; ?>">
						<input type="radio" name="story_treatment" value="<?php echo esc_attr( $key ); ?>" <?php checked( $current, $key ); ?>>
						<span class="rse-treatment-card__sample rse-treatment-card__sample--<?php echo esc_attr( str_replace( '_', '-', $key ) ); ?>" aria-hidden="true"><i></i><i></i><i></i></span>
						<strong><?php echo esc_html( $treatment['label'] ); ?></strong>
						<span><?php echo esc_html( $treatment['description'] ); ?></span>
						<small><?php echo esc_html( $treatment['visual_language'] ); ?></small>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="rse-art-direction__footer">
				<button type="submit" name="rse_action" value="save_art_direction" class="button button-primary"><?php esc_html_e( 'Apply art direction', 'refresh-storyengine' ); ?></button>
				<span><?php echo esc_html( sprintf( __( 'Current motion grammar: %s', 'refresh-storyengine' ), $art_direction['motion_grammar'] ) ); ?></span>
			</div>
		</section>
		<?php
	}

	private function handle_module_action( $story_id, $raw_action ) {
		$parts = explode( '|', $raw_action, 2 );
		$action = isset( $parts[0] ) ? sanitize_key( $parts[0] ) : '';
		$module_id = isset( $parts[1] ) ? sanitize_key( $parts[1] ) : '';
		$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
		if ( ! $module_id || empty( $schema['modules'] ) || ! is_array( $schema['modules'] ) ) {
			$this->notices[] = array( 'error', __( 'The selected module could not be found.', 'refresh-storyengine' ) );
			return $story_id;
		}
		$validation = SchemaValidator::validate( $schema );
		if ( empty( $validation['valid'] ) ) {
			$this->notices[] = array( 'error', __( 'This story schema is invalid and cannot be changed until it is repaired.', 'refresh-storyengine' ) );
			return $story_id;
		}
		if ( ! in_array( $action, array( 'update', 'refine', 'reject', 'restore' ), true ) ) {
			$this->notices[] = array( 'error', __( 'That module action is not available.', 'refresh-storyengine' ) );
			return $story_id;
		}

		$found = false;
		$module_was_source_adapted = false;
		$module_was_ai_refined = false;
		foreach ( $schema['modules'] as $index => $module ) {
			if ( ! is_array( $module ) || empty( $module['id'] ) || sanitize_key( $module['id'] ) !== $module_id ) {
				continue;
			}

			if ( ! empty( $module['source_preserved'] ) ) {
				$this->notices[] = array( 'error', __( 'Source-preserved article sections cannot be removed or converted.', 'refresh-storyengine' ) );
				return $story_id;
			}

			$found = true;
			if ( in_array( $action, array( 'reject', 'restore' ), true ) ) {
				$schema['modules'][ $index ]['approval_status'] = 'reject' === $action ? 'rejected' : 'approved';
				if ( 'reject' === $action && ! empty( $module['asset_ids'] ) && ! empty( $schema['assets'] ) ) {
					foreach ( $schema['assets'] as $asset_index => $asset ) {
						if ( is_array( $asset ) && ! empty( $asset['id'] ) && in_array( $asset['id'], $module['asset_ids'], true ) && ! in_array( isset( $asset['status'] ) ? $asset['status'] : '', array( 'imported', 'generated' ), true ) ) {
							$schema['assets'][ $asset_index ]['status'] = 'rejected';
						}
					}
				}
				break;
			}

			if ( 'refine' === $action ) {
				$posted = isset( $_POST['module_edit'][ $module_id ] ) && is_array( $_POST['module_edit'][ $module_id ] ) ? wp_unslash( $_POST['module_edit'][ $module_id ] ) : array();
				$paragraphs = isset( $schema['source']['paragraphs'] ) && is_array( $schema['source']['paragraphs'] ) ? $schema['source']['paragraphs'] : array();
				$source_change = $this->apply_posted_module_source_ids( $module, $posted, $paragraphs );
				if ( is_wp_error( $source_change ) ) {
					$this->notices[] = array( 'error', $source_change->get_error_message() );
					return $story_id;
				}
				if ( ! empty( $source_change['changed'] ) ) {
					$rebuilt = ( new StoryPlanner() )->adapt_module_to_layout( $module, $module['type'], $paragraphs );
					if ( is_wp_error( $rebuilt ) ) {
						$this->notices[] = array( 'error', $rebuilt->get_error_message() );
						return $story_id;
					}
					$module = $rebuilt;
					$module_was_source_adapted = true;
				}

				$rate_limit = ( new RateLimiter() )->check( 'module_refinement', 10, 10 * MINUTE_IN_SECONDS );
				if ( is_wp_error( $rate_limit ) ) {
					$this->notices[] = array( 'error', $rate_limit->get_error_message() );
					return $story_id;
				}

				$context = array(
					'title'          => ! empty( $_POST['story_title'] ) && is_scalar( $_POST['story_title'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['story_title'] ) ) : get_the_title( $story_id ),
					'planning_notes' => isset( $_POST['planning_notes'] ) ? Sanitizer::source_text( wp_unslash( $_POST['planning_notes'] ) ) : get_post_meta( $story_id, '_rse_planning_notes', true ),
				);
				$refined = ( new StoryPlanner() )->refine_module_with_ai( $module, $paragraphs, $context );
				if ( is_wp_error( $refined ) ) {
					$this->notices[] = array( 'error', $refined->get_error_message() );
					return $story_id;
				}

				$schema['modules'][ $index ] = $refined;
				$module_was_ai_refined = true;
				break;
			}

			if ( 'update' === $action ) {
				$posted = isset( $_POST['module_edit'][ $module_id ] ) && is_array( $_POST['module_edit'][ $module_id ] ) ? wp_unslash( $_POST['module_edit'][ $module_id ] ) : array();
				$paragraphs = isset( $schema['source']['paragraphs'] ) && is_array( $schema['source']['paragraphs'] ) ? $schema['source']['paragraphs'] : array();
				$source_change = $this->apply_posted_module_source_ids( $module, $posted, $paragraphs );
				if ( is_wp_error( $source_change ) ) {
					$this->notices[] = array( 'error', $source_change->get_error_message() );
					return $story_id;
				}
				$new_type = isset( $posted['type'] ) && is_scalar( $posted['type'] ) ? sanitize_key( (string) $posted['type'] ) : $module['type'];
				if ( ! array_key_exists( $new_type, $this->editable_module_types() ) ) {
					$this->notices[] = array( 'error', __( 'That layout cannot replace this feature module.', 'refresh-storyengine' ) );
					return $story_id;
				}

				$layout_changed = $new_type !== $module['type'];
				$adapted_from_source = false;
				if ( ( $layout_changed && ! empty( $posted['adapt_source'] ) ) || ! empty( $source_change['changed'] ) ) {
					$adapted = ( new StoryPlanner() )->adapt_module_to_layout( $module, $new_type, $paragraphs );
					if ( is_wp_error( $adapted ) ) {
						$this->notices[] = array( 'error', $adapted->get_error_message() );
						return $story_id;
					}
					$module = $adapted;
					$adapted_from_source = true;
					$module_was_source_adapted = true;
				} elseif ( $layout_changed ) {
					$replacement = ModuleCatalog::starter_module( $new_type, isset( $module['source_paragraph_ids'] ) ? $module['source_paragraph_ids'] : array() );
					$replacement['id'] = $module['id'];
					$replacement['rationale'] = isset( $module['rationale'] ) ? $module['rationale'] : '';
					$replacement['approval_status'] = 'approved';
					if ( ! empty( $module['asset_ids'] ) && $this->module_uses_assets( $new_type ) ) {
						$replacement['asset_ids'] = $module['asset_ids'];
					}
					$module = $replacement;
				}

				if ( ! $adapted_from_source ) {
					$primary = isset( $posted['heading'] ) && is_scalar( $posted['heading'] ) ? sanitize_text_field( (string) $posted['heading'] ) : '';
					if ( in_array( $new_type, array( 'pull_quote', 'image_quote_overlay' ), true ) ) {
						$module['quote'] = $primary;
					} else {
						$module['heading'] = $primary;
					}
					if ( isset( $posted['body'] ) ) {
						$module['body'] = Sanitizer::story_html( $posted['body'] );
					}
					if ( isset( $posted['items'] ) && is_scalar( $posted['items'] ) && '' !== trim( (string) $posted['items'] ) ) {
						$module = $this->apply_module_items_text( $module, $posted['items'] );
					}
				}
				$module['source_treatment'] = isset( $posted['source_treatment'] ) && is_scalar( $posted['source_treatment'] ) && 'complement' === sanitize_key( (string) $posted['source_treatment'] ) ? 'complement' : 'replace';
				$module['approval_status'] = 'approved';
				$schema['modules'][ $index ] = $module;
				if ( $adapted_from_source ) {
					$schema['modules'][ $index ]['adaptation_note'] = __( 'Draft rebuilt from this module\'s linked source blocks. Review and refine the wording before publishing.', 'refresh-storyengine' );
				}
				break;
			}
		}

		if ( ! $found ) {
			$this->notices[] = array( 'error', __( 'The selected module no longer exists.', 'refresh-storyengine' ) );
			return $story_id;
		}

		$schema = $this->apply_posted_excerpt( Sanitizer::story_schema( $schema ) );
		$validation = SchemaValidator::validate( $schema );
		if ( empty( $validation['valid'] ) ) {
			$this->notices[] = array( 'error', __( 'The module change would make the story invalid, so it was not saved.', 'refresh-storyengine' ) );
			return $story_id;
		}

		update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
		StoryMountManager::sync_story_mounts( $story_id );
		$_POST['story_schema'] = wp_slash( Json::encode( $schema ) );
		$this->persist_posted_source_fields( $story_id );
		if ( $module_was_ai_refined ) {
			( new Logger() )->log( 'module_refined_ai', array( 'story_id' => $story_id, 'module_id' => $module_id ) );
		}
		$this->notices[] = array( 'success', 'reject' === $action ? __( 'Module removed from the rendered story.', 'refresh-storyengine' ) : ( 'restore' === $action ? __( 'Module restored.', 'refresh-storyengine' ) : ( $module_was_ai_refined ? __( 'Source-grounded AI polish is ready. Review the reopened module against its linked source before publishing.', 'refresh-storyengine' ) : ( $module_was_source_adapted ? __( 'Source-backed module draft created. Review the reopened card and refine it before publishing.', 'refresh-storyengine' ) : __( 'Module content and layout updated.', 'refresh-storyengine' ) ) ) ) );
		return $story_id;
	}

	private function apply_posted_module_source_ids( &$module, $posted, $paragraphs ) {
		if ( ! is_array( $posted ) || ! array_key_exists( 'source_ids', $posted ) ) {
			return array( 'changed' => false );
		}

		$selected = $this->parse_module_source_ids( $posted['source_ids'], $paragraphs );
		if ( is_wp_error( $selected ) ) {
			return $selected;
		}

		$current = $this->normalise_module_source_ids( isset( $module['source_paragraph_ids'] ) ? $module['source_paragraph_ids'] : array() );
		$changed = $selected !== $current;
		if ( $changed ) {
			$module['source_paragraph_ids'] = $selected;
		}

		return array( 'changed' => $changed );
	}

	private function parse_module_source_ids( $value, $paragraphs ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		$requested = $this->normalise_module_source_ids( preg_split( '/[\s,]+/', $value ) );
		if ( empty( $requested ) ) {
			return new \WP_Error( 'rse_module_source_required', __( 'Choose at least one linked source block before rebuilding or refining this module.', 'refresh-storyengine' ) );
		}
		if ( count( $requested ) > 24 ) {
			return new \WP_Error( 'rse_module_source_limit', __( 'Choose no more than 24 source blocks for one feature module.', 'refresh-storyengine' ) );
		}

		$available = array();
		foreach ( $paragraphs as $paragraph ) {
			if ( is_array( $paragraph ) && ! empty( $paragraph['id'] ) ) {
				$available[ sanitize_key( $paragraph['id'] ) ] = true;
			}
		}

		foreach ( $requested as $id ) {
			if ( ! isset( $available[ $id ] ) ) {
				return new \WP_Error( 'rse_module_source_unknown', __( 'One or more source IDs could not be found. Use the article source map to choose valid blocks.', 'refresh-storyengine' ) );
			}
		}

		return $requested;
	}

	private function normalise_module_source_ids( $ids ) {
		$ids = is_array( $ids ) ? $ids : array( $ids );
		$normalised = array();
		foreach ( $ids as $id ) {
			$id = is_scalar( $id ) ? sanitize_key( (string) $id ) : '';
			if ( $id && ! in_array( $id, $normalised, true ) ) {
				$normalised[] = $id;
			}
		}
		return $normalised;
	}

	private function render_cornerstone_readiness( $modules, $features, $assets ) {
		$feature_count = count( $features );
		$grounded = 0;
		$evidence = 0;
		$has_close = false;
		foreach ( $features as $module ) {
			if ( ! empty( $module['source_paragraph_ids'] ) && is_array( $module['source_paragraph_ids'] ) ) {
				++$grounded;
			}
			if ( in_array( isset( $module['type'] ) ? $module['type'] : '', array( 'evidence_band', 'data_visual', 'diagram_model' ), true ) ) {
				++$evidence;
			}
		}
		foreach ( $modules as $module ) {
			if ( is_array( $module ) && 'cta_band' === ( isset( $module['type'] ) ? $module['type'] : '' ) && 'rejected' !== ( isset( $module['approval_status'] ) ? $module['approval_status'] : '' ) ) {
				$has_close = true;
				break;
			}
		}
		$pending_assets = count( AssetRepository::pending_assets( $assets ) );
		$pace = $feature_count >= 5 && $feature_count <= 8
			? __( 'Balanced feature pacing', 'refresh-storyengine' )
			: sprintf( __( '%d features selected; aim for 5-8 when the article earns them.', 'refresh-storyengine' ), $feature_count );
		?>
		<div class="rse-cornerstone-readiness" aria-label="<?php esc_attr_e( 'Cornerstone editorial checks', 'refresh-storyengine' ); ?>">
			<div>
				<strong><?php esc_html_e( 'Cornerstone editorial checks', 'refresh-storyengine' ); ?></strong>
				<span><?php esc_html_e( 'A quick quality pass before the page goes to media and preview.', 'refresh-storyengine' ); ?></span>
			</div>
			<ul>
				<li class="<?php echo esc_attr( $feature_count >= 5 && $feature_count <= 8 ? 'is-ready' : 'is-review' ); ?>"><?php echo esc_html( $pace ); ?></li>
				<li class="<?php echo esc_attr( $grounded === $feature_count && $feature_count ? 'is-ready' : 'is-review' ); ?>"><?php echo esc_html( sprintf( __( '%1$d of %2$d features linked to article source', 'refresh-storyengine' ), $grounded, $feature_count ) ); ?></li>
				<li class="<?php echo esc_attr( $evidence ? 'is-ready' : 'is-review' ); ?>"><?php echo esc_html( $evidence ? __( 'A proof or explanatory moment is included', 'refresh-storyengine' ) : __( 'Consider one evidence, data, or diagram moment where the article has proof to show', 'refresh-storyengine' ) ); ?></li>
				<li class="<?php echo esc_attr( $has_close ? 'is-ready' : 'is-review' ); ?>"><?php echo esc_html( $has_close ? __( 'A reader close is in the story', 'refresh-storyengine' ) : __( 'Add a deliberate reader close before publishing', 'refresh-storyengine' ) ); ?></li>
				<li class="<?php echo esc_attr( $pending_assets ? 'is-review' : 'is-ready' ); ?>"><?php echo esc_html( $pending_assets ? sprintf( _n( '%d media decision remains', '%d media decisions remain', $pending_assets, 'refresh-storyengine' ), $pending_assets ) : __( 'Media decisions are resolved', 'refresh-storyengine' ) ); ?></li>
			</ul>
		</div>
		<?php
	}

	private function render_publication_quality( $schema ) {
		$quality = StoryQuality::audit( $schema, true );
		$structural_quality = StoryQuality::audit( $schema, false );
		$blockers = isset( $quality['blockers'] ) && is_array( $quality['blockers'] ) ? $quality['blockers'] : array();
		$warnings = isset( $quality['warnings'] ) && is_array( $quality['warnings'] ) ? $quality['warnings'] : array();
		?>
		<div class="rse-publication-quality <?php echo ! empty( $quality['ready'] ) ? 'is-ready' : 'is-blocked'; ?>" aria-labelledby="rse-publication-quality-title">
			<div>
				<strong id="rse-publication-quality-title"><?php echo esc_html( ! empty( $quality['ready'] ) ? __( 'Publication checks passed', 'refresh-storyengine' ) : __( 'Publication checks need attention', 'refresh-storyengine' ) ); ?></strong>
				<span><?php echo esc_html( ! empty( $quality['ready'] ) ? __( 'The story has complete values, safe display headings, reviewed features, and no placeholder copy.', 'refresh-storyengine' ) : __( 'StoryEngine will keep this story out of the publish-ready state until the problems below are resolved.', 'refresh-storyengine' ) ); ?></span>
			</div>
			<?php if ( $blockers || $warnings ) : ?>
				<ul>
					<?php foreach ( $blockers as $issue ) : ?>
						<li class="is-blocker"><strong><?php esc_html_e( 'Fix before publishing:', 'refresh-storyengine' ); ?></strong> <?php echo esc_html( isset( $issue['message'] ) ? $issue['message'] : '' ); ?><?php if ( ! empty( $issue['module_id'] ) ) : ?> <a href="#rse-module-<?php echo esc_attr( sanitize_key( $issue['module_id'] ) ); ?>"><?php echo esc_html( $issue['module_id'] ); ?></a><?php endif; ?></li>
					<?php endforeach; ?>
					<?php foreach ( $warnings as $issue ) : ?>
						<li class="is-warning"><strong><?php esc_html_e( 'Review:', 'refresh-storyengine' ); ?></strong> <?php echo esc_html( isset( $issue['message'] ) ? $issue['message'] : '' ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( ! empty( $structural_quality['ready'] ) && ! empty( $quality['counts']['unapproved_features'] ) ) : ?>
				<p><button type="submit" name="rse_action" value="approve_story_build" class="button button-primary"><?php echo esc_html( sprintf( _n( 'Approve %d reviewed feature', 'Approve %d reviewed features', $quality['counts']['unapproved_features'], 'refresh-storyengine' ), $quality['counts']['unapproved_features'] ) ); ?></button></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_module_source_context( $source_ids, $paragraphs ) {
		$source_ids = is_array( $source_ids ) ? array_filter( array_map( 'sanitize_key', $source_ids ) ) : array();
		if ( empty( $source_ids ) || empty( $paragraphs ) ) {
			return;
		}

		$lookup = array_flip( $source_ids );
		$linked = array();
		foreach ( $paragraphs as $paragraph ) {
			if ( ! is_array( $paragraph ) || empty( $paragraph['id'] ) || ! isset( $lookup[ sanitize_key( $paragraph['id'] ) ] ) ) {
				continue;
			}
			$text = isset( $paragraph['text'] ) ? trim( wp_strip_all_tags( (string) $paragraph['text'] ) ) : '';
			if ( '' === $text ) {
				continue;
			}
			$linked[] = array(
				'id'   => sanitize_key( $paragraph['id'] ),
				'text' => wp_trim_words( $text, 90, '...' ),
			);
		}

		if ( empty( $linked ) ) {
			return;
		}
		?>
		<details class="rse-module-source rse-module-editor__wide">
			<summary><?php echo esc_html( sprintf( _n( 'Read linked source (%d block)', 'Read linked source (%d blocks)', count( $linked ), 'refresh-storyengine' ), count( $linked ) ) ); ?></summary>
			<ol>
				<?php foreach ( $linked as $paragraph ) : ?>
					<li><code><?php echo esc_html( $paragraph['id'] ); ?></code><span><?php echo esc_html( $paragraph['text'] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
		</details>
		<?php
	}

	private function render_source_map( $paragraphs ) {
		if ( empty( $paragraphs ) || ! is_array( $paragraphs ) ) {
			return;
		}

		$entries = array();
		foreach ( $paragraphs as $paragraph ) {
			if ( ! is_array( $paragraph ) || empty( $paragraph['id'] ) || empty( $paragraph['text'] ) ) {
				continue;
			}
			$entries[] = array(
				'id'      => sanitize_key( $paragraph['id'] ),
				'type'    => isset( $paragraph['type'] ) ? sanitize_key( $paragraph['type'] ) : 'paragraph',
				'excerpt' => wp_trim_words( wp_strip_all_tags( (string) $paragraph['text'] ), 22, '...' ),
			);
		}

		if ( empty( $entries ) ) {
			return;
		}
		?>
		<details class="rse-source-map">
			<summary><?php echo esc_html( sprintf( _n( 'Browse article source map (%d block)', 'Browse article source map (%d blocks)', count( $entries ), 'refresh-storyengine' ), count( $entries ) ) ); ?></summary>
			<p class="rse-source-map__feedback" data-rse-source-map-feedback aria-live="polite"><?php esc_html_e( 'Select a Linked source blocks field, then add article passages to that feature.', 'refresh-storyengine' ); ?></p>
			<ol>
				<?php foreach ( $entries as $entry ) : ?>
					<li><button class="button button-small rse-source-map__add" type="button" data-rse-source-id="<?php echo esc_attr( $entry['id'] ); ?>" title="<?php echo esc_attr( sprintf( __( 'Add %s to the active module source selection', 'refresh-storyengine' ), $entry['id'] ) ); ?>"><?php esc_html_e( 'Add', 'refresh-storyengine' ); ?></button><code><?php echo esc_html( $entry['id'] ); ?></code><span class="rse-source-map__type"><?php echo esc_html( $entry['type'] ); ?></span><span><?php echo esc_html( $entry['excerpt'] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
		</details>
		<?php
	}

	private function persist_posted_source_fields( $story_id ) {
		if ( isset( $_POST['story_title'] ) && is_scalar( $_POST['story_title'] ) ) {
			wp_update_post( array( 'ID' => $story_id, 'post_title' => sanitize_text_field( $this->posted_scalar( 'story_title' ) ) ) );
		}
		if ( isset( $_POST['source_article'] ) ) {
			update_post_meta( $story_id, '_rse_source_article', Sanitizer::source_text( wp_unslash( $_POST['source_article'] ) ) );
		}
		if ( isset( $_POST['planning_notes'] ) ) {
			update_post_meta( $story_id, '_rse_planning_notes', Sanitizer::source_text( wp_unslash( $_POST['planning_notes'] ) ) );
		}
	}

	private function posted_scalar( $key ) {
		if ( ! isset( $_POST[ $key ] ) || ! is_scalar( $_POST[ $key ] ) ) {
			return '';
		}

		return (string) wp_unslash( $_POST[ $key ] );
	}

	private function editable_module_types() {
		$excluded = array( 'editorial_hero', 'standfirst', 'editorial_text', 'cta_band' );
		$choices = array();
		foreach ( ModuleCatalog::all() as $key => $definition ) {
			if ( ! in_array( $key, $excluded, true ) ) {
				$choices[ $key ] = $definition['label'];
			}
		}
		return $choices;
	}

	private function module_primary_text( $module ) {
		foreach ( array( 'heading', 'quote', 'title' ) as $key ) {
			if ( ! empty( $module[ $key ] ) ) {
				return $module[ $key ];
			}
		}
		return '';
	}

	private function module_collection_field( $type ) {
		$map = array(
			'sticky_steps' => 'steps', 'horizontal_scrolly' => 'panels', 'scrollpoints' => 'points', 'timeline' => 'items',
			'framework_cards' => 'cards', 'evidence_band' => 'items', 'data_visual' => 'points', 'diagram_model' => 'nodes',
			'callout_overlay' => 'callouts',
		);
		return isset( $map[ $type ] ) ? $map[ $type ] : '';
	}

	private function module_items_to_text( $module ) {
		$type = isset( $module['type'] ) ? $module['type'] : '';
		if ( 'comparison_split' === $type ) {
			$items = array( isset( $module['left'] ) ? $module['left'] : array(), isset( $module['right'] ) ? $module['right'] : array() );
		} else {
			$field = $this->module_collection_field( $type );
			$items = $field && ! empty( $module[ $field ] ) && is_array( $module[ $field ] ) ? $module[ $field ] : array();
		}
		if ( empty( $items ) ) {
			return '';
		}

		$lines = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( 'timeline' === $type ) {
				$lines[] = implode( ' | ', array( isset( $item['date'] ) ? $item['date'] : '', isset( $item['title'] ) ? $item['title'] : '', isset( $item['body'] ) ? wp_strip_all_tags( $item['body'] ) : '' ) );
			} elseif ( 'evidence_band' === $type ) {
				$lines[] = implode( ' | ', array( isset( $item['value'] ) ? $item['value'] : '', isset( $item['title'] ) ? $item['title'] : '', isset( $item['body'] ) ? wp_strip_all_tags( $item['body'] ) : '' ) );
			} elseif ( 'data_visual' === $type ) {
				$lines[] = isset( $item['value'], $item['label'] )
					? implode( ' | ', array( $item['value'], $item['label'], isset( $item['context'] ) ? wp_strip_all_tags( $item['context'] ) : '' ) )
					: wp_json_encode( $item, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			} else {
				$lines[] = implode( ' | ', array( isset( $item['title'] ) ? $item['title'] : '', isset( $item['body'] ) ? wp_strip_all_tags( $item['body'] ) : '' ) );
			}
		}
		return implode( "\n", $lines );
	}

	private function apply_module_items_text( $module, $text ) {
		$type = isset( $module['type'] ) ? $module['type'] : '';
		$lines = preg_split( '/\r\n|\r|\n/', (string) $text );
		$items = array();
		foreach ( $lines as $line ) {
			if ( 'data_visual' === $type && '{' === substr( ltrim( $line ), 0, 1 ) ) {
				$row = json_decode( $line, true );
				if ( is_array( $row ) ) {
					$clean_row = array();
					foreach ( $row as $key => $value ) {
						if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
							$clean_row[ sanitize_key( $key ) ] = sanitize_text_field( $value );
						}
					}
					if ( $clean_row ) {
						$items[] = $clean_row;
					}
					continue;
				}
			}
			$parts = array_map( 'trim', explode( '|', $line, 3 ) );
			if ( '' === implode( '', $parts ) ) {
				continue;
			}
			if ( 'timeline' === $type ) {
				$items[] = array( 'date' => sanitize_text_field( isset( $parts[0] ) ? $parts[0] : '' ), 'title' => sanitize_text_field( isset( $parts[1] ) ? $parts[1] : '' ), 'body' => Sanitizer::story_html( isset( $parts[2] ) ? $parts[2] : '' ) );
			} elseif ( 'evidence_band' === $type ) {
				$items[] = array( 'value' => sanitize_text_field( isset( $parts[0] ) ? $parts[0] : '' ), 'title' => sanitize_text_field( isset( $parts[1] ) ? $parts[1] : '' ), 'body' => Sanitizer::story_html( isset( $parts[2] ) ? $parts[2] : '' ) );
			} elseif ( 'data_visual' === $type ) {
				$items[] = array( 'value' => sanitize_text_field( isset( $parts[0] ) ? $parts[0] : '' ), 'label' => sanitize_text_field( isset( $parts[1] ) ? $parts[1] : '' ), 'context' => Sanitizer::story_html( isset( $parts[2] ) ? $parts[2] : '' ) );
			} else {
				$items[] = array( 'title' => sanitize_text_field( isset( $parts[0] ) ? $parts[0] : '' ), 'body' => Sanitizer::story_html( isset( $parts[1] ) ? $parts[1] : '' ) );
			}
		}

		if ( 'comparison_split' === $type ) {
			$module['left']  = isset( $items[0] ) ? $items[0] : array( 'title' => 'Before', 'body' => '' );
			$module['right'] = isset( $items[1] ) ? $items[1] : array( 'title' => 'After', 'body' => '' );
		} else {
			$field = $this->module_collection_field( $type );
			if ( $field && ! empty( $items ) ) {
				$module[ $field ] = $items;
			}
		}
		return $module;
	}

	private function module_uses_assets( $type ) {
		$definition = ModuleCatalog::get( $type );
		return $definition && ( in_array( 'asset_ids', $definition['required'], true ) || in_array( 'asset_ids', $definition['recommended'], true ) );
	}

	private function render_story_media_summary( $schema, $story_id ) {
		$assets = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
		$modules = isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? $schema['modules'] : array();
		$native_visuals = array_filter(
			$modules,
			static function ( $module ) {
				$type = is_array( $module ) && isset( $module['type'] ) ? $module['type'] : '';
				return is_array( $module )
					&& empty( $module['source_preserved'] )
					&& empty( $module['disabled'] )
					&& 'rejected' !== ( isset( $module['approval_status'] ) ? $module['approval_status'] : '' )
					&& ! in_array( $type, array( 'editorial_hero', 'standfirst', 'editorial_text', 'cta_band', 'full_bleed_image', 'stock_image_panel', 'generated_image_panel', 'editorial_gallery', 'video_interlude', 'video_background' ), true );
			}
		);
		?>
		<section id="rse-media-summary" class="rse-panel rse-media-summary">
			<div class="rse-media-summary__header">
				<div>
					<h2><?php esc_html_e( 'Media review', 'refresh-storyengine' ); ?></h2>
					<p><?php echo esc_html( sprintf( _n( 'This build uses %1$d external media decision and %2$d native StoryEngine visual sections. Native diagrams, evidence bands, frameworks, and scrollytelling are rendered by the plugin and do not need separate image approval.', 'This build uses %1$d external media decisions and %2$d native StoryEngine visual sections. Native diagrams, evidence bands, frameworks, and scrollytelling are rendered by the plugin and do not need separate image approval.', count( $assets ), 'refresh-storyengine' ), count( $assets ), count( $native_visuals ) ) ); ?></p>
				</div>
				<?php if ( ! empty( $assets ) ) : ?><a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-media-queue&story_id=' . absint( $story_id ) ) ); ?>"><?php esc_html_e( 'Choose story media', 'refresh-storyengine' ); ?></a><?php endif; ?>
			</div>

			<?php if ( ! empty( $assets ) ) : ?>
				<div class="rse-media-briefs">
					<?php foreach ( $assets as $asset ) : ?>
						<article>
							<span class="rse-status-pill rse-status-pill--<?php echo esc_attr( isset( $asset['status'] ) ? $asset['status'] : 'suggested' ); ?>"><?php echo esc_html( ucfirst( str_replace( '_', ' ', isset( $asset['status'] ) ? $asset['status'] : 'suggested' ) ) ); ?></span>
							<h3><?php echo esc_html( str_replace( '_', ' ', isset( $asset['role'] ) ? $asset['role'] : __( 'Media opportunity', 'refresh-storyengine' ) ) ); ?></h3>
							<?php if ( ! empty( $asset['rationale'] ) ) : ?><p><?php echo esc_html( $asset['rationale'] ); ?></p><?php endif; ?>
							<?php if ( ! empty( $asset['query'] ) ) : ?><small><?php echo esc_html( $asset['query'] ); ?></small><?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	private function render_linkedin_article_pack( $pack, $story_id ) {
		$body_media = array_values(
			array_filter(
				isset( $pack['media'] ) && is_array( $pack['media'] ) ? $pack['media'] : array(),
				static function ( $media ) {
					return empty( $media['is_cover'] );
				}
			)
		);
		$bundle_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=rse_export_linkedin_article_pack&story_id=' . absint( $story_id ) ),
			'rse_export_linkedin_article_pack_' . absint( $story_id )
		);
		$body_id = 'rse-linkedin-body-' . absint( $story_id );
		?>
		<section id="rse-linkedin-pack" class="rse-panel rse-linkedin-pack" data-rse-linkedin-pack>
			<div class="rse-linkedin-pack__header">
				<div>
					<p class="rse-eyebrow-admin"><?php esc_html_e( 'Published story', 'refresh-storyengine' ); ?></p>
					<h2><?php esc_html_e( 'LinkedIn article pack', 'refresh-storyengine' ); ?></h2>
					<p><?php esc_html_e( 'A clean, post-publication handoff for LinkedIn. Follow the sequence, paste the formatted article, then place the matching numbered media.', 'refresh-storyengine' ); ?></p>
				</div>
				<a class="button button-primary" href="<?php echo esc_url( $bundle_url ); ?>"><?php esc_html_e( 'Download numbered bundle', 'refresh-storyengine' ); ?></a>
			</div>

			<div class="rse-linkedin-pack__summary" aria-label="<?php esc_attr_e( 'LinkedIn article pack contents', 'refresh-storyengine' ); ?>">
				<div><strong>1</strong><span><?php esc_html_e( 'formatted article', 'refresh-storyengine' ); ?></span></div>
				<div><strong><?php echo esc_html( (string) count( isset( $pack['media'] ) ? $pack['media'] : array() ) ); ?></strong><span><?php esc_html_e( 'numbered media files', 'refresh-storyengine' ); ?></span></div>
				<div><strong>4</strong><span><?php esc_html_e( 'publishing fields', 'refresh-storyengine' ); ?></span></div>
			</div>

			<ol class="rse-linkedin-sequence">
				<li>
					<span class="rse-linkedin-sequence__number">1</span>
					<div class="rse-linkedin-sequence__content">
						<h3><?php esc_html_e( 'Start the LinkedIn article', 'refresh-storyengine' ); ?></h3>
						<p><?php esc_html_e( 'Open LinkedIn on desktop. Choose Individual article, or an existing newsletter when this story belongs to a recurring series.', 'refresh-storyengine' ); ?></p>
						<div class="rse-linkedin-actions">
							<a class="button" href="https://www.linkedin.com/article/new/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open LinkedIn editor', 'refresh-storyengine' ); ?></a>
						</div>
						<?php $this->render_linkedin_copy_field( 'rse-linkedin-title-' . absint( $story_id ), __( 'Article title', 'refresh-storyengine' ), $pack['title'] ); ?>
					</div>
				</li>

				<li>
					<span class="rse-linkedin-sequence__number">2</span>
					<div class="rse-linkedin-sequence__content">
						<h3><?php esc_html_e( 'Add the cover', 'refresh-storyengine' ); ?></h3>
						<?php if ( ! empty( $pack['cover'] ) ) : ?>
							<div class="rse-linkedin-cover">
								<?php if ( ! empty( $pack['cover']['url'] ) && 'image' === $pack['cover']['type'] ) : ?><img src="<?php echo esc_url( $pack['cover']['url'] ); ?>" alt=""><?php endif; ?>
								<div>
									<strong><?php echo esc_html( $pack['cover']['filename'] ); ?></strong>
									<p><?php esc_html_e( 'The same file is numbered first in the downloaded bundle.', 'refresh-storyengine' ); ?></p>
									<?php if ( ! empty( $pack['cover']['url'] ) ) : ?><a href="<?php echo esc_url( $pack['cover']['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open source file', 'refresh-storyengine' ); ?></a><?php endif; ?>
								</div>
							</div>
						<?php else : ?>
							<p><?php esc_html_e( 'This story has no reusable cover media. Add a 1920 × 1080 image directly in LinkedIn before continuing.', 'refresh-storyengine' ); ?></p>
						<?php endif; ?>
					</div>
				</li>

				<li>
					<span class="rse-linkedin-sequence__number">3</span>
					<div class="rse-linkedin-sequence__content">
						<h3><?php esc_html_e( 'Paste the formatted article', 'refresh-storyengine' ); ?></h3>
						<p><?php esc_html_e( 'This copy contains only LinkedIn-compatible headings, emphasis, lists, quotes, links, dividers, and clear numbered media markers.', 'refresh-storyengine' ); ?></p>
						<div class="rse-linkedin-actions">
							<button type="button" class="button button-primary rse-linkedin-copy" data-rse-copy-target="<?php echo esc_attr( $body_id ); ?>" data-rse-copy-format="rich"><?php esc_html_e( 'Copy formatted article', 'refresh-storyengine' ); ?></button>
							<span class="rse-linkedin-copy-status" role="status" aria-live="polite"></span>
						</div>
						<details class="rse-linkedin-preview">
							<summary><?php esc_html_e( 'Preview copied article', 'refresh-storyengine' ); ?></summary>
							<div id="<?php echo esc_attr( $body_id ); ?>" class="rse-linkedin-body-preview"><?php echo wp_kses_post( $pack['body_html'] ); ?></div>
						</details>
					</div>
				</li>

				<li>
					<span class="rse-linkedin-sequence__number">4</span>
					<div class="rse-linkedin-sequence__content">
						<h3><?php esc_html_e( 'Place the numbered media', 'refresh-storyengine' ); ?></h3>
						<?php if ( ! empty( $body_media ) ) : ?>
							<p><?php esc_html_e( 'Find each matching marker in the pasted article, upload the numbered file, add its accessibility details, then delete the marker.', 'refresh-storyengine' ); ?></p>
							<div class="rse-linkedin-media-list">
								<?php foreach ( $body_media as $media ) : ?>
									<details>
										<summary><span><?php echo esc_html( $media['number'] ); ?></span><strong><?php echo esc_html( $media['filename'] ); ?></strong><small><?php echo esc_html( $media['placement'] ); ?></small></summary>
										<div>
											<?php if ( ! empty( $media['marker'] ) ) : ?><p><code><?php echo esc_html( $media['marker'] ); ?></code></p><?php endif; ?>
											<?php if ( ! empty( $media['alt'] ) ) : ?><p><strong><?php esc_html_e( 'Alt text:', 'refresh-storyengine' ); ?></strong> <?php echo esc_html( $media['alt'] ); ?></p><?php endif; ?>
											<?php if ( ! empty( $media['caption'] ) ) : ?><p><strong><?php esc_html_e( 'Caption:', 'refresh-storyengine' ); ?></strong> <?php echo esc_html( $media['caption'] ); ?></p><?php endif; ?>
											<?php if ( ! empty( $media['credit'] ) ) : ?><p><strong><?php esc_html_e( 'Credit:', 'refresh-storyengine' ); ?></strong> <?php echo esc_html( $media['credit'] ); ?></p><?php endif; ?>
											<?php if ( ! empty( $media['url'] ) ) : ?><p><a href="<?php echo esc_url( $media['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open source file', 'refresh-storyengine' ); ?></a></p><?php endif; ?>
										</div>
									</details>
								<?php endforeach; ?>
							</div>
						<?php else : ?>
							<p><?php esc_html_e( 'There is no in-article media to place. Continue directly to the publishing settings.', 'refresh-storyengine' ); ?></p>
						<?php endif; ?>
					</div>
				</li>

				<li>
					<span class="rse-linkedin-sequence__number">5</span>
					<div class="rse-linkedin-sequence__content">
						<h3><?php esc_html_e( 'Finish, preview, and publish', 'refresh-storyengine' ); ?></h3>
						<p><?php esc_html_e( 'Add the search and sharing fields, preview the complete article, and check every media marker has been removed.', 'refresh-storyengine' ); ?></p>
						<details class="rse-linkedin-settings">
							<summary><?php esc_html_e( 'SEO and sharing fields', 'refresh-storyengine' ); ?></summary>
							<?php $this->render_linkedin_copy_field( 'rse-linkedin-seo-title-' . absint( $story_id ), __( 'SEO title', 'refresh-storyengine' ), $pack['seo_title'] ); ?>
							<?php $this->render_linkedin_copy_field( 'rse-linkedin-seo-description-' . absint( $story_id ), __( 'SEO description', 'refresh-storyengine' ), $pack['seo_description'], true ); ?>
							<?php $this->render_linkedin_copy_field( 'rse-linkedin-slug-' . absint( $story_id ), __( 'Article URL slug', 'refresh-storyengine' ), $pack['slug'] ); ?>
							<?php $this->render_linkedin_copy_field( 'rse-linkedin-share-' . absint( $story_id ), __( 'Sharing commentary', 'refresh-storyengine' ), $pack['share_copy'], true ); ?>
						</details>
						<ul class="rse-linkedin-final-checks">
							<li><?php esc_html_e( 'All numbered markers replaced', 'refresh-storyengine' ); ?></li>
							<li><?php esc_html_e( 'Alt text and credits added', 'refresh-storyengine' ); ?></li>
							<li><?php esc_html_e( 'Desktop preview checked', 'refresh-storyengine' ); ?></li>
						</ul>
					</div>
				</li>
			</ol>
		</section>
		<?php
	}

	private function render_linkedin_copy_field( $id, $label, $value, $multiline = false ) {
		?>
		<div class="rse-linkedin-copy-field">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<div>
				<?php if ( $multiline ) : ?>
					<textarea id="<?php echo esc_attr( $id ); ?>" rows="3" readonly><?php echo esc_textarea( $value ); ?></textarea>
				<?php else : ?>
					<input id="<?php echo esc_attr( $id ); ?>" type="text" value="<?php echo esc_attr( $value ); ?>" readonly>
				<?php endif; ?>
				<button type="button" class="button rse-linkedin-copy" data-rse-copy-target="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Copy', 'refresh-storyengine' ); ?></button>
			</div>
			<span class="rse-linkedin-copy-status" role="status" aria-live="polite"></span>
		</div>
		<?php
	}

	private function render_next_step_panel( $story_id, $has_review, $has_plan, $pending_assets, $quality_blockers, $is_published ) {
		if ( ! $has_review ) {
			$title = __( 'Next: editorial review', 'refresh-storyengine' );
			$body  = __( 'Generate the human-readable interpretation first. Check the thesis, module mix, risks, and proposed visual moments before building.', 'refresh-storyengine' );
			$url   = '#rse-source';
			$label = __( 'Go to source', 'refresh-storyengine' );
		} elseif ( ! $has_plan ) {
			$title = __( 'Next: build the story', 'refresh-storyengine' );
			$body  = __( 'The interpretation is ready. Build the story to create the exact-copy editorial spine, feature modules, and media briefs.', 'refresh-storyengine' );
			$url   = '#rse-source';
			$label = __( 'Build story', 'refresh-storyengine' );
		} elseif ( $pending_assets > 0 ) {
			$title = __( 'Next: choose the media', 'refresh-storyengine' );
			$body  = sprintf( _n( '%d visual still needs a decision. Choose, approve, or reject it before the private preview.', '%d visuals still need decisions. Choose, approve, or reject them before the private preview.', $pending_assets, 'refresh-storyengine' ), $pending_assets );
			$url   = admin_url( 'admin.php?page=rse-media-queue&story_id=' . absint( $story_id ) );
			$label = __( 'Review media', 'refresh-storyengine' );
		} elseif ( $quality_blockers > 0 ) {
			$title = __( 'Next: resolve build quality', 'refresh-storyengine' );
			$body  = sprintf( _n( '%d publication check still needs attention. Review the exact module and issue before previewing the finished build.', '%d publication checks still need attention. Review the exact modules and issues before previewing the finished build.', $quality_blockers, 'refresh-storyengine' ), $quality_blockers );
			$url   = '#rse-story-plan';
			$label = __( 'Review build issues', 'refresh-storyengine' );
		} elseif ( ! $is_published ) {
			$title = __( 'Next: private preview', 'refresh-storyengine' );
			$body  = __( 'The story plan and media decisions are ready. Save, create a private demo post, and inspect the mounted page before publishing.', 'refresh-storyengine' );
			$url   = '#rse-story-plan';
			$label = __( 'Review story build', 'refresh-storyengine' );
		} else {
			$title = __( 'Story is published', 'refresh-storyengine' );
			$body  = __( 'Visitors can now see this story wherever its shortcode is mounted. Return it to draft at any time from the status panel.', 'refresh-storyengine' );
			$public_mount_id = ( new DemoPostCreator() )->find_public_mount( $story_id );
			$url   = $public_mount_id ? get_permalink( $public_mount_id ) : '#rse-story-plan';
			$label = $public_mount_id ? __( 'Review live story', 'refresh-storyengine' ) : __( 'Review current build', 'refresh-storyengine' );
		}
		?>
		<div class="rse-panel rse-next-step">
			<p class="rse-eyebrow-admin"><?php esc_html_e( 'Recommended action', 'refresh-storyengine' ); ?></p>
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $body ); ?></p>
			<a class="button button-primary" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
		</div>
		<?php
	}

	private function render_article_review( $review ) {
		if ( empty( $review ) || ! is_array( $review ) ) {
			return;
		}

		$module_strategy = isset( $review['module_strategy'] ) && is_array( $review['module_strategy'] ) ? $review['module_strategy'] : array();
		$media           = isset( $review['media_opportunities'] ) && is_array( $review['media_opportunities'] ) ? $review['media_opportunities'] : array();
		$risks           = isset( $review['risks'] ) && is_array( $review['risks'] ) ? $review['risks'] : array();
		$questions       = isset( $review['questions'] ) && is_array( $review['questions'] ) ? $review['questions'] : array();
		?>
		<section id="rse-editorial-review" class="rse-panel rse-ai-review">
			<div class="rse-ai-review__header">
				<div>
					<p class="rse-eyebrow-admin"><?php esc_html_e( 'AI editorial interpretation', 'refresh-storyengine' ); ?></p>
					<h2><?php esc_html_e( 'Review before build', 'refresh-storyengine' ); ?></h2>
				</div>
				<?php if ( ! empty( $review['estimated_words'] ) ) : ?>
					<span class="rse-review-pill"><?php echo esc_html( sprintf( __( '%s words', 'refresh-storyengine' ), number_format_i18n( absint( $review['estimated_words'] ) ) ) ); ?></span>
				<?php endif; ?>
			</div>

			<div class="rse-review-grid">
				<article class="rse-review-card rse-review-card--wide">
					<h3><?php esc_html_e( 'What it thinks the article is doing', 'refresh-storyengine' ); ?></h3>
					<?php $this->review_text( $review, 'summary' ); ?>
					<?php $this->review_text( $review, 'thesis', __( 'Thesis', 'refresh-storyengine' ) ); ?>
					<?php $this->review_text( $review, 'reader_promise', __( 'Reader promise', 'refresh-storyengine' ) ); ?>
				</article>

				<article class="rse-review-card">
					<h3><?php esc_html_e( 'Narrative arc', 'refresh-storyengine' ); ?></h3>
					<?php $this->review_chip_list( isset( $review['narrative_arc'] ) ? $review['narrative_arc'] : array() ); ?>
				</article>

				<article class="rse-review-card">
					<h3><?php esc_html_e( 'CTA direction', 'refresh-storyengine' ); ?></h3>
					<?php $this->review_text( $review, 'cta_recommendation' ); ?>
				</article>
			</div>

			<?php if ( ! empty( $module_strategy ) ) : ?>
				<div class="rse-review-section">
					<h3><?php esc_html_e( 'Recommended module mix', 'refresh-storyengine' ); ?></h3>
					<div class="rse-review-modules">
						<?php foreach ( array_slice( $module_strategy, 0, 14 ) as $module ) : ?>
							<article>
								<span><?php echo esc_html( isset( $module['type'] ) ? $module['type'] : __( 'module', 'refresh-storyengine' ) ); ?></span>
								<strong><?php echo esc_html( isset( $module['label'] ) ? $module['label'] : ( isset( $module['purpose'] ) ? $module['purpose'] : '' ) ); ?></strong>
								<p><?php echo esc_html( isset( $module['why_this_module'] ) ? $module['why_this_module'] : ( isset( $module['purpose'] ) ? $module['purpose'] : '' ) ); ?></p>
								<?php $this->review_source_ids( $module ); ?>
							</article>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="rse-review-grid">
				<?php if ( ! empty( $media ) ) : ?>
					<article class="rse-review-card">
						<h3><?php esc_html_e( 'Media opportunities', 'refresh-storyengine' ); ?></h3>
						<?php $this->review_object_list( $media ); ?>
					</article>
				<?php endif; ?>

				<?php if ( ! empty( $risks ) ) : ?>
					<article class="rse-review-card">
						<h3><?php esc_html_e( 'Editorial risks', 'refresh-storyengine' ); ?></h3>
						<?php $this->review_plain_list( $risks ); ?>
					</article>
				<?php endif; ?>

				<?php if ( ! empty( $questions ) ) : ?>
					<article class="rse-review-card">
						<h3><?php esc_html_e( 'Open questions', 'refresh-storyengine' ); ?></h3>
						<?php $this->review_plain_list( $questions ); ?>
					</article>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}

	private function review_text( $review, $key, $label = '' ) {
		if ( empty( $review[ $key ] ) || ! is_scalar( $review[ $key ] ) ) {
			return;
		}

		if ( $label ) {
			echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $review[ $key ] ) . '</p>';
			return;
		}

		echo '<p>' . esc_html( $review[ $key ] ) . '</p>';
	}

	private function review_chip_list( $items ) {
		if ( empty( $items ) || ! is_array( $items ) ) {
			echo '<p class="description">' . esc_html__( 'No arc suggested yet.', 'refresh-storyengine' ) . '</p>';
			return;
		}

		echo '<ul class="rse-review-chips">';
		foreach ( $items as $item ) {
			echo '<li>' . esc_html( is_array( $item ) ? wp_json_encode( $item ) : $item ) . '</li>';
		}
		echo '</ul>';
	}

	private function review_plain_list( $items ) {
		echo '<ul class="rse-review-list">';
		foreach ( $items as $item ) {
			echo '<li>' . esc_html( is_array( $item ) ? wp_json_encode( $item ) : $item ) . '</li>';
		}
		echo '</ul>';
	}

	private function review_object_list( $items ) {
		echo '<ul class="rse-review-list">';
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				echo '<li>' . esc_html( $item ) . '</li>';
				continue;
			}

			$title = '';
			foreach ( array( 'label', 'type', 'module', 'role', 'query' ) as $key ) {
				if ( ! empty( $item[ $key ] ) && is_scalar( $item[ $key ] ) ) {
					$title = (string) $item[ $key ];
					break;
				}
			}

			$body = '';
			foreach ( array( 'rationale', 'reason', 'why', 'prompt', 'description' ) as $key ) {
				if ( ! empty( $item[ $key ] ) && is_scalar( $item[ $key ] ) ) {
					$body = (string) $item[ $key ];
					break;
				}
			}

			echo '<li><strong>' . esc_html( $title ? $title : __( 'Media idea', 'refresh-storyengine' ) ) . '</strong>';
			if ( $body ) {
				echo '<br>' . esc_html( $body );
			}
			echo '</li>';
		}
		echo '</ul>';
	}

	private function review_source_ids( $module ) {
		if ( ! is_array( $module ) || empty( $module['source_paragraph_ids'] ) || ! is_array( $module['source_paragraph_ids'] ) ) {
			return;
		}

		$ids = array_filter( $module['source_paragraph_ids'], 'is_scalar' );
		echo '<small>' . esc_html( implode( ', ', array_map( 'sanitize_text_field', $ids ) ) ) . '</small>';
	}

	private function render_notices() {
		foreach ( $this->notices as $notice ) {
			$type = 'success' === $notice[0] ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $type ) . '"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
	}
}
