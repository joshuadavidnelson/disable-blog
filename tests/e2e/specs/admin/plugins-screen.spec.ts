/**
 * WordPress roles have `install_plugins` and `activate_plugins` together, so
 * the second group needs a custom role to reach the plugin's own check: with
 * only `activate_plugins`, the Plugins screen opens but the plugin's links must
 * not show.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { adminUrl } from '../../config/admin';
import { PLUGIN_SLUG } from '../../config/roles';
import { wpCli, wpCliOk } from '../../config/wp-cli';

test.describe( 'admin: plugins screen row meta (default state)', () => {
	test( 'the plugin row shows the support links', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'plugins.php' );

		const meta = page.locator( `tr[data-slug="${ PLUGIN_SLUG }"] .plugin-version-author-uri` );

		// Links rather than labels, which are translated.
		await expect(
			meta.locator( 'a[href="https://wordpress.org/support/plugin/disable-blog/"]' )
		).toBeVisible();
		await expect(
			meta.locator(
				'a[href="https://wordpress.org/support/plugin/disable-blog/reviews/#new-post"]'
			)
		).toBeVisible();
		await expect(
			meta.locator( 'a[href="http://joshuadnelson.com/donate/"]' )
		).toBeVisible();
		await expect(
			meta.locator( 'a[href="https://github.com/joshuadavidnelson/disable-blog/"]' )
		).toBeVisible();
	} );
} );

test.describe( 'admin: plugins screen — plugin_links() capability gate', () => {
	const GATE_ROLE = 'dwpb_activate_only';
	const GATE_USERNAME = 'dwpb_activate_only_user';
	const GATE_EMAIL = 'dwpb_activate_only_user@example.com';
	const GATE_PASSWORD = 'dwpb-activate-only-password';

	test.beforeAll( async () => {
		// Creating a role or user fails if one is left from an interrupted run.
		await wpCli( [ 'user', 'delete', GATE_USERNAME, '--yes' ] );
		await wpCli( [ 'role', 'delete', GATE_ROLE ] );

		await wpCliOk( [ 'role', 'create', GATE_ROLE, 'DWPB Activate Only' ] );
		await wpCliOk( [ 'cap', 'add', GATE_ROLE, 'activate_plugins' ] );
		await wpCliOk( [ 'cap', 'add', GATE_ROLE, 'read' ] );
		await wpCliOk( [
			'user',
			'create',
			GATE_USERNAME,
			GATE_EMAIL,
			`--role=${ GATE_ROLE }`,
			`--user_pass=${ GATE_PASSWORD }`,
		] );
	} );

	test.afterAll( async () => {
		await wpCli( [ 'user', 'delete', GATE_USERNAME, '--yes' ] );
		await wpCli( [ 'role', 'delete', GATE_ROLE ] );
	} );

	test( "activate_plugins without install_plugins clears core's wall but not plugin_links()'s own gate", async ( {
		request,
	} ) => {
		await request.post( '/wp-login.php', {
			form: {
				log: GATE_USERNAME,
				pwd: GATE_PASSWORD,
				'wp-submit': 'Log In',
				redirect_to: adminUrl( 'index.php' ),
				testcookie: '1',
			},
		} );

		const response = await request.get( adminUrl( 'plugins.php' ) );

		expect( response.status() ).toBe( 200 );
		const body = await response.text();
		expect( body ).toContain( 'id="the-list"' );

		expect( body ).not.toContain( 'https://wordpress.org/support/plugin/disable-blog/' );
	} );
} );
