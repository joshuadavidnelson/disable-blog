<?php
/**
 * The plugin removes posts from core's REST API, so specs create them here.
 *
 * @package Disable_Blog\TestFixtures
 */

defined( 'ABSPATH' ) || exit;

// This directory is also mounted on the development site, which doesn't define
// the constant.
if ( ! defined( 'DWPB_TEST_FIXTURES' ) ) {
	return;
}

// No function_exists() guard: PHP hoists these functions, so it would always be
// true and skip the hooks below.

function dwpb_test_api_can_manage() {
	return current_user_can( 'manage_options' );
}

function dwpb_test_api_default_category_id() {
	return (int) get_option( 'default_category' );
}

function dwpb_test_api_describe_post_state( $post_id ) {
	$post = get_post( $post_id );

	if ( ! $post ) {
		return new WP_Error( 'dwpb_test_no_post', "No post {$post_id}.", array( 'status' => 404 ) );
	}

	return array(
		'id'            => $post->ID,
		'post_status'   => $post->post_status,
		'post_type'     => $post->post_type,
		'comments_open' => comments_open( $post ),
		'pings_open'    => pings_open( $post ),
		'permalink'     => get_permalink( $post ),
		'comment_count' => (int) $post->comment_count,
	);
}

function dwpb_test_api_setup() {

	$home_page = get_page_by_path( 'home', OBJECT, 'page' );

	if ( ! $home_page ) {
		$home_id = wp_insert_post(
			array(
				'post_title'  => 'Home',
				'post_name'   => 'home',
				'post_type'   => 'page',
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $home_id ) ) {
			return $home_id;
		}
	} else {
		$home_id = $home_page->ID;

		if ( 'publish' !== $home_page->post_status || 'Home' !== $home_page->post_title ) {
			$updated = wp_update_post(
				array(
					'ID'          => $home_id,
					'post_title'  => 'Home',
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
	}

	$blog_page = get_page_by_path( 'blog', OBJECT, 'page' );

	if ( ! $blog_page ) {
		$blog_id = wp_insert_post(
			array(
				'post_title'  => 'Blog',
				'post_name'   => 'blog',
				'post_type'   => 'page',
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $blog_id ) ) {
			return $blog_id;
		}
	} else {
		$blog_id = $blog_page->ID;

		if ( 'publish' !== $blog_page->post_status || 'Blog' !== $blog_page->post_title ) {
			$updated = wp_update_post(
				array(
					'ID'          => $blog_id,
					'post_title'  => 'Blog',
					'post_status' => 'publish',
				),
				true
			);

			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}
	}

	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $home_id );
	update_option( 'page_for_posts', $blog_id );
	update_option( 'permalink_structure', '/%postname%/' );
	flush_rewrite_rules( false );

	// Not normalized: home_url() has no trailing slash, get_permalink() does, and
	// specs check both.
	return array(
		'home_id'             => (int) $home_id,
		'blog_id'             => (int) $blog_id,
		'front_page_url'      => get_permalink( $home_id ),
		'home_url'            => home_url(),
		'permalink_structure' => get_option( 'permalink_structure' ),
	);
}

/**
 * WordPress 5.9 doesn't expose these settings in its REST API.
 */
function dwpb_test_api_set_reading_settings( WP_REST_Request $request ) {

	$previous = array(
		'show_on_front'  => get_option( 'show_on_front' ),
		'page_on_front'  => (int) get_option( 'page_on_front' ),
		'page_for_posts' => (int) get_option( 'page_for_posts' ),
	);

	if ( null !== $request->get_param( 'show_on_front' ) ) {
		update_option( 'show_on_front', (string) $request->get_param( 'show_on_front' ) );
	}

	if ( null !== $request->get_param( 'page_on_front' ) ) {
		update_option( 'page_on_front', (int) $request->get_param( 'page_on_front' ) );
	}

	if ( null !== $request->get_param( 'page_for_posts' ) ) {
		update_option( 'page_for_posts', (int) $request->get_param( 'page_for_posts' ) );
	}

	$current = array(
		'show_on_front'  => get_option( 'show_on_front' ),
		'page_on_front'  => (int) get_option( 'page_on_front' ),
		'page_for_posts' => (int) get_option( 'page_for_posts' ),
	);

	return array(
		'previous' => $previous,
		'current'  => $current,
	);
}

function dwpb_test_api_reset_content() {

	$home_id = (int) get_option( 'page_on_front' );
	$blog_id = (int) get_option( 'page_for_posts' );

	$deleted_posts = 0;
	// Not 'any', which would delete the block theme's templates and styles.
	$content_types = array_values(
		array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'page', 'attachment' ) )
	);
	$post_ids      = get_posts(
		array(
			'post_type'   => $content_types,
			'post_status' => 'any',
			'numberposts' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- cleanup must reach every row on a fixed-size test site.
			'fields'      => 'ids',
		)
	);

	foreach ( $post_ids as $post_id ) {
		if ( wp_delete_post( $post_id, true ) ) {
			++$deleted_posts;
		}
	}

	$deleted_pages = 0;
	$page_ids      = get_posts(
		array(
			'post_type'    => 'page',
			'post_status'  => 'any',
			'numberposts'  => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- cleanup must reach every row on a fixed-size test site.
			'fields'       => 'ids',
			'post__not_in' => array_values( array_filter( array( $home_id, $blog_id ) ) ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- fixed-size test site, not a VIP-scale query.
		)
	);

	foreach ( $page_ids as $page_id ) {
		if ( wp_delete_post( $page_id, true ) ) {
			++$deleted_pages;
		}
	}

	$deleted_comments = 0;
	$comment_ids      = get_comments( array( 'fields' => 'ids' ) );

	foreach ( $comment_ids as $comment_id ) {
		if ( wp_delete_comment( $comment_id, true ) ) {
			++$deleted_comments;
		}
	}

	$deleted_terms    = 0;
	$default_category = dwpb_test_api_default_category_id();
	$reset_taxonomies = array( 'category', 'post_tag' );

	foreach ( $reset_taxonomies as $taxonomy ) {
		$term_ids = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		if ( is_wp_error( $term_ids ) ) {
			return $term_ids;
		}

		foreach ( $term_ids as $term_id ) {
			if ( 'category' === $taxonomy && $default_category === (int) $term_id ) {
				continue;
			}

			$result = wp_delete_term( (int) $term_id, $taxonomy );

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			if ( true === $result ) {
				++$deleted_terms;
			}
		}
	}

	return array(
		'deleted_posts'    => $deleted_posts,
		'deleted_pages'    => $deleted_pages,
		'deleted_terms'    => $deleted_terms,
		'deleted_comments' => $deleted_comments,
	);
}

function dwpb_test_api_delete_all_posts() {

	$post_ids = get_posts(
		array(
			'post_type'   => 'post',
			'post_status' => 'any',
			'numberposts' => -1, // phpcs:ignore WordPressVIPMinimum.Performance.NoPaging.posts_per_page_numberposts -- cleanup must reach every row on a fixed-size test site.
			'fields'      => 'ids',
		)
	);

	$deleted = 0;

	foreach ( $post_ids as $post_id ) {
		if ( wp_delete_post( $post_id, true ) ) {
			++$deleted;
		}
	}

	return array( 'deleted' => $deleted );
}

/**
 * A missing id is not an error, since cleanup may run twice.
 */
function dwpb_test_api_delete_post( $post_id ) {

	if ( ! get_post( $post_id ) ) {
		return array(
			'deleted' => false,
			'id'      => $post_id,
		);
	}

	$result = wp_delete_post( $post_id, true );

	return array(
		'deleted' => (bool) $result,
		'id'      => $post_id,
	);
}

/**
 * A missing id is not an error, since cleanup may run twice.
 */
function dwpb_test_api_delete_term( $term_id ) {

	$term = get_term( $term_id );

	if ( ! $term instanceof WP_Term ) {
		return array(
			'deleted' => false,
			'id'      => $term_id,
		);
	}

	$result = wp_delete_term( $term_id, $term->taxonomy );

	return array(
		'deleted'  => true === $result,
		'id'       => $term_id,
		'taxonomy' => $term->taxonomy,
	);
}

function dwpb_test_api_create_post( WP_REST_Request $request ) {

	$post_args = array(
		'post_title'  => (string) $request->get_param( 'title' ),
		'post_status' => (string) $request->get_param( 'status' ),
		'post_type'   => (string) $request->get_param( 'post_type' ),
	);

	if ( null !== $request->get_param( 'content' ) ) {
		$post_args['post_content'] = (string) $request->get_param( 'content' );
	}

	if ( null !== $request->get_param( 'author' ) ) {
		$post_args['post_author'] = (int) $request->get_param( 'author' );
	} else {
		$post_args['post_author'] = get_current_user_id();
	}

	if ( null !== $request->get_param( 'comment_status' ) ) {
		$post_args['comment_status'] = (string) $request->get_param( 'comment_status' );
	}

	if ( null !== $request->get_param( 'ping_status' ) ) {
		$post_args['ping_status'] = (string) $request->get_param( 'ping_status' );
	}

	if ( null !== $request->get_param( 'post_date' ) ) {
		$post_args['post_date'] = (string) $request->get_param( 'post_date' );
	}

	$post_id = wp_insert_post( $post_args, true );

	if ( is_wp_error( $post_id ) ) {
		return $post_id;
	}

	$categories = $request->get_param( 'categories' );

	if ( ! empty( $categories ) && is_array( $categories ) ) {
		$set_categories = wp_set_post_terms( $post_id, array_map( 'intval', $categories ), 'category' );

		if ( is_wp_error( $set_categories ) ) {
			return $set_categories;
		}
	}

	$tags = $request->get_param( 'tags' );

	if ( ! empty( $tags ) && is_array( $tags ) ) {
		$set_tags = wp_set_post_terms( $post_id, array_map( 'intval', $tags ), 'post_tag' );

		if ( is_wp_error( $set_tags ) ) {
			return $set_tags;
		}
	}

	$post = get_post( $post_id );

	return array(
		'id'          => (int) $post_id,
		'permalink'   => get_permalink( $post_id ),
		'post_type'   => $post->post_type,
		'post_status' => $post->post_status,
	);
}

/**
 * Core's REST API refuses comment types other than `comment`.
 */
function dwpb_test_api_create_comment( WP_REST_Request $request ) {

	$post_id = (int) $request->get_param( 'post_id' );

	if ( ! get_post( $post_id ) ) {
		return new WP_Error( 'dwpb_test_no_post', "No post {$post_id}.", array( 'status' => 404 ) );
	}

	$approved = $request->get_param( 'approved' );
	$approved = ( null === $approved ) ? true : (bool) $approved;

	$type = sanitize_key( (string) $request->get_param( 'type' ) );

	$comment_id = wp_insert_comment(
		array(
			'comment_post_ID'      => $post_id,
			'comment_content'      => (string) $request->get_param( 'content' ),
			'comment_author'       => (string) $request->get_param( 'author_name' ),
			'comment_author_email' => (string) $request->get_param( 'author_email' ),
			'comment_approved'     => $approved ? 1 : 0,
			'comment_type'         => '' === $type ? 'comment' : $type,
			'comment_parent'       => (int) $request->get_param( 'parent' ),
		)
	);

	if ( ! $comment_id ) {
		return new WP_Error(
			'dwpb_test_comment_failed',
			"wp_insert_comment() returned falsey for post {$post_id}.",
			array( 'status' => 500 )
		);
	}

	$comment = get_comment( $comment_id );

	return array(
		'id'       => (int) $comment_id,
		'approved' => ( '1' === $comment->comment_approved ),
	);
}

function dwpb_test_api_create_term( WP_REST_Request $request ) {

	$taxonomy = (string) $request->get_param( 'taxonomy' );
	$name     = (string) $request->get_param( 'name' );

	if ( ! taxonomy_exists( $taxonomy ) ) {
		return new WP_Error(
			'dwpb_test_invalid_taxonomy',
			"Taxonomy '{$taxonomy}' does not exist.",
			array( 'status' => 400 )
		);
	}

	$inserted = wp_insert_term( $name, $taxonomy );

	if ( is_wp_error( $inserted ) ) {
		return $inserted;
	}

	$term_id = (int) $inserted['term_id'];
	$post_id = $request->get_param( 'assign_to' );

	if ( ! empty( $post_id ) ) {
		$assigned = wp_set_post_terms( (int) $post_id, array( $term_id ), $taxonomy, true );

		if ( is_wp_error( $assigned ) ) {
			return $assigned;
		}
	}

	$term = get_term( $term_id, $taxonomy );

	if ( is_wp_error( $term ) ) {
		return $term;
	}

	$link = get_term_link( $term );

	if ( is_wp_error( $link ) ) {
		return $link;
	}

	return array(
		'term_id' => $term_id,
		'slug'    => $term->slug,
		'link'    => $link,
	);
}

/**
 * Copied by hand, because the plugin prints these strings without a function
 * that returns them.
 */
function dwpb_test_api_strings() {

	$page_type_object         = get_post_type_object( 'page' );
	$users_pages_column_label = isset( $page_type_object->labels->name ) ? $page_type_object->labels->name : '';

	return array(
		'no_front_page_notice'      => __( 'Disable Blog is not fully active until a static page is selected for the site\'s homepage.', 'disable-blog' ),
		'front_equals_posts_notice' => __( 'Disable Blog requires a homepage that is different from the post page. The "posts page" will be redirected to the homepage.', 'disable-blog' ),
		'posts_page_edit_notice'    => __( 'You are currently editing the page that shows your latest posts, which is redirected to the homepage because the blog is disabled.', 'disable-blog' ),
		// Not translated in the plugin either.
		'press_this_disabled'       => '"Press This" functionality has been disabled.',
		'page_post_state'           => __( 'Redirected to the homepage', 'disable-blog' ),
		'users_pages_column_label'  => $users_pages_column_label,
		'homepage_settings_text'    => __( 'You can choose what\'s displayed on the homepage of your site. To set a static homepage, create or select the page below.', 'disable-blog' ),
	);
}

/**
 * The Widgets screen doesn't load with the pinned theme, which has no sidebars.
 */
function dwpb_test_api_widget_state() {
	global $wp_widget_factory;

	return array(
		'registered' => array_keys( $wp_widget_factory->widgets ),
	);
}

/**
 * Skips the check on the hook's name, which only a real hook can show. The
 * functions are in dwpb-test-filters.php, which loads after this file but
 * before any REST request runs.
 */
function dwpb_test_api_resolve_filter_override( WP_REST_Request $request ) {

	$override = $request->get_param( 'override' );
	$incoming = $request->get_param( 'incoming' );

	$resolved = dwpb_test_filters_resolve_spec( $override );

	if ( null === $resolved ) {
		return array(
			'skipped'  => true,
			'output'   => null,
			'priority' => null,
		);
	}

	return array(
		'skipped'  => false,
		'output'   => dwpb_test_filters_transform( $resolved['mode'], $resolved['value'], $incoming ),
		'priority' => $resolved['priority'],
	);
}

function dwpb_test_api_register_routes() {

	register_rest_route(
		'dwpb-test/v1',
		'/setup',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				$result = dwpb_test_api_setup();

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				return rest_ensure_response( $result );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/reset-content',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				$result = dwpb_test_api_reset_content();

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				return rest_ensure_response( $result );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/delete-all-posts',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				return rest_ensure_response( dwpb_test_api_delete_all_posts() );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/post/(?P<id>\d+)',
		array(
			'methods'             => 'DELETE',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function ( WP_REST_Request $request ) {
				return rest_ensure_response( dwpb_test_api_delete_post( (int) $request['id'] ) );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/term/(?P<id>\d+)',
		array(
			'methods'             => 'DELETE',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function ( WP_REST_Request $request ) {
				return rest_ensure_response( dwpb_test_api_delete_term( (int) $request['id'] ) );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/create-post',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'args'                => array(
				'title'          => array(
					'required' => true,
					'type'     => 'string',
				),
				'status'         => array(
					'type'    => 'string',
					'default' => 'publish',
				),
				'content'        => array(
					'type' => 'string',
				),
				'author'         => array(
					'type' => 'integer',
				),
				'comment_status' => array(
					'type' => 'string',
				),
				'ping_status'    => array(
					'type' => 'string',
				),
				'post_type'      => array(
					'type'    => 'string',
					'default' => 'post',
				),
				'post_date'      => array(
					'type' => 'string',
				),
				'categories'     => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
				'tags'           => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			),
			'callback'            => static function ( WP_REST_Request $request ) {
				$result = dwpb_test_api_create_post( $request );

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				return rest_ensure_response( $result );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/create-comment',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'args'                => array(
				'post_id'      => array(
					'required' => true,
					'type'     => 'integer',
				),
				'content'      => array(
					'type'    => 'string',
					'default' => '',
				),
				'approved'     => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'author_name'  => array(
					'type'    => 'string',
					'default' => '',
				),
				'author_email' => array(
					'type'    => 'string',
					'default' => '',
				),
				'type'         => array(
					'type'    => 'string',
					'default' => 'comment',
				),
				'parent'       => array(
					'type'    => 'integer',
					'default' => 0,
				),
			),
			'callback'            => static function ( WP_REST_Request $request ) {
				$result = dwpb_test_api_create_comment( $request );

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				return rest_ensure_response( $result );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/create-term',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'args'                => array(
				'taxonomy'  => array(
					'required' => true,
					'type'     => 'string',
				),
				'name'      => array(
					'required' => true,
					'type'     => 'string',
				),
				'assign_to' => array(
					'type' => 'integer',
				),
			),
			'callback'            => static function ( WP_REST_Request $request ) {
				$result = dwpb_test_api_create_term( $request );

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				return rest_ensure_response( $result );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/post-state/(?P<id>\d+)',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function ( WP_REST_Request $request ) {
				$result = dwpb_test_api_describe_post_state( (int) $request['id'] );

				if ( is_wp_error( $result ) ) {
					return $result;
				}

				return rest_ensure_response( $result );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/flush-rewrites',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				flush_rewrite_rules( false );

				return rest_ensure_response( array( 'flushed' => true ) );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/reading-settings',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'args'                => array(
				'show_on_front'  => array(
					'type' => 'string',
				),
				'page_on_front'  => array(
					'type' => 'integer',
				),
				'page_for_posts' => array(
					'type' => 'integer',
				),
			),
			'callback'            => static function ( WP_REST_Request $request ) {
				return rest_ensure_response( dwpb_test_api_set_reading_settings( $request ) );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/strings',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				return rest_ensure_response( dwpb_test_api_strings() );
			},
		)
	);

	register_rest_route(
		'dwpb-test/v1',
		'/widgets',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				return rest_ensure_response( dwpb_test_api_widget_state() );
			},
		)
	);

	// No required arguments, because core's check treats an explicit null as
	// missing and null is a valid value here.
	register_rest_route(
		'dwpb-test/v1',
		'/resolve-filter-override',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function ( WP_REST_Request $request ) {
				return rest_ensure_response( dwpb_test_api_resolve_filter_override( $request ) );
			},
		)
	);
}
add_action( 'rest_api_init', 'dwpb_test_api_register_routes' );
