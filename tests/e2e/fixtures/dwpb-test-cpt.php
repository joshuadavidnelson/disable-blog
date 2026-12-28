<?php
/**
 * Registers a second post type that uses categories and tags, which switches on
 * the parts of the plugin that depend on one, and a taxonomy of its own. Call `flushRewrites()` after
 * switching it on or off.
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

function dwpb_test_cpt_register_settings() {

	register_setting(
		'options',
		'dwpb_test_cpt_enabled',
		array(
			'type'         => 'boolean',
			'default'      => false,
			'show_in_rest' => true,
			'description'  => 'E2E fixture: register a public "news" post type using category + post_tag.',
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
			'taxonomies'   => array( 'category', 'post_tag' ),
			'supports'     => array( 'title', 'editor', 'author', 'comments' ),
			'rewrite'      => array( 'slug' => 'news' ),
		)
	);

	register_taxonomy( 'news_topic', 'news', array( 'public' => true ) );
}
add_action( 'init', 'dwpb_test_cpt_register_post_type', 10 );
