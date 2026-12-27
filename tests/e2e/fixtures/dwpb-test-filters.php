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

// This directory is also mounted on the development site, which doesn't define
// the constant.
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

function dwpb_test_filters_transform( $mode, $override, $incoming ) {

	if ( 'append' === $mode ) {
		return array_merge( (array) $incoming, (array) $override );
	}

	if ( 'remove' === $mode ) {
		return array_diff( (array) $incoming, (array) $override );
	}

	return $override;
}

function dwpb_test_filters_resolve_spec( $spec ) {

	$mode     = 'set';
	$value    = $spec;
	$priority = 10;

	if ( is_array( $spec ) ) {

		if ( array_key_exists( 'append', $spec ) ) {
			$mode  = 'append';
			$value = $spec['append'];
		} elseif ( array_key_exists( 'remove', $spec ) ) {
			$mode  = 'remove';
			$value = $spec['remove'];
		} elseif ( array_key_exists( 'set', $spec ) ) {
			$value = $spec['set'];
		} else {
			return null;
		}

		if ( isset( $spec['priority'] ) ) {
			$priority = (int) $spec['priority'];
		}
	}

	return array(
		'mode'     => $mode,
		'value'    => $value,
		'priority' => $priority,
	);
}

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

		$resolved = dwpb_test_filters_resolve_spec( $spec );

		if ( null === $resolved ) {
			continue;
		}

		add_filter(
			$hook,
			static function ( ...$args ) use ( $resolved ) {
				$incoming = isset( $args[0] ) ? $args[0] : null;

				return dwpb_test_filters_transform( $resolved['mode'], $resolved['value'], $incoming );
			},
			$resolved['priority'],
			// WordPress passes only as many arguments as the filter supplies.
			10
		);
	}
}
dwpb_test_filters_register_overrides();
