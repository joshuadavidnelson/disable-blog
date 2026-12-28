
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { DASHBOARD_QUICK_PRESS, DASHBOARD_ACTIVITY } from '../../config/admin';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'filters: dashboard quick press override (dwpb_disable_dashboard_quick_press)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_disable_dashboard_quick_press: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the Quick Draft widget reappears', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( DASHBOARD_QUICK_PRESS ) ).toBeVisible();

		// The override affects one widget only.
		await expect( page.locator( DASHBOARD_ACTIVITY ) ).toHaveCount( 0 );
	} );
} );
