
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

test.describe( 'filters: feed message (dwpb_feed_message, dwpb_feed_die_message)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	const message = 'DWPB test: feed message.';

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_feed_message: true,
			dwpb_feed_die_message: message,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'feeds show the message instead of redirecting', async ( { request } ) => {
		for ( const url of [ '/feed/', '/?feed=rss2' ] ) {
			const response = await expectStatus( request, url, 500 );

			expect( await response.text() ).toContain( message );
		}
	} );
} );
