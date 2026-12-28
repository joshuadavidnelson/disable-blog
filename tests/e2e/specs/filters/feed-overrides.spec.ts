
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { expectStatus } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'filters: feed disable override (dwpb_disable_feed)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, { dwpb_disable_feed: false } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( '/feed/ renders instead of redirecting', async ( { request } ) => {
		const response = await expectStatus( request, '/feed/', 200 );

		expect( response.headers()[ 'content-type' ] ).toContain( 'xml' );
	} );
} );
