
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { MENU_AVAILABLE_TOOLS, MENU_POSTS, MENU_PAGES, MENU_TOOLS, menuLink } from '../../config/admin';

test( 'admin: blog items are removed from the admin menu (default state)', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'edit.php', 'post_type=page' );

	await expect.soft( page.locator( MENU_POSTS ) ).toHaveCount( 0 );
	await expect.soft( menuLink( page, 'edit-tags.php?taxonomy=category' ) ).toHaveCount( 0 );
	await expect.soft( menuLink( page, 'edit-tags.php?taxonomy=post_tag' ) ).toHaveCount( 0 );
	await expect.soft( page.locator( MENU_AVAILABLE_TOOLS ) ).toHaveCount( 0 );

	await expect.soft( page.locator( MENU_PAGES ) ).toBeVisible();
	await expect.soft( page.locator( MENU_TOOLS ) ).toBeVisible();
} );
