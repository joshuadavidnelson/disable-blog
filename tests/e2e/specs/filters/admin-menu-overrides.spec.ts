/**
 * The subpages filter takes a map of parent to subpages. An appended entry
 * would get a numeric key and match nothing, so the test replaces the whole
 * map.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { MENU_MEDIA, MENU_PAGES, MENU_TOOLS, MENU_SETTINGS, menuLink } from '../../config/admin';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Scoped to `.wp-submenu`, because the top-level Tools link points to tools.php
// too.
const TOOLS_AVAILABLE_TOOLS_LINK = '#menu-tools .wp-submenu a[href="tools.php"]';

test.describe( 'filters: dwpb_menu_pages_to_remove (append)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_menu_pages_to_remove: { append: [ 'upload.php' ] },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the appended page is removed from the admin menu', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( page.locator( MENU_MEDIA ) ).toHaveCount( 0 );

		await expect( page.locator( MENU_PAGES ) ).toBeVisible();
	} );
} );

test.describe( 'filters: dwpb_menu_subpages_to_remove (set)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			// Leaves out the plugin's own tools.php entry on purpose.
			dwpb_menu_subpages_to_remove: {
				set: {
					'options-general.php': [ 'options-permalink.php' ],
				},
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the overridden subpage is removed from Settings', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( menuLink( page, 'options-permalink.php' ) ).toHaveCount( 0 );

		await expect( page.locator( MENU_SETTINGS ) ).toBeVisible();
		await expect( menuLink( page, 'options-writing.php' ) ).toBeVisible();
	} );

	test( 'omitting the default entry reinstates Available Tools', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( page.locator( TOOLS_AVAILABLE_TOOLS_LINK ) ).toBeVisible();
		await expect( page.locator( MENU_TOOLS ) ).toBeVisible();
	} );
} );
