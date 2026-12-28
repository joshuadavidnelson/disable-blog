
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle, resetContent } from '../../config/seed';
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

		// Without a comment on a post, this feed has nothing the plugin would redirect.
		await content.seedComment( requestUtils, { postId: seededPost.id, approved: true } );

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

	test( 'query-string feed URLs redirect to the home URL', async ( { request } ) => {
		for ( const format of [ 'feed', 'rdf', 'rss2', 'atom' ] ) {
			await expectRedirect( request, `/?feed=${ format }`, homeUrl );
		}
	} );

	test( 'a search feed still renders its results', async ( { request } ) => {
		const response = await expectStatus(
			request,
			`/?s=${ encodeURIComponent( seededPage.title ) }&feed=rss2`,
			200
		);

		expect( await response.text() ).toContain( seededPage.permalink );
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
		await expectRedirect( request, '/author/admin/feed/', homeUrl );
	} );
} );

test.describe( "feeds: disable_feed() without page redirects", () => {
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

	test( "a post's own content feed redirects", async ( { request, requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_front_end: false,
		} );

		// Without this parameter WordPress serves the post's comment feed, which stays.
		await expectRedirect(
			request,
			`${ seededPost.permalink }feed/?withoutcomments=1`,
			homeUrl
		);
	} );
} );

test( 'feeds: the main feed redirects on a site without posts', async ( {
	request,
	requestUtils,
} ) => {
	const { homeUrl } = await siteConfig( requestUtils );

	// Every spec seeds its own content, so none misses any.
	await resetContent( requestUtils );

	await expectRedirect( request, '/feed/', homeUrl );
} );
