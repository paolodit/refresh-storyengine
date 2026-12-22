<?php
/**
 * Guided setup wizard.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\AI\StoryPlanner;
use Refresh\StoryEngine\Publishing\DemoPostCreator;
use Refresh\StoryEngine\Publishing\FixtureStorySeeder;
use Refresh\StoryEngine\Renderer\BrandPresets;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SetupWizardPage {
	/**
	 * @var Options
	 */
	private $options;

	/**
	 * @var array
	 */
	private $notices = array();

	public function __construct() {
		$this->options = new Options();
	}

	public function render() {
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die( esc_html__( 'You do not have permission to run StoryEngine setup.', 'refresh-storyengine' ) );
		}

		$this->handle_post();

		$options = $this->options->all();
		$status  = $this->status( $options );
		?>
		<div class="wrap rse-admin rse-setup">
			<h1><?php esc_html_e( 'StoryEngine Setup Wizard', 'refresh-storyengine' ); ?></h1>
			<?php $this->render_notices(); ?>

			<div class="rse-setup__hero">
				<div>
					<p class="rse-eyebrow-admin"><?php esc_html_e( 'Guided configuration', 'refresh-storyengine' ); ?></p>
					<h2><?php esc_html_e( 'Get the content engine ready without exposing keys or publishing anything public.', 'refresh-storyengine' ); ?></h2>
					<p><?php esc_html_e( 'This wizard configures the safe defaults, provider keys, brand baseline, motion behavior, and demo workflow used by the rest of the plugin.', 'refresh-storyengine' ); ?></p>
				</div>
				<div class="rse-setup__score" aria-label="<?php esc_attr_e( 'Setup readiness', 'refresh-storyengine' ); ?>">
					<strong><?php echo esc_html( (string) $status['score'] ); ?>%</strong>
					<span><?php esc_html_e( 'ready', 'refresh-storyengine' ); ?></span>
				</div>
			</div>

			<ol class="rse-setup__steps">
				<?php foreach ( $status['steps'] as $step ) : ?>
					<li class="<?php echo $step['complete'] ? 'is-complete' : ''; ?>">
						<strong><?php echo esc_html( $step['label'] ); ?></strong>
						<span><?php echo esc_html( $step['description'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ol>

			<form method="post" class="rse-setup__form">
				<?php wp_nonce_field( 'rse_setup_wizard', 'rse_setup_nonce' ); ?>
				<input type="hidden" name="rse_setup_action" value="save_setup">

				<section class="rse-panel rse-setup-card">
					<div class="rse-setup-card__intro">
						<span class="rse-step-number">1</span>
						<h2><?php esc_html_e( 'Provider Access', 'refresh-storyengine' ); ?></h2>
						<p><?php esc_html_e( 'Keys are stored server-side only. Constants in wp-config.php override saved values.', 'refresh-storyengine' ); ?></p>
					</div>
					<div class="rse-field-grid">
						<?php $this->secret_field( 'openai_api_key', __( 'OpenAI API key', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'default_text_model', __( 'Text model', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'default_image_model', __( 'Image model', 'refresh-storyengine' ), $options ); ?>
						<?php $this->secret_field( 'pexels_api_key', __( 'Pexels API key', 'refresh-storyengine' ), $options ); ?>
						<?php $this->secret_field( 'unsplash_access_key', __( 'Unsplash access key', 'refresh-storyengine' ), $options, __( 'Use the Application Access Key from Unsplash Developers. Public access is enough; do not paste the Secret Key or Application ID.', 'refresh-storyengine' ) ); ?>
						<?php $this->secret_field( 'magnific_api_key', __( 'Magnific API key', 'refresh-storyengine' ), $options, __( 'Optional. Enables editor-approved image enhancement from the Media Review screen.', 'refresh-storyengine' ) ); ?>
					</div>
					<div class="rse-button-row">
						<button type="button" class="button rse-rest-button" data-rse-endpoint="test-openai"><?php esc_html_e( 'Test OpenAI', 'refresh-storyengine' ); ?></button>
						<button type="button" class="button rse-rest-button" data-rse-endpoint="test-pexels"><?php esc_html_e( 'Test Pexels', 'refresh-storyengine' ); ?></button>
						<button type="button" class="button rse-rest-button" data-rse-endpoint="test-unsplash"><?php esc_html_e( 'Test Unsplash', 'refresh-storyengine' ); ?></button>
						<button type="button" class="button rse-rest-button" data-rse-endpoint="test-magnific"><?php esc_html_e( 'Test Magnific', 'refresh-storyengine' ); ?></button>
						<span class="rse-rest-result" role="status" aria-live="polite"></span>
					</div>
				</section>

				<section class="rse-panel rse-setup-card">
					<div class="rse-setup-card__intro">
						<span class="rse-step-number">2</span>
						<h2><?php esc_html_e( 'Brand Baseline', 'refresh-storyengine' ); ?></h2>
						<p><?php esc_html_e( 'These defaults are used for generated plans, demo stories, and stories without local overrides.', 'refresh-storyengine' ); ?></p>
					</div>
					<div class="rse-field-grid">
						<?php $this->text_field( 'default_brand_name', __( 'Brand name', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'default_audience', __( 'Audience', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'default_tone', __( 'Tone', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'visual_art_direction', __( 'Generated image house style', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'diagram_art_direction', __( 'Diagram house style', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'generated_image_exclusions', __( 'Generated image exclusions', 'refresh-storyengine' ), $options ); ?>
						<?php $this->select_field( 'default_brand_preset', __( 'Brand preset', 'refresh-storyengine' ), $options, $this->brand_choices() ); ?>
						<?php $this->text_field( 'display_font_stack', __( 'Display / heading font stack', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'body_font_stack', __( 'Body font stack', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_accent_colour', __( 'Accent colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_secondary_colour', __( 'Secondary colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_highlight_colour', __( 'Highlight colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_gradient_start_colour', __( 'Gradient start', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_gradient_end_colour', __( 'Gradient end', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_background_colour', __( 'Background colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_surface_colour', __( 'Surface colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_text_colour', __( 'Text colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->color_field( 'default_muted_colour', __( 'Muted colour', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'max_text_width', __( 'Text width', 'refresh-storyengine' ), $options ); ?>
						<?php $this->text_field( 'max_story_width', __( 'Story width', 'refresh-storyengine' ), $options ); ?>
					</div>
					<div class="rse-button-row">
						<button type="button" class="button rse-theme-scan-button"><?php esc_html_e( 'Scan host site', 'refresh-storyengine' ); ?></button>
						<span class="rse-rest-result" role="status" aria-live="polite"></span>
					</div>
				</section>

				<section class="rse-panel rse-setup-card">
					<div class="rse-setup-card__intro">
						<span class="rse-step-number">3</span>
						<h2><?php esc_html_e( 'AI, Media, And Motion', 'refresh-storyengine' ); ?></h2>
						<p><?php esc_html_e( 'Premium output needs restraint. These controls keep generation, media imports, and motion under editorial control.', 'refresh-storyengine' ); ?></p>
					</div>
					<div class="rse-toggle-grid">
						<?php $this->checkbox_field( 'enable_ai_planning', __( 'Enable AI planning', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'use_structured_outputs', __( 'Use structured outputs', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_generated_images', __( 'Enable generated images', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'search_wp_media_first', __( 'Search WP media first', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'import_remote_images', __( 'Allow stock photography in Cinematic previews', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_pexels_images', __( 'Enable Pexels images', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_pexels_videos', __( 'Enable Pexels videos', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_unsplash_images', __( 'Enable Unsplash images', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_motion', __( 'Enable motion', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_horizontal_scrolly', __( 'Enable horizontal scrolly', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'enable_reduced_motion_fallback', __( 'Reduced-motion fallback', 'refresh-storyengine' ), $options ); ?>
					</div>
					<div class="rse-field-grid">
						<?php $this->select_field( 'motion_intensity', __( 'Motion intensity', 'refresh-storyengine' ), $options, array( 'none' => 'None', 'low' => 'Low', 'medium' => 'Medium', 'high' => 'High' ) ); ?>
						<?php $this->select_field( 'mobile_behaviour', __( 'Mobile behavior', 'refresh-storyengine' ), $options, array( 'stack' => 'Stack', 'simplified_scrolly' => 'Simplified scrolly' ) ); ?>
						<?php $this->number_field( 'max_modules_per_story', __( 'Max modules per story', 'refresh-storyengine' ), $options ); ?>
						<?php $this->number_field( 'max_generated_images_per_story', __( 'Max generated images', 'refresh-storyengine' ), $options ); ?>
					</div>
				</section>

				<section class="rse-panel rse-setup-card">
					<div class="rse-setup-card__intro">
						<span class="rse-step-number">4</span>
						<h2><?php esc_html_e( 'Publishing Safety', 'refresh-storyengine' ); ?></h2>
						<p><?php esc_html_e( 'These controls are intentionally conservative. The plugin should help editors create private demos, not accidentally publish them.', 'refresh-storyengine' ); ?></p>
					</div>
					<ul class="rse-safety-locks">
						<li><?php esc_html_e( 'Never auto-publish: locked on', 'refresh-storyengine' ); ?></li>
						<li><?php esc_html_e( 'Generated stories default to draft', 'refresh-storyengine' ); ?></li>
						<li><?php esc_html_e( 'Demo posts default to private', 'refresh-storyengine' ); ?></li>
						<li><?php esc_html_e( 'Media import requires approval', 'refresh-storyengine' ); ?></li>
						<li><?php esc_html_e( 'API keys never render on the front end', 'refresh-storyengine' ); ?></li>
					</ul>
					<div class="rse-toggle-grid">
						<?php $this->checkbox_field( 'add_noindex_to_demo_posts', __( 'Noindex demo posts', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'disable_public_previews', __( 'Disable public previews', 'refresh-storyengine' ), $options ); ?>
						<?php $this->checkbox_field( 'logging_enabled', __( 'Enable redacted logs', 'refresh-storyengine' ), $options ); ?>
					</div>
				</section>

				<section class="rse-panel rse-setup-card">
					<div class="rse-setup-card__intro">
						<span class="rse-step-number">5</span>
						<h2><?php esc_html_e( 'Demo Story', 'refresh-storyengine' ); ?></h2>
						<p><?php esc_html_e( 'Seed a private draft StoryEngine story that demonstrates the core renderer without touching menus, homepage content, or public posts.', 'refresh-storyengine' ); ?></p>
					</div>
					<div class="rse-button-row">
						<button type="submit" name="rse_setup_action" value="save_setup" class="button button-primary"><?php esc_html_e( 'Save setup', 'refresh-storyengine' ); ?></button>
						<button type="submit" name="rse_setup_action" value="save_and_seed_demo" class="button"><?php esc_html_e( 'Save and create demo story', 'refresh-storyengine' ); ?></button>
						<button type="submit" name="rse_setup_action" value="save_and_seed_all_modules" class="button"><?php esc_html_e( 'Save and create all-module QA story', 'refresh-storyengine' ); ?></button>
						<button type="submit" name="rse_setup_action" value="save_and_create_all_modules_post" class="button"><?php esc_html_e( 'Save and create all-module test post', 'refresh-storyengine' ); ?></button>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-stories' ) ); ?>"><?php esc_html_e( 'Go to stories', 'refresh-storyengine' ); ?></a>
					</div>
				</section>
			</form>
		</div>
		<?php
	}

	private function handle_post() {
		if ( empty( $_POST['rse_setup_action'] ) ) {
			return;
		}

		$nonce = isset( $_POST['rse_setup_nonce'] ) && is_scalar( $_POST['rse_setup_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rse_setup_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'rse_setup_wizard' ) ) {
			$this->notices[] = array( 'error', __( 'Security check failed.', 'refresh-storyengine' ) );
			return;
		}

		$action = is_scalar( $_POST['rse_setup_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['rse_setup_action'] ) ) : '';
		$input  = isset( $_POST[ RSE_OPTION_KEY ] ) && is_array( $_POST[ RSE_OPTION_KEY ] ) ? wp_unslash( $_POST[ RSE_OPTION_KEY ] ) : array();
		$saved  = $this->options->sanitize( $input );

		update_option( RSE_OPTION_KEY, $saved, false );
		update_option( 'rse_setup_complete', 1, false );
		delete_option( 'rse_setup_dismissed' );

		$this->notices[] = array( 'success', __( 'StoryEngine setup saved.', 'refresh-storyengine' ) );

		if ( 'save_and_seed_demo' === $action ) {
			$story_id = $this->seed_story( StoryPlanner::demo_schema(), '_rse_seed_demo' );
			if ( is_wp_error( $story_id ) ) {
				$this->notices[] = array( 'error', $story_id->get_error_message() );
			} else {
				$this->notices[] = array(
					'success',
					sprintf(
						__( 'Demo story created. Edit it here: %s', 'refresh-storyengine' ),
						admin_url( 'admin.php?page=rse-story-editor&story_id=' . absint( $story_id ) )
					),
				);
			}
		}

		if ( 'save_and_seed_all_modules' === $action ) {
			$story_id = $this->seed_story( StoryPlanner::all_modules_schema(), '_rse_seed_all_modules' );
			if ( is_wp_error( $story_id ) ) {
				$this->notices[] = array( 'error', $story_id->get_error_message() );
			} else {
				$this->notices[] = array(
					'success',
					sprintf(
						__( 'All-module QA story created. Edit it here: %s', 'refresh-storyengine' ),
						admin_url( 'admin.php?page=rse-story-editor&story_id=' . absint( $story_id ) )
					),
				);
			}
		}

		if ( 'save_and_create_all_modules_post' === $action ) {
			$story_id = $this->seed_story( StoryPlanner::all_modules_schema(), '_rse_seed_all_modules' );
			if ( is_wp_error( $story_id ) ) {
				$this->notices[] = array( 'error', $story_id->get_error_message() );
				return;
			}

			$post_id = ( new DemoPostCreator() )->create_for_story( $story_id, 'StoryEngine All-Module QA - ' );
			if ( is_wp_error( $post_id ) ) {
				$this->notices[] = array( 'error', $post_id->get_error_message() );
			} else {
				$this->notices[] = array(
					'success',
					sprintf(
						__( 'All-module private test post is ready. Preview it here: %s', 'refresh-storyengine' ),
						get_preview_post_link( $post_id )
					),
				);
			}
		}
	}

	private function seed_story( $schema, $meta_key ) {
		return ( new FixtureStorySeeder() )->seed( $schema, $meta_key );
	}

	private function status( $options ) {
		$steps = array(
			array(
				'label'       => __( 'OpenAI configured', 'refresh-storyengine' ),
				'description' => __( 'Required for story planning and generated images.', 'refresh-storyengine' ),
				'complete'    => '' !== $this->options->get_secret( 'openai_api_key' ),
			),
			array(
				'label'       => __( 'Media providers configured', 'refresh-storyengine' ),
				'description' => __( 'Pexels or Unsplash keys are available for stock suggestions.', 'refresh-storyengine' ),
				'complete'    => '' !== $this->options->get_secret( 'pexels_api_key' ) || '' !== $this->options->get_secret( 'unsplash_access_key' ),
			),
			array(
				'label'       => __( 'Brand defaults set', 'refresh-storyengine' ),
				'description' => __( 'Brand name, audience, and tone are available to prompts.', 'refresh-storyengine' ),
				'complete'    => ! empty( $options['default_brand_name'] ) && ! empty( $options['default_audience'] ) && ! empty( $options['default_tone'] ),
			),
			array(
				'label'       => __( 'Safety defaults locked', 'refresh-storyengine' ),
				'description' => __( 'No auto-publish, private demos, approval before import.', 'refresh-storyengine' ),
				'complete'    => ! empty( $options['never_auto_publish'] ) && 'private' === $options['default_demo_post_status'] && ! empty( $options['require_media_approval'] ),
			),
		);

		$complete = 0;
		foreach ( $steps as $step ) {
			if ( $step['complete'] ) {
				$complete++;
			}
		}

		return array(
			'score' => (int) round( ( $complete / count( $steps ) ) * 100 ),
			'steps' => $steps,
		);
	}

	private function field_name( $key ) {
		return RSE_OPTION_KEY . '[' . $key . ']';
	}

	private function text_field( $key, $label, $options ) {
		printf(
			'<label class="rse-field"><span>%1$s</span><input type="text" name="%2$s" value="%3$s"></label>',
			esc_html( $label ),
			esc_attr( $this->field_name( $key ) ),
			esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' )
		);
	}

	private function color_field( $key, $label, $options ) {
		$value = isset( $options[ $key ] ) ? $options[ $key ] : '';
		printf(
			'<label class="rse-field rse-field--color"><span>%1$s</span><input type="text" class="rse-color-field" data-default-color="%3$s" name="%2$s" value="%3$s"></label>',
			esc_html( $label ),
			esc_attr( $this->field_name( $key ) ),
			esc_attr( $value )
		);
	}

	private function secret_field( $key, $label, $options, $description = '' ) {
		$description = $description ? $description : __( 'Leave masked values unchanged to keep saved keys.', 'refresh-storyengine' );
		printf(
			'<label class="rse-field"><span>%1$s</span><input type="password" name="%2$s" value="%3$s" autocomplete="off"><small>%4$s</small></label>',
			esc_html( $label ),
			esc_attr( $this->field_name( $key ) ),
			esc_attr( $this->options->mask_secret( isset( $options[ $key ] ) ? $options[ $key ] : '' ) ),
			esc_html( $description )
		);
	}

	private function number_field( $key, $label, $options ) {
		printf(
			'<label class="rse-field"><span>%1$s</span><input type="number" min="0" name="%2$s" value="%3$s"></label>',
			esc_html( $label ),
			esc_attr( $this->field_name( $key ) ),
			esc_attr( isset( $options[ $key ] ) ? $options[ $key ] : '' )
		);
	}

	private function select_field( $key, $label, $options, $choices ) {
		echo '<label class="rse-field"><span>' . esc_html( $label ) . '</span><select name="' . esc_attr( $this->field_name( $key ) ) . '">';
		foreach ( $choices as $value => $choice_label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( isset( $options[ $key ] ) ? $options[ $key ] : '', $value, false ) . '>' . esc_html( $choice_label ) . '</option>';
		}
		echo '</select></label>';
	}

	private function checkbox_field( $key, $label, $options ) {
		printf(
			'<label class="rse-toggle"><input type="hidden" name="%1$s" value="0"><input type="checkbox" name="%1$s" value="1" %2$s><span>%3$s</span></label>',
			esc_attr( $this->field_name( $key ) ),
			checked( ! empty( $options[ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	private function brand_choices() {
		$choices = array();
		foreach ( BrandPresets::all() as $key => $preset ) {
			$choices[ $key ] = $preset['label'];
		}
		return $choices;
	}

	private function render_notices() {
		foreach ( $this->notices as $notice ) {
			$type = 'success' === $notice[0] ? 'notice-success' : 'notice-error';
			echo '<div class="notice ' . esc_attr( $type ) . '"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
	}
}
