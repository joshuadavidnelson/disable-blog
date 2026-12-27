/**
 * Deletes every post first. Other specs seed their own, so they don't miss any.
 */

import { test } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, deleteAllPosts, uniqueTitle } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectRedirect } from '../../config/redirects';

test.describe( 'feeds: empty site', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let homeUrl: string;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		homeUrl = config.homeUrl;

		await deleteAllPosts( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'with zero posts the main feed still redirects to the home URL', async ( {
		request,
	} ) => {
		await expectRedirect( request, '/feed/', homeUrl );
	} );

	test( 'seeding a post does not disturb the redirect', async ( { requestUtils, request } ) => {
		await content.seedPost( requestUtils, {
			title: uniqueTitle( 'empty-site restore post' ),
		} );

		await expectRedirect( request, '/feed/', homeUrl );
	} );
} );
