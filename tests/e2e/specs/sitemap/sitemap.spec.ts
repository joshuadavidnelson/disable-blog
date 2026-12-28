
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { uniqueTitle } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectStatus } from '../../config/redirects';

test.describe( 'sitemap: default state', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		// Without a post, category and tag there would be nothing to leave out.
		const { id } = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'sitemap post' ),
		} );
		await content.seedTerm( requestUtils, {
			taxonomy: 'post_tag',
			name: uniqueTitle( 'sitemap tag' ),
			assignTo: id,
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

	test( 'a removed users sitemap sub-file 404s', async ( { request } ) => {
		await expectStatus( request, '/wp-sitemap-users-1.xml', 404 );
	} );

	test( "another plugin's sitemap is left alone", async ( { request } ) => {
		const response = await expectStatus( request, '/wp-sitemap-dwpb-1.xml', 200 );

		expect( await response.text() ).toContain( '<urlset>' );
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
