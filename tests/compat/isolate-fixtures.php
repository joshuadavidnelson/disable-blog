<?php
/**
 * Switches every test fixture off while the core surface is dumped.
 *
 * Must-use plugins load even with `--skip-plugins`, and they read their options
 * as they load. So this runs before WordPress, through `wp --require`, and
 * WordPress turns the entries in `$wp_filter` into filters when it starts. The
 * option names are read from the fixtures, so a new one is covered.
 *
 * @package Disable_Blog
 */

function dwpb_compat_fixture_options() {
	$options = array();
	foreach ( (array) glob( dirname( __DIR__ ) . '/e2e/fixtures/*.php' ) as $file ) {
		// phpcs:ignore WordPressVIPMinimum.Performance.FetchingRemoteData.FileGetContentsUnknown -- a local fixture file.
		$source = (string) file_get_contents( (string) $file );
		if ( preg_match_all( "/register_setting\(\s*'[^']*',\s*'(dwpb_test_[a-z0-9_]+)'/", $source, $matches ) ) {
			$options = array_merge( $options, $matches[1] );
		}
	}
	return array_values( array_unique( $options ) );
}

function dwpb_compat_fixture_off() {
	return '';
}

/**
 * The Tools page is always registered, whatever the options say.
 */
function dwpb_compat_remove_fixture_menu() {
	remove_action( 'admin_menu', 'dwpb_test_integrations_add_tools_page' );
}

define( 'DWPB_COMPAT_FIXTURE_OPTIONS', dwpb_compat_fixture_options() );

foreach ( DWPB_COMPAT_FIXTURE_OPTIONS as $dwpb_compat_option ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress is not loaded yet; this is how hooks are registered before it.
	$GLOBALS['wp_filter'][ 'pre_option_' . $dwpb_compat_option ][10]['dwpb_compat_fixture_off'] = array(
		'function'      => 'dwpb_compat_fixture_off',
		'accepted_args' => 1,
	);
}
unset( $dwpb_compat_option );

// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- as above.
$GLOBALS['wp_filter']['admin_menu'][0]['dwpb_compat_remove_fixture_menu'] = array(
	'function'      => 'dwpb_compat_remove_fixture_menu',
	'accepted_args' => 0,
);
