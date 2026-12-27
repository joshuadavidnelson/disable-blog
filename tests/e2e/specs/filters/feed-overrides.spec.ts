/**
 * `dwpb_disable_feed` gates `disable_feeds()`'s "should this feed be
 * disabled at all" check; forced false, `disable_feed()`'s guard clause never
 * matches, so no redirect fires and core renders the feed itself.
 *
 * Control: feeds/feeds.spec.ts asserts the shipped default -- `/feed/` 301s
 * to `home_url()`.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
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
