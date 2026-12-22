<?php
/**
 * Prompt template management.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Security\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PromptTemplatesPage {
	const OPTION = 'rse_prompt_templates';

	public function render() {
		if ( ! Capabilities::can_manage_settings() ) {
			wp_die( esc_html__( 'You do not have permission to manage prompt templates.', 'refresh-storyengine' ) );
		}

		$this->handle_save();
		$templates = wp_parse_args( get_option( self::OPTION, array() ), $this->defaults() );
		?>
		<div class="wrap rse-admin">
			<h1><?php esc_html_e( 'Prompt Templates', 'refresh-storyengine' ); ?></h1>
			<form method="post">
				<?php wp_nonce_field( 'rse_save_prompts', 'rse_prompt_nonce' ); ?>
				<?php foreach ( $templates as $key => $template ) : ?>
					<section class="rse-panel">
						<h2><?php echo esc_html( ucwords( str_replace( '_', ' ', $key ) ) ); ?></h2>
						<textarea class="large-text code" rows="8" name="templates[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $template ); ?></textarea>
					</section>
				<?php endforeach; ?>
				<?php submit_button( __( 'Save prompt templates', 'refresh-storyengine' ) ); ?>
			</form>
		</div>
		<?php
	}

	private function handle_save() {
		if ( empty( $_POST['rse_prompt_nonce'] ) ) {
			return;
		}

		$nonce = is_scalar( $_POST['rse_prompt_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['rse_prompt_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'rse_save_prompts' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Security check failed.', 'refresh-storyengine' ) . '</p></div>';
			return;
		}

		$incoming = isset( $_POST['templates'] ) && is_array( $_POST['templates'] ) ? wp_unslash( $_POST['templates'] ) : array();
		$output = array();
		foreach ( $this->defaults() as $key => $default ) {
			$output[ $key ] = isset( $incoming[ $key ] ) && is_scalar( $incoming[ $key ] ) ? sanitize_textarea_field( (string) $incoming[ $key ] ) : $default;
		}

		update_option( self::OPTION, $output, false );
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Prompt templates saved.', 'refresh-storyengine' ) . '</p></div>';
	}

	private function defaults() {
		return array(
			'article_analyser_prompt'  => 'Analyse {{article_title}} for audience {{audience}}. Return summary, reader promise, risks, and opportunities.',
			'story_planner_prompt'     => 'Turn {{article_body}} into a premium editorial story using {{allowed_modules}}.',
			'quote_extraction_prompt'  => 'Extract only strong, article-supported quote candidates from {{article_body}}.',
			'module_generation_prompt' => 'Generate module copy for {{module_schema}} while preserving source meaning.',
			'stock_image_query_prompt' => 'Create stock image search queries for {{brand_name}}, {{tone}}, and {{audience}}.',
			'generated_image_prompt'   => 'Create an image prompt for {{module_schema}}. Avoid text, logos, and unsupported claims.',
			'alt_text_prompt'          => 'Write concise, useful alt text for {{module_schema}}.',
			'seo_prompt'               => 'Write SEO title and meta description for {{article_title}}.',
			'cta_prompt'               => 'Write a CTA aligned with {{cta_goal}}.',
		);
	}
}
