/**
 * The two filters `manage_users_columns()` fires on `users.php`:
 * `dpwb_disable_user_post_column` and `dpwb_create_user_{$post_type}_column`.
 * Their `dpwb_` prefix is how the plugin spells them, unlike the `dwpb_` it
 * uses everywhere else.
 *
 * Each pair below is proven with the generic filter-override mechanism
 * (whose security guard allows both the `dwpb_` and `dpwb_` prefixes) plus a
 * control test confirming the un-overridden default, so the override
 * assertions can't pass vacuously.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	setFilterOverrides,
	resetFilterOverrides,
} from '../../config/filter-overrides';

test.afterEach( async ( { requestUtils } ) => {
	await resetFilterOverrides( requestUtils );
} );

test.describe( 'filters: dpwb_disable_user_post_column (users.php Posts column)', () => {
	test( 'control: the Posts column is removed with no override', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( '#posts' ) ).toHaveCount( 0 );
	} );

	test( 'the filter keeps the Posts column when false', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dpwb_disable_user_post_column: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( '#posts' ) ).toHaveCount( 1 );
	} );
} );

test.describe( 'filters: dpwb_create_user_{$post_type}_column (users.php Pages column)', () => {
	test( 'control: the Pages column is present with no override', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( 'th#page' ) ).toHaveCount( 1 );
	} );

	test( 'the filter removes the Pages column when false', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dpwb_create_user_page_column: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect( page.locator( 'th#page' ) ).toHaveCount( 0 );
	} );
} );
