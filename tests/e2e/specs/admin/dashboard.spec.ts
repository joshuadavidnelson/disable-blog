
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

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

	// Hidden with CSS, not removed.
	for ( const counter of [ rightNowPostCount( page ), rightNowCommentCount( page ) ] ) {
		await expect.soft( counter ).toHaveCount( 1 );
		await expect.soft( counter ).toBeHidden();
	}

	await expect.soft( page.locator( DASHBOARD_RIGHT_NOW ) ).toBeVisible();
	await expect.soft( rightNowPageCount( page ) ).toBeVisible();

	// Which of the two shows depends on the WordPress version.
	await expect
		.soft( page.locator( `${ DASHBOARD_SITE_HEALTH }, ${ DASHBOARD_PRIMARY }` ).first() )
		.toBeVisible();
} );
