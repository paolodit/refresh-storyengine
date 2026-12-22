<?php
/**
 * Discovery and editing support for linked blocks and shortcodes.
 *
 * @package RefreshStoryEngine
 */

namespace Refresh\StoryEngine\Publishing;

use Refresh\StoryEngine\Security\Capabilities;
use Refresh\StoryEngine\Support\Json;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class StoryMountManager {
	const MOUNT_META           = '_rse_mounted_story_id';
	const MANAGED_EXCERPT_META = '_rse_managed_excerpt';

	/**
	 * Prevent recursive save_post calls while an excerpt is being updated.
	 *
	 * @var bool
	 */
	private static $syncing = false;

	/**
	 * Story IDs discovered for posts during this request.
	 *
	 * @var array
	 */
	private static $post_story_ids = array();

	/**
	 * Mount maps keyed by the allowed post-status set.
	 *
	 * @var array
	 */
	private static $mount_maps = array();

	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'register_mount_meta_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'handle_mount_saved' ), 20, 3 );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_links' ), 90 );
		add_filter( 'get_the_excerpt', array( $this, 'filter_empty_excerpt' ), 5, 2 );
	}

	/**
	 * Return every StoryEngine story mounted in a WordPress post.
	 *
	 * @param int|\WP_Post $post Post object or ID.
	 * @return int[]
	 */
	public static function story_ids_for_post( $post ) {
		$post = get_post( $post );
		if ( ! $post || RSE_POST_TYPE === $post->post_type ) {
			return array();
		}

		$post_id = absint( $post->ID );
		if ( isset( self::$post_story_ids[ $post_id ] ) ) {
			return self::$post_story_ids[ $post_id ];
		}

		$ids = array_merge(
			self::shortcode_story_ids( (string) $post->post_content ),
			self::block_story_ids( (string) $post->post_content )
		);
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$ids = apply_filters( 'rse_mounted_story_ids', $ids, $post );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', is_array( $ids ) ? $ids : array() ) ) ) );

		self::$post_story_ids[ $post_id ] = $ids;
		return $ids;
	}

	/**
	 * Return the first story mounted in a post.
	 *
	 * The first story supplies the post excerpt when a page intentionally
	 * contains more than one StoryEngine mount.
	 *
	 * @param int|\WP_Post $post Post object or ID.
	 * @return int
	 */
	public static function primary_story_id_for_post( $post ) {
		$ids = self::story_ids_for_post( $post );
		return ! empty( $ids ) ? absint( $ids[0] ) : 0;
	}

	/**
	 * Find the most recently modified mount for a story.
	 *
	 * @param int   $story_id Story ID.
	 * @param array $statuses Allowed post statuses.
	 * @return int
	 */
	public static function find_mount_for_story( $story_id, $statuses = array( 'publish' ) ) {
		$mounts = self::mounts_for_story( $story_id, $statuses );
		return ! empty( $mounts ) ? absint( $mounts[0] ) : 0;
	}

	/**
	 * Synchronise every non-trash mount that still uses a managed excerpt.
	 *
	 * @param int $story_id Story ID.
	 */
	public static function sync_story_mounts( $story_id ) {
		$statuses = array( 'draft', 'pending', 'future', 'private', 'publish' );
		foreach ( self::mounts_for_story( $story_id, $statuses ) as $post_id ) {
			self::sync_post_excerpt( $post_id, $story_id );
		}
	}

	/**
	 * Produce a clean editorial excerpt without rendering story media HTML.
	 *
	 * @param int $story_id Story ID.
	 * @return string
	 */
	public static function excerpt_for_story( $story_id ) {
		$story_id = absint( $story_id );
		if ( ! $story_id || RSE_POST_TYPE !== get_post_type( $story_id ) ) {
			return '';
		}

		$schema = Json::decode( get_post_meta( $story_id, '_rse_story_schema', true ) );
		$candidates = array();

		if ( ! empty( $schema['meta']['summary'] ) ) {
			$candidates[] = $schema['meta']['summary'];
		}

		$review = Json::decode( get_post_meta( $story_id, '_rse_article_review', true ) );
		if ( ! empty( $review['summary'] ) ) {
			$candidates[] = $review['summary'];
		}

		if ( ! empty( $schema['meta']['reader_promise'] ) ) {
			$candidates[] = $schema['meta']['reader_promise'];
		}

		if ( ! empty( $schema['modules'] ) && is_array( $schema['modules'] ) ) {
			foreach ( $schema['modules'] as $module ) {
				if ( ! is_array( $module ) || empty( $module['type'] ) || 'editorial_hero' !== $module['type'] ) {
					continue;
				}
				if ( ! empty( $module['subtitle'] ) ) {
					$candidates[] = $module['subtitle'];
				}
				break;
			}
		}

		foreach ( $candidates as $candidate ) {
			$excerpt = self::plain_excerpt( $candidate );
			if ( '' !== $excerpt ) {
				return $excerpt;
			}
		}

		$source = self::plain_excerpt( get_post_meta( $story_id, '_rse_source_article', true ) );
		return $source ? wp_trim_words( $source, 55, '&hellip;' ) : '';
	}

	/**
	 * Add the mounted-story information card to any editable content type.
	 *
	 * @param string   $post_type Current post type.
	 * @param \WP_Post $post      Current post.
	 */
	public function register_mount_meta_box( $post_type, $post ) {
		if ( ! $post || RSE_POST_TYPE === $post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$story_ids = self::story_ids_for_post( $post );
		if ( empty( $story_ids ) ) {
			return;
		}

		foreach ( $story_ids as $story_id ) {
			if ( Capabilities::can_edit_story( $story_id ) ) {
				add_meta_box(
					'rse-mounted-story',
					__( 'StoryEngine story', 'refresh-storyengine' ),
					array( $this, 'render_mount_meta_box' ),
					$post_type,
					'side',
					'high'
				);
				return;
			}
		}
	}

	/**
	 * Render links that separate story editing from page-layout editing.
	 *
	 * @param \WP_Post $post Current post.
	 */
	public function render_mount_meta_box( $post ) {
		$story_ids = self::story_ids_for_post( $post );
		if ( empty( $story_ids ) ) {
			return;
		}

		$post_type = get_post_type_object( $post->post_type );
		$post_label = $post_type && ! empty( $post_type->labels->singular_name ) ? $post_type->labels->singular_name : __( 'post', 'refresh-storyengine' );
		?>
		<p><?php echo esc_html( sprintf( __( 'StoryEngine controls the story content and media. This %s controls the title, excerpt, template, and surrounding layout.', 'refresh-storyengine' ), strtolower( $post_label ) ) ); ?></p>
		<?php foreach ( $story_ids as $story_id ) : ?>
			<?php if ( ! Capabilities::can_edit_story( $story_id ) ) { continue; } ?>
			<div class="rse-mount-card">
				<strong><?php echo esc_html( get_the_title( $story_id ) ); ?></strong>
				<p class="rse-mount-card__status"><?php echo esc_html( 'publish' === get_post_status( $story_id ) ? __( 'Published story', 'refresh-storyengine' ) : __( 'Draft story', 'refresh-storyengine' ) ); ?></p>
				<p><a class="button button-primary" href="<?php echo esc_url( self::story_editor_url( $story_id ) ); ?>"><?php esc_html_e( 'Edit story content', 'refresh-storyengine' ); ?></a></p>
				<p><a class="button" href="<?php echo esc_url( self::media_editor_url( $story_id ) ); ?>"><?php esc_html_e( 'Replace story media', 'refresh-storyengine' ); ?></a></p>
			</div>
		<?php endforeach; ?>
		<?php
		$current_excerpt = trim( (string) $post->post_excerpt );
		$managed_excerpt = trim( (string) get_post_meta( $post->ID, self::MANAGED_EXCERPT_META, true ) );
		if ( $current_excerpt && ( ! $managed_excerpt || $current_excerpt !== $managed_excerpt ) ) {
			echo '<p class="description">' . esc_html__( 'This post has a manual WordPress excerpt. StoryEngine will preserve it.', 'refresh-storyengine' ) . '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'The excerpt is supplied from the StoryEngine summary until you write a manual WordPress excerpt.', 'refresh-storyengine' ) . '</p>';
		}
	}

	/**
	 * Track mounts and populate a clean explicit excerpt when a post is saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Saved post.
	 * @param bool     $update  Whether this is an update.
	 */
	public function handle_mount_saved( $post_id, $post, $update ) {
		unset( $update );
		$post_id = absint( $post_id );
		if ( self::$syncing || ! $post || RSE_POST_TYPE === $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		unset( self::$post_story_ids[ $post_id ] );
		self::$mount_maps = array();
		$story_ids = self::story_ids_for_post( $post );
		if ( empty( $story_ids ) ) {
			delete_post_meta( $post_id, self::MOUNT_META );
			delete_post_meta( $post_id, self::MANAGED_EXCERPT_META );
			return;
		}

		$story_id = absint( $story_ids[0] );
		update_post_meta( $post_id, self::MOUNT_META, $story_id );
		self::sync_post_excerpt( $post_id, $story_id );
	}

	/**
	 * Supply the story summary before WordPress trims rendered post content.
	 *
	 * @param string      $excerpt Existing excerpt.
	 * @param int|\WP_Post $post Post object or ID.
	 * @return string
	 */
	public function filter_empty_excerpt( $excerpt, $post = null ) {
		$post       = get_post( $post );
		$story_id   = self::primary_story_id_for_post( $post );
		$has_excerpt = '' !== trim( wp_strip_all_tags( (string) $excerpt ) );
		if ( $has_excerpt ) {
			$managed = $post ? trim( (string) get_post_meta( $post->ID, self::MANAGED_EXCERPT_META, true ) ) : '';
			if ( $story_id && $managed && trim( (string) $excerpt ) === $managed && ! Capabilities::can_view_story( $story_id ) ) {
				return '';
			}
			return $excerpt;
		}

		return $story_id && Capabilities::can_view_story( $story_id ) ? self::excerpt_for_story( $story_id ) : $excerpt;
	}

	/**
	 * Add an obvious route back from a live story.
	 *
	 * @param \WP_Admin_Bar $admin_bar WordPress admin bar.
	 */
	public function add_admin_bar_links( $admin_bar ) {
		if ( is_admin() || ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( ! $post || empty( $post->ID ) ) {
			return;
		}

		$story_ids = self::story_ids_for_post( $post );
		if ( empty( $story_ids ) ) {
			return;
		}
		$editable  = array_values( array_filter( $story_ids, array( 'Refresh\StoryEngine\Security\Capabilities', 'can_edit_story' ) ) );
		if ( empty( $editable ) && ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$admin_bar->add_node(
			array(
				'id'    => 'rse-storyengine',
				'title' => __( 'StoryEngine', 'refresh-storyengine' ),
				'href'  => ! empty( $editable ) ? self::story_editor_url( $editable[0] ) : self::mount_edit_url( $post ),
			)
		);

		if ( ! empty( $editable ) ) {
			$story_id = absint( $editable[0] );
			$admin_bar->add_node(
				array(
					'id'     => 'rse-edit-story-content',
					'parent' => 'rse-storyengine',
					'title'  => __( 'Edit story content', 'refresh-storyengine' ),
					'href'   => self::story_editor_url( $story_id ),
				)
			);
			$admin_bar->add_node(
				array(
					'id'     => 'rse-replace-story-media',
					'parent' => 'rse-storyengine',
					'title'  => __( 'Replace story media', 'refresh-storyengine' ),
					'href'   => self::media_editor_url( $story_id ),
				)
			);
		}

		if ( current_user_can( 'edit_post', $post->ID ) ) {
			$admin_bar->add_node(
				array(
					'id'     => 'rse-edit-post-layout',
					'parent' => 'rse-storyengine',
					'title'  => __( 'Edit post / layout', 'refresh-storyengine' ),
					'href'   => self::mount_edit_url( $post ),
				)
			);
		}
	}

	public static function story_editor_url( $story_id ) {
		return admin_url( 'admin.php?page=rse-story-editor&story_id=' . absint( $story_id ) );
	}

	public static function media_editor_url( $story_id ) {
		return admin_url( 'admin.php?page=rse-media-queue&story_id=' . absint( $story_id ) );
	}

	public static function mount_edit_url( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}

		$url = get_edit_post_link( $post->ID, 'raw' );

		return (string) apply_filters( 'rse_mount_edit_url', $url, $post );
	}

	/**
	 * Update a post excerpt only while StoryEngine still owns its current value.
	 *
	 * @param int $post_id  Mount post ID.
	 * @param int $story_id Story ID.
	 * @return bool
	 */
	private static function sync_post_excerpt( $post_id, $story_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		$current = trim( (string) $post->post_excerpt );
		$managed = trim( (string) get_post_meta( $post_id, self::MANAGED_EXCERPT_META, true ) );
		if ( 'publish' === $post->post_status && 'publish' !== get_post_status( $story_id ) ) {
			if ( $managed && $current === $managed ) {
				self::$syncing = true;
				wp_update_post( array( 'ID' => absint( $post_id ), 'post_excerpt' => '' ) );
				self::$syncing = false;
			}
			delete_post_meta( $post_id, self::MANAGED_EXCERPT_META );
			return false;
		}

		$excerpt = self::excerpt_for_story( $story_id );
		if ( '' === $excerpt ) {
			return false;
		}

		if ( '' !== $current && ( '' === $managed || $current !== $managed ) ) {
			delete_post_meta( $post_id, self::MANAGED_EXCERPT_META );
			return false;
		}

		if ( $current === $excerpt ) {
			update_post_meta( $post_id, self::MANAGED_EXCERPT_META, $excerpt );
			return true;
		}

		self::$syncing = true;
		$result = wp_update_post(
			array(
				'ID'           => absint( $post_id ),
				'post_excerpt' => $excerpt,
			),
			true
		);
		self::$syncing = false;

		if ( is_wp_error( $result ) ) {
			return false;
		}

		update_post_meta( $post_id, self::MANAGED_EXCERPT_META, $excerpt );
		return true;
	}

	/**
	 * Find candidate mounts in post content and tracked meta.
	 *
	 * @param int   $story_id Story ID.
	 * @param array $statuses Allowed statuses.
	 * @return int[]
	 */
	private static function mounts_for_story( $story_id, $statuses ) {
		$story_id = absint( $story_id );
		$statuses = array_values( array_filter( array_map( 'sanitize_key', (array) $statuses ) ) );
		if ( ! $story_id || empty( $statuses ) ) {
			return array();
		}
		sort( $statuses );
		$cache_key = implode( '|', $statuses );
		if ( isset( self::$mount_maps[ $cache_key ] ) ) {
			return isset( self::$mount_maps[ $cache_key ][ $story_id ] ) ? self::$mount_maps[ $cache_key ][ $story_id ] : array();
		}

		$candidates = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => $statuses,
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => self::MOUNT_META,
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_rse_demo_story_id',
						'compare' => 'EXISTS',
					),
				),
			)
		);

		global $wpdb;
		$shortcode_like = '%' . $wpdb->esc_like( '[refresh_story' ) . '%';
		$block_like     = '%' . $wpdb->esc_like( 'wp:refresh/story' ) . '%';
		$content_ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type <> %s AND post_status NOT IN ('trash', 'auto-draft', 'inherit') AND (post_content LIKE %s OR post_content LIKE %s) ORDER BY post_modified_gmt DESC LIMIT 500",
				RSE_POST_TYPE,
				$shortcode_like,
				$block_like
			)
		);
		$candidates = array_values( array_unique( array_map( 'absint', array_merge( (array) $candidates, (array) $content_ids ) ) ) );
		$mount_map  = array();
		foreach ( $candidates as $post_id ) {
			$post = get_post( $post_id );
			if ( ! $post || ! in_array( $post->post_status, $statuses, true ) || RSE_POST_TYPE === $post->post_type ) {
				continue;
			}
			unset( self::$post_story_ids[ $post_id ] );
			foreach ( self::story_ids_for_post( $post ) as $mounted_story_id ) {
				if ( ! isset( $mount_map[ $mounted_story_id ] ) ) {
					$mount_map[ $mounted_story_id ] = array();
				}
				$mount_map[ $mounted_story_id ][] = $post_id;
			}
		}

		self::$mount_maps[ $cache_key ] = $mount_map;
		return isset( $mount_map[ $story_id ] ) ? $mount_map[ $story_id ] : array();
	}

	private static function shortcode_story_ids( $content ) {
		$ids = array();
		if ( ! preg_match_all( '/\[refresh_story\b([^\]]*)\]/i', $content, $matches ) ) {
			return $ids;
		}

		foreach ( $matches[1] as $attribute_text ) {
			$attributes = shortcode_parse_atts( $attribute_text );
			if ( is_array( $attributes ) && ! empty( $attributes['id'] ) ) {
				$ids[] = absint( $attributes['id'] );
			}
		}
		return $ids;
	}

	private static function block_story_ids( $content ) {
		$ids = array();
		if ( function_exists( 'parse_blocks' ) ) {
			self::walk_blocks( parse_blocks( $content ), $ids );
			return $ids;
		}

		if ( preg_match_all( '/<!--\s+wp:refresh\/story\s+(\{.*?\})\s*\/?-->/s', $content, $matches ) ) {
			foreach ( $matches[1] as $json ) {
				$attributes = json_decode( $json, true );
				if ( is_array( $attributes ) && ! empty( $attributes['storyId'] ) ) {
					$ids[] = absint( $attributes['storyId'] );
				}
			}
		}
		return $ids;
	}

	private static function walk_blocks( $blocks, &$ids ) {
		foreach ( (array) $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			if ( isset( $block['blockName'] ) && 'refresh/story' === $block['blockName'] && ! empty( $block['attrs']['storyId'] ) ) {
				$ids[] = absint( $block['attrs']['storyId'] );
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				self::walk_blocks( $block['innerBlocks'], $ids );
			}
		}
	}

	private static function plain_excerpt( $value ) {
		$value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, get_bloginfo( 'charset' ) );
		return trim( preg_replace( '/\s+/u', ' ', $value ) );
	}
}
