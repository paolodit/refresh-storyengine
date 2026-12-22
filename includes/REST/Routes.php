<?php
/**
 * REST endpoints for admin workflows.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\REST;

use Refresh\StoryEngine\AI\ImagePromptGenerator;
use Refresh\StoryEngine\AI\OpenAIClient;
use Refresh\StoryEngine\AI\ReadingPlan;
use Refresh\StoryEngine\AI\SchemaValidator;
use Refresh\StoryEngine\AI\StoryPlanner;
use Refresh\StoryEngine\Media\AssetRepository;
use Refresh\StoryEngine\Media\CinematicLibrary;
use Refresh\StoryEngine\Media\MagnificClient;
use Refresh\StoryEngine\Media\MediaImporter;
use Refresh\StoryEngine\Media\MediaLibrarySearch;
use Refresh\StoryEngine\Media\PexelsClient;
use Refresh\StoryEngine\Media\UnsplashClient;
use Refresh\StoryEngine\Publishing\DemoPostCreator;
use Refresh\StoryEngine\Publishing\FixtureStorySeeder;
use Refresh\StoryEngine\Renderer\ModuleCatalog;
use Refresh\StoryEngine\Renderer\Renderer;
use Refresh\StoryEngine\Renderer\StoryTreatments;
use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Security\Sanitizer;
use Refresh\StoryEngine\Support\Json;
use Refresh\StoryEngine\Support\Logger;
use Refresh\StoryEngine\Support\Options;
use Refresh\StoryEngine\Support\RateLimiter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Routes {
	const NAMESPACE = 'refresh-storyengine/v1';

	/**
	 * @var Renderer
	 */
	private $renderer;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register() {
		$this->route( '/analyse', 'POST', 'analyse', 'can_create_story' );
		$this->route( '/generate-plan', 'POST', 'generate_plan', 'can_create_story' );
		$this->route( '/reading-plan', 'POST', 'reading_plan', 'can_create_story' );
		$this->route( '/edition-photo', 'POST', 'edition_photo', 'can_import_media' );
		$this->route( '/generate-module', 'POST', 'generate_module', 'can_create_story' );
		$this->route( '/generate-image-prompt', 'POST', 'generate_image_prompt', 'can_create_story' );
		$this->route( '/generate-image', 'POST', 'generate_image', 'can_create_story' );
		$this->route( '/generate-story-asset', 'POST', 'generate_story_asset', 'can_import_media' );
		$this->route( '/search-media/wp', 'POST', 'search_wp_media', 'can_create_story' );
		$this->route( '/search-media/pexels', 'POST', 'search_pexels', 'can_create_story' );
		$this->route( '/search-media/unsplash', 'POST', 'search_unsplash', 'can_create_story' );
		$this->route( '/import-asset', 'POST', 'import_asset', 'can_import_media' );
		$this->route( '/approve-asset', 'POST', 'approve_asset', 'can_create_story' );
		$this->route( '/reject-asset', 'POST', 'reject_asset', 'can_create_story' );
		$this->route( '/enhance-asset', 'POST', 'enhance_asset', 'can_import_media' );
		$this->route( '/enhance-asset-status', 'POST', 'enhance_asset_status', 'can_import_media' );
		$this->route( '/preview', 'POST', 'preview', 'can_create_story' );
		$this->route( '/create-demo-post', 'POST', 'create_demo_post', 'can_create_story' );
		$this->route( '/create-all-modules-demo', 'POST', 'create_all_modules_demo', 'can_create_story' );
		$this->route( '/stories', 'GET', 'stories', 'can_create_story' );
		$this->route( '/story/(?P<id>\d+)', 'GET', 'get_story', 'can_edit_story_request' );
		$this->route( '/story/(?P<id>\d+)', 'POST', 'update_story', 'can_edit_story_request' );
		$this->route( '/scan-theme', 'POST', 'scan_theme', 'can_manage_settings' );
		$this->route( '/test-openai', 'POST', 'test_openai', 'can_manage_settings' );
		$this->route( '/test-pexels', 'POST', 'test_pexels', 'can_manage_settings' );
		$this->route( '/test-unsplash', 'POST', 'test_unsplash', 'can_manage_settings' );
		$this->route( '/test-magnific', 'POST', 'test_magnific', 'can_manage_settings' );
	}

	public function analyse( \WP_REST_Request $request ) {
		$result = ( new StoryPlanner() )->analyse_locally( $request->get_json_params() );
		return $this->response_or_error( $result );
	}

	public function reading_plan( \WP_REST_Request $request ) {
		$params = (array) $request->get_json_params();
		if ( true === ( $params['ai'] ?? false ) ) {
			$limited = $this->rate_limit( 'generate_plan', 6, 10 * MINUTE_IN_SECONDS );
			if ( is_wp_error( $limited ) ) {
				return $limited;
			}
		}
		return $this->response_or_error( ( new ReadingPlan() )->compose( $params ) );
	}

	public function edition_photo( \WP_REST_Request $request ) {
		$params = $request->get_json_params();
		if ( true !== ( $params['approved'] ?? false ) ) {
			return new \WP_Error( 'rse_approval_required', __( 'Approve stock photography before import.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}
		$limited = $this->rate_limit( 'edition_photo', 20, 10 * MINUTE_IN_SECONDS );
		return is_wp_error( $limited ) ? $limited : $this->response_or_error( ( new CinematicLibrary() )->approve( $params['token'] ?? '' ) );
	}

	public function generate_plan( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'generate_plan', 6, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params   = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );
		$result = ( new StoryPlanner() )->generate_plan( $params );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $story_id && Capabilities::can_edit_story( $story_id ) ) {
			update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $result ) ) );
			update_post_meta( $story_id, '_rse_generation_status', 'generated' );
			update_post_meta( $story_id, '_rse_approval_status', 'pending' );
		}

		( new Logger() )->log( 'story_plan_generated', array( 'story_id' => $story_id ) );

		return rest_ensure_response( $result );
	}

	public function generate_module( \WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$type   = sanitize_key( $this->param_text( $params, 'type' ) );
		$type   = $type ? $type : 'editorial_text';

		if ( ! in_array( $type, SchemaValidator::allowed_modules(), true ) ) {
			return new \WP_Error( 'rse_invalid_module_type', __( 'Unsupported module type.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$source_ids = isset( $params['source_paragraph_ids'] ) && is_array( $params['source_paragraph_ids'] ) ? array_filter( $params['source_paragraph_ids'], 'is_scalar' ) : array();
		$source_ids = array_values( array_map( 'sanitize_text_field', $source_ids ) );
		$module     = ModuleCatalog::starter_module( $type, $source_ids );

		if ( is_array( $params ) && isset( $params['heading'] ) && is_scalar( $params['heading'] ) ) {
			$module['heading'] = sanitize_text_field( (string) $params['heading'] );
		}

		if ( is_array( $params ) && isset( $params['body'] ) && is_scalar( $params['body'] ) ) {
			$module['body'] = Sanitizer::story_html( $params['body'] );
		}

		if ( is_array( $params ) && isset( $params['title'] ) && is_scalar( $params['title'] ) ) {
			$module['title'] = sanitize_text_field( (string) $params['title'] );
		}

		return rest_ensure_response( $module );
	}

	public function generate_image_prompt( \WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$brief  = $this->param_text( $params, 'brief' );
		$style  = isset( $params['style'] ) && is_array( $params['style'] ) ? $params['style'] : array();

		return rest_ensure_response(
			array(
				'prompt' => ( new ImagePromptGenerator() )->build_prompt( $brief, $style ),
			)
		);
	}

	public function generate_image( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'generate_image', 3, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$prompt = wp_strip_all_tags( $this->param_text( $params, 'prompt' ) );

		if ( '' === trim( $prompt ) ) {
			return new \WP_Error( 'rse_missing_prompt', __( 'Provide an image prompt.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		return $this->response_or_error( ( new OpenAIClient() )->generate_image( $prompt, $params ) );
	}

	public function generate_story_asset( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'generate_story_asset', 6, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params   = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );
		$asset_id = $this->param_text( $params, 'asset_id' );
		$prompt   = wp_strip_all_tags( $this->param_text( $params, 'prompt' ) );

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot generate media for this story.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$repository = new AssetRepository();
		$asset = $repository->find_asset( $story_id, $asset_id );
		if ( ! $asset || '' === trim( $prompt ) ) {
			return new \WP_Error( 'rse_invalid_generation_request', __( 'Choose a valid media slot and provide an image brief.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
		$schema_validation = SchemaValidator::validate( $schema );
		if ( empty( $schema_validation['valid'] ) ) {
			return new \WP_Error( 'rse_invalid_story_schema', __( 'This story schema is invalid and media cannot be generated until it is repaired.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}
		$style = isset( $schema['style'] ) && is_array( $schema['style'] ) ? $schema['style'] : array();
		$art_direction = StoryTreatments::normalise( isset( $schema['art_direction'] ) ? $schema['art_direction'] : array(), $schema );
		$treatment = StoryTreatments::get( $art_direction['treatment'] );
		$style['theme'] = $treatment['label'];
		$style['mood'] = $treatment['description'];
		$style['art_direction'] = implode(
			' ',
			array_filter(
				array(
					$art_direction['visual_language'],
					$art_direction['image_direction'],
					! empty( $style['accent_colour'] ) ? 'Use ' . sanitize_hex_color( $style['accent_colour'] ) . ' as the restrained accent colour.' : '',
					! empty( $style['secondary_colour'] ) ? 'Use ' . sanitize_hex_color( $style['secondary_colour'] ) . ' only as a supporting colour.' : '',
				)
			)
		);
		$final_prompt = false !== stripos( $prompt, 'House style:' ) ? $prompt : ( new ImagePromptGenerator() )->build_prompt( $prompt, $style );
		$response = ( new OpenAIClient() )->generate_image( $final_prompt, array( 'n' => 1, 'size' => '1536x1024', 'quality' => 'medium' ) );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$image = ! empty( $response['data'][0] ) && is_array( $response['data'][0] ) ? $response['data'][0] : array();
		$asset['provider']          = 'openai';
		$asset['status']            = 'generated';
		$asset['generation_prompt'] = $final_prompt;
		$asset['attribution']       = __( 'AI-generated image created with OpenAI', 'refresh-storyengine' );
		$asset['title']             = isset( $asset['title'] ) && $asset['title'] ? $asset['title'] : __( 'StoryEngine generated image', 'refresh-storyengine' );
		$asset_role                 = isset( $asset['role'] ) && is_scalar( $asset['role'] ) ? (string) $asset['role'] : 'this story section';
		$asset['alt']               = sprintf( __( 'Custom editorial graphic for %s', 'refresh-storyengine' ), str_replace( '_', ' ', $asset_role ) );
		foreach ( array( 'source_id', 'source_url', 'creator', 'creator_url', 'provider_url', 'download_location' ) as $stock_field ) {
			$asset[ $stock_field ] = '';
		}

		$importer = new MediaImporter();
		if ( ! empty( $image['b64_json'] ) && is_string( $image['b64_json'] ) ) {
			$attachment_id = $importer->import_base64_asset( $story_id, $asset, $image['b64_json'] );
		} elseif ( ! empty( $image['url'] ) && is_scalar( $image['url'] ) ) {
			$asset['url'] = esc_url_raw( (string) $image['url'], array( 'https' ) );
			if ( ! $asset['url'] ) {
				return new \WP_Error( 'rse_generated_image_missing', __( 'OpenAI returned an invalid generated image URL.', 'refresh-storyengine' ), array( 'status' => 502 ) );
			}
			$saved = $repository->upsert_asset( $story_id, $asset );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$attachment_id = $importer->import_asset( $story_id, $asset_id );
		} else {
			return new \WP_Error( 'rse_generated_image_missing', __( 'OpenAI completed the request but did not return image data.', 'refresh-storyengine' ), array( 'status' => 502 ) );
		}

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		return rest_ensure_response( array( 'attachment_id' => $attachment_id, 'asset' => $repository->find_asset( $story_id, $asset_id ) ) );
	}

	public function search_wp_media( \WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$query  = $this->param_text( $params, 'query' );

		return rest_ensure_response( ( new MediaLibrarySearch() )->search( $query, $params ) );
	}

	public function search_pexels( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'search_pexels', 20, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$query  = $this->param_text( $params, 'query' );
		$type   = sanitize_key( $this->param_text( $params, 'type' ) );
		$type   = $type ? $type : 'image';
		$client = new PexelsClient();
		$result = 'video' === $type ? $client->search_videos( $query, $params ) : $client->search_photos( $query, $params );

		return $this->response_or_error( $result );
	}

	public function search_unsplash( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'search_unsplash', 20, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$query  = $this->param_text( $params, 'query' );

		return $this->response_or_error( ( new UnsplashClient() )->search_photos( $query, $params ) );
	}

	public function import_asset( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'import_asset', 10, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params   = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );
		$asset_id = $this->param_text( $params, 'asset_id' );

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot edit this story.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$result = ( new MediaImporter() )->import_asset( $story_id, $asset_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( array( 'attachment_id' => $result, 'asset' => ( new AssetRepository() )->find_asset( $story_id, $asset_id ) ) );
	}

	public function enhance_asset( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'enhance_asset', 3, 10 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params   = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );
		$asset_id = $this->param_text( $params, 'asset_id' );
		$repository = new AssetRepository();
		$asset = $repository->find_asset( $story_id, $asset_id );

		if ( ! Capabilities::can_edit_story( $story_id ) || ! $asset || empty( $asset['wp_media_id'] ) ) {
			return new \WP_Error( 'rse_invalid_enhancement_request', __( 'Import the image into WordPress before enhancing it.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$attachment_id = is_numeric( $asset['wp_media_id'] ) ? absint( $asset['wp_media_id'] ) : 0;
		$file          = $attachment_id ? get_attached_file( $attachment_id ) : '';
		$bytes         = $file && is_file( $file ) ? filesize( $file ) : false;
		$mime          = $file && function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $file ) : '';
		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) || ! $file || ! is_readable( $file ) || false === $bytes || $bytes <= 0 || $bytes > 20 * MB_IN_BYTES || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), true ) ) {
			return new \WP_Error( 'rse_enhancement_file_unavailable', __( 'The image could not be prepared for Magnific, or it exceeds 20 MB.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$image_data = file_get_contents( $file );
		if ( false === $image_data ) {
			return new \WP_Error( 'rse_enhancement_file_unavailable', __( 'The image could not be prepared for Magnific, or it exceeds 20 MB.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$result = ( new MagnificClient() )->start_upscale(
			base64_encode( $image_data ),
			array(
				'prompt'        => $this->param_text( $params, 'prompt' ) ? $this->param_text( $params, 'prompt' ) : ( isset( $asset['query'] ) && is_scalar( $asset['query'] ) ? (string) $asset['query'] : '' ),
				'scale_factor'  => '2x',
				'optimized_for' => 'films_n_photography',
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$data = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		if ( empty( $data['task_id'] ) ) {
			return new \WP_Error( 'rse_magnific_task_missing', __( 'Magnific did not return an enhancement task.', 'refresh-storyengine' ), array( 'status' => 502 ) );
		}

		$asset['magnific_task_id'] = is_scalar( $data['task_id'] ) ? sanitize_text_field( (string) $data['task_id'] ) : '';
		$asset['magnific_status']  = isset( $data['status'] ) && is_scalar( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : 'in_progress';
		if ( ! $asset['magnific_task_id'] ) {
			return new \WP_Error( 'rse_magnific_task_missing', __( 'Magnific did not return a valid enhancement task.', 'refresh-storyengine' ), array( 'status' => 502 ) );
		}
		$saved = $repository->upsert_asset( $story_id, $asset );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return rest_ensure_response( array( 'task_id' => $asset['magnific_task_id'], 'status' => $asset['magnific_status'] ) );
	}

	public function enhance_asset_status( \WP_REST_Request $request ) {
		$params   = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );
		$asset_id = $this->param_text( $params, 'asset_id' );
		$repository = new AssetRepository();
		$asset = $repository->find_asset( $story_id, $asset_id );

		if ( ! Capabilities::can_edit_story( $story_id ) || ! $asset || empty( $asset['magnific_task_id'] ) ) {
			return new \WP_Error( 'rse_magnific_task_missing', __( 'No Magnific enhancement task was found for this image.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$result = ( new MagnificClient() )->get_upscale( $asset['magnific_task_id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$data   = isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array();
		$status = isset( $data['status'] ) && is_scalar( $data['status'] ) ? strtoupper( sanitize_text_field( (string) $data['status'] ) ) : 'IN_PROGRESS';
		$asset['magnific_status'] = strtolower( $status );

		$generated_url = isset( $data['generated'][0] ) && is_scalar( $data['generated'][0] ) ? esc_url_raw( (string) $data['generated'][0], array( 'https' ) ) : '';
		if ( 'COMPLETED' === $status && $generated_url ) {
			$asset['original_wp_media_id'] = $asset['wp_media_id'];
			$asset['enhanced_by']          = 'magnific';
			$asset['url']                  = $generated_url;
			$asset['status']               = 'generated';
			unset( $asset['download_location'] );
			$saved = $repository->upsert_asset( $story_id, $asset );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
			$attachment_id = ( new MediaImporter() )->import_asset( $story_id, $asset_id );
			if ( is_wp_error( $attachment_id ) ) {
				return $attachment_id;
			}
			return rest_ensure_response( array( 'status' => 'completed', 'attachment_id' => $attachment_id, 'asset' => $repository->find_asset( $story_id, $asset_id ) ) );
		}
		if ( 'COMPLETED' === $status ) {
			return new \WP_Error( 'rse_magnific_result_missing', __( 'Magnific completed the task without returning a valid HTTPS image URL.', 'refresh-storyengine' ), array( 'status' => 502 ) );
		}

		$saved = $repository->upsert_asset( $story_id, $asset );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return rest_ensure_response( array( 'status' => strtolower( $status ) ) );
	}

	public function approve_asset( \WP_REST_Request $request ) {
		return $this->change_asset_status( $request, 'approved' );
	}

	public function reject_asset( \WP_REST_Request $request ) {
		return $this->change_asset_status( $request, 'rejected' );
	}

	public function preview( \WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$raw_schema = is_array( $params ) && isset( $params['schema'] ) ? $params['schema'] : array();
		$limits = SchemaValidator::validate_resource_limits( $raw_schema );
		if ( empty( $limits['valid'] ) ) {
			return new \WP_Error( 'rse_story_schema_limits', __( 'Story preview exceeded StoryEngine schema safety limits.', 'refresh-storyengine' ), array( 'status' => 400, 'errors' => $limits['errors'] ) );
		}
		$schema = Sanitizer::story_schema( $raw_schema );
		$args   = isset( $params['args'] ) && is_array( $params['args'] ) ? $params['args'] : array();

		return rest_ensure_response(
			array(
				'html' => $this->renderer->render_schema( $schema, $args ),
			)
		);
	}

	public function create_demo_post( \WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot create a demo post for this story.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$creator = new DemoPostCreator();
		$post_id = $creator->create_for_story( $story_id );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return rest_ensure_response( $creator->response( $story_id, $post_id ) );
	}

	public function create_all_modules_demo( \WP_REST_Request $request ) {
		$story_id = ( new FixtureStorySeeder() )->seed( StoryPlanner::all_modules_schema(), '_rse_seed_all_modules' );

		if ( is_wp_error( $story_id ) ) {
			return $story_id;
		}

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot create a demo post for this story.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$creator = new DemoPostCreator();
		$post_id = $creator->create_for_story( $story_id, 'StoryEngine All-Module QA - ' );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		return rest_ensure_response( $creator->response( $story_id, $post_id ) );
	}

	public function stories() {
		$posts = get_posts(
			array(
				'post_type'      => RSE_POST_TYPE,
				'post_status'    => array( 'draft', 'private', 'publish' ),
				'posts_per_page' => 100,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		$stories = array();
		foreach ( $posts as $post ) {
			$schema = Json::decode( get_post_meta( $post->ID, '_rse_story_schema', true ) );
			$stories[] = array(
				'id'              => $post->ID,
				'title'           => get_the_title( $post ),
				'status'          => $post->post_status,
				'approval_status' => get_post_meta( $post->ID, '_rse_approval_status', true ),
				'modules_count'   => isset( $schema['modules'] ) && is_array( $schema['modules'] ) ? count( $schema['modules'] ) : 0,
				'assets_count'    => isset( $schema['assets'] ) && is_array( $schema['assets'] ) ? count( $schema['assets'] ) : 0,
				'shortcode'       => '[refresh_story id="' . $post->ID . '"]',
				'edit_link'       => get_edit_post_link( $post->ID, 'raw' ),
			);
		}

		return rest_ensure_response( $stories );
	}

	public function get_story( \WP_REST_Request $request ) {
		$story_id = absint( $request['id'] );
		$post = get_post( $story_id );

		if ( ! $post || RSE_POST_TYPE !== $post->post_type ) {
			return new \WP_Error( 'rse_story_not_found', __( 'Story was not found.', 'refresh-storyengine' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response(
			array(
				'id'     => $story_id,
				'title'  => get_the_title( $post ),
				'status' => $post->post_status,
				'schema' => Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) ),
			)
		);
	}

	public function update_story( \WP_REST_Request $request ) {
		$story_id = absint( $request['id'] );

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot edit this story.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$params = $request->get_json_params();
		$raw_schema = is_array( $params ) && isset( $params['schema'] ) ? $params['schema'] : array();
		$limits = SchemaValidator::validate_resource_limits( $raw_schema );
		if ( empty( $limits['valid'] ) ) {
			return new \WP_Error( 'rse_story_schema_limits', __( 'Story schema exceeded StoryEngine safety limits.', 'refresh-storyengine' ), array( 'status' => 400, 'errors' => $limits['errors'] ) );
		}
		$schema = Sanitizer::story_schema( $raw_schema );
		$validation = SchemaValidator::validate( $schema );

		if ( empty( $validation['valid'] ) ) {
			return new \WP_Error( 'rse_invalid_story_schema', __( 'Story schema is invalid.', 'refresh-storyengine' ), array( 'status' => 400, 'errors' => $validation['errors'] ) );
		}

		update_post_meta( $story_id, '_rse_story_schema', wp_slash( Json::encode( $schema ) ) );
		update_post_meta( $story_id, '_rse_story_version', isset( $schema['version'] ) ? sanitize_text_field( $schema['version'] ) : SchemaValidator::VERSION );

		if ( is_array( $params ) && isset( $params['title'] ) && is_scalar( $params['title'] ) ) {
			wp_update_post(
				array(
					'ID'         => $story_id,
					'post_title' => sanitize_text_field( (string) $params['title'] ),
				)
			);
		}

		return rest_ensure_response(
			array(
				'id'     => $story_id,
				'schema' => $schema,
			)
		);
	}

	public function scan_theme( \WP_REST_Request $request ) {
		$options  = ( new Options() )->all();
		$theme    = wp_get_theme();
		$homepage = $this->homepage_design_tokens();
		$theme_colours = $this->theme_colours();
		$colours       = array_values( array_unique( array_merge( $homepage['colours'], $theme_colours ) ) );
		$colour_scores = isset( $homepage['colour_scores'] ) && is_array( $homepage['colour_scores'] ) ? $homepage['colour_scores'] : array();
		foreach ( $theme_colours as $theme_colour ) {
			$colour_scores[ $theme_colour ] = isset( $colour_scores[ $theme_colour ] ) ? $colour_scores[ $theme_colour ] + 1 : 1;
		}

		$background = $homepage['background'] ? $homepage['background'] : $this->normalise_hex( get_background_color() );
		$light      = $this->first_surface_colour( $colours );
		$dark       = $this->first_text_colour( $colours );
		$accent     = $this->first_colourful_colour( $colours, 0, $colour_scores );
		$secondary  = $this->first_colourful_colour( $colours, 0, $colour_scores, array( $accent ) );
		$secondary  = $this->harmonised_secondary_colour( $accent, $secondary, $colour_scores );
		$muted      = $this->first_muted_colour( $colours );
		$body_font_stack = $homepage['font_stack'] ? $homepage['font_stack'] : $this->theme_font_stack( $options['body_font_stack'] );
		$display_font_stack = $homepage['display_font_stack'] ? $homepage['display_font_stack'] : $this->theme_font_stack( $options['display_font_stack'] );
		$highlight  = $accent ? $this->complementary_colour( $accent ) : $options['default_highlight_colour'];

		$settings = array(
			'default_brand_name'        => get_bloginfo( 'name' ) ? get_bloginfo( 'name' ) : $options['default_brand_name'],
			'default_accent_colour'     => $accent ? $accent : $options['default_accent_colour'],
			'default_secondary_colour'  => $secondary ? $secondary : $options['default_secondary_colour'],
			'default_highlight_colour'  => $highlight ? $highlight : $options['default_highlight_colour'],
			'default_gradient_start_colour' => $accent ? $accent : $options['default_gradient_start_colour'],
			'default_gradient_end_colour' => $secondary ? $secondary : $options['default_gradient_end_colour'],
			'default_background_colour' => $background ? $background : ( $light ? $light : $options['default_background_colour'] ),
			'default_surface_colour'    => $light ? $light : $options['default_surface_colour'],
			'default_text_colour'       => $dark ? $dark : $options['default_text_colour'],
			'default_muted_colour'      => $muted ? $muted : $options['default_muted_colour'],
			'font_stack'                => $body_font_stack,
			'body_font_stack'           => $body_font_stack,
			'display_font_stack'        => $display_font_stack,
		);

		return rest_ensure_response(
			array(
				'message'  => __( 'Host site scan ready. Review the filled brand defaults, then save.', 'refresh-storyengine' ),
				'settings' => $settings,
				'source'   => array(
					'theme'                  => $theme->get( 'Name' ),
					'stylesheet'             => get_stylesheet(),
					'homepage'               => home_url( '/' ),
					'homepage_scanned'       => ! empty( $homepage['scanned'] ),
					'homepage_colour_count'  => count( $homepage['colours'] ),
					'stylesheet_scan_count'  => absint( $homepage['stylesheet_count'] ),
					'combined_colour_count'  => count( $colours ),
				),
			)
		);
	}

	public function test_openai( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'test_openai', 5, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$result = ( new OpenAIClient() )->test_connection( $this->temporary_setting( $params, 'openai_api_key' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'OpenAI connection OK.', 'refresh-storyengine' ),
			)
		);
	}

	public function test_pexels( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'test_pexels', 5, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$result = ( new PexelsClient() )->test_connection( $this->temporary_setting( $params, 'pexels_api_key' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'Pexels connection OK.', 'refresh-storyengine' ),
			)
		);
	}

	public function test_unsplash( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'test_unsplash', 5, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$result = ( new UnsplashClient() )->test_connection( $this->temporary_setting( $params, 'unsplash_access_key' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'Unsplash connection OK.', 'refresh-storyengine' ),
			)
		);
	}

	public function test_magnific( \WP_REST_Request $request ) {
		$limited = $this->rate_limit( 'test_magnific', 5, 5 * MINUTE_IN_SECONDS );
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$params = $request->get_json_params();
		$api_key = $this->temporary_setting( $params, 'magnific_api_key' );
		$result = class_exists( MagnificClient::class )
			? ( new MagnificClient() )->test_connection( $api_key )
			: $this->test_magnific_connection_direct( $api_key );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => __( 'Magnific connection OK.', 'refresh-storyengine' ),
			)
		);
	}

	public function can_create_story() {
		return is_user_logged_in() && Capabilities::can_create_story();
	}

	public function can_import_media() {
		return is_user_logged_in() && Capabilities::can_import_media();
	}

	public function can_manage_settings() {
		return is_user_logged_in() && Capabilities::can_manage_settings();
	}

	public function can_edit_story_request( \WP_REST_Request $request ) {
		return is_user_logged_in() && Capabilities::can_edit_story( absint( $request['id'] ) );
	}

	private function change_asset_status( \WP_REST_Request $request, $status ) {
		$params   = $request->get_json_params();
		$story_id = $this->param_absint( $params, 'story_id' );
		$asset_id = $this->param_text( $params, 'asset_id' );

		if ( ! Capabilities::can_edit_story( $story_id ) ) {
			return new \WP_Error( 'rse_forbidden', __( 'You cannot edit this story.', 'refresh-storyengine' ), array( 'status' => 403 ) );
		}

		$repository = new AssetRepository();
		$current_asset = $repository->find_asset( $story_id, $asset_id );
		if ( ! $current_asset ) {
			return new \WP_Error( 'rse_asset_not_found', __( 'Asset was not found in this story.', 'refresh-storyengine' ), array( 'status' => 404 ) );
		}

		if ( ! empty( $params['asset'] ) && is_array( $params['asset'] ) ) {
			$asset_limits = SchemaValidator::validate_resource_limits( $params['asset'] );
			if ( empty( $asset_limits['valid'] ) ) {
				return new \WP_Error( 'rse_asset_limits', __( 'The selected media exceeded StoryEngine safety limits.', 'refresh-storyengine' ), array( 'status' => 400, 'errors' => $asset_limits['errors'] ) );
			}
			$asset = Sanitizer::recursive( $params['asset'] );
			if ( empty( $asset['id'] ) || ! is_scalar( $asset['id'] ) || (string) $asset['id'] !== (string) $asset_id ) {
				return new \WP_Error( 'rse_invalid_asset', __( 'The selected media did not match this story asset slot.', 'refresh-storyengine' ), array( 'status' => 400 ) );
			}
			$asset['id'] = $current_asset['id'];
			foreach ( array( 'provider_url', 'download_location', 'creator', 'creator_url', 'source_url', 'source_id', 'attribution', 'wp_media_id', 'mime_type', 'optimisation', 'enhanced_by', 'magnific_task_id', 'magnific_status' ) as $provider_field ) {
				if ( ! array_key_exists( $provider_field, $asset ) ) {
					$asset[ $provider_field ] = '';
				}
			}
			$asset['status'] = 'approved' === $status && 'wordpress' === ( isset( $asset['provider'] ) ? $asset['provider'] : '' ) && ! empty( $asset['wp_media_id'] ) ? 'imported' : $status;
			$this->track_unsplash_approval( $asset, $status );
			$result = $repository->upsert_asset( $story_id, $asset );
		} else {
			if ( 'approved' === $status ) {
				$asset = $repository->find_asset( $story_id, $asset_id );
				$this->track_unsplash_approval( $asset, $status );
			}
			$result = $repository->update_status( $story_id, $asset_id, $status );
		}

		return $this->response_or_error( $result );
	}

	private function route( $path, $method, $callback, $permission ) {
		register_rest_route(
			self::NAMESPACE,
			$path,
			array(
				'methods'             => $method,
				'callback'            => array( $this, $callback ),
				'permission_callback' => array( $this, $permission ),
			)
		);
	}

	private function response_or_error( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	private function rate_limit( $bucket, $limit, $window ) {
		return ( new RateLimiter() )->check( $bucket, $limit, $window );
	}

	private function temporary_setting( $params, $key ) {
		if ( ! is_array( $params ) || empty( $params['settings'] ) || ! is_array( $params['settings'] ) ) {
			return '';
		}

		$value = isset( $params['settings'][ $key ] ) && is_scalar( $params['settings'][ $key ] ) ? sanitize_text_field( (string) $params['settings'][ $key ] ) : '';
		return preg_match( '/^\*{4,}/', $value ) ? '' : $value;
	}

	private function param_absint( $params, $key ) {
		if ( ! is_array( $params ) || ! isset( $params[ $key ] ) || ! is_scalar( $params[ $key ] ) || ! is_numeric( $params[ $key ] ) ) {
			return 0;
		}

		return absint( $params[ $key ] );
	}

	private function param_text( $params, $key ) {
		if ( ! is_array( $params ) || ! isset( $params[ $key ] ) || ! is_scalar( $params[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( (string) $params[ $key ] );
	}

	private function theme_colours() {
		$colours = array();

		if ( function_exists( 'wp_get_global_settings' ) ) {
			$palette = wp_get_global_settings( array( 'color', 'palette' ) );
			if ( is_array( $palette ) ) {
				if ( ! empty( $palette['theme'] ) ) {
					$this->append_palette_colours( $colours, $palette['theme'] );
				}
				if ( ! empty( $palette['custom'] ) ) {
					$this->append_palette_colours( $colours, $palette['custom'] );
				}
			}
		}

		$support = get_theme_support( 'editor-color-palette' );
		if ( is_array( $support ) && isset( $support[0] ) && is_array( $support[0] ) ) {
			$this->append_palette_colours( $colours, $support[0] );
		}

		return array_values( array_unique( $colours ) );
	}

	private function homepage_design_tokens() {
		$tokens = array(
			'scanned'          => false,
			'colours'          => array(),
			'colour_scores'    => array(),
			'font_stack'       => '',
			'display_font_stack' => '',
			'background'       => '',
			'stylesheet_count' => 0,
		);

		$response = wp_safe_remote_get(
			home_url( '/' ),
			array(
				'timeout'             => 6,
				'redirection'         => 3,
				'limit_response_size' => 450000,
				'user-agent'          => 'RefreshStoryEngine/' . RSE_VERSION . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $tokens;
		}

		$html = wp_remote_retrieve_body( $response );
		if ( '' === trim( (string) $html ) ) {
			return $tokens;
		}

		$tokens['scanned'] = true;
		$css              = $this->homepage_inline_css( $html );

		foreach ( $this->homepage_stylesheet_urls( $html ) as $url ) {
			$stylesheet = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 4,
					'redirection'         => 2,
					'limit_response_size' => 250000,
					'user-agent'          => 'RefreshStoryEngine/' . RSE_VERSION . '; ' . home_url( '/' ),
				)
			);

			if ( is_wp_error( $stylesheet ) ) {
				continue;
			}

			$body = wp_remote_retrieve_body( $stylesheet );
			if ( $body ) {
				$css .= "\n" . $body;
				++$tokens['stylesheet_count'];
			}
		}

		$this->append_colours_from_text( $tokens['colours'], $html . "\n" . $css );
		$tokens['colour_scores'] = $this->score_colours_from_text( $html . "\n" . $css, $tokens['colours'] );
		$tokens['background'] = $this->homepage_background_colour( $css );
		$tokens['font_stack'] = $this->homepage_font_stack( $html, $css );
		$tokens['display_font_stack'] = $this->homepage_heading_font_stack( $css );
		$tokens['colours']    = array_values( array_unique( $tokens['colours'] ) );

		return $tokens;
	}

	private function homepage_inline_css( $html ) {
		$css = '';

		if ( preg_match_all( '/<style\b[^>]*>(.*?)<\/style>/is', $html, $matches ) ) {
			$css .= "\n" . implode( "\n", $matches[1] );
		}

		if ( preg_match_all( '/\sstyle=(["\'])(.*?)\1/is', $html, $matches ) ) {
			$css .= "\n" . implode( ";\n", $matches[2] );
		}

		return html_entity_decode( $css, ENT_QUOTES, get_bloginfo( 'charset' ) );
	}

	private function homepage_stylesheet_urls( $html ) {
		$urls = array();

		if ( ! preg_match_all( '/<link\b[^>]*>/i', $html, $matches ) ) {
			return $urls;
		}

		foreach ( $matches[0] as $tag ) {
			if ( ! preg_match( '/rel=(["\'])([^"\']*)\1/i', $tag, $rel_match ) || false === stripos( $rel_match[2], 'stylesheet' ) ) {
				continue;
			}

			if ( ! preg_match( '/href=(["\'])([^"\']+)\1/i', $tag, $href_match ) ) {
				continue;
			}

			$url = $this->normalise_homepage_url( html_entity_decode( $href_match[2], ENT_QUOTES, get_bloginfo( 'charset' ) ) );
			if ( $url && ! in_array( $url, $urls, true ) ) {
				$urls[] = $url;
			}

			if ( count( $urls ) >= 6 ) {
				break;
			}
		}

		return $urls;
	}

	private function normalise_homepage_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
			return '';
		}

		if ( 0 === strpos( $url, '//' ) ) {
			$url = is_ssl() ? 'https:' . $url : 'http:' . $url;
		} elseif ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		} elseif ( ! preg_match( '/^https?:\/\//i', $url ) ) {
			$url = home_url( '/' . ltrim( $url, '/' ) );
		}

		$home_host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$url_host  = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! $home_host || ! $url_host || strtolower( $home_host ) !== strtolower( $url_host ) ) {
			return '';
		}

		return esc_url_raw( $url );
	}

	private function append_colours_from_text( &$colours, $text ) {
		if ( preg_match_all( '/#(?:[0-9a-f]{3}|[0-9a-f]{6})\b/i', $text, $matches ) ) {
			foreach ( $matches[0] as $match ) {
				$this->add_colour( $colours, $match );
			}
		}

		if ( preg_match_all( '/rgba?\(([^\)]+)\)/i', $text, $matches ) ) {
			foreach ( $matches[1] as $match ) {
				$hex = $this->rgb_to_hex( $match );
				if ( $hex ) {
					$this->add_colour( $colours, $hex );
				}
			}
		}
	}

	private function score_colours_from_text( $text, $colours ) {
		$scores = array();
		foreach ( $colours as $colour ) {
			$scores[ $colour ] = 0;
		}

		if ( empty( $scores ) ) {
			return $scores;
		}

		if ( ! preg_match_all( '/#(?:[0-9a-f]{3}|[0-9a-f]{6})\b|rgba?\([^\)]+\)/i', $text, $matches, PREG_OFFSET_CAPTURE ) ) {
			return $scores;
		}

		$text_length = strlen( $text );
		foreach ( $matches[0] as $match ) {
			$raw = $match[0];
			$offset = (int) $match[1];
			$colour = 0 === stripos( $raw, 'rgb' ) ? $this->rgb_to_hex( trim( preg_replace( '/^rgba?\(|\)$/i', '', $raw ) ) ) : $this->normalise_hex( $raw );

			if ( ! $colour || ! isset( $scores[ $colour ] ) ) {
				continue;
			}

			$context = strtolower( substr( $text, max( 0, $offset - 110 ), min( 240, $text_length - $offset + 110 ) ) );
			$score   = 1.0;

			if ( preg_match( '/background|background-color|gradient|border|box-shadow|fill|stroke/', $context ) ) {
				$score += 3.0;
			}

			if ( preg_match( '/button|btn|cta|primary|accent|highlight|menu|nav|hover|active/', $context ) ) {
				$score += 2.0;
			}

			if ( preg_match( '/color\s*:/', $context ) ) {
				$score += 0.5;
			}

			$luminance  = $this->colour_luminance( $colour );
			$saturation = $this->colour_saturation( $colour );
			if ( $saturation < 0.14 || $luminance <= 0.1 || $luminance >= 0.94 ) {
				$score *= 0.18;
			} else {
				$score += $saturation * 3;
			}

			$scores[ $colour ] += $score;
		}

		return $scores;
	}

	private function rgb_to_hex( $value ) {
		$parts = array_map( 'trim', explode( ',', $value ) );
		if ( count( $parts ) < 3 ) {
			return '';
		}

		$alpha = isset( $parts[3] ) ? (float) $parts[3] : 1;
		if ( $alpha < 0.2 ) {
			return '';
		}

		$rgb = array();
		for ( $i = 0; $i < 3; ++$i ) {
			$part = $parts[ $i ];
			if ( false !== strpos( $part, '%' ) ) {
				$value = (int) round( 255 * ( (float) $part / 100 ) );
			} else {
				$value = (int) round( (float) $part );
			}
			$rgb[] = max( 0, min( 255, $value ) );
		}

		return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
	}

	private function homepage_background_colour( $css ) {
		if ( preg_match( '/body[^{]*\{[^}]*background(?:-color)?\s*:\s*([^;}]+)/i', $css, $match ) ) {
			return $this->first_colour_from_text( $match[1] );
		}

		return '';
	}

	private function first_colour_from_text( $text ) {
		if ( preg_match( '/#(?:[0-9a-f]{3}|[0-9a-f]{6})\b/i', $text, $match ) ) {
			return $this->normalise_hex( $match[0] );
		}

		if ( preg_match( '/rgba?\(([^\)]+)\)/i', $text, $match ) ) {
			return $this->rgb_to_hex( $match[1] );
		}

		return '';
	}

	private function homepage_font_stack( $html, $css ) {
		$google = $this->google_font_stack( $html );
		if ( $google ) {
			return $google;
		}

		if ( preg_match( '/body[^{]*\{[^}]*font-family\s*:\s*([^;}]+)/i', $css, $match ) ) {
			$stack = $this->clean_font_stack( $match[1] );
			if ( $stack ) {
				return $stack;
			}
		}

		if ( preg_match_all( '/font-family\s*:\s*([^;}]+)/i', $css, $matches ) ) {
			foreach ( $matches[1] as $match ) {
				$stack = $this->clean_font_stack( $match );
				if ( $stack ) {
					return $stack;
				}
			}
		}

		return '';
	}

	private function homepage_heading_font_stack( $css ) {
		$patterns = array(
			'/(?:^|,|\})\s*(?:h1|h2|h3|\.h1|\.h2|\.h3|[^\{]*(?:title|heading))[^\{]*\{[^\}]*font-family\s*:\s*([^;}]+)/i',
			'/--(?:heading|display|title)[^:]*font(?:-family)?\s*:\s*([^;}]+)/i',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $css, $match ) ) {
				$stack = $this->clean_font_stack( $match[1] );
				if ( $stack ) {
					return $stack;
				}
			}
		}

		return '';
	}

	private function google_font_stack( $html ) {
		if ( ! preg_match_all( '/fonts\.googleapis\.com\/css[^"\']+/i', $html, $matches ) ) {
			return '';
		}

		foreach ( $matches[0] as $url ) {
			$query = wp_parse_url( html_entity_decode( $url, ENT_QUOTES, get_bloginfo( 'charset' ) ), PHP_URL_QUERY );
			if ( ! $query ) {
				continue;
			}

			parse_str( str_replace( '&amp;', '&', $query ), $params );
			if ( empty( $params['family'] ) ) {
				continue;
			}

			$families = is_array( $params['family'] ) ? $params['family'] : array( $params['family'] );
			foreach ( $families as $family ) {
				$family = preg_replace( '/:.*/', '', str_replace( '+', ' ', $family ) );
				$family = trim( sanitize_text_field( $family ) );
				if ( $family && ! $this->is_icon_font( $family ) ) {
					return '"' . $family . '", system-ui, sans-serif';
				}
			}
		}

		return '';
	}

	private function clean_font_stack( $stack ) {
		$stack = html_entity_decode( (string) $stack, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$stack = preg_replace( '/!important/i', '', $stack );
		$stack = trim( $stack );
		if ( '' === $stack || false !== stripos( $stack, 'var(' ) ) {
			return '';
		}

		$families = array();
		foreach ( explode( ',', $stack ) as $family ) {
			$family = trim( $family, " \t\n\r\0\x0B'\"" );
			if ( '' === $family || $this->is_icon_font( $family ) ) {
				continue;
			}

			$families[] = preg_match( '/\s/', $family ) ? '"' . sanitize_text_field( $family ) . '"' : sanitize_text_field( $family );
			if ( count( $families ) >= 3 ) {
				break;
			}
		}

		if ( empty( $families ) ) {
			return '';
		}

		$families[] = 'system-ui';
		$families[] = 'sans-serif';
		return implode( ', ', array_values( array_unique( $families ) ) );
	}

	private function is_icon_font( $family ) {
		return (bool) preg_match( '/icon|fontawesome|dashicons|eicons|revicons|woocommerce|vc_/i', (string) $family );
	}

	private function append_palette_colours( &$colours, $palette ) {
		if ( ! is_array( $palette ) ) {
			return;
		}

		if ( isset( $palette['color'] ) ) {
			$this->add_colour( $colours, $palette['color'] );
			return;
		}

		foreach ( $palette as $entry ) {
			$this->append_palette_colours( $colours, $entry );
		}
	}

	private function add_colour( &$colours, $value ) {
		$hex = $this->normalise_hex( $value );
		if ( $hex && ! in_array( $hex, $colours, true ) ) {
			$colours[] = $hex;
		}
	}

	private function normalise_hex( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		if ( '#' !== substr( $value, 0, 1 ) ) {
			$value = '#' . $value;
		}

		if ( function_exists( 'sanitize_hex_color' ) ) {
			$sanitized = sanitize_hex_color( $value );
			if ( ! $sanitized ) {
				return '';
			}

			$sanitized = strtolower( $sanitized );
			if ( 4 === strlen( $sanitized ) ) {
				$sanitized = '#' . $sanitized[1] . $sanitized[1] . $sanitized[2] . $sanitized[2] . $sanitized[3] . $sanitized[3];
			}

			return $sanitized;
		}

		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value ) ) {
			return '';
		}

		$value = strtolower( $value );
		if ( 4 === strlen( $value ) ) {
			$value = '#' . $value[1] . $value[1] . $value[2] . $value[2] . $value[3] . $value[3];
		}

		return $value;
	}

	private function first_colour_by_luminance( $colours, $prefer_light ) {
		foreach ( $colours as $colour ) {
			$luminance = $this->colour_luminance( $colour );
			if ( $prefer_light && $luminance >= 0.72 ) {
				return $colour;
			}

			if ( ! $prefer_light && $luminance <= 0.38 ) {
				return $colour;
			}
		}

		return '';
	}

	private function first_surface_colour( $colours ) {
		foreach ( $colours as $colour ) {
			$luminance  = $this->colour_luminance( $colour );
			$saturation = $this->colour_saturation( $colour );

			if ( $luminance >= 0.72 && $saturation <= 0.18 ) {
				return $colour;
			}
		}

		return $this->first_colour_by_luminance( $colours, true );
	}

	private function first_text_colour( $colours ) {
		foreach ( $colours as $colour ) {
			$luminance  = $this->colour_luminance( $colour );
			$saturation = $this->colour_saturation( $colour );

			if ( $luminance <= 0.38 && $saturation <= 0.18 ) {
				return $colour;
			}
		}

		return $this->first_colour_by_luminance( $colours, false );
	}

	private function first_colourful_colour( $colours, $offset = 0, $scores = array(), $exclude = array() ) {
		$candidates = array();
		$exclude    = array_filter( array_map( array( $this, 'normalise_hex' ), $exclude ) );

		foreach ( $colours as $index => $colour ) {
			$luminance  = $this->colour_luminance( $colour );
			$saturation = $this->colour_saturation( $colour );

			if ( in_array( $colour, $exclude, true ) || $saturation < 0.16 || $luminance <= 0.12 || $luminance >= 0.9 ) {
				continue;
			}

			$candidates[] = array(
				'colour' => $colour,
				'score'  => ( isset( $scores[ $colour ] ) ? (float) $scores[ $colour ] : 1 ) + ( $saturation * 4 ) - abs( 0.52 - $luminance ),
				'index'  => $index,
			);
		}

		usort(
			$candidates,
			static function ( $a, $b ) {
				if ( $a['score'] === $b['score'] ) {
					return $a['index'] <=> $b['index'];
				}
				return $a['score'] < $b['score'] ? 1 : -1;
			}
		);

		return isset( $candidates[ $offset ] ) ? $candidates[ $offset ]['colour'] : '';
	}

	private function harmonised_secondary_colour( $accent, $secondary, $scores ) {
		if ( ! $accent ) {
			return $secondary;
		}

		$accent_score    = isset( $scores[ $accent ] ) ? (float) $scores[ $accent ] : 1;
		$secondary_score = $secondary && isset( $scores[ $secondary ] ) ? (float) $scores[ $secondary ] : 0;
		$accent_rgb      = $this->colour_rgb( $accent );
		$secondary_rgb   = $secondary ? $this->colour_rgb( $secondary ) : array();
		$distance        = 0;
		if ( $accent_rgb && $secondary_rgb ) {
			$distance = sqrt(
				pow( $accent_rgb[0] - $secondary_rgb[0], 2 ) +
				pow( $accent_rgb[1] - $secondary_rgb[1], 2 ) +
				pow( $accent_rgb[2] - $secondary_rgb[2], 2 )
			) / 441.673;
		}

		if ( $secondary && $secondary_score >= max( 2, $accent_score * 0.35 ) && $distance >= 0.26 ) {
			return $secondary;
		}

		return $this->complementary_colour( $accent );
	}

	private function complementary_colour( $hex ) {
		$hsl = $this->colour_hsl( $hex );
		if ( empty( $hsl ) ) {
			return '';
		}

		$hsl[0] = fmod( $hsl[0] + 0.5, 1 );
		$hsl[1] = min( 0.72, max( 0.34, $hsl[1] ) );
		$hsl[2] = min( 0.62, max( 0.42, $hsl[2] ) );
		return $this->hsl_to_hex( $hsl[0], $hsl[1], $hsl[2] );
	}

	private function shade_colour( $hex, $amount ) {
		$rgb = $this->colour_rgb( $hex );
		if ( empty( $rgb ) ) {
			return '';
		}

		$target = $amount >= 0 ? 255 : 0;
		$amount = abs( (float) $amount );
		return sprintf(
			'#%02x%02x%02x',
			max( 0, min( 255, (int) round( $rgb[0] + ( ( $target - $rgb[0] ) * $amount ) ) ) ),
			max( 0, min( 255, (int) round( $rgb[1] + ( ( $target - $rgb[1] ) * $amount ) ) ) ),
			max( 0, min( 255, (int) round( $rgb[2] + ( ( $target - $rgb[2] ) * $amount ) ) ) )
		);
	}

	private function first_muted_colour( $colours ) {
		foreach ( $colours as $colour ) {
			$luminance  = $this->colour_luminance( $colour );
			$saturation = $this->colour_saturation( $colour );

			if ( $luminance >= 0.28 && $luminance <= 0.72 && $saturation <= 0.24 ) {
				return $colour;
			}
		}

		return '';
	}

	private function colour_luminance( $hex ) {
		$rgb = $this->colour_rgb( $hex );
		if ( empty( $rgb ) ) {
			return 0;
		}

		$r = $rgb[0] / 255;
		$g = $rgb[1] / 255;
		$b = $rgb[2] / 255;

		return ( 0.2126 * $r ) + ( 0.7152 * $g ) + ( 0.0722 * $b );
	}

	private function colour_saturation( $hex ) {
		$rgb = $this->colour_rgb( $hex );
		if ( empty( $rgb ) ) {
			return 0;
		}

		$max = max( $rgb );
		$min = min( $rgb );

		return 0 === $max ? 0 : ( $max - $min ) / $max;
	}

	private function colour_hsl( $hex ) {
		$rgb = $this->colour_rgb( $hex );
		if ( empty( $rgb ) ) {
			return array();
		}

		$r = $rgb[0] / 255;
		$g = $rgb[1] / 255;
		$b = $rgb[2] / 255;
		$max = max( $r, $g, $b );
		$min = min( $r, $g, $b );
		$h   = 0;
		$l   = ( $max + $min ) / 2;
		$d   = $max - $min;

		if ( 0 === $d ) {
			return array( 0, 0, $l );
		}

		$s = $d / ( 1 - abs( ( 2 * $l ) - 1 ) );
		if ( $max === $r ) {
			$h = fmod( ( ( $g - $b ) / $d ), 6 );
		} elseif ( $max === $g ) {
			$h = ( ( $b - $r ) / $d ) + 2;
		} else {
			$h = ( ( $r - $g ) / $d ) + 4;
		}

		$h /= 6;
		if ( $h < 0 ) {
			$h += 1;
		}

		return array( $h, $s, $l );
	}

	private function hsl_to_hex( $h, $s, $l ) {
		$c = ( 1 - abs( ( 2 * $l ) - 1 ) ) * $s;
		$x = $c * ( 1 - abs( fmod( $h * 6, 2 ) - 1 ) );
		$m = $l - ( $c / 2 );
		$r = 0;
		$g = 0;
		$b = 0;
		$sector = (int) floor( $h * 6 );

		switch ( $sector ) {
			case 0:
				$r = $c;
				$g = $x;
				break;
			case 1:
				$r = $x;
				$g = $c;
				break;
			case 2:
				$g = $c;
				$b = $x;
				break;
			case 3:
				$g = $x;
				$b = $c;
				break;
			case 4:
				$r = $x;
				$b = $c;
				break;
			default:
				$r = $c;
				$b = $x;
				break;
		}

		return sprintf(
			'#%02x%02x%02x',
			(int) round( ( $r + $m ) * 255 ),
			(int) round( ( $g + $m ) * 255 ),
			(int) round( ( $b + $m ) * 255 )
		);
	}

	private function colour_rgb( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 6 !== strlen( $hex ) ) {
			return array();
		}

		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	private function theme_font_stack( $fallback ) {
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$family = $this->first_font_family( wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) );
			if ( $family && false === strpos( $family, 'var(' ) ) {
				return sanitize_text_field( $family . ', ' . $fallback );
			}
		}

		return sanitize_text_field( $fallback );
	}

	private function first_font_family( $families ) {
		if ( ! is_array( $families ) ) {
			return '';
		}

		if ( isset( $families['fontFamily'] ) && is_string( $families['fontFamily'] ) ) {
			return trim( $families['fontFamily'] );
		}

		foreach ( $families as $family ) {
			$result = $this->first_font_family( $family );
			if ( $result ) {
				return $result;
			}
		}

		return '';
	}

	private function track_unsplash_approval( $asset, $status ) {
		if ( 'approved' !== $status || ! is_array( $asset ) || empty( $asset['download_location'] ) || empty( $asset['provider'] ) || 'unsplash' !== $asset['provider'] ) {
			return;
		}

		( new UnsplashClient() )->track_download( $asset['download_location'] );
	}

	private function test_magnific_connection_direct( $api_key = '' ) {
		$api_key = trim( (string) $api_key );

		if ( '' === $api_key || preg_match( '/^\*{4,}/', $api_key ) ) {
			$api_key = ( new \Refresh\StoryEngine\Support\Options() )->get_secret( 'magnific_api_key' );
		}

		if ( '' === $api_key ) {
			return new \WP_Error( 'rse_missing_magnific_key', __( 'Add a Magnific API key before testing Magnific.', 'refresh-storyengine' ), array( 'status' => 400 ) );
		}

		$response = ( new \Refresh\StoryEngine\Support\Http() )->request_json(
			'GET',
			'https://api.magnific.com/v1/resources',
			null,
			array(
				'x-magnific-api-key' => $api_key,
			)
		);

		( new Logger() )->log(
			'provider_test',
			array(
				'provider' => 'magnific',
				'status'   => is_wp_error( $response ) ? 'failed' : 'ok',
				'error'    => is_wp_error( $response ) ? $response->get_error_message() : '',
			)
		);

		return $response;
	}
}
