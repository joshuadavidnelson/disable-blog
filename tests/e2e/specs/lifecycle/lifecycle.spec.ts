/**
 * The redirect alone only shows that WordPress switched the plugin on or off.
 * The deleted transient shows that the plugin's own activation code ran.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig } from '../../config/seed';
import { adminUrl, editPhp } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { PLUGIN_SLUG } from '../../config/roles';
import { expectCliSuccess, wpCli, wpCliOk } from '../../config/wp-cli';

const OLD_VERSION = '0.0.1';

/** Deleted by the plugin when it is activated or deactivated. */
const PROBE_TRANSIENT = 'wc_count_comments';
const PROBE_VALUE = 'lifecycle-probe-value';

/** Checked, because its later absence means nothing if it was never set. */
async function primeProbeTransient(): Promise< void > {
	await wpCliOk( [ 'transient', 'set', PROBE_TRANSIENT, PROBE_VALUE ] );
	expect( await wpCliOk( [ 'transient', 'get', PROBE_TRANSIENT ] ) ).toBe( PROBE_VALUE );
}

async function expectProbeTransientCleared(): Promise< void > {
	expect( await wpCliOk( [ 'transient', 'get', PROBE_TRANSIENT ] ) ).toBe( '' );
}

test.describe( 'lifecycle: (de)activation and upgrade_check()', () => {
	test.describe.configure( { mode: 'serial' } );

	let editPageTarget: string;
	let currentVersion: string;
	let originalDwpbVersion: string;
	let hadPreviousVersion: boolean;
	let originalPreviousVersion: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		editPageTarget = `${ config.homeUrl }${ editPhp( 'page' ) }`;

		currentVersion = ( await wpCliOk( [ 'eval', 'echo DWPB_VERSION;' ] ) ).trim();
		originalDwpbVersion = ( await wpCliOk( [ 'option', 'get', 'dwpb_version' ] ) ).trim();

		const previous = await wpCli( [ 'option', 'get', 'dwpb_previous_version' ] );
		hadPreviousVersion = 0 === previous.exitCode;
		originalPreviousVersion = previous.stdout.trim();
	} );

	test.afterAll( async () => {
		await wpCli( [ 'plugin', 'activate', PLUGIN_SLUG ] );
		await wpCli( [ 'option', 'update', 'dwpb_version', originalDwpbVersion ] );
		await wpCli( [ 'transient', 'delete', PROBE_TRANSIENT ] );

		if ( hadPreviousVersion ) {
			await wpCli( [ 'option', 'update', 'dwpb_previous_version', originalPreviousVersion ] );
		} else {
			await wpCli( [ 'option', 'delete', 'dwpb_previous_version' ] );
		}
	} );

	test( 'deactivating the plugin removes the edit.php redirect and clears the WooCommerce comment-count transient', async ( {
		request,
	} ) => {
		await expectRedirect( request, adminUrl( 'edit.php' ), editPageTarget, 301 );

		await primeProbeTransient();

		const result = await wpCli( [ 'plugin', 'deactivate', PLUGIN_SLUG ] );
		expectCliSuccess( result, `wp plugin deactivate ${ PLUGIN_SLUG }` );

		await expectStatus( request, adminUrl( 'edit.php' ), 200 );
		await expectProbeTransientCleared();
	} );

	test( 'reactivating the plugin restores the edit.php redirect and clears the WooCommerce comment-count transient', async ( {
		request,
	} ) => {
		await primeProbeTransient();

		const result = await wpCli( [ 'plugin', 'activate', PLUGIN_SLUG ] );
		expectCliSuccess( result, `wp plugin activate ${ PLUGIN_SLUG }` );

		await expectRedirect( request, adminUrl( 'edit.php' ), editPageTarget, 301 );
		await expectProbeTransientCleared();
	} );

	test( 'an admin page load rewrites a stale dwpb_version and records dwpb_previous_version', async ( {
		request,
	} ) => {
		await wpCliOk( [ 'option', 'update', 'dwpb_version', OLD_VERSION ] );
		await wpCli( [ 'option', 'delete', 'dwpb_previous_version' ] );

		// The plugin updates the option on the next admin page load, not here.
		expect( ( await wpCliOk( [ 'option', 'get', 'dwpb_version' ] ) ).trim() ).toBe( OLD_VERSION );

		await expectStatus( request, adminUrl( 'index.php' ), 200 );

		expect( ( await wpCliOk( [ 'option', 'get', 'dwpb_version' ] ) ).trim() ).toBe( currentVersion );
		expect( ( await wpCliOk( [ 'option', 'get', 'dwpb_previous_version' ] ) ).trim() ).toBe( OLD_VERSION );
	} );
} );
