<?php
/**
 * Settings page.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Renderer\BrandPresets;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsPage {
	/**
	 * @var Options
	 */
	private $options;

	public function __construct() {
		$this->options = new Options();
	}

	public function render() {
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die( esc_html__( 'You do not have permission to manage StoryEngine settings.', 'refresh-storyengine' ) );
		}

		$options = $this->options->all();
		?>
		<div class="wrap rse-admin">
			<div class="rse-admin-heading">
				<div>
					<h1><?php esc_html_e( 'StoryEngine Configuration', 'refresh-storyengine' ); ?></h1>
					<p class="rse-admin-lede"><?php esc_html_e( 'Manage ongoing connections, brand direction, workflow behaviour, and advanced limits. Use Setup & Brand when you want the guided first-run experience again.', 'refresh-storyengine' ); ?></p>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-setup' ) ); ?>"><?php esc_html_e( 'Open Setup & Brand', 'refresh-storyengine' ); ?></a>
			</div>

			<?php $this->provider_overview( $options ); ?>

			<form method="post" action="options.php" class="rse-settings-form">
				<?php settings_fields( 'rse_settings' ); ?>

				<nav class="nav-tab-wrapper rse-settings-tabs" aria-label="<?php esc_attr_e( 'Configuration sections', 'refresh-storyengine' ); ?>">
					<button type="button" class="nav-tab nav-tab-active" data-rse-settings-tab="connections"><?php esc_html_e( 'Connections', 'refresh-storyengine' ); ?></button>
					<button type="button" class="nav-tab" data-rse-settings-tab="brand"><?php esc_html_e( 'Brand & Design', 'refresh-storyengine' ); ?></button>
					<button type="button" class="nav-tab" data-rse-settings-tab="workflow"><?php esc_html_e( 'Workflow', 'refresh-storyengine' ); ?></button>
					<button type="button" class="nav-tab" data-rse-settings-tab="advanced"><?php esc_html_e( 'Advanced', 'refresh-storyengine' ); ?></button>
				</nav>

				<div class="rse-settings-panel is-active" data-rse-settings-panel="connections">
				<?php $this->section_open( __( 'OpenAI', 'refresh-storyengine' ), __( 'Planning and image generation use the same server-side key. Test changes before saving.', 'refresh-storyengine' ) ); ?>
				<?php $this->secret_input( 'openai_api_key', __( 'OpenAI API key', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_ai_planning', __( 'Enable AI planning', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_generated_images', __( 'Enable generated images', 'refresh-storyengine' ), $options ); ?>
				<tr><th scope="row"><?php esc_html_e( 'Connection test', 'refresh-storyengine' ); ?></th><td><?php $this->test_button( 'test-openai', __( 'Test OpenAI', 'refresh-storyengine' ) ); ?></td></tr>
				<?php $this->section_close(); ?>

				<?php $this->section_open( __( 'Stock media and enhancement', 'refresh-storyengine' ), __( 'WordPress media is searched first. External images are imported locally when chosen.', 'refresh-storyengine' ) ); ?>
				<?php $this->checkbox( 'search_wp_media_first', __( 'Search existing WordPress media first', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'import_remote_images', __( 'Allow stock photography in Cinematic previews (Pexels imports, Unsplash links)', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_pexels_images', __( 'Enable Pexels image search', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_pexels_videos', __( 'Enable Pexels video search', 'refresh-storyengine' ), $options ); ?>
				<?php $this->secret_input( 'pexels_api_key', __( 'Pexels API key', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_unsplash_images', __( 'Enable Unsplash image search', 'refresh-storyengine' ), $options ); ?>
				<?php $this->secret_input( 'unsplash_access_key', __( 'Unsplash access key', 'refresh-storyengine' ), $options, __( 'Use the Application Access Key from Unsplash Developers. Public access is enough; do not paste the Secret Key or Application ID.', 'refresh-storyengine' ) ); ?>
				<?php $this->secret_input( 'magnific_api_key', __( 'Magnific API key', 'refresh-storyengine' ), $options, __( 'Optional. Enables editor-approved 2x enhancement of imported story images.', 'refresh-storyengine' ) ); ?>
				<tr><th scope="row"><?php esc_html_e( 'Connection tests', 'refresh-storyengine' ); ?></th><td><?php $this->test_button( 'test-pexels', __( 'Test Pexels', 'refresh-storyengine' ) ); ?> <?php $this->test_button( 'test-unsplash', __( 'Test Unsplash', 'refresh-storyengine' ) ); ?> <?php $this->test_button( 'test-magnific', __( 'Test Magnific', 'refresh-storyengine' ) ); ?></td></tr>
				<?php $this->section_close(); ?>
				</div>

				<div class="rse-settings-panel" data-rse-settings-panel="brand">
				<?php $this->section_open( __( 'Brand defaults', 'refresh-storyengine' ), __( 'These are editable design tokens for new stories. Host-site scanning proposes a starting point; it never changes the theme.', 'refresh-storyengine' ) ); ?>
				<?php $this->text_input( 'default_brand_name', __( 'Default brand name', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'default_tone', __( 'Default tone', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'default_audience', __( 'Default audience', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'visual_art_direction', __( 'Generated image house style', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'diagram_art_direction', __( 'Diagram house style', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'generated_image_exclusions', __( 'Generated image exclusions', 'refresh-storyengine' ), $options ); ?>
				<?php $this->select_assoc( 'default_brand_preset', __( 'Default brand preset', 'refresh-storyengine' ), $options, $this->brand_preset_choices() ); ?>
				<?php $this->text_input( 'display_font_stack', __( 'Display / heading font stack', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'body_font_stack', __( 'Body font stack', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_accent_colour', __( 'Default accent colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_secondary_colour', __( 'Default secondary colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_highlight_colour', __( 'Default highlight colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_gradient_start_colour', __( 'Default gradient start', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_gradient_end_colour', __( 'Default gradient end', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_background_colour', __( 'Default background colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_surface_colour', __( 'Default surface colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_text_colour', __( 'Default text colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->color_input( 'default_muted_colour', __( 'Default muted colour', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'max_text_width', __( 'Max text width', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'max_story_width', __( 'Max story width', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'border_radius', __( 'Border radius', 'refresh-storyengine' ), $options ); ?>
				<tr><th scope="row"><?php esc_html_e( 'Host site scan', 'refresh-storyengine' ); ?></th><td><button type="button" class="button rse-theme-scan-button"><?php esc_html_e( 'Scan host site', 'refresh-storyengine' ); ?></button> <span class="rse-rest-result" role="status" aria-live="polite"></span><p class="description"><?php esc_html_e( 'Fills editable brand defaults from homepage CSS, same-site stylesheets, active theme palette, and typography data where available.', 'refresh-storyengine' ); ?></p></td></tr>
				<?php $this->section_close(); ?>
				</div>

				<div class="rse-settings-panel" data-rse-settings-panel="workflow">
				<?php $this->section_open( __( 'Media handling', 'refresh-storyengine' ), __( 'WordPress optimises imported images. Unsplash photos in new cinematic articles stay hosted on Unsplash.', 'refresh-storyengine' ) ); ?>
				<?php $this->number_input( 'media_max_dimension', __( 'Maximum imported image dimension', 'refresh-storyengine' ), $options ); ?>
				<?php $this->number_input( 'media_image_quality', __( 'Imported image quality', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'import_remote_videos', __( 'Import remote videos to WP media', 'refresh-storyengine' ), $options ); ?>
				<?php $this->select_input( 'default_attribution_display', __( 'Default attribution display', 'refresh-storyengine' ), $options, array( 'visible', 'hidden', 'disabled' ) ); ?>
				<?php $this->section_close(); ?>

				<?php $this->section_open( __( 'Motion and publishing safety', 'refresh-storyengine' ), __( 'Motion enhances comprehension and always respects reduced-motion preferences.', 'refresh-storyengine' ) ); ?>
				<?php $this->checkbox( 'enable_motion', __( 'Enable motion', 'refresh-storyengine' ), $options ); ?>
				<?php $this->select_input( 'motion_intensity', __( 'Motion intensity', 'refresh-storyengine' ), $options, array( 'none', 'low', 'medium', 'high' ) ); ?>
				<?php $this->checkbox( 'enable_horizontal_scrolly', __( 'Enable horizontal scrolly', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_pinned_sections', __( 'Enable pinned sections', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'enable_reduced_motion_fallback', __( 'Enable reduced motion fallback', 'refresh-storyengine' ), $options ); ?>
				<?php $this->select_input( 'mobile_behaviour', __( 'Mobile behaviour', 'refresh-storyengine' ), $options, array( 'stack', 'simplified_scrolly' ) ); ?>
				<p><strong><?php esc_html_e( 'Never auto-publish is locked on. Demo posts are always private.', 'refresh-storyengine' ); ?></strong></p>
				<?php $this->checkbox( 'add_noindex_to_demo_posts', __( 'Add noindex to demo posts', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'disable_public_previews', __( 'Disable public previews unless logged in', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'logging_enabled', __( 'Enable logs', 'refresh-storyengine' ), $options ); ?>
				<?php $this->section_close(); ?>
				</div>

				<div class="rse-settings-panel" data-rse-settings-panel="advanced">
				<?php $this->section_open( __( 'AI models and limits', 'refresh-storyengine' ), __( 'Change these only when testing a supported model or tuning generation cost and story density.', 'refresh-storyengine' ) ); ?>
				<?php $this->text_input( 'default_text_model', __( 'Default text model', 'refresh-storyengine' ), $options ); ?>
				<?php $this->text_input( 'default_image_model', __( 'Default image model', 'refresh-storyengine' ), $options ); ?>
				<?php $this->checkbox( 'use_structured_outputs', __( 'Use structured outputs', 'refresh-storyengine' ), $options ); ?>
				<?php $this->number_input( 'temperature', __( 'Temperature / creativity', 'refresh-storyengine' ), $options, '0.01' ); ?>
				<?php $this->number_input( 'max_article_input_length', __( 'Max article input length', 'refresh-storyengine' ), $options ); ?>
				<?php $this->number_input( 'max_modules_per_story', __( 'Max modules per story', 'refresh-storyengine' ), $options ); ?>
				<?php $this->number_input( 'max_generated_images_per_story', __( 'Max generated images per story', 'refresh-storyengine' ), $options ); ?>
				<?php $this->section_close(); ?>
				</div>

				<div class="rse-settings-save"><?php submit_button( __( 'Save configuration', 'refresh-storyengine' ), 'primary', 'submit', false ); ?><span><?php esc_html_e( 'Changes affect future generations and previews immediately.', 'refresh-storyengine' ); ?></span></div>
			</form>
		</div>
		<?php
	}

	private function section_open( $title, $description = '' ) {
		echo '<section class="rse-panel"><h2>' . esc_html( $title ) . '</h2>';
		if ( $description ) {
			echo '<p class="description rse-section-description">' . esc_html( $description ) . '</p>';
		}
		echo '<table class="form-table" role="presentation"><tbody>';
	}

	private function section_close() {
		echo '</tbody></table></section>';
	}

	private function field_name( $key ) {
		return RSE_OPTION_KEY . '[' . $key . ']';
	}

	private function text_input( $key, $label, $options ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="' . esc_attr( $key ) . '" class="regular-text" type="text" name="' . esc_attr( $this->field_name( $key ) ) . '" value="' . esc_attr( $options[ $key ] ) . '"></td></tr>';
	}

	private function color_input( $key, $label, $options ) {
		$value = isset( $options[ $key ] ) ? $options[ $key ] : '';
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="' . esc_attr( $key ) . '" class="regular-text rse-color-field" type="text" data-default-color="' . esc_attr( $value ) . '" name="' . esc_attr( $this->field_name( $key ) ) . '" value="' . esc_attr( $value ) . '"></td></tr>';
	}

	private function secret_input( $key, $label, $options, $description = '' ) {
		$value = $this->options->mask_secret( $options[ $key ] );
		$description = $description ? $description : __( 'Leave the masked value unchanged to keep the saved key. Constants override saved keys.', 'refresh-storyengine' );
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="' . esc_attr( $key ) . '" class="regular-text" type="password" name="' . esc_attr( $this->field_name( $key ) ) . '" value="' . esc_attr( $value ) . '" autocomplete="off"><p class="description">' . esc_html( $description ) . '</p></td></tr>';
	}

	private function number_input( $key, $label, $options, $step = '1' ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="' . esc_attr( $key ) . '" type="number" step="' . esc_attr( $step ) . '" name="' . esc_attr( $this->field_name( $key ) ) . '" value="' . esc_attr( $options[ $key ] ) . '"></td></tr>';
	}

	private function checkbox( $key, $label, $options ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><label><input type="hidden" name="' . esc_attr( $this->field_name( $key ) ) . '" value="0"><input type="checkbox" name="' . esc_attr( $this->field_name( $key ) ) . '" value="1" ' . checked( ! empty( $options[ $key ] ), true, false ) . '> ' . esc_html__( 'Enabled', 'refresh-storyengine' ) . '</label></td></tr>';
	}

	private function provider_overview( $options ) {
		$providers = array(
			array( __( 'OpenAI planning', 'refresh-storyengine' ), ! empty( $options['enable_ai_planning'] ), '' !== $this->options->get_secret( 'openai_api_key' ) ),
			array( __( 'OpenAI images', 'refresh-storyengine' ), ! empty( $options['enable_generated_images'] ), '' !== $this->options->get_secret( 'openai_api_key' ) ),
			array( __( 'Pexels', 'refresh-storyengine' ), ! empty( $options['enable_pexels_images'] ), '' !== $this->options->get_secret( 'pexels_api_key' ) ),
			array( __( 'Unsplash', 'refresh-storyengine' ), ! empty( $options['enable_unsplash_images'] ), '' !== $this->options->get_secret( 'unsplash_access_key' ) ),
			array( __( 'Magnific', 'refresh-storyengine' ), true, '' !== $this->options->get_secret( 'magnific_api_key' ) ),
		);
		?>
		<div class="rse-provider-overview" aria-label="<?php esc_attr_e( 'Provider readiness', 'refresh-storyengine' ); ?>">
			<?php foreach ( $providers as $provider ) : ?>
				<?php $state = ! $provider[1] ? 'disabled' : ( $provider[2] ? 'ready' : 'missing' ); ?>
				<div class="rse-provider-status rse-provider-status--<?php echo esc_attr( $state ); ?>"><span></span><strong><?php echo esc_html( $provider[0] ); ?></strong><small><?php echo esc_html( 'ready' === $state ? __( 'Configured', 'refresh-storyengine' ) : ( 'disabled' === $state ? __( 'Disabled', 'refresh-storyengine' ) : __( 'Key needed', 'refresh-storyengine' ) ) ); ?></small></div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private function select_input( $key, $label, $options, $values ) {
		$choices = array();
		foreach ( $values as $value ) {
			$choices[ $value ] = ucwords( str_replace( '_', ' ', $value ) );
		}
		$this->select_assoc( $key, $label, $options, $choices );
	}

	private function select_assoc( $key, $label, $options, $choices ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><select id="' . esc_attr( $key ) . '" name="' . esc_attr( $this->field_name( $key ) ) . '">';
		foreach ( $choices as $value => $choice_label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $options[ $key ], $value, false ) . '>' . esc_html( $choice_label ) . '</option>';
		}
		echo '</select></td></tr>';
	}

	private function brand_preset_choices() {
		$choices = array();
		foreach ( BrandPresets::all() as $key => $preset ) {
			$choices[ $key ] = $preset['label'];
		}

		return $choices;
	}

	private function test_button( $endpoint, $label ) {
		printf(
			'<button type="button" class="button rse-rest-button" data-rse-endpoint="%1$s">%2$s</button> <span class="rse-rest-result" role="status" aria-live="polite"></span>',
			esc_attr( $endpoint ),
			esc_html( $label )
		);
	}
}
