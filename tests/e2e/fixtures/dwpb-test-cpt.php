<?php
/**
 * E2E mu-plugin fixture: register a public custom post type ('news') that
 * uses the built-in 'category' and 'post_tag' taxonomies and supports
 * comments, for the Playwright suite.
 *
 * TOGGLES, all `show_in_rest` options so a spec can flip them via
 * `PUT /wp-json/wp/v2/settings`:
 *
 *   dwpb_test_cpt_enabled            registers 'news' (boolean, default false).
 *   dwpb_test_cpt_features           the post features 'news' uses, comma
 *                                    separated (default all three:
 *                                    'category,post_tag,comments').
 *
 * Most of the plugin's filters gate on "is any post type OTHER than 'post'
 * using this taxonomy/feature?", unreachable in a stock install. This toggle
 * supplies that second post type, unlocking archive un-redirection, REST
 * routes/admin menus, sitemap entries, and XML-RPC methods gated on it.
 *
 * Registered on `init` priority 10, strictly before
 * `Disable_Blog_Admin::modify_post_type_arguments()` /
 * `::modify_taxonomies_arguments()` (both priority 25), so the plugin's own
 * taxonomy stripping sees 'news' already registered.
 *
 * A spec that switches this on must call `flushRewrites()` afterwards (and
 * again after switching off) — WordPress only regenerates rewrite rules when
 * the cached `rewrite_rules` option is empty.
 *
 * @package Disable_Blog\TestFixtures
 */

defined( 'ABSPATH' ) || exit;

// Inert outside the test site: only .wp-env.test.json defines DWPB_TEST_FIXTURES.
if ( ! defined( 'DWPB_TEST_FIXTURES' ) ) {
	return;
}

// No function_exists() guard here: PHP hoists these top-level function
// declarations, so the guard would always be true and skip the
// add_action()/add_filter() calls below, silently unregistering every hook.

/**
 * Register the toggle options.
 *
 * @return void
 */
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
 * Register the 'news' post type when the fixture is switched on.
 *
 * Priority 10 -- see the file docblock for why this must run before the
 * plugin's own priority-25 taxonomy/post-type hooks.
 *
 * @return void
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
}
add_action( 'init', 'dwpb_test_cpt_register_post_type', 10 );
