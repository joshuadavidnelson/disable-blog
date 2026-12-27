/**
 * The wp-admin Dashboard (`index.php`), default plugin state.
 *
 * `disable-blog-admin.css` hides `#dashboard_right_now`'s post/comment
 * counts (not the page count) unconditionally, regardless of the
 * `.disabled-blog` body class.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	DASHBOARD_QUICK_PRESS,
	DASHBOARD_ACTIVITY,
	DASHBOARD_PRIMARY,
	DASHBOARD_SITE_HEALTH,
	DASHBOARD_RIGHT_NOW,
	rightNowPostCount,
	rightNowPageCount,
	rightNowCommentCount,
} from '../../config/admin';

// One page load; the soft assertions report every failure, not just the first.
test( 'admin: the dashboard drops blog widgets and counts (default state)', async ( {
	admin,
	page,
} ) => {
	await admin.visitAdminPage( 'index.php' );

	await expect.soft( page.locator( DASHBOARD_QUICK_PRESS ) ).toHaveCount( 0 );
	await expect.soft( page.locator( DASHBOARD_ACTIVITY ) ).toHaveCount( 0 );

	// CSS-hidden, not removed, so toBeHidden() rather than toHaveCount( 0 ).
	await expect.soft( rightNowPostCount( page ) ).toBeHidden();
	await expect.soft( rightNowCommentCount( page ) ).toBeHidden();

	// Controls: the rest of the Dashboard is untouched.
	await expect.soft( page.locator( DASHBOARD_RIGHT_NOW ) ).toBeVisible();
	await expect.soft( rightNowPageCount( page ) ).toBeVisible();

	// Which of these two renders varies by WP version, so check that one does.
	await expect
		.soft( page.locator( `${ DASHBOARD_SITE_HEALTH }, ${ DASHBOARD_PRIMARY }` ).first() )
		.toBeVisible();
} );
