
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle, flushRewrites } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { adminUrl, termRowLocator } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';
import { ADMIN_USERNAME, ADMIN_PASSWORD, callXmlRpc } from '../../config/xmlrpc';

test.describe( 'filters: CPT branches (dwpb_test_cpt_enabled)', () => {
	let homeUrl: string;
	let newsItem: SeededPost;
	let otherPost: SeededPost;
	let categoryTerm: { termId: number; slug: string; link: string };
	let tagTerm: { termId: number; slug: string; link: string };
	let topicTerm: { termId: number; slug: string; link: string };

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		( { homeUrl } = await siteConfig( requestUtils ) );

		await setFixtures( requestUtils, { [ FIXTURE_TOGGLES.cptEnabled ]: true } );

		await flushRewrites( requestUtils );

		newsItem = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'cpt news item' ),
			postType: 'news',
		} );

		categoryTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'category',
			name: uniqueTitle( 'cpt category' ),
			assignTo: newsItem.id,
		} );

		tagTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'post_tag',
			name: uniqueTitle( 'cpt tag' ),
			assignTo: newsItem.id,
		} );

		topicTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'news_topic',
			name: uniqueTitle( 'cpt topic' ),
			assignTo: newsItem.id,
		} );

		otherPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'cpt other post' ),
			categories: [ categoryTerm.termId ],
			tags: [ tagTerm.termId ],
		} );

		// Makes the count for posts (2) differ from the count WordPress caches on the
		// term (1).
		await content.seedPost( requestUtils, {
			title: uniqueTitle( 'cpt other post 2' ),
			categories: [ categoryTerm.termId ],
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );

		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.cptEnabled ] );

		await flushRewrites( requestUtils );
	} );

	test( 'the news CPT is publicly reachable', async ( { request } ) => {
		const response = await request.get( newsItem.permalink );

		expect( response.status() ).toBe( 200 );

		const body = await response.text();
		expect( body ).toContain( newsItem.title );
	} );

	test( 'category archives stop redirecting', async ( { request } ) => {
		await expectStatus( request, categoryTerm.link, 200 );
	} );

	test( 'category archives list CPT content but not posts', async ( { request } ) => {
		const response = await request.get( categoryTerm.link );
		const body = await response.text();

		expect( body ).toContain( newsItem.title );
		expect( body ).not.toContain( otherPost.title );
	} );

	test( 'tag archives stop redirecting and exclude posts', async ( { request } ) => {
		const response = await expectStatus( request, tagTerm.link, 200 );
		const body = await response.text();

		expect( body ).toContain( newsItem.title );
		expect( body ).not.toContain( otherPost.title );
	} );

	test( 'taxonomy feeds list CPT content but not posts', async ( { request } ) => {
		for ( const term of [ topicTerm, categoryTerm, tagTerm ] ) {
			const response = await expectStatus( request, `${ term.link }feed/`, 200 );
			const body = await response.text();

			expect( body ).toContain( newsItem.title );
			expect( body ).not.toContain( otherPost.title );
		}
	} );

	test( 'a search feed lists CPT content', async ( { request } ) => {
		const response = await expectStatus(
			request,
			`/?s=${ encodeURIComponent( newsItem.title ) }&feed=rss2`,
			200
		);

		expect( await response.text() ).toContain( newsItem.permalink );
	} );

	test( 'the main feed still redirects', async ( { request } ) => {
		await expectRedirect( request, '/feed/', homeUrl );
		await expectRedirect( request, '/?feed=rss2', homeUrl );
	} );

	test( 'the categories REST route returns', async ( { request } ) => {
		await expectStatus( request, '/wp-json/wp/v2/categories', 200 );
	} );

	test( 'the tags REST route returns', async ( { request } ) => {
		await expectStatus( request, '/wp-json/wp/v2/tags', 200 );
	} );

	test( 'the Categories admin menu returns', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		// Hidden until its parent menu is open.
		await expect(
			page.locator( '#adminmenu a[href*="edit-tags.php?taxonomy=category"]' )
		).toHaveCount( 1 );
		await expect( page.locator( '#adminmenu' ) ).toBeVisible();
	} );

	test( 'edit-tags.php stops redirecting', async ( { request } ) => {
		await expectStatus( request, adminUrl( 'edit-tags.php?taxonomy=category' ), 200 );
	} );

	test( "edit-tags.php's Count column is scoped to the current screen's post type", async ( {
		admin,
		page,
	} ) => {
		// Each screen counts only its own post type.
		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category&post_type=news' );
		await expect(
			termRowLocator( page, categoryTerm.termId ).locator( '.column-posts' )
		).toHaveText( '1' );

		await admin.visitAdminPage( 'edit-tags.php', 'taxonomy=category&post_type=post' );
		await expect(
			termRowLocator( page, categoryTerm.termId ).locator( '.column-posts' )
		).toHaveText( '2' );
	} );

	test( 'the sitemap index gains CPT and taxonomy sitemaps', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml' );
		const body = await response.text();

		expect( body ).toContain( 'wp-sitemap-posts-news-1.xml' );
		expect( body ).toContain( 'wp-sitemap-taxonomies-category-1.xml' );
	} );

	test( 'XML-RPC taxonomy methods are restored', async ( { request } ) => {
		const body = await callXmlRpc( request, 'metaWeblog.getCategories', [
			0,
			ADMIN_USERNAME,
			ADMIN_PASSWORD,
		] );

		expect( body ).not.toContain( '<name>faultCode</name>' );
		expect( body ).not.toContain( '-32601' );
	} );
} );
