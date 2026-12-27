
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { expectStatus } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'filters: taxonomy support override (dwpb_taxonomy_support)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_taxonomy_support: { set: [ 'page' ] },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the categories REST route returns real category data', async ( { request } ) => {
		const response = await expectStatus( request, '/wp-json/wp/v2/categories', 200 );

		const body = await response.json();
		expect( Array.isArray( body ) ).toBe( true );
		expect( body[ 0 ].taxonomy ).toBe( 'category' );
	} );
} );
