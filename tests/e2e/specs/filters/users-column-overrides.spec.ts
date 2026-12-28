/** Both filters keep a deprecated name with the prefix `dpwb_`. */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	setFilterOverrides,
	resetFilterOverrides,
} from '../../config/filter-overrides';

test.afterEach( async ( { requestUtils } ) => {
	await resetFilterOverrides( requestUtils );
} );

for ( const prefix of [ 'dwpb', 'dpwb' ] ) {
	test( `filters: the users.php Posts and Pages columns can be swapped back with ${ prefix }_ names`, async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			[ `${ prefix }_disable_user_post_column` ]: false,
			[ `${ prefix }_create_user_page_column` ]: false,
		} );

		await admin.visitAdminPage( 'users.php' );

		await expect.soft( page.locator( '#posts' ) ).toHaveCount( 1 );
		await expect.soft( page.locator( 'th#page' ) ).toHaveCount( 0 );
	} );
}
