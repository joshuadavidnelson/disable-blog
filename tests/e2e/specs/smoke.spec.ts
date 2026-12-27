/** Runs before every other spec, so a broken site fails here first. */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { PLUGIN_FILE, ROLE_USERS, THEME_SLUG, storageStatePath } from '../config/roles';
import { setupSite } from '../config/seed';
import { pluginStrings, type PluginStrings } from '../config/strings';
import { expectStatus } from '../config/redirects';

test.describe( 'e2e harness smoke', () => {
	test( 'the plugin is active on the plugins screen', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'plugins.php' );

		const row = page.locator( `tr[data-plugin="${ PLUGIN_FILE }"]` );

		await expect( row ).toBeVisible();
		await expect( row ).toHaveClass( /(^|\s)active(\s|$)/ );
	} );

	test( 'the site is bootstrapped for redirect testing', async ( {
		request,
		requestUtils,
	} ) => {
		// Not the cached siteConfig(), which wouldn't check the site itself.
		const config = await setupSite( requestUtils );

		expect( config.permalinkStructure ).toBe( '/%postname%/' );

		expect( config.homeId ).toBeGreaterThan( 0 );
		expect( config.blogId ).toBeGreaterThan( 0 );
		expect( config.homeId ).not.toBe( config.blogId );

		expect( config.frontPageUrl ).toBe( `${ config.homeUrl }/` );

		await expectStatus( request, '/', 200 );
	} );

	test( 'the expected theme is active', async ( { requestUtils } ) => {
		const activeThemes = await requestUtils.rest< Array< { stylesheet: string } > >( {
			path: '/wp/v2/themes',
			params: { status: 'active' },
		} );

		expect( activeThemes ).toHaveLength( 1 );
		expect( activeThemes[ 0 ].stylesheet ).toBe( THEME_SLUG );
	} );

	test( 'the test API exposes plugin copy', async ( { requestUtils } ) => {
		const strings = await pluginStrings( requestUtils );

		// A part of each string, to notice one that was copied into the wrong place.
		const expectedFragments: Record< keyof PluginStrings, string > = {
			no_front_page_notice: 'not fully active',
			front_equals_posts_notice: 'different from the post page',
			posts_page_edit_notice: 'shows your latest posts',
			press_this_disabled: 'Press This',
			page_post_state: 'Redirected to the homepage',
			users_pages_column_label: 'Pages',
			homepage_settings_text: 'You can choose',
		};

		for ( const [ key, fragment ] of Object.entries(
			expectedFragments
		) as [ keyof PluginStrings, string ][] ) {
			expect( strings[ key ] ).toContain( fragment );
		}
	} );
} );

test.describe( 'e2e harness smoke — per-role storage state', () => {
	test.use( { storageState: storageStatePath( 'editor' ) } );

	test( 'the stored editor state signs in as the editor user', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'profile.php' );

		await expect( page.locator( '#user_login' ) ).toHaveValue(
			ROLE_USERS.editor.username
		);
	} );
} );
