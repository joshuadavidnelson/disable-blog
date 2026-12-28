<?php
/**
 * Lets a spec set any of the plugin's filters by name. Added at file scope,
 * because must-use plugins load before the plugin fires its first filter. The
 * map is a JSON string, because WordPress 5.9 doesn't reliably save nested
 * objects through REST settings.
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
 * get_option() works this early: WordPress calls it before it loads must-use
 * plugins.
 */
function dwpb_test_filters_register_overrides() {

	$raw = get_option( 'dwpb_test_filter_overrides', '' );

	if ( ! is_string( $raw ) || '' === $raw ) {
		return;
	}

	$overrides = json_decode( $raw, true );

	if ( ! is_array( $overrides ) ) {
		return;
	}

	foreach ( $overrides as $hook => $spec ) {

		// Only the plugin's own filters, so this can't be used to change anything else.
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
