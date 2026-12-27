/**
 * Front-end feed behaviour (`Disable_Blog_Public::disable_feed()`), every
 * filter at its shipped default. Assertions run request-layer via
 * expectRedirect(), same reasoning as frontend/redirects.spec.ts.
 *
 * `disable_feed()` redirects any feed whose global `$post` is a 'post', so
 * term and author feeds are swept into the redirect too. The second describe
 * block isolates that sweep for a tag feed, since `redirect_public_pages()`
 * otherwise wins that race first and masks it.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { siteConfig, uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectRedirect } from '../../config/redirects';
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

		// Gives the site comments feed a comment on a post, which is what
		// disable_feed() would redirect without its exception for comments.
		await content.seedComment( requestUtils, { postId: seededPost.id, approved: true } );

		// 'page' supports comments by default, so its comment feed renders.
		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'feeds page' ),
		} );

		// For the term-feed assertions below; assigned to seededPost so the
		// archives themselves are never empty.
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
		// Feed redirects target home_url() (no trailing slash), unlike page
		// redirects which target get_permalink( page_on_front ) with one;
		// Location is compared exactly, no normalization either way.
		await expectRedirect( request, '/feed/', homeUrl );
	} );

	test( "a post's own feed redirects", async ( { request } ) => {
		// template_redirect's redirect_public_pages() runs before do_feed()
		// ever gets a chance, so a single post's own feed URL matches the
		// 'post' branch first and 301s to the front page, not disable_feed().
		await expectRedirect( request, `${ seededPost.permalink }feed/`, frontPageUrl );
	} );

	test( 'feed format variants all redirect', async ( { request } ) => {
		const feedPaths = [ '/feed/', '/feed/rss2/', '/feed/atom/', '/feed/rdf/' ];

		for ( const feedPath of feedPaths ) {
			await expectRedirect( request, feedPath, homeUrl );
		}
	} );

	test( 'the site comments feed still renders', async ( { request } ) => {
		// disable_feed() bails on comment feeds when another post type (here
		// 'page', by default) supports comments, leaving this one alone.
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

	/* -------------------------------------------------------------------
	 * Term and author feeds (see docblock) — swept up via two different
	 * code paths, per test below.
	 * ---------------------------------------------------------------- */

	test( "a category archive's feed redirects, swept in by disable_feed()", async ( {
		request,
	} ) => {
		// modify_taxonomies_arguments() strips 'category''s query_var by
		// default, and WP_Query only sets is_category() through that
		// query_var, so redirect_public_pages()'s category_archive branch
		// never matches; the request falls through to disable_feed() instead.
		await expectRedirect( request, `${ categoryTerm.link }feed/`, homeUrl );
	} );

	test( "a tag archive's feed redirects, caught by redirect_public_pages() first", async ( {
		request,
	} ) => {
		// Unlike 'category_name', WP_Query keeps a legacy code path for the
		// 'tag' query var that ignores the taxonomy's query_var setting, so
		// is_tag() stays true and redirect_public_pages() catches this first
		// -- target is the front page, not home_url(), unlike the category
		// feed above.
		await expectRedirect( request, `${ tagTerm.link }feed/`, frontPageUrl );
	} );

	test( "an author archive's feed redirects, swept in by disable_feed()", async ( {
		request,
	} ) => {
		// dwpb_disable_author_archives defaults to false, so
		// redirect_public_pages()'s author_archive branch never matches here;
		// disable_feed() is the only thing that catches this, the same way it
		// catches the category feed above.
		await expectRedirect( request, '/author/admin/feed/', homeUrl );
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

	// Restored in afterEach, not the test body -- see settings-screens.spec.ts.
	test.afterEach( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'a tag feed is independently swept in by disable_feed(), not just caught by redirect_public_pages() first', async ( {
		request,
		requestUtils,
	} ) => {
		// Switching redirect_public_pages() off proves disable_feed()
		// independently catches a tag feed too, not just the plain request
		// where redirect_public_pages() wins the race first.
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_front_end: false,
		} );

		await expectRedirect( request, `${ tagTerm.link }feed/`, homeUrl );
	} );
} );
