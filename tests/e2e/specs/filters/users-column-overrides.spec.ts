/**
 * Both filters have an old name that is still supported, misspelled `dpwb_`.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	setFilterOverrides,
	resetFilterOverrides,
} from '../../config/filter-overrides';

test.afterEach( async ( { requestUtils } ) => {
	await resetFilterOverrides( requestUtils );
} );

test.describe( 'filters: dwpb_disable_user_post_column (users.php Posts column)', () => {
	test( 'control: the Posts column is removed with no override', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( '#posts' ) ).toHaveCount( 0 );
	} );

	test( 'the corrected filter name keeps the Posts column when false', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_disable_user_post_column: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( '#posts' ) ).toHaveCount( 1 );
	} );

	test( 'the deprecated filter name also keeps the Posts column when false', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Only the old name is set, so this target can only come through the deprecated
		// filter.
		await setFilterOverrides( requestUtils, {
			dpwb_disable_user_post_column: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( '#posts' ) ).toHaveCount( 1 );
	} );
} );

test.describe( 'filters: dwpb_create_user_{$post_type}_column (users.php Pages column)', () => {
	test( 'control: the Pages column is present with no override', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( 'th#page' ) ).toHaveCount( 1 );
	} );

	test( 'the corrected filter name removes the Pages column when false', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_create_user_page_column: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( 'th#page' ) ).toHaveCount( 0 );
	} );

	test( 'the deprecated filter name also removes the Pages column when false', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Only the old name is set, so this target can only come through the deprecated
		// filter.
		await setFilterOverrides( requestUtils, {
			dpwb_create_user_page_column: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( 'th#page' ) ).toHaveCount( 0 );
	} );
} );
