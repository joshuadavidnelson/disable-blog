/**
 * From 7.1.1 WordPress sends the 404 for a missing sitemap itself, so only the
 * run on WordPress 5.9 tests the plugin's own.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { expectStatus } from '../../config/redirects';
import { coreVersionAtLeast } from '../../config/wp-cli';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'filters: removed-sitemap 404 override (dwpb_disable_removed_sitemaps)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_disable_removed_sitemaps: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'a removed provider sub-file is left to core', async ( { request } ) => {
		if ( await coreVersionAtLeast( '7.1.1' ) ) {
			await expectStatus( request, '/wp-sitemap-users-1.xml', 404 );
			return;
		}

		const response = await expectStatus( request, '/wp-sitemap-users-1.xml', 200 );

		expect( response.headers()[ 'content-type' ] ).not.toContain( 'xml' );
	} );
} );

test.describe( 'filters: users sitemap override (dwpb_disable_user_sitemap)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_disable_user_sitemap: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the users sitemap reappears in the index with neither natural condition touched', async ( {
		request,
	} ) => {
		const response = await request.get( '/wp-sitemap.xml' );

		expect( response.status() ).toBe( 200 );

		const body = await response.text();
		expect( body ).toContain( 'wp-sitemap-users-1.xml' );
	} );
} );
