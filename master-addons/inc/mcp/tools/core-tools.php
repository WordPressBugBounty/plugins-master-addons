<?php
/**
 * Phase 1 tools: read-only views of the site. Every tool checks its own
 * capability (Pipeline::permit) and, where it returns objects, each object
 * (read_post per post). Unreadable objects are reported as not found, so a
 * caller cannot probe for the existence of private content.
 *
 * @package MasterAddons
 */

namespace MasterAddons\Inc\Mcp\Tools;

use MasterAddons\Inc\Admin\Config;
use MasterAddons\Inc\Admin\Settings\Settings as Addon_Settings;
use MasterAddons\Inc\Classes\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only core tools.
 */
final class Core_Tools {

	const MAX_PER_PAGE  = 50;
	const DEFAULT_CHARS = 50000;
	const MAX_CHARS     = 200000;
	const EXCERPT_CHARS = 300;

	/**
	 * Widget catalog, built once per request (T16).
	 *
	 * @var array|null
	 */
	private static $catalog = null;

	/**
	 * Tool definitions.
	 *
	 * @return array[]
	 */
	public static function definitions() {
		$read_only = array(
			'readonly'    => true,
			'destructive' => false,
			'idempotent'  => true,
			'group'       => 'core',
		);

		$paging = array(
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => self::MAX_PER_PAGE,
				'default' => 20,
			),
		);

		return array(
			$read_only + array(
				'name'         => 'master-addons/get-site-info',
				'label'        => 'Get site info',
				'description'  => 'Site name, URLs, WordPress, theme, Elementor and Master Addons versions, locale and timezone. Call this first.',
				'capability'   => 'read',
				'input_schema' => self::object_schema( array() ),
				'method'       => 'site_info',
			),
			$read_only + array(
				'name'         => 'master-addons/get-current-user',
				'label'        => 'Get current user',
				'description'  => 'Who this connection acts as: user id, display name, roles, and which kinds of content it may read.',
				'capability'   => 'read',
				'input_schema' => self::object_schema( array() ),
				'method'       => 'current_user',
			),
			$read_only + array(
				'name'         => 'master-addons/list-post-types',
				'label'        => 'List post types',
				'description'  => 'Post types this user can list, with labels, counts by status and whether each is public.',
				'capability'   => 'edit_posts',
				'input_schema' => self::object_schema( array() ),
				'method'       => 'list_post_types',
			),
			$read_only + array(
				'name'         => 'master-addons/list-posts',
				'label'        => 'List posts',
				'description'  => 'Lists posts, pages or any listed post type, newest first. Returns only what this user may read; drafts and private items need the matching capability.',
				'capability'   => 'read',
				'input_schema' => self::object_schema(
					array_merge(
						array(
							'post_type'      => array(
								'type'      => 'string',
								'default'   => 'page',
								'maxLength' => 40,
							),
							'status'         => array(
								'type'    => 'string',
								'enum'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'any' ),
								'default' => 'publish',
							),
							'search'         => array(
								'type'      => 'string',
								'maxLength' => 200,
							),
							'elementor_only' => array(
								'type'        => 'boolean',
								'default'     => false,
								'description' => 'Only items built with Elementor.',
							),
						),
						$paging
					)
				),
				'method'       => 'list_posts',
			),
			$read_only + array(
				'name'         => 'master-addons/get-post',
				'label'        => 'Get post',
				'description'  => 'One post, page or other item by id: fields, terms, featured image, Elementor status and raw content.',
				'capability'   => 'read',
				'input_schema' => self::object_schema(
					array(
						'id'              => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'include_content' => array(
							'type'    => 'boolean',
							'default' => true,
						),
						'max_chars'       => array(
							'type'    => 'integer',
							'minimum' => 1000,
							'maximum' => self::MAX_CHARS,
							'default' => self::DEFAULT_CHARS,
						),
					),
					array( 'id' )
				),
				'method'       => 'get_post',
			),
			$read_only + array(
				'name'         => 'master-addons/list-terms',
				'label'        => 'List terms',
				'description'  => 'Categories, tags or terms of any public taxonomy.',
				'capability'   => 'read',
				'input_schema' => self::object_schema(
					array_merge(
						array(
							'taxonomy' => array(
								'type'      => 'string',
								'default'   => 'category',
								'maxLength' => 40,
							),
							'search'   => array(
								'type'      => 'string',
								'maxLength' => 200,
							),
						),
						$paging
					)
				),
				'method'       => 'list_terms',
			),
			$read_only + array(
				'name'         => 'master-addons/list-media',
				'label'        => 'List media',
				'description'  => 'Media library items, newest first, with URL, type, size and alt text.',
				'capability'   => 'upload_files',
				'input_schema' => self::object_schema(
					array_merge(
						array(
							'mime_type' => array(
								'type'        => 'string',
								'maxLength'   => 40,
								'description' => 'For example image or image/png.',
							),
							'search'    => array(
								'type'      => 'string',
								'maxLength' => 200,
							),
						),
						$paging
					)
				),
				'method'       => 'list_media',
			),
			$read_only + array(
				'name'         => 'master-addons/list-widgets',
				'label'        => 'List Master Addons widgets',
				'description'  => 'Master Addons widgets and extensions: key, title, group, whether it is on, and whether it needs Pro.',
				'capability'   => 'edit_posts',
				'input_schema' => self::object_schema(
					array(
						'kind'         => array(
							'type'    => 'string',
							'enum'    => array( 'widgets', 'extensions', 'all' ),
							'default' => 'all',
						),
						'enabled_only' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					)
				),
				'method'       => 'list_widgets',
			),
		);
	}

	/**
	 * An object schema with no extra properties.
	 *
	 * @param array    $properties Properties.
	 * @param string[] $required   Required keys.
	 * @return array
	 */
	private static function object_schema( array $properties, array $required = array() ) {
		$schema = array(
			'type'                 => 'object',
			'properties'           => empty( $properties ) ? new \stdClass() : $properties,
			'additionalProperties' => false,
		);
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}

	// ── Tools ────────────────────────────────────────────────────────────

	/**
	 * get-site-info.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function site_info( array $input ) {
		$theme = wp_get_theme();

		return Untrusted::result(
			array(
				'url'                => home_url( '/' ),
				'admin_url'          => admin_url(),
				'wordpress_version'  => get_bloginfo( 'version' ),
				'locale'             => get_locale(),
				'timezone'           => wp_timezone_string(),
				'is_multisite'       => is_multisite(),
				'permalink_structure' => (string) get_option( 'permalink_structure' ),
				'theme'              => array(
					'stylesheet' => $theme->get_stylesheet(),
					'version'    => (string) $theme->get( 'Version' ),
				),
				'elementor_version'  => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : null,
				'elementor_pro'      => defined( 'ELEMENTOR_PRO_VERSION' ),
				'master_addons'      => array(
					'version' => defined( 'JLTMA_VER' ) ? JLTMA_VER : null,
					'pro'     => Helper::jltma_premium(),
				),
				Untrusted::KEY       => Untrusted::fields(
					array(
						'site_name'   => get_bloginfo( 'name' ),
						'description' => get_bloginfo( 'description' ),
						'theme_name'  => (string) $theme->get( 'Name' ),
					)
				),
			)
		);
	}

	/**
	 * get-current-user.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function current_user( array $input ) {
		$user = wp_get_current_user();

		return array(
			'id'           => (int) $user->ID,
			'login'        => $user->user_login,
			'display_name' => $user->display_name,
			'roles'        => array_values( $user->roles ),
			'can'          => array(
				'read_private_posts' => current_user_can( 'read_private_posts' ),
				'edit_posts'         => current_user_can( 'edit_posts' ),
				'edit_others_posts'  => current_user_can( 'edit_others_posts' ),
				'upload_files'       => current_user_can( 'upload_files' ),
				'manage_options'     => current_user_can( 'manage_options' ),
			),
		);
	}

	/**
	 * list-post-types.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_post_types( array $input ) {
		$out = array();
		foreach ( self::listable_post_types() as $type ) {
			$counts = wp_count_posts( $type->name );
			$out[]  = array(
				'name'     => $type->name,
				'label'    => $type->label,
				'public'   => is_post_type_viewable( $type ),
				'counts'   => array(
					'publish' => isset( $counts->publish ) ? (int) $counts->publish : 0,
					'draft'   => current_user_can( $type->cap->edit_posts ) && isset( $counts->draft ) ? (int) $counts->draft : null,
					'private' => current_user_can( $type->cap->read_private_posts ) && isset( $counts->private ) ? (int) $counts->private : null,
				),
			);
		}
		return array( 'post_types' => $out );
	}

	/**
	 * list-posts.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_posts( array $input ) {
		$post_type = sanitize_key( isset( $input['post_type'] ) ? $input['post_type'] : 'page' );
		$type      = self::listable_post_type( $post_type );
		if ( null === $type ) {
			/* translators: %s: post type. */
			return new \WP_Error( 'jltma_mcp_unknown_post_type', sprintf( __( 'Unknown or unavailable post type "%s". Call master-addons-list-post-types.', 'master-addons' ), $post_type ) );
		}

		$requested = isset( $input['status'] ) ? $input['status'] : 'publish';
		$statuses  = self::allowed_statuses( $type, $requested );
		if ( empty( $statuses ) ) {
			/* translators: %s: status. */
			return new \WP_Error( 'jltma_mcp_forbidden', sprintf( __( 'You are not allowed to list %s items of this type.', 'master-addons' ), $requested ) );
		}

		$args = array(
			'post_type'              => $type->name,
			'post_status'            => $statuses,
			'posts_per_page'         => self::per_page( $input ),
			'paged'                  => self::page( $input ),
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'update_post_term_cache' => false,
		);
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}
		// Others' unpublished work needs edit_others_posts.
		if ( array_diff( $statuses, array( 'publish', 'private' ) ) && ! current_user_can( $type->cap->edit_others_posts ) ) {
			$args['author'] = get_current_user_id();
		}
		if ( ! empty( $input['elementor_only'] ) ) {
			$args['meta_key']   = '_elementor_edit_mode'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = 'builder'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		}

		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( self::can_read( $post ) ) {
				$items[] = self::summary( $post );
			}
		}

		return Untrusted::result(
			array(
				'post_type' => $type->name,
				'statuses'  => $statuses,
				'page'      => self::page( $input ),
				'total'     => (int) $query->found_posts,
				'pages'     => (int) $query->max_num_pages,
				'items'     => $items,
			)
		);
	}

	/**
	 * get-post.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_post( array $input ) {
		$post = get_post( isset( $input['id'] ) ? absint( $input['id'] ) : 0 );
		if ( ! $post || null === self::listable_post_type( $post->post_type ) || ! self::can_read( $post ) ) {
			return new \WP_Error( 'jltma_mcp_not_found', __( 'No readable item with that id.', 'master-addons' ) );
		}

		$out       = self::summary( $post );
		$can_edit  = current_user_can( 'edit_post', $post->ID );
		$protected = '' !== $post->post_password && ! $can_edit;

		$out['parent']         = (int) $post->post_parent;
		$out['menu_order']     = (int) $post->menu_order;
		$out['template']       = (string) get_page_template_slug( $post );
		$out['featured_image'] = self::featured_image( $post );
		$out['terms']          = self::terms( $post );
		$out['elementor']      = self::elementor_status( $post );

		if ( $protected ) {
			$out[ Untrusted::KEY ]['excerpt'] = '';
		} elseif ( ! isset( $input['include_content'] ) || $input['include_content'] ) {
			$max     = isset( $input['max_chars'] ) ? (int) $input['max_chars'] : self::DEFAULT_CHARS;
			$content = (string) $post->post_content;

			$out['content_chars']             = mb_strlen( $content );
			$out['content_truncated']         = $out['content_chars'] > $max;
			$out[ Untrusted::KEY ]['content'] = mb_substr( $content, 0, $max );
		}

		return Untrusted::result( $out );
	}

	/**
	 * list-terms.
	 *
	 * @param array $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_terms( array $input ) {
		$name     = sanitize_key( isset( $input['taxonomy'] ) ? $input['taxonomy'] : 'category' );
		$taxonomy = get_taxonomy( $name );
		if ( ! $taxonomy || ! ( $taxonomy->public || current_user_can( $taxonomy->cap->manage_terms ) ) ) {
			/* translators: %s: taxonomy. */
			return new \WP_Error( 'jltma_mcp_unknown_taxonomy', sprintf( __( 'Unknown or unavailable taxonomy "%s".', 'master-addons' ), $name ) );
		}

		$per_page = self::per_page( $input );
		$args     = array(
			'taxonomy'   => $taxonomy->name,
			'hide_empty' => false,
			'number'     => $per_page,
			'offset'     => ( self::page( $input ) - 1 ) * $per_page,
			'orderby'    => 'name',
		);
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = sanitize_text_field( $input['search'] );
		}

		$terms = get_terms( $args );
		if ( is_wp_error( $terms ) ) {
			return new \WP_Error( 'jltma_mcp_query_failed', $terms->get_error_message() );
		}

		$items = array();
		foreach ( $terms as $term ) {
			$items[] = array(
				'id'           => (int) $term->term_id,
				'slug'         => $term->slug,
				'parent'       => (int) $term->parent,
				'count'        => (int) $term->count,
				Untrusted::KEY => Untrusted::fields(
					array(
						'name'        => $term->name,
						'description' => $term->description,
					)
				),
			);
		}

		$count_args = $args;
		unset( $count_args['number'], $count_args['offset'] );

		return Untrusted::result(
			array(
				'taxonomy' => $taxonomy->name,
				'total'    => (int) wp_count_terms( $count_args ),
				'items'    => $items,
			)
		);
	}

	/**
	 * list-media.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_media( array $input ) {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => self::per_page( $input ),
			'paged'          => self::page( $input ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( ! empty( $input['mime_type'] ) ) {
			$args['post_mime_type'] = sanitize_mime_type( $input['mime_type'] );
		}
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}

		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			if ( ! current_user_can( 'read_post', $post->ID ) ) {
				continue;
			}
			$meta    = wp_get_attachment_metadata( $post->ID );
			$items[] = array(
				'id'           => (int) $post->ID,
				'mime_type'    => $post->post_mime_type,
				'url'          => wp_get_attachment_url( $post->ID ),
				'width'        => isset( $meta['width'] ) ? (int) $meta['width'] : null,
				'height'       => isset( $meta['height'] ) ? (int) $meta['height'] : null,
				'date'         => mysql_to_rfc3339( $post->post_date_gmt ),
				Untrusted::KEY => Untrusted::fields(
					array(
						'title'   => $post->post_title,
						'alt'     => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
						'caption' => $post->post_excerpt,
					)
				),
			);
		}

		return Untrusted::result(
			array(
				'page'  => self::page( $input ),
				'total' => (int) $query->found_posts,
				'items' => $items,
			)
		);
	}

	/**
	 * list-widgets.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function list_widgets( array $input ) {
		$kind         = isset( $input['kind'] ) ? $input['kind'] : 'all';
		$enabled_only = ! empty( $input['enabled_only'] );
		$catalog      = self::catalog();

		$out = array( 'pro_active' => $catalog['pro_active'] );
		foreach ( array( 'widgets', 'extensions' ) as $section ) {
			if ( 'all' !== $kind && $kind !== $section ) {
				continue;
			}
			$items           = $enabled_only ? array_values( array_filter( $catalog[ $section ], static function ( $item ) {
				return $item['enabled'];
			} ) ) : $catalog[ $section ];
			$out[ $section ] = $items;
		}
		return $out;
	}

	// ── Helpers ──────────────────────────────────────────────────────────

	/**
	 * Builds the widget catalog once per request. Config::get_config() is
	 * itself memoised; this keeps the projection from being rebuilt (T16).
	 *
	 * @return array
	 */
	private static function catalog() {
		if ( null !== self::$catalog ) {
			return self::$catalog;
		}

		$pro = (bool) Helper::jltma_premium();

		$project = static function ( array $items, $is_widget ) use ( $pro ) {
			$out = array();
			foreach ( $items as $key => $item ) {
				$is_pro  = ! empty( $item['is_pro'] );
				$enabled = $is_widget ? Addon_Settings::is_addon_enabled( $key ) : Addon_Settings::is_extension_enabled( $key );
				$out[]   = array(
					'key'       => (string) $key,
					'title'     => isset( $item['title'] ) ? (string) $item['title'] : (string) $key,
					'group'     => isset( $item['group'] ) ? (string) $item['group'] : '',
					'is_pro'    => $is_pro,
					'available' => ! $is_pro || $pro,
					'enabled'   => (bool) $enabled && ( ! $is_pro || $pro ),
					'docs_url'  => isset( $item['docs_url'] ) ? esc_url_raw( $item['docs_url'] ) : '',
				);
			}
			return $out;
		};

		self::$catalog = array(
			'pro_active' => $pro,
			'widgets'    => $project( Config::get_addons(), true ),
			'extensions' => $project( Config::get_extensions(), false ),
		);
		return self::$catalog;
	}

	/**
	 * Post types with an admin UI that this user can at least see.
	 *
	 * @return \WP_Post_Type[]
	 */
	private static function listable_post_types() {
		$out = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( 'attachment' === $type->name ) {
				continue;
			}
			if ( is_post_type_viewable( $type ) || current_user_can( $type->cap->edit_posts ) ) {
				$out[ $type->name ] = $type;
			}
		}
		return $out;
	}

	/**
	 * One listable post type, or null.
	 *
	 * @param string $name Name.
	 * @return \WP_Post_Type|null
	 */
	private static function listable_post_type( $name ) {
		$types = self::listable_post_types();
		return isset( $types[ $name ] ) ? $types[ $name ] : null;
	}

	/**
	 * Statuses this user may list for a post type.
	 *
	 * @param \WP_Post_Type $type      Type.
	 * @param string        $requested Requested status or "any".
	 * @return string[]
	 */
	private static function allowed_statuses( $type, $requested ) {
		$allowed = array();
		if ( is_post_type_viewable( $type ) || current_user_can( $type->cap->edit_posts ) ) {
			$allowed[] = 'publish';
		}
		if ( current_user_can( $type->cap->read_private_posts ) ) {
			$allowed[] = 'private';
		}
		if ( current_user_can( $type->cap->edit_posts ) ) {
			$allowed = array_merge( $allowed, array( 'draft', 'pending', 'future' ) );
		}
		return 'any' === $requested ? $allowed : array_values( array_intersect( $allowed, array( $requested ) ) );
	}

	/**
	 * Whether this user may read this post. Published items of a viewable
	 * type are public; everything else goes through read_post, which core
	 * maps to read_private_posts for private items and to edit_post for
	 * drafts, pending and scheduled ones.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function can_read( $post ) {
		if ( 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
			return true;
		}
		return current_user_can( 'read_post', $post->ID );
	}

	/**
	 * Common fields of a post.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private static function summary( $post ) {
		$author    = get_userdata( (int) $post->post_author );
		$protected = '' !== $post->post_password;

		return array(
			'id'                 => (int) $post->ID,
			'type'               => $post->post_type,
			'status'             => $post->post_status,
			'slug'               => $post->post_name,
			'link'               => get_permalink( $post ),
			'date'               => mysql_to_rfc3339( $post->post_date_gmt && '0000-00-00 00:00:00' !== $post->post_date_gmt ? $post->post_date_gmt : $post->post_date ),
			'modified'           => mysql_to_rfc3339( $post->post_modified_gmt && '0000-00-00 00:00:00' !== $post->post_modified_gmt ? $post->post_modified_gmt : $post->post_modified ),
			'author'             => array(
				'id'   => (int) $post->post_author,
				'name' => $author ? $author->display_name : '',
			),
			'password_protected' => $protected,
			'built_with_elementor' => 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true ),
			Untrusted::KEY       => Untrusted::fields(
				array(
					'title'   => get_the_title( $post ),
					'excerpt' => $protected ? '' : wp_html_excerpt( wp_strip_all_tags( '' !== $post->post_excerpt ? $post->post_excerpt : strip_shortcodes( $post->post_content ) ), self::EXCERPT_CHARS, '…' ),
				)
			),
		);
	}

	/**
	 * Featured image, if any.
	 *
	 * @param \WP_Post $post Post.
	 * @return array|null
	 */
	private static function featured_image( $post ) {
		$id = (int) get_post_thumbnail_id( $post );
		if ( ! $id ) {
			return null;
		}
		return array(
			'id'  => $id,
			'url' => wp_get_attachment_url( $id ),
		);
	}

	/**
	 * Terms of every taxonomy the post's type uses.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private static function terms( $post ) {
		$out = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( ! $taxonomy->public ) {
				continue;
			}
			$terms = get_the_terms( $post, $taxonomy->name );
			if ( ! is_array( $terms ) ) {
				continue;
			}
			$out[ $taxonomy->name ] = array_map(
				static function ( $term ) {
					return array(
						'id'   => (int) $term->term_id,
						'slug' => $term->slug,
					);
				},
				$terms
			);
		}
		return $out;
	}

	/**
	 * What Elementor knows about the post, without returning its data.
	 *
	 * @param \WP_Post $post Post.
	 * @return array
	 */
	private static function elementor_status( $post ) {
		$data = get_post_meta( $post->ID, '_elementor_data', true );
		return array(
			'edit_mode'     => (string) get_post_meta( $post->ID, '_elementor_edit_mode', true ),
			'template_type' => (string) get_post_meta( $post->ID, '_elementor_template_type', true ),
			'version'       => (string) get_post_meta( $post->ID, '_elementor_version', true ),
			'data_bytes'    => is_string( $data ) ? strlen( $data ) : 0,
		);
	}

	/**
	 * Requested page.
	 *
	 * @param array $input Input.
	 * @return int
	 */
	private static function page( array $input ) {
		return max( 1, isset( $input['page'] ) ? absint( $input['page'] ) : 1 );
	}

	/**
	 * Requested page size.
	 *
	 * @param array $input Input.
	 * @return int
	 */
	private static function per_page( array $input ) {
		return min( self::MAX_PER_PAGE, max( 1, isset( $input['per_page'] ) ? absint( $input['per_page'] ) : 20 ) );
	}
}
