/**
 * The two filters `manage_users_columns()` fires on `users.php`:
 * `dpwb_disable_user_post_column` and `dpwb_create_user_{$post_type}_column`.
 * Their `dpwb_` prefix is how the plugin spells them, unlike the `dwpb_` it
 * uses everywhere else.
 *
 * `admin/users-screen.spec.ts` covers the default: no Posts column, a Pages one.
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
