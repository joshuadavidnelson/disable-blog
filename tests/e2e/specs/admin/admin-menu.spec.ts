
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { MENU_POSTS, MENU_PAGES, MENU_TOOLS, menuLink } from '../../config/admin';

// Scoped to `.wp-submenu`, because the top-level Tools link points to tools.php
// too.
const TOOLS_AVAILABLE_TOOLS_LINK = '#menu-tools .wp-submenu a[href="tools.php"]';

test.describe( 'admin: adminmenu (default state)', () => {
	test.beforeEach( async ( { admin } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );
	} );

	test( 'the Posts menu is removed', async ( { page } ) => {
		await expect( page.locator( MENU_POSTS ) ).toHaveCount( 0 );

		await expect( page.locator( MENU_PAGES ) ).toBeVisible();
	} );

	test( 'no Categories or Tags submenu links remain', async ( { page } ) => {
		await expect( menuLink( page, 'edit-tags.php?taxonomy=category' ) ).toHaveCount( 0 );
		await expect( menuLink( page, 'edit-tags.php?taxonomy=post_tag' ) ).toHaveCount( 0 );

		await expect( page.locator( '#adminmenu' ) ).toBeVisible();
	} );

	test( 'Available Tools is removed from the Tools menu', async ( { page } ) => {
		await expect( page.locator( TOOLS_AVAILABLE_TOOLS_LINK ) ).toHaveCount( 0 );

		await expect( page.locator( MENU_TOOLS ) ).toBeVisible();
	} );
} );
