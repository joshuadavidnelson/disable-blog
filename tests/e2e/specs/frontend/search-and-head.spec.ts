/**
 * WordPress before 6.2 sends the X-Pingback header in a way the plugin can't
 * remove.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { coreVersionAtLeast } from '../../config/wp-cli';
import { ADMIN_BAR_NEW_CONTENT, ADMIN_BAR_NEW_POST, ADMIN_BAR_NEW_PAGE } from '../../config/admin';

test.describe( 'frontend: search results and wp_head output (default state)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	const needle = uniqueTitle( 'searchable' );
	let seededPost: SeededPost;
	let seededPage: SeededPost;
	let searchUrl: string;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		seededPost = await content.seedPost( requestUtils, {
			title: `${ needle } post`,
		} );

		// A page, because pings stay open there and WordPress would send the header.
		seededPage = await content.seedPage( requestUtils, {
			title: `${ needle } page`,
			pingStatus: 'open',
		} );

		searchUrl = `/?s=${ encodeURIComponent( needle ) }`;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'search results exclude posts', async ( { request } ) => {
		const response = await request.get( searchUrl );

		expect( response.status() ).toBe( 200 );

		const body = await response.text();

		expect( body ).not.toContain( seededPost.title );
	} );

	test( 'search results still include pages', async ( { request } ) => {
		const response = await request.get( searchUrl );
		const body = await response.text();

		expect( body ).toContain( seededPage.title );
	} );

	test( 'wp_head omits feed links', async ( { request } ) => {
		const response = await request.get( '/' );
		const body = await response.text();

		expect( body ).not.toContain( 'application/rss+xml' );
	} );

	test( 'wp_head omits the RSD link', async ( { request } ) => {
		const response = await request.get( '/' );
		const body = await response.text();

		expect( body ).not.toContain( 'rel="EditURI"' );
	} );

	test( 'wp_head keeps the generator, REST and oEmbed links', async ( {
		request,
	} ) => {
		// Guards against removing more than the feed links.
		const response = await request.get( '/' );
		const body = await response.text();

		expect( body ).toContain( 'rel="https://api.w.org/"' );
		expect( body ).toContain( 'application/json+oembed' );
	} );

	test( 'the X-Pingback header is absent', async ( { request } ) => {
		test.skip( ! ( await coreVersionAtLeast( '6.2' ) ), 'Core sends it directly before 6.2.' );

		const response = await request.get( seededPage.permalink );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'x-pingback' ] ).toBeUndefined();
	} );
} );

test.describe( 'frontend: admin bar (logged in as admin)', () => {
	test( 'the front-end admin bar has no New Post link', async ( { page } ) => {
		await page.goto( '/' );

		// Hidden until the menu is open, so count rather than check visibility.
		await expect( page.locator( ADMIN_BAR_NEW_POST ) ).toHaveCount( 0 );
		await expect( page.locator( ADMIN_BAR_NEW_PAGE ) ).toHaveCount( 1 );

		await expect( page.locator( ADMIN_BAR_NEW_CONTENT ) ).toBeVisible();
	} );
} );
