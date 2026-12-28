/** The plugin really does spell these two filters `dpwb_`. */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	setFilterOverrides,
	resetFilterOverrides,
} from '../../config/filter-overrides';

test.afterEach( async ( { requestUtils } ) => {
	await resetFilterOverrides( requestUtils );
} );

test( 'filters: the users.php Posts and Pages columns can be swapped back', async ( {
	admin,
	page,
	requestUtils,
} ) => {
	await setFilterOverrides( requestUtils, {
		dpwb_disable_user_post_column: false,
		dpwb_create_user_page_column: false,
	} );

	await admin.visitAdminPage( 'users.php' );

	await expect.soft( page.locator( '#posts' ) ).toHaveCount( 1 );
	await expect.soft( page.locator( 'th#page' ) ).toHaveCount( 0 );
} );
