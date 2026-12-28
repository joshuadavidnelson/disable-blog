
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle, setReadingSettings } from '../../config/seed';
import type { SeededPost, ReadingSettings } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectRedirect, expectStatus, expectNoRedirect } from '../../config/redirects';

/** Fixed, so the archive URLs below don't depend on today's date. */
const POST_YEAR = '2022';
const POST_MONTH = '03';
const POST_DATE = `${ POST_YEAR }-${ POST_MONTH }-14 09:30:00`;

test.describe( 'frontend: redirects (default state)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let frontPageUrl: string;
	let seededPost: SeededPost;
	let secondPost: SeededPost;
	let seededPage: SeededPost;
	let tagSlug: string;

	let originalPostsPerPage: number | undefined;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		frontPageUrl = config.frontPageUrl;

		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'redirects post' ),
			postDate: POST_DATE,
		} );

		secondPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'redirects post 2' ),
			postDate: POST_DATE,
		} );

		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'redirects page' ),
		} );

		const term = await content.seedTerm( requestUtils, {
			taxonomy: 'post_tag',
			name: uniqueTitle( 'redirects tag' ),
			assignTo: seededPost.id,
		} );
		tagSlug = term.slug;

		// Without a real page 2, WordPress answers /blog/page/2/ with a 404 before the
		// plugin runs.
		const settings = await requestUtils.rest< { posts_per_page: number } >( {
			path: '/wp/v2/settings',
		} );
		originalPostsPerPage = settings.posts_per_page;

		await requestUtils.rest( {
			method: 'PUT',
			path: '/wp/v2/settings',
			data: { posts_per_page: 1 },
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Unset if beforeAll failed early.
		if ( undefined !== originalPostsPerPage ) {
			await requestUtils.rest( {
				method: 'PUT',
				path: '/wp/v2/settings',
				data: { posts_per_page: originalPostsPerPage },
			} );
		}

		await content.cleanup( requestUtils );
	} );

	test( 'a single post redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, seededPost.permalink, frontPageUrl );
	} );

	test( 'a plain ?p=<id> permalink redirects to the front page', async ( {
		request,
	} ) => {
		// A nonexistent id redirects too, so it would prove nothing.
		await expectRedirect( request, `/?p=${ seededPost.id }`, frontPageUrl );
	} );

	test( 'the posts page redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, '/blog/', frontPageUrl );
	} );

	test( 'posts page pagination redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, '/blog/page/2/', frontPageUrl );
	} );

	test( 'a year archive redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, `/${ POST_YEAR }/`, frontPageUrl );
	} );

	test( 'a month archive redirects to the front page', async ( { request } ) => {
		await expectRedirect(
			request,
			`/${ POST_YEAR }/${ POST_MONTH }/`,
			frontPageUrl
		);
	} );

	test( 'a category archive redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, '/category/uncategorized/', frontPageUrl );
	} );

	test( 'a tag archive redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, `/tag/${ tagSlug }/`, frontPageUrl );
	} );

	test( 'a post embed URL redirects to the front page', async ( { request } ) => {
		await expectRedirect( request, `${ seededPost.permalink }embed/`, frontPageUrl );
	} );

	test( 'a post comment-page URL redirects to the front page', async ( {
		request,
	} ) => {
		await expectRedirect(
			request,
			`${ seededPost.permalink }comment-page-1/`,
			frontPageUrl
		);
	} );

	test( 'a post trackback URL redirects to the front page', async ( {
		request,
	} ) => {
		await expectRedirect(
			request,
			`${ seededPost.permalink }trackback/`,
			frontPageUrl
		);
	} );

	test( 'the front page itself is not redirected', async ( { request } ) => {
		await expectStatus( request, '/', 200 );
	} );

	test( 'a regular page is not redirected', async ( { request } ) => {
		await expectStatus( request, seededPage.permalink, 200 );
	} );

	test( 'a post_type=post query exposes no post archive', async ( {
		request,
	} ) => {
		// WordPress ignores post_type for a type that isn't public and shows the front
		// page, so check that no post shows.
		const response = await expectStatus( request, '/?post_type=post', 200 );
		const body = await response.text();

		expect( body ).not.toContain( seededPost.title );
		expect( body ).not.toContain( secondPost.title );
	} );

	test( 'an author archive is not redirected by default', async ( { request } ) => {
		await expectNoRedirect( request, '/author/admin/' );
	} );

	test( 'an unknown URL still returns 404', async ( { request } ) => {
		const unknownPath = `/${ uniqueTitle( 'no-such-page' ).replace( /\s+/g, '-' ) }/`;

		await expectStatus( request, unknownPath, 404 );
	} );

	test( 'category and tag query vars do not redirect a search or a 404', async ( {
		request,
	} ) => {
		for ( const query of [
			'cat=0',
			'cat=1',
			'category_name=uncategorized',
			'tag_id=0',
			`tag=${ tagSlug }`,
		] ) {
			await expectStatus( request, `/?s=x&${ query }`, 200 );
			await expectStatus( request, `/dwpb-test-no-such-page/?${ query }`, 404 );
		}
	} );

	test( 'the query string is dropped on redirect', async ( { request } ) => {
		await expectRedirect(
			request,
			`${ seededPost.permalink }?utm_source=x&foo=1`,
			frontPageUrl
		);
	} );

	test.describe( 'no-front-page bail', () => {
		let previous: ReadingSettings | undefined;

		test.afterEach( async ( { requestUtils } ) => {
			if ( previous ) {
				await setReadingSettings( requestUtils, previous );
				previous = undefined;
			}
		} );

		test( 'a category archive is not redirected when there is no front page', async ( {
			request,
			requestUtils,
		} ) => {
			// The plugin checks page_on_front only. With just show_on_front changed it
			// would still redirect.
			( { previous } = await setReadingSettings( requestUtils, {
				showOnFront: 'posts',
				pageOnFront: 0,
			} ) );

			await expectStatus( request, '/category/uncategorized/', 200 );
		} );
	} );
} );
