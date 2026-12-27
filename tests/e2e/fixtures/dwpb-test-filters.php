<?php
/**
 * E2E mu-plugin fixture: generic filter-override mechanism for the
 * Playwright suite.
 *
 * A single `show_in_rest` option, `dwpb_test_filter_overrides`, holds a JSON
 * *string* (not a nested object/array setting type -- WordPress 5.9, in the
 * CI matrix, doesn't reliably validate/save nested-object REST settings
 * schemas) mapping hook name to an override spec:
 *
 *   <bool|int|string>          bare scalar -> the filter returns it verbatim
 *   { "set": <any> }           -> the filter returns the value verbatim
 *   { "append": [ ... ] }      -> array_merge()'d onto the incoming array value
 *
 * Registered at file scope, not deferred to an action: mu-plugins load
 * before regular plugins, so these add_filter() calls are already in place
 * before the plugin's own dynamically-built hook names (e.g.
 * `'dwpb_redirect_' . $filtername`) ever fire, even though those names never
 * appear as string literals for a bespoke fixture to hook.
 *
 * SECURITY GUARD: only hook names starting with `dwpb_` or the plugin's own
 * `dpwb_` typo-prefix are registered; anything else is silently skipped, so
 * this can't become a general-purpose arbitrary-hook injection surface.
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
 * Register the `dwpb_test_filter_overrides` option.
 *
 * @return void
 */
function dwpb_test_filters_register_settings() {

	register_setting(
		'options',
		'dwpb_test_filter_overrides',
		array(
			'type'         => 'string',
			'default'      => '',
			'show_in_rest' => true,
			'description'  => 'E2E fixture: JSON-encoded map of hook name to override spec; see dwpb-test-filters.php.',
		)
	);
}
add_action( 'init', 'dwpb_test_filters_register_settings' );

/**
 * Decode `dwpb_test_filter_overrides` and register one filter per entry.
 *
 * get_option() already works this early: wp_not_installed(), which itself
 * calls get_option(), runs before must-use plugins load.
 *
 * @return void
 */
function dwpb_test_filters_register_overrides() {

	$raw = get_option( 'dwpb_test_filter_overrides', '' );

	if ( ! is_string( $raw ) || '' === $raw ) {
		return;
	}

	$overrides = json_decode( $raw, true );

	// Malformed or non-object JSON decodes to a non-array; bail explicitly
	// rather than let the foreach() below tolerate it with a PHP warning.
	if ( ! is_array( $overrides ) ) {
		return;
	}

	foreach ( $overrides as $hook => $spec ) {

		// SECURITY GUARD -- see the file docblock.
		if ( 0 !== strpos( $hook, 'dwpb_' ) && 0 !== strpos( $hook, 'dpwb_' ) ) {
			continue;
		}

		add_filter(
			$hook,
			static function ( $incoming = null ) use ( $spec ) {
				if ( isset( $spec['append'] ) ) {
					return array_merge( (array) $incoming, $spec['append'] );
				}

				return is_array( $spec ) ? $spec['set'] : $spec;
			}
		);
	}
}
dwpb_test_filters_register_overrides();
