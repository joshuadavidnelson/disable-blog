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
import { createContentTracker } from '../../config/content-tracker';
import { uniqueTitle } from '../../config/seed';

const content = createContentTracker();

test.afterEach( async ( { requestUtils } ) => {
	await content.cleanup( requestUtils );
} );

// One page load; the soft assertions report every failure, not just the first.
test( 'admin: the dashboard drops blog widgets and counts (default state)', async ( {
	admin,
	page,
	requestUtils,
} ) => {
	// Core prints each counter only when there is something to count.
	await content.seedPost( requestUtils, { title: uniqueTitle( 'dashboard post' ) } );
	const { id } = await content.seedPage( requestUtils, { title: uniqueTitle( 'dashboard page' ) } );
	await content.seedComment( requestUtils, { postId: id, approved: true } );

	await admin.visitAdminPage( 'index.php' );

	await expect.soft( page.locator( DASHBOARD_QUICK_PRESS ) ).toHaveCount( 0 );
	await expect.soft( page.locator( DASHBOARD_ACTIVITY ) ).toHaveCount( 0 );

	// CSS-hidden, not removed.
	for ( const counter of [ rightNowPostCount( page ), rightNowCommentCount( page ) ] ) {
		await expect.soft( counter ).toHaveCount( 1 );
		await expect.soft( counter ).toBeHidden();
	}

	// Controls: the rest of the Dashboard is untouched.
	await expect.soft( page.locator( DASHBOARD_RIGHT_NOW ) ).toBeVisible();
	await expect.soft( rightNowPageCount( page ) ).toBeVisible();

	// Which of these two renders varies by WP version, so check that one does.
	await expect
		.soft( page.locator( `${ DASHBOARD_SITE_HEALTH }, ${ DASHBOARD_PRIMARY }` ).first() )
		.toBeVisible();
} );
