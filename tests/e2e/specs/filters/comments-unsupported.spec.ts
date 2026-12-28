
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	ADMIN_BAR_NEW_CONTENT,
	MENU_COMMENTS,
	MENU_PAGES,
	MENU_SETTINGS,
	ADMIN_BAR_COMMENTS,
	adminUrl,
	menuLink,
} from '../../config/admin';
import { expectRedirect } from '../../config/redirects';
import { siteConfig } from '../../config/seed';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'filters: comments unsupported (dwpb_post_types_supporting_comments === false)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_post_types_supporting_comments: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the Comments menu and Discussion settings submenu are removed', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect.soft( page.locator( MENU_COMMENTS ) ).toHaveCount( 0 );
		await expect.soft( menuLink( page, 'options-discussion.php' ) ).toHaveCount( 0 );

		await expect.soft( page.locator( MENU_PAGES ) ).toBeVisible();
		await expect.soft( page.locator( MENU_SETTINGS ) ).toBeVisible();
	} );

	test( 'the Comments and Discussion screens redirect to the dashboard', async ( {
		request,
		requestUtils,
	} ) => {
		const { homeUrl } = await siteConfig( requestUtils );

		for ( const screen of [ 'edit-comments.php', 'options-discussion.php' ] ) {
			await expectRedirect( request, adminUrl( screen ), homeUrl + adminUrl( 'index.php' ), 301 );
		}
	} );

	test( 'the plugin script runs on the dashboard without errors', async ( { admin, page } ) => {
		const errors: string[] = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );

		await admin.visitAdminPage( 'index.php' );

		expect( await page.evaluate( () => 'dwpb' in globalThis ) ).toBe( true );
		expect( errors ).toEqual( [] );
	} );

	test( 'the admin-bar comments bubble is removed', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( ADMIN_BAR_COMMENTS ) ).toHaveCount( 0 );
		await expect( page.locator( ADMIN_BAR_NEW_CONTENT ) ).toBeVisible();
	} );
} );
