/**
 * The plugin removes the header in two places, for WordPress before and after
 * 6.2. No request can tell them apart on a current version, so this test covers
 * both at once.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'filters: X-Pingback header override (dwpb_remove_pingback_header)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let pageWithPingsOpen: SeededPost;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		// Without open pings WordPress sends no header, so there would be nothing to
		// remove.
		pageWithPingsOpen = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'pingback header override page' ),
			pingStatus: 'open',
		} );

		await setFilterOverrides( requestUtils, {
			dwpb_remove_pingback_header: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
		await content.cleanup( requestUtils );
	} );

	test( 'the X-Pingback header survives on a normal single-page request', async ( {
		request,
	} ) => {
		const response = await request.get( pageWithPingsOpen.permalink );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'x-pingback' ] ).toContain( 'xmlrpc.php' );
	} );
} );
