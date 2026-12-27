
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

test.describe( 'admin: dashboard (default state)', () => {
	test.beforeEach( async ( { admin } ) => {
		await admin.visitAdminPage( 'index.php' );
	} );

	test( 'the Quick Draft and Activity widgets are removed', async ( { page } ) => {
		await expect( page.locator( DASHBOARD_QUICK_PRESS ) ).toHaveCount( 0 );
		await expect( page.locator( DASHBOARD_ACTIVITY ) ).toHaveCount( 0 );
	} );

	test( 'other core dashboard widgets remain', async ( { page } ) => {
		await expect( page.locator( DASHBOARD_RIGHT_NOW ) ).toBeVisible();

		// Which of the two shows depends on the WordPress version.
		const untouchedCoreWidgets = page.locator(
			`${ DASHBOARD_SITE_HEALTH }, ${ DASHBOARD_PRIMARY }`
		);

		await expect( untouchedCoreWidgets.first() ).toBeVisible();
	} );

	test( 'At a Glance hides the post and comment counts', async ( { page } ) => {
		// Hidden with CSS, not removed.
		await expect( rightNowPostCount( page ) ).toBeHidden();
		await expect( rightNowCommentCount( page ) ).toBeHidden();
	} );

	test( 'At a Glance still shows the page count', async ( { page } ) => {
		await expect( rightNowPageCount( page ) ).toBeVisible();
	} );
} );
