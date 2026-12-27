
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig } from '../../config/seed';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Same host, because wp_safe_redirect() rejects any other.
const OVERRIDE_PATH = '/dwpb-test-filter-override-feed/';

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

test.describe( 'filters: feed redirect target override (dwpb_redirect_feeds)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let overrideUrl: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH }`;

		await setFilterOverrides( requestUtils, {
			dwpb_redirect_feeds: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( '/feed/ redirects to the overridden URL instead of home_url()', async ( {
		request,
	} ) => {
		await expectRedirect( request, '/feed/', overrideUrl );
	} );
} );
