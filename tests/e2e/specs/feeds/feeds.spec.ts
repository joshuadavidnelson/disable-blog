
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'feeds: default state', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let homeUrl: string;
	let frontPageUrl: string;
	let seededPost: SeededPost;
	let seededPage: SeededPost;
	let categoryTerm: { termId: number; slug: string; link: string };
	let tagTerm: { termId: number; slug: string; link: string };

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		homeUrl = config.homeUrl;
		frontPageUrl = config.frontPageUrl;

		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'feeds post' ),
		} );

		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'feeds page' ),
		} );

		categoryTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'category',
			name: uniqueTitle( 'feeds category' ),
			assignTo: seededPost.id,
		} );

		tagTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'post_tag',
			name: uniqueTitle( 'feeds tag' ),
			assignTo: seededPost.id,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'the main feed redirects to the home URL', async ( { request } ) => {
		// Feeds redirect to the home URL without a trailing slash, pages to one with
		// it.
		await expectRedirect( request, '/feed/', homeUrl );
	} );

	test( "a post's own feed redirects", async ( { request } ) => {
		// redirect_public_pages() catches this one before disable_feed() can, hence the
		// other target.
		await expectRedirect( request, `${ seededPost.permalink }feed/`, frontPageUrl );
	} );

	test( 'feed format variants all redirect', async ( { request } ) => {
		const feedPaths = [ '/feed/', '/feed/rss2/', '/feed/atom/', '/feed/rdf/' ];

		for ( const feedPath of feedPaths ) {
			await expectRedirect( request, feedPath, homeUrl );
		}
	} );

	test( 'the site comments feed still renders', async ( { request } ) => {
		// The feed stays because pages support comments.
		const response = await request.get( '/comments/feed/', { maxRedirects: 0 } );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'xml' );
	} );

	test( 'a page comment feed still renders', async ( { request } ) => {
		const response = await request.get( `${ seededPage.permalink }feed/`, {
			maxRedirects: 0,
		} );

		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'xml' );
	} );

	test( 'a query-string feed URL redirects to the home URL', async ( {
		request,
	} ) => {
		await expectRedirect( request, '/?feed=rss2', homeUrl );
	} );

	test( 'every query-string feed format redirects to the home URL', async ( {
		request,
	} ) => {
		const feedFormats = [ 'feed', 'rdf', 'rss2', 'atom' ];

		for ( const format of feedFormats ) {
			await expectRedirect( request, `/?feed=${ format }`, homeUrl );
		}
	} );

	test( 'a query-string feed URL never leaks post content', async ( {
		request,
	} ) => {
		// Checks the body, in case posts are sent along with the redirect.
		const response = await request.get( '/?feed=rss2', { maxRedirects: 0 } );
		const body = await response.text();

		expect( body ).not.toContain( seededPost.title );
	} );

	test( "a category archive's feed redirects, swept in by disable_feed()", async ( {
		request,
	} ) => {
		// The plugin removes the category query var, so WordPress doesn't treat this as
		// a category archive and disable_feed() handles it.
		await expectRedirect( request, `${ categoryTerm.link }feed/`, homeUrl );
	} );

	test( "a tag archive's feed redirects, caught by redirect_public_pages() first", async ( {
		request,
	} ) => {
		// WordPress still recognizes a tag archive without its query var, so
		// redirect_public_pages() handles it first.
		await expectRedirect( request, `${ tagTerm.link }feed/`, frontPageUrl );
	} );

	test( "an author archive's feed redirects, swept in by disable_feed()", async ( {
		request,
	} ) => {
		// Author archives are on here, so only disable_feed() catches this one.
		await expectRedirect( request, '/author/admin/feed/', homeUrl );
	} );
} );

test.describe( "feeds: is_post_feed_request()'s singular-exclusion branch", () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let homeUrl: string;
	let seededPost: SeededPost;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		homeUrl = config.homeUrl;

		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'feeds singular post' ),
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( "a post's own content feed is not swept into the site-feed redirect", async ( {
		request,
		requestUtils,
	} ) => {
		// With page redirects off, only disable_feed() is left to catch it.
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_front_end: false,
		} );

		// Without withoutcomments=1, WordPress serves the comment feed here, which
		// stays.
		const response = await expectStatus(
			request,
			`${ seededPost.permalink }feed/?withoutcomments=1`,
			200
		);
		const body = await response.text();

		expect( body ).toContain( seededPost.title );

		// The main feed still redirects, so the post's own feed is an exception and not
		// a side effect.
		await expectRedirect( request, '/feed/', homeUrl );
	} );
} );

test.describe( "feeds: disable_feed()'s sweep also catches tag archive feeds", () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let homeUrl: string;
	let seededPost: SeededPost;
	let tagTerm: { termId: number; slug: string; link: string };

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		homeUrl = config.homeUrl;

		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'feeds tag sweep post' ),
		} );

		tagTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'post_tag',
			name: uniqueTitle( 'feeds tag sweep' ),
			assignTo: seededPost.id,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'a tag feed is independently swept in by disable_feed(), not just caught by redirect_public_pages() first', async ( {
		request,
		requestUtils,
	} ) => {
		// With page redirects off, only disable_feed() is left to catch it.
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_front_end: false,
		} );

		await expectRedirect( request, `${ tagTerm.link }feed/`, homeUrl );
	} );
} );
