<?php
/**
 * Media queue page.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Admin;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Media\Attribution;
use Refresh\StoryEngine\Media\AssetRepository;
use Refresh\StoryEngine\Media\MediaBrief;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Support\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaQueuePage {
	public function render() {
		if ( ! Capabilities::can_create_story() ) {
			wp_die( esc_html__( 'You do not have permission to view media queue.', 'refresh-storyengine' ) );
		}

		$story_id = isset( $_GET['story_id'] ) && is_scalar( $_GET['story_id'] ) && is_numeric( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
		if ( $story_id && ! Capabilities::can_edit_story( $story_id ) ) {
			wp_die( esc_html__( 'You do not have permission to review media for this story.', 'refresh-storyengine' ) );
		}

		$story = $story_id ? get_post( $story_id ) : null;
		$rows = $this->rows( $story_id );
		$total_assets = count( $rows );
		$pending_assets = count( array_filter( $rows, static function ( $row ) { return empty( $row['decided'] ); } ) );
		$decided_assets = $total_assets - $pending_assets;
		$editor_url = $story ? admin_url( 'admin.php?page=rse-story-editor&story_id=' . $story_id . ( $pending_assets ? '#rse-story-plan' : '#rse-preview' ) ) : '';
		$options_repo = new Options();
		$options = $options_repo->all();
		$has_openai   = '' !== $options_repo->get_secret( 'openai_api_key' );
		$can_generate = ! empty( $options['enable_generated_images'] ) && $has_openai;
		$can_enhance  = '' !== $options_repo->get_secret( 'magnific_api_key' );
		$attribution  = new Attribution();
		?>
		<div class="wrap rse-admin">
			<h1><?php echo esc_html( $story ? sprintf( __( 'Media Review: %s', 'refresh-storyengine' ), get_the_title( $story ) ) : __( 'StoryEngine Media Review', 'refresh-storyengine' ) ); ?></h1>
			<p class="rse-admin-lede"><?php esc_html_e( 'Choose an image or ambient video for each editorial role. Images are imported and optimised automatically; approved stock video remains remote and muted. The story stays under your publishing control.', 'refresh-storyengine' ); ?></p>
			<?php if ( $story && $total_assets ) : ?>
				<div class="rse-media-progress<?php echo $pending_assets ? '' : ' is-complete'; ?>" data-total="<?php echo esc_attr( (string) $total_assets ); ?>" data-decided="<?php echo esc_attr( (string) $decided_assets ); ?>">
					<div>
						<strong class="rse-media-progress__title"><?php echo esc_html( $pending_assets ? sprintf( _n( '%d visual still needs a decision', '%d visuals still need decisions', $pending_assets, 'refresh-storyengine' ), $pending_assets ) : __( 'All visuals are decided', 'refresh-storyengine' ) ); ?></strong>
						<span class="rse-media-progress__count"><?php echo esc_html( sprintf( __( '%1$d of %2$d complete', 'refresh-storyengine' ), $decided_assets, $total_assets ) ); ?></span>
					</div>
					<div class="rse-media-progress__actions">
						<?php if ( $pending_assets ) : ?><a class="button" href="#rse-first-pending"><?php esc_html_e( 'Review remaining visual', 'refresh-storyengine' ); ?></a><?php endif; ?>
						<a class="button button-primary rse-media-continue" href="<?php echo esc_url( $editor_url ); ?>"><?php echo esc_html( $pending_assets ? __( 'Return to story build', 'refresh-storyengine' ) : __( 'Continue to preview', 'refresh-storyengine' ) ); ?></a>
					</div>
				</div>
			<?php elseif ( $story ) : ?>
				<p><a class="button" href="<?php echo esc_url( $editor_url ); ?>"><?php esc_html_e( 'Back to story build', 'refresh-storyengine' ); ?></a></p>
			<?php endif; ?>

			<?php if ( empty( $rows ) ) : ?>
				<div class="rse-panel rse-empty-state">
					<h2><?php esc_html_e( 'No media decisions yet', 'refresh-storyengine' ); ?></h2>
					<p><?php esc_html_e( 'Generate a story plan first. Its visual opportunities will appear here as searchable media briefs.', 'refresh-storyengine' ); ?></p>
					<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-story-editor' ) ); ?>"><?php esc_html_e( 'Create a story plan', 'refresh-storyengine' ); ?></a>
				</div>
			<?php endif; ?>

			<div class="rse-media-review-grid">
				<?php $pending_anchor_used = false; foreach ( $rows as $row ) : ?>
					<article<?php echo ! $row['decided'] && ! $pending_anchor_used ? ' id="rse-first-pending"' : ''; ?> class="rse-media-review-card<?php echo $row['decided'] ? ' is-decided' : ' is-pending'; ?>" data-decided="<?php echo $row['decided'] ? '1' : '0'; ?>" data-story-id="<?php echo esc_attr( (string) $row['story_id'] ); ?>" data-asset-id="<?php echo esc_attr( $row['id'] ); ?>" data-asset-role="<?php echo esc_attr( $row['role'] ); ?>" data-asset-alt="<?php echo esc_attr( $row['alt'] ); ?>" data-asset-rationale="<?php echo esc_attr( $row['rationale'] ); ?>" data-asset-type="<?php echo esc_attr( $row['type'] ); ?>" data-media-strategy="<?php echo esc_attr( $row['media_strategy'] ); ?>">
						<?php if ( ! $row['decided'] ) { $pending_anchor_used = true; } ?>
						<div class="rse-media-review-card__preview">
							<?php if ( $row['thumbnail'] ) : ?>
								<img src="<?php echo esc_url( $row['thumbnail'] ); ?>" alt="">
							<?php else : ?>
								<span><?php echo esc_html( 'video' === $row['type'] ? __( 'Video not chosen', 'refresh-storyengine' ) : __( 'Image not chosen', 'refresh-storyengine' ) ); ?></span>
							<?php endif; ?>
						</div>
						<div class="rse-media-review-card__body">
							<div class="rse-media-review-card__meta">
								<span class="rse-status-pill rse-status-pill--<?php echo esc_attr( $row['status'] ); ?>"><?php echo esc_html( $row['decided'] ? ( 'rejected' === $row['status'] ? __( 'No visual', 'refresh-storyengine' ) : __( 'Ready', 'refresh-storyengine' ) ) : __( 'Decision needed', 'refresh-storyengine' ) ); ?></span>
								<a href="<?php echo esc_url( $row['story_url'] ); ?>"><?php echo esc_html( $row['story_title'] ); ?></a>
							</div>
							<h2><?php echo esc_html( $row['label'] ); ?></h2>
							<p class="rse-media-strategy"><strong><?php esc_html_e( 'Recommended route:', 'refresh-storyengine' ); ?></strong> <?php echo esc_html( ucfirst( $row['media_strategy'] ) ); ?></p>
							<?php if ( $row['rationale'] ) : ?><p><?php echo esc_html( $row['rationale'] ); ?></p><?php endif; ?>
							<label class="rse-media-query-label">
								<span><?php esc_html_e( 'Stock search terms', 'refresh-storyengine' ); ?></span>
								<input type="search" class="large-text rse-media-query" value="<?php echo esc_attr( $row['query'] ); ?>">
								<small><?php esc_html_e( 'These plain search words are sent to stock libraries. Internal layout names are removed automatically.', 'refresh-storyengine' ); ?></small>
							</label>
							<?php if ( 'video' !== $row['type'] && $row['generation_allowed'] ) : ?>
								<label class="rse-media-query-label rse-generation-brief-label">
									<span><?php esc_html_e( 'Generation / enhancement brief', 'refresh-storyengine' ); ?></span>
									<textarea rows="3" class="large-text rse-generation-prompt"><?php echo esc_textarea( $row['generation_prompt'] ); ?></textarea>
									<small><?php esc_html_e( 'Describe the actual composition, information, mood, and exclusions. This brief is not sent to stock search providers.', 'refresh-storyengine' ); ?></small>
								</label>
							<?php elseif ( 'video' !== $row['type'] ) : ?>
								<p class="description"><?php esc_html_e( 'This is a stock-only visual. Search a library or keep the selected image; image generation is not required.', 'refresh-storyengine' ); ?></p>
							<?php endif; ?>
							<div class="rse-button-row rse-button-row--compact">
								<button type="button" class="button rse-media-search" data-rse-endpoint="search-media/wp"><?php esc_html_e( 'Search WordPress', 'refresh-storyengine' ); ?></button>
								<?php if ( ( 'video' === $row['type'] && ! empty( $options['enable_pexels_videos'] ) ) || ( 'video' !== $row['type'] && ! empty( $options['enable_pexels_images'] ) ) ) : ?>
									<button type="button" class="button rse-media-search" data-rse-endpoint="search-media/pexels"><?php esc_html_e( 'Search Pexels', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<?php if ( 'video' !== $row['type'] && ! empty( $options['enable_unsplash_images'] ) ) : ?>
									<button type="button" class="button rse-media-search" data-rse-endpoint="search-media/unsplash"><?php esc_html_e( 'Search Unsplash', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<?php if ( 'video' !== $row['type'] && $row['generation_allowed'] ) : ?>
									<button type="button" class="button rse-improve-image-brief"><?php esc_html_e( 'Polish brief', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<?php if ( 'video' !== $row['type'] && $can_generate && $row['generation_allowed'] ) : ?>
									<button type="button" class="button button-primary rse-generate-image"><?php esc_html_e( 'Generate image', 'refresh-storyengine' ); ?></button>
								<?php elseif ( 'video' !== $row['type'] && $has_openai && $row['generation_allowed'] ) : ?>
									<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rse-settings' ) ); ?>"><?php esc_html_e( 'Enable image generation', 'refresh-storyengine' ); ?></a>
								<?php endif; ?>
								<?php if ( 'rejected' !== $row['status'] ) : ?>
									<button type="button" class="button button-link-delete rse-asset-action" data-rse-endpoint="reject-asset" data-story-id="<?php echo esc_attr( (string) $row['story_id'] ); ?>" data-asset-id="<?php echo esc_attr( $row['id'] ); ?>"><?php esc_html_e( 'Reject slot', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<?php if ( 'video' !== $row['type'] && in_array( $row['status'], array( 'approved', 'generated' ), true ) && Capabilities::can_import_media() ) : ?>
									<button type="button" class="button rse-asset-action" data-rse-endpoint="import-asset" data-story-id="<?php echo esc_attr( (string) $row['story_id'] ); ?>" data-asset-id="<?php echo esc_attr( $row['id'] ); ?>"><?php esc_html_e( 'Retry automatic import', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<?php if ( 'imported' === $row['status'] && $can_enhance && 'video' !== $row['type'] ) : ?>
									<button type="button" class="button rse-enhance-image"><?php esc_html_e( 'Enhance with Magnific', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<?php if ( ! empty( $row['magnific_status'] ) && ! in_array( $row['magnific_status'], array( 'completed', 'failed' ), true ) ) : ?>
									<button type="button" class="button rse-check-enhancement"><?php esc_html_e( 'Check enhancement', 'refresh-storyengine' ); ?></button>
								<?php endif; ?>
								<span class="rse-rest-result" role="status" aria-live="polite"></span>
							</div>
							<?php if ( ! $has_openai && 'video' !== $row['type'] ) : ?><p class="description"><?php esc_html_e( 'Add an OpenAI key in StoryEngine Settings to generate purpose-built visuals.', 'refresh-storyengine' ); ?></p><?php endif; ?>
							<?php if ( $row['provider'] && 'wordpress' !== $row['provider'] ) : ?>
								<details class="rse-attribution-notes" <?php echo $row['attribution'] ? 'open' : ''; ?>>
									<summary><?php esc_html_e( 'Attribution and usage notes', 'refresh-storyengine' ); ?></summary>
									<?php if ( $row['attribution'] ) : ?><p><?php echo wp_kses_post( $attribution->html( $row ) ); ?></p><?php endif; ?>
									<p><?php esc_html_e( 'StoryEngine retains the creator and source links in the story schema and Media Library metadata, and displays the credit with the image.', 'refresh-storyengine' ); ?></p>
								</details>
							<?php endif; ?>
							<?php if ( ! empty( $row['optimisation'] ) ) : ?>
								<p class="rse-media-optimisation"><?php echo esc_html( $this->optimisation_note( $row['optimisation'] ) ); ?></p>
							<?php endif; ?>
							<?php if ( ! empty( $row['magnific_status'] ) && 'completed' !== $row['magnific_status'] ) : ?><p class="description"><?php echo esc_html( sprintf( __( 'Magnific enhancement: %s', 'refresh-storyengine' ), str_replace( '_', ' ', $row['magnific_status'] ) ) ); ?></p><?php endif; ?>
							<div class="rse-media-results" aria-live="polite"></div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
			<?php if ( $story && $total_assets ) : ?>
				<div class="rse-media-progress rse-media-progress--footer<?php echo $pending_assets ? '' : ' is-complete'; ?>">
					<strong class="rse-media-progress__footer-message"><?php echo esc_html( $pending_assets ? __( 'Finish the remaining decisions, then continue.', 'refresh-storyengine' ) : __( 'Media review complete. Your story is ready for private preview.', 'refresh-storyengine' ) ); ?></strong>
					<a class="button button-primary rse-media-continue" href="<?php echo esc_url( $editor_url ); ?>"><?php echo esc_html( $pending_assets ? __( 'Return to story build', 'refresh-storyengine' ) : __( 'Continue to preview', 'refresh-storyengine' ) ); ?></a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function rows( $story_id = 0 ) {
		$query = array(
				'post_type'      => RSE_POST_TYPE,
				'post_status'    => array( 'draft', 'private', 'publish' ),
				'posts_per_page' => 100,
			);

		if ( $story_id ) {
			$query['p'] = absint( $story_id );
			$query['posts_per_page'] = 1;
		}

		$stories = get_posts( $query );

		$rows = array();

		foreach ( $stories as $story ) {
			$schema = Json::decode( get_post_meta( $story->ID, '_rse_story_schema', true ) );
			$assets = isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? $schema['assets'] : array();
			foreach ( $assets as $asset ) {
				if ( ! is_array( $asset ) ) {
					continue;
				}
				$role = $this->asset_scalar( $asset, 'role' );
				if ( ! empty( $asset['native_icon_set'] ) || ( $role && false !== strpos( $role, 'icon' ) ) ) {
					continue;
				}
				$rows[] = array(
					'id'          => $this->asset_scalar( $asset, 'id' ),
					'type'        => $this->asset_scalar( $asset, 'type' ),
					'provider'    => $this->asset_scalar( $asset, 'provider' ),
					'status'      => $this->asset_scalar( $asset, 'status' ),
					'decided'     => AssetRepository::is_decided( $asset ),
					'thumbnail'   => $this->asset_scalar( $asset, 'thumbnail' ),
					'attribution' => $this->asset_scalar( $asset, 'attribution' ),
					'creator'     => $this->asset_scalar( $asset, 'creator' ),
					'creator_url' => $this->asset_scalar( $asset, 'creator_url' ),
					'source_url'  => $this->asset_scalar( $asset, 'source_url' ),
					'provider_url' => $this->asset_scalar( $asset, 'provider_url' ),
					'optimisation' => isset( $asset['optimisation'] ) && is_array( $asset['optimisation'] ) ? $asset['optimisation'] : array(),
					'magnific_status' => $this->asset_scalar( $asset, 'magnific_status' ),
					'role'        => $role,
					'label'       => MediaBrief::role_label( $asset ),
					'alt'         => $this->asset_scalar( $asset, 'alt' ),
					'query'       => $this->stock_query( $asset ),
					'generation_prompt' => $this->asset_scalar( $asset, 'generation_prompt' ) ? $this->asset_scalar( $asset, 'generation_prompt' ) : $this->asset_scalar( $asset, 'query' ),
					'generation_allowed' => ! MediaBrief::generation_is_discouraged( $this->asset_scalar( $asset, 'generation_prompt' ) ),
					'media_strategy' => isset( $asset['media_strategy'] ) && in_array( $asset['media_strategy'], array( 'stock', 'generated', 'diagram', 'none' ), true ) ? $asset['media_strategy'] : 'stock',
					'rationale'   => $this->asset_scalar( $asset, 'rationale' ),
					'story_id'     => $story->ID,
					'story_title' => get_the_title( $story ),
					'story_url'   => admin_url( 'admin.php?page=rse-story-editor&story_id=' . $story->ID ),
				);
			}
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $a['decided'] <=> (int) $b['decided'];
		} );

		return $rows;
	}

	private function stock_query( $asset ) {
		return MediaBrief::stock_query( $asset );
	}

	private function asset_scalar( $asset, $key ) {
		return is_array( $asset ) && isset( $asset[ $key ] ) && is_scalar( $asset[ $key ] ) ? (string) $asset[ $key ] : '';
	}

	private function optimisation_note( $optimisation ) {
		$before = isset( $optimisation['original_bytes'] ) && is_numeric( $optimisation['original_bytes'] ) ? size_format( $optimisation['original_bytes'], 1 ) : '';
		$after  = isset( $optimisation['optimised_bytes'] ) && is_numeric( $optimisation['optimised_bytes'] ) ? size_format( $optimisation['optimised_bytes'], 1 ) : '';
		$width  = isset( $optimisation['width'] ) && is_numeric( $optimisation['width'] ) ? absint( $optimisation['width'] ) : 0;
		$height = isset( $optimisation['height'] ) && is_numeric( $optimisation['height'] ) ? absint( $optimisation['height'] ) : 0;
		return sprintf(
			__( 'WordPress copy optimised: %1$s x %2$s px, %3$s to %4$s. Responsive image sizes were generated automatically.', 'refresh-storyengine' ),
			number_format_i18n( $width ),
			number_format_i18n( $height ),
			$before,
			$after
		);
	}
}
