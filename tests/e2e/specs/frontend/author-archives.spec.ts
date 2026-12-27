
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectStatus } from '../../config/redirects';

test.describe( 'frontend: author archives (default state)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let seededPost: SeededPost;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		// Written by the API user, admin.
		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'author archive post' ),
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'an author archive lists posts by default', async ( { page } ) => {
		const response = await page.goto( '/author/admin/' );

		expect( response?.status() ).toBe( 200 );
		await expect( page.getByText( seededPost.title ) ).toBeVisible();
	} );

	test( 'an author archive is not a 404', async ( { request } ) => {
		await expectStatus( request, '/author/admin/', 200 );
	} );

	test( 'the users sitemap is absent by default', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml' );
		const body = await response.text();

		expect( body ).not.toContain( 'wp-sitemap-users-1.xml' );

		// Shows that the sitemap rendered.
		expect( body ).toContain( 'wp-sitemap-posts-page-1.xml' );
	} );
} );
