/**
 * The blog page keeps its default redirect, which shows that each archive has
 * its own filter.
 */

import { test } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectRedirect } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Same host, because wp_safe_redirect() rejects any other.
const OVERRIDE_PATH = '/dwpb-test-filter-override/';

// Fixed, known post date so the year-archive URL below is deterministic
// instead of depending on "today" (mirrors frontend/redirects.spec.ts).
const POST_YEAR = '2022';
const POST_DATE = `${ POST_YEAR }-03-14 09:30:00`;

test.describe( 'filters: generic filter-override mechanism (dwpb_redirect_date_archive)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let frontPageUrl: string;
	let overrideUrl: string;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		frontPageUrl = config.frontPageUrl;
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH }`;

		await content.seedPost( requestUtils, {
			title: uniqueTitle( 'filter override date archive post' ),
			postDate: POST_DATE,
		} );

		await setFilterOverrides( requestUtils, {
			dwpb_redirect_date_archive: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
		await content.cleanup( requestUtils );
	} );

	test( 'a date archive redirects to the overridden URL', async ( { request } ) => {
		await expectRedirect( request, `/${ POST_YEAR }/`, overrideUrl );
	} );

	test( 'the blog page still redirects to the default front page', async ( { request } ) => {
		await expectRedirect( request, '/blog/', frontPageUrl );
	} );
} );

test.describe( 'filters: generic filter-override mechanism (dwpb_redirect_category_archive)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let frontPageUrl: string;
	let overrideUrl: string;
	let categorySlug: string;
	let categoryTermId: number;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		frontPageUrl = config.frontPageUrl;
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH }category/`;

		const term = await content.seedTerm( requestUtils, {
			taxonomy: 'category',
			name: uniqueTitle( 'filter override category archive term' ),
		} );
		categorySlug = term.slug;
		categoryTermId = term.termId;

		await setFilterOverrides( requestUtils, {
			dwpb_redirect_category_archive: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
		await content.cleanup( requestUtils );
	} );

	test( 'a category archive redirects to the overridden URL', async ( { request } ) => {
		await expectRedirect( request, `/category/${ categorySlug }/`, overrideUrl );
	} );

	test( 'the blog page still redirects to the default front page', async ( { request } ) => {
		await expectRedirect( request, '/blog/', frontPageUrl );
	} );

	test( 'the blog page still redirects to the default front page when the request carries an incidental cat query var', async ( {
		request,
	} ) => {
		// WordPress sets the queried object from `cat` whatever it serves, so the
		// plugin must not take this for a category archive.
		await expectRedirect( request, `/blog/?cat=${ categoryTermId }`, frontPageUrl );
	} );
} );

test.describe( 'filters: generic filter-override mechanism (dwpb_redirect_post_tag_archive)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let frontPageUrl: string;
	let overrideUrl: string;
	let tagSlug: string;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		frontPageUrl = config.frontPageUrl;
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH }tag/`;

		const term = await content.seedTerm( requestUtils, {
			taxonomy: 'post_tag',
			name: uniqueTitle( 'filter override tag archive term' ),
		} );
		tagSlug = term.slug;

		await setFilterOverrides( requestUtils, {
			dwpb_redirect_post_tag_archive: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
		await content.cleanup( requestUtils );
	} );

	test( 'a tag archive redirects to the overridden URL', async ( { request } ) => {
		await expectRedirect( request, `/tag/${ tagSlug }/`, overrideUrl );
	} );

	test( 'the blog page still redirects to the default front page', async ( { request } ) => {
		await expectRedirect( request, '/blog/', frontPageUrl );
	} );

	test( 'the blog page still redirects to the default front page when the request carries an incidental tag query var', async ( {
		request,
	} ) => {
		// The same for `tag`.
		await expectRedirect( request, `/blog/?tag=${ tagSlug }`, frontPageUrl );
	} );
} );
