/**
 * Core XML sitemap index behaviour, default plugin state.
 * `wp_sitemaps_taxonomies()` unsets category/post_tag by default, since only
 * 'post' supports them. Content-type checks look for `xml` rather than the
 * exact charset string, so a core version bump can't break this suite for
 * no reason.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { uniqueTitle } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectStatus } from '../../config/redirects';

test.describe( 'sitemap: default state', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		// So the exclusion assertions below prove a real post exists to be
		// excluded, rather than passing vacuously against an empty site.
		await content.seedPost( requestUtils, {
			title: uniqueTitle( 'sitemap post' ),
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'the sitemap index renders', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml', { maxRedirects: 0 } );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'xml' );
	} );

	test( 'the index lists pages but not posts', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml' );
		const body = await response.text();

		expect( body ).toContain( 'wp-sitemap-posts-page-1.xml' );
		expect( body ).not.toContain( 'wp-sitemap-posts-post-1.xml' );
	} );

	test( 'the index omits category and tag sitemaps', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml' );
		const body = await response.text();

		expect( body ).not.toContain( 'wp-sitemap-taxonomies-category-1.xml' );
		expect( body ).not.toContain( 'wp-sitemap-taxonomies-post_tag-1.xml' );
	} );

	test( 'the index omits the users sitemap', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml' );
		const body = await response.text();

		expect( body ).not.toContain( 'wp-sitemap-users-1.xml' );
	} );

	/* -------------------------------------------------------------------
	 * Regression guards: sub-files that already 404 with no plugin fix
	 * involved (unset() leaves no provider for core to fall back on)
	 * ---------------------------------------------------------------- */

	test( 'a removed posts sitemap sub-file still 404s', async ( {
		request,
	} ) => {
		await expectStatus( request, '/wp-sitemap-posts-post-1.xml', 404 );
	} );

	test( 'a removed category taxonomy sitemap sub-file still 404s', async ( {
		request,
	} ) => {
		await expectStatus( request, '/wp-sitemap-taxonomies-category-1.xml', 404 );
	} );

	test( 'a removed post_tag taxonomy sitemap sub-file still 404s', async ( {
		request,
	} ) => {
		await expectStatus( request, '/wp-sitemap-taxonomies-post_tag-1.xml', 404 );
	} );

	test( 'control: the still-supported pages sitemap sub-file still renders', async ( {
		request,
	} ) => {
		const response = await request.get( '/wp-sitemap-posts-page-1.xml', {
			maxRedirects: 0,
		} );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'xml' );
	} );
} );
