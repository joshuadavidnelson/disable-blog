/**
 * `dwpb_disable_user_sitemap`, via the generic filter-override mechanism.
 *
 * It overrides the computed "should the users sitemap be hidden" value inside
 * `wp_author_sitemaps()`, independent of the two conditions that normally
 * drive it -- see filters/author-archives.spec.ts.
 *
 * Control: frontend/author-archives.spec.ts asserts the shipped default.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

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
