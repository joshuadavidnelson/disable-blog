<?php
/**
 * Registers a second post type that uses some of the post features, which
 * switches on the parts of the plugin that depend on one. Call
 * `flushRewrites()` after switching it on or off.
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

function dwpb_test_cpt_register_settings() {

	register_setting(
		'options',
		'dwpb_test_cpt_enabled',
		array(
			'type'         => 'boolean',
			'default'      => false,
			'show_in_rest' => true,
			'description'  => 'E2E fixture: register a public "news" post type.',
		)
	);

	register_setting(
		'options',
		'dwpb_test_cpt_features',
		array(
			'type'         => 'string',
			'default'      => 'category,post_tag,comments',
			'show_in_rest' => true,
			'description'  => 'E2E fixture: the post features the "news" post type uses.',
		)
	);
}
add_action( 'init', 'dwpb_test_cpt_register_settings' );

/**
 * Priority 10, before the plugin changes post types and taxonomies at 25.
 */
function dwpb_test_cpt_register_post_type() {

	if ( ! get_option( 'dwpb_test_cpt_enabled' ) ) {
		return;
	}

	$features = explode( ',', get_option( 'dwpb_test_cpt_features', 'category,post_tag,comments' ) );

	register_post_type(
		'news',
		array(
			'labels'       => array(
				'name'          => 'News',
				'singular_name' => 'News Item',
			),
			'public'       => true,
			'show_in_rest' => true,
			'has_archive'  => true,
			'taxonomies'   => array_intersect( array( 'category', 'post_tag' ), $features ),
			'supports'     => array_merge( array( 'title', 'editor', 'author' ), array_intersect( array( 'comments' ), $features ) ),
			'rewrite'      => array( 'slug' => 'news' ),
		)
	);

	register_taxonomy( 'news_topic', 'news', array( 'public' => true ) );
}
add_action( 'init', 'dwpb_test_cpt_register_post_type', 10 );
