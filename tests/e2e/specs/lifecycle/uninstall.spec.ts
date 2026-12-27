/**
 * Deletes a throwaway copy, because the plugin folder is the working tree on
 * the test site. Its main file must be named `disable-blog.php`, which
 * `uninstall.php` checks for. The checks in `uninstall.php` against a bad
 * request aren't tested, because WordPress rejects such a request first.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { PLUGIN_SLUG } from '../../config/roles';
import { expectCliSuccess, wpCli, wpCliOk } from '../../config/wp-cli';

const PROBE_SLUG = 'dwpb-uninstall-probe';

const PROBE_FILE = `${ PROBE_SLUG }/disable-blog.php`;

type VersionOptions = {
	dwpb_version: string | null;
	dwpb_previous_version: string | null;
};

/** Never a real version, so a value that was put back is recognizable. */
const SEEDED: VersionOptions = {
	dwpb_version: '9.9.9-uninstall-probe',
	dwpb_previous_version: '9.9.8-uninstall-probe',
};

const BOTH_ABSENT: VersionOptions = {
	dwpb_version: null,
	dwpb_previous_version: null,
};

/**
 * WP-CLI exits with 0 even when `uninstall.php` ends the process early, so the
 * message has to be checked.
 */
const CLI_UNINSTALL_SUCCESS = 'Success: Uninstalled 1 of 1 plugins.';

const INSTALL_PROBE_PHP = `
$dir = WP_PLUGIN_DIR . "/${ PROBE_SLUG }";
foreach ( glob( $dir . "/*" ) ?: array() as $file ) {
	unlink( $file );
}
@rmdir( $dir );
wp_mkdir_p( $dir );
if ( ! copy( WP_PLUGIN_DIR . "/${ PLUGIN_SLUG }/uninstall.php", $dir . "/uninstall.php" ) ) {
	WP_CLI::error( "could not copy uninstall.php into the probe" );
}
file_put_contents( $dir . "/disable-blog.php", "<?php\\n/**\\n * Plugin Name: DWPB Uninstall Probe\\n */\\n" );
`;

const REMOVE_PROBE_PHP = `
$dir = WP_PLUGIN_DIR . "/${ PROBE_SLUG }";
foreach ( glob( $dir . "/*" ) ?: array() as $file ) {
	unlink( $file );
}
@rmdir( $dir );
`;

const PROBE_STATE_PHP = `
echo is_dir( WP_PLUGIN_DIR . "/${ PROBE_SLUG }" ) ? "present" : "absent";
`;

/**
 * `wp option get` fails in the same way for a missing option as for a broken
 * command.
 */
async function readVersionOptions(): Promise< VersionOptions > {
	const json = await wpCliOk( [
		'eval',
		'echo json_encode( array( "dwpb_version" => get_option( "dwpb_version", null ), "dwpb_previous_version" => get_option( "dwpb_previous_version", null ) ) );',
	] );

	return JSON.parse( json ) as VersionOptions;
}

async function installProbe(): Promise< void > {
	await wpCliOk( [ 'eval', INSTALL_PROBE_PHP ] );
	expect( await wpCliOk( [ 'eval', PROBE_STATE_PHP ] ) ).toBe( 'present' );
}

/**
 * Checked, because their later absence means nothing if they were never set.
 */
async function seedVersionOptions(): Promise< void > {
	await wpCliOk( [ 'option', 'update', 'dwpb_version', SEEDED.dwpb_version as string ] );
	await wpCliOk( [
		'option',
		'update',
		'dwpb_previous_version',
		SEEDED.dwpb_previous_version as string,
	] );

	expect( await readVersionOptions(), 'seeding the version options' ).toEqual( SEEDED );
}

/**
 * Checks that they exist, not their values, because loading an admin page makes
 * the plugin update both.
 */
async function expectVersionOptionsPresent( label: string ): Promise< void > {
	const options = await readVersionOptions();

	expect( options.dwpb_version, `${ label }: dwpb_version` ).not.toBeNull();
	expect( options.dwpb_previous_version, `${ label }: dwpb_previous_version` ).not.toBeNull();
}

async function expectVersionOptionsDeleted( label: string ): Promise< void > {
	expect(
		await readVersionOptions(),
		`${ label } left the version options in the database`
	).toEqual( BOTH_ABSENT );
}

test.describe( 'lifecycle: uninstall cleanup', () => {
	test.describe.configure( { mode: 'serial' } );

	let originalOptions: VersionOptions;

	test.beforeAll( async () => {
		originalOptions = await readVersionOptions();
	} );

	// Every test here deletes the options, and the last one deactivates the plugin.
	test.afterAll( async () => {
		await wpCli( [ 'eval', REMOVE_PROBE_PHP ] );
		await wpCli( [ 'plugin', 'activate', PLUGIN_SLUG ] );

		for ( const [ option, value ] of Object.entries( originalOptions ) ) {
			if ( null === value ) {
				await wpCli( [ 'option', 'delete', option ] );
			} else {
				await wpCli( [ 'option', 'update', option, value ] );
			}
		}
	} );

	test( 'the admin Delete flow deletes the version options', async ( { admin, page } ) => {
		await installProbe();
		await seedVersionOptions();

		await admin.visitAdminPage( 'plugins.php' );

		const row = page.locator( `tr[data-plugin="${ PROBE_FILE }"]` );
		await expect( row ).toBeVisible();

		await expectVersionOptionsPresent( 'after loading plugins.php' );

		// WordPress asks for confirmation, then sends the only kind of request that
		// `uninstall.php` accepts.
		page.once( 'dialog', ( dialog ) => dialog.accept() );

		const ajaxResponse = page.waitForResponse(
			( response ) =>
				response.url().includes( 'admin-ajax.php' ) &&
				true === response.request().postData()?.includes( 'action=delete-plugin' )
		);

		await row.locator( 'a.delete' ).click();

		const body = await ( await ajaxResponse ).json();
		expect( body.success, `delete-plugin responded ${ JSON.stringify( body ) }` ).toBe( true );

		// Shows that the plugin itself was deleted.
		expect( await wpCliOk( [ 'eval', PROBE_STATE_PHP ] ) ).toBe( 'absent' );

		await expectVersionOptionsDeleted( 'the admin delete flow' );
	} );

	test( 'wp plugin uninstall deletes the version options', async () => {
		await installProbe();
		await seedVersionOptions();

		const result = await wpCli( [ 'plugin', 'uninstall', PROBE_SLUG, '--skip-delete' ] );

		expectCliSuccess( result, `wp plugin uninstall ${ PROBE_SLUG }` );
		expect( result.stdout ).toContain( CLI_UNINSTALL_SUCCESS );

		await expectVersionOptionsDeleted( `wp plugin uninstall ${ PROBE_SLUG }` );
	} );

	test( 'wp plugin uninstall deletes the version options for the plugin itself', async () => {
		await seedVersionOptions();

		// The files are the working tree, so they must stay.
		const result = await wpCli( [
			'plugin',
			'uninstall',
			PLUGIN_SLUG,
			'--deactivate',
			'--skip-delete',
		] );

		expectCliSuccess( result, `wp plugin uninstall ${ PLUGIN_SLUG }` );
		expect( result.stdout ).toContain( CLI_UNINSTALL_SUCCESS );

		await expectVersionOptionsDeleted( `wp plugin uninstall ${ PLUGIN_SLUG }` );

		expectCliSuccess(
			await wpCli( [ 'plugin', 'activate', PLUGIN_SLUG ] ),
			`wp plugin activate ${ PLUGIN_SLUG }`
		);
	} );
} );
