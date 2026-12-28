<?php
/**
 * Stands in for Disable Comments, WooCommerce and a plugin with its own sitemap
 * and Tools page, which aren't installed on the test site. Runs at file scope,
 * because the plugin looks for the first two on `plugins_loaded`.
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

function dwpb_test_integrations_register_settings() {

	register_setting(
		'options',
		'dwpb_test_integrations_disable_comments',
		array(
			'type'         => 'boolean',
			'default'      => false,
			'show_in_rest' => true,
			'description'  => 'E2E fixture: stub a Disable_Comments class so is_disable_comments_active() reports true.',
		)
	);

	register_setting(
		'options',
		'dwpb_test_integrations_woocommerce',
		array(
			'type'         => 'boolean',
			'default'      => false,
			'show_in_rest' => true,
			'description'  => 'E2E fixture: stub a WC() function and WC_VERSION constant so is_woocommerce_active() reports true.',
		)
	);
}
add_action( 'init', 'dwpb_test_integrations_register_settings' );

/**
 * The plugin casts this to an array for WooCommerce before 2.6.3, which is
 * visible nowhere else.
 */
function dwpb_test_integrations_wp_count_comments_type() {
	return array( 'type' => gettype( wp_count_comments( 0 ) ) );
}

function dwpb_test_integrations_register_routes() {

	register_rest_route(
		'dwpb-test/v1',
		'/wp-count-comments-type',
		array(
			'methods'             => 'GET',
			'permission_callback' => 'dwpb_test_api_can_manage',
			'callback'            => static function () {
				return rest_ensure_response( dwpb_test_integrations_wp_count_comments_type() );
			},
		)
	);
}
add_action( 'rest_api_init', 'dwpb_test_integrations_register_routes' );

/**
 * Sets no status, so the response shows whether something else did.
 */
function dwpb_test_integrations_render_sitemap() {

	if ( 'dwpb' !== get_query_var( 'sitemap' ) ) {
		return;
	}

	header( 'Content-Type: application/xml; charset=UTF-8' );
	echo '<urlset></urlset>';
	exit;
}
add_action( 'template_redirect', 'dwpb_test_integrations_render_sitemap' );

function dwpb_test_integrations_add_tools_page() {
	add_management_page( 'DWPB test', 'DWPB test', 'manage_options', 'dwpb-test-tools', '__return_null' );
}
add_action( 'admin_menu', 'dwpb_test_integrations_add_tools_page' );

if ( get_option( 'dwpb_test_integrations_disable_comments' ) && ! class_exists( 'Disable_Comments' ) ) {
	class Disable_Comments {} // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- must match the real plugin's class name exactly, that's what class_exists() checks for.
}

// Below 2.6.3, where the plugin casts comment counts to an array.
if ( get_option( 'dwpb_test_integrations_woocommerce' ) ) {

	if ( ! function_exists( 'WC' ) ) {
		function WC() {
			return null;
		}
	}

	if ( ! defined( 'WC_VERSION' ) ) {
		define( 'WC_VERSION', '2.6.0' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- must match the real constant name exactly, that's what woocommerce_version_check() reads.
	}
}
