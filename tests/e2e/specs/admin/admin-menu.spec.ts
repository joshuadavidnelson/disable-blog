/**
 * The wp-admin menu (`#adminmenu`), default plugin state.
 *
 * Comments/Discussion/Writing links aren't asserted as "still present" here
 * -- that state is identical to the plugin being deactivated entirely, so
 * it isn't its own test. Their removal is covered by
 * `filters/comments-unsupported.spec.ts` and `filters/options-writing.spec.ts`
 * instead, each paired with its own control.
 *
 * Visits `edit.php?post_type=page`, which `redirect_admin_pages()`
 * does not redirect (see `admin-redirects.spec.ts`).
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { MENU_POSTS, MENU_PAGES, MENU_TOOLS, menuLink } from '../../config/admin';

// Scoped to `.wp-submenu`: the top-level Tools anchor also links to
// tools.php (core duplicates the parent slug in its first submenu item), so
// an unscoped selector would still match after the submenu entry is removed.
const TOOLS_AVAILABLE_TOOLS_LINK = '#menu-tools .wp-submenu a[href="tools.php"]';

test( 'admin: blog items are removed from the admin menu (default state)', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'edit.php', 'post_type=page' );

	await expect.soft( page.locator( MENU_POSTS ) ).toHaveCount( 0 );
	await expect.soft( menuLink( page, 'edit-tags.php?taxonomy=category' ) ).toHaveCount( 0 );
	await expect.soft( menuLink( page, 'edit-tags.php?taxonomy=post_tag' ) ).toHaveCount( 0 );
	await expect.soft( page.locator( TOOLS_AVAILABLE_TOOLS_LINK ) ).toHaveCount( 0 );

	// Controls: the menu rendered, and Tools itself stays.
	await expect.soft( page.locator( MENU_PAGES ) ).toBeVisible();
	await expect.soft( page.locator( MENU_TOOLS ) ).toBeVisible();
} );
