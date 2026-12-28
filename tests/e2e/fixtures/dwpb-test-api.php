<?php
/**
 * The plugin removes posts from core's REST API, so specs create them here.
 *
 * @package Disable_Blog\TestFixtures
 */

defined( 'ABSPATH' ) || exit;

// Inert outside the test site: only .wp-env.test.json defines DWPB_TEST_FIXTURES.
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

function dwpb_test_api_describe_post_state( WP_REST_Request $request ) {

	$post_id = (int) $request['id'];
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

function dwpb_test_api_ensure_page( $title, $slug ) {
	$page = get_page_by_path( $slug, OBJECT, 'page' );

	return wp_insert_post(
		array(
			'ID'          => $page ? $page->ID : 0,
			'post_title'  => $title,
			'post_name'   => $slug,
			'post_type'   => 'page',
			'post_status' => 'publish',
		)
	);
}

function dwpb_test_api_setup() {

	$home_id = dwpb_test_api_ensure_page( 'Home', 'home' );
	$blog_id = dwpb_test_api_ensure_page( 'Blog', 'blog' );

	update_option( 'show_on_front', 'page' );
	update_option( 'page_on_front', $home_id );
	update_option( 'page_for_posts', $blog_id );
	update_option( 'permalink_structure', '/%postname%/' );
	update_option( 'posts_per_page', 10 );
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
	// 'post' is named because the plugin makes it non-public.
	$content_types = array_unique(
		array_merge(
			array( 'post' ),
			array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'page', 'attachment' ) )
		)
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

/**
 * A missing id is not an error, since cleanup may run twice.
 */
function dwpb_test_api_delete_post( WP_REST_Request $request ) {

	$post_id = (int) $request['id'];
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
function dwpb_test_api_delete_term( WP_REST_Request $request ) {

	$term_id = (int) $request['id'];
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
		'post_status' => (string) ( $request['status'] ?? 'publish' ),
		'post_type'   => (string) ( $request['post_type'] ?? 'post' ),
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
 * WordPress's REST API refuses comment types other than `comment`.
 */
function dwpb_test_api_create_comment( WP_REST_Request $request ) {

	$post_id = (int) $request->get_param( 'post_id' );

	if ( ! get_post( $post_id ) ) {
		return new WP_Error( 'dwpb_test_no_post', "No post {$post_id}.", array( 'status' => 404 ) );
	}

	$approved = $request->get_param( 'approved' );
	$approved = ( null === $approved ) ? true : (bool) $approved;

	$comment_id = wp_insert_comment(
		array(
			'comment_post_ID'      => $post_id,
			'comment_content'      => (string) $request->get_param( 'content' ),
			'comment_author'       => (string) $request->get_param( 'author_name' ),
			'comment_author_email' => (string) $request->get_param( 'author_email' ),
			'comment_approved'     => $approved ? 1 : 0,
			'comment_type'         => $request->get_param( 'type' ) ? sanitize_key( $request->get_param( 'type' ) ) : 'comment',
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
 * The Widgets screen doesn't load with the pinned theme, which has no sidebars.
 */
function dwpb_test_api_widget_state() {
	global $wp_widget_factory;

	return array(
		'registered' => array_keys( $wp_widget_factory->widgets ),
	);
}

function dwpb_test_api_flush_rewrites() {
	flush_rewrite_rules( false );

	return array( 'flushed' => true );
}

function dwpb_test_api_register_routes() {

	$routes = array(
		'/setup'                   => array( 'POST', 'dwpb_test_api_setup' ),
		'/reset-content'           => array( 'POST', 'dwpb_test_api_reset_content' ),
		'/post/(?P<id>\d+)'       => array( 'DELETE', 'dwpb_test_api_delete_post' ),
		'/term/(?P<id>\d+)'       => array( 'DELETE', 'dwpb_test_api_delete_term' ),
		'/create-post'             => array( 'POST', 'dwpb_test_api_create_post' ),
		'/create-comment'          => array( 'POST', 'dwpb_test_api_create_comment' ),
		'/create-term'             => array( 'POST', 'dwpb_test_api_create_term' ),
		'/post-state/(?P<id>\d+)' => array( 'GET', 'dwpb_test_api_describe_post_state' ),
		'/flush-rewrites'          => array( 'POST', 'dwpb_test_api_flush_rewrites' ),
		'/reading-settings'        => array( 'POST', 'dwpb_test_api_set_reading_settings' ),
		'/widgets'                 => array( 'GET', 'dwpb_test_api_widget_state' ),
	);

	foreach ( $routes as $route => $handler ) {
		register_rest_route(
			'dwpb-test/v1',
			$route,
			array(
				'methods'             => $handler[0],
				'permission_callback' => 'dwpb_test_api_can_manage',
				'callback'            => $handler[1],
			)
		);
	}
}
add_action( 'rest_api_init', 'dwpb_test_api_register_routes' );
