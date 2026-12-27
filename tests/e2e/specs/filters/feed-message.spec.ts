
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

const DWPB_TEST_FEED_DIE_MESSAGE_LITERAL = 'DWPB test fixture: feed die message.';

test.describe( 'filters: feed die message (dwpb_feed_message / dwpb_feed_die_message)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_feed_message: true,
			dwpb_feed_die_message: DWPB_TEST_FEED_DIE_MESSAGE_LITERAL,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the feed dies with the custom message instead of redirecting', async ( {
		request,
	} ) => {
		const response = await request.get( '/feed/', { maxRedirects: 0 } );
		const status = response.status();

		expect(
			status >= 300 && status < 400,
			`expected a non-redirect status for /feed/, got ${ status }`
		).toBe( false );

		expect( status ).toBe( 500 );

		const body = await response.text();
		expect( body ).toContain( DWPB_TEST_FEED_DIE_MESSAGE_LITERAL );
	} );

	test( 'comment feeds are unaffected', async ( { request } ) => {
		// The comment feed stays because pages support comments.
		const response = await request.get( '/comments/feed/', { maxRedirects: 0 } );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'xml' );
	} );
} );
