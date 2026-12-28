/**
 * What another post type keeps is checked in post-type-features.spec.ts. This
 * spec checks that posts don't show up there.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle, flushRewrites, postState } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { termRowLocator } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';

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
			commentStatus: 'open',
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
			tags: [ tagTerm.termId ],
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

	test( 'category archives list CPT content but not posts', async ( { request } ) => {
		const response = await request.get( categoryTerm.link );
		const body = await response.text();

		expect( body ).toContain( newsItem.title );
		expect( body ).not.toContain( otherPost.title );
	} );

	test( 'tag archives list CPT content but not posts', async ( { request } ) => {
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

	test( "edit-tags.php's Count column is scoped to the current screen's post type", async ( {
		admin,
		page,
	} ) => {
		// Each screen counts only its own post type.
		for ( const [ taxonomy, { termId } ] of [
			[ 'category', categoryTerm ],
			[ 'post_tag', tagTerm ],
		] as const ) {
			for ( const [ postType, count ] of [ [ 'news', '1' ], [ 'post', '2' ] ] ) {
				await admin.visitAdminPage(
					'edit-tags.php',
					`taxonomy=${ taxonomy }&post_type=${ postType }`
				);
				await expect
					.soft( termRowLocator( page, termId ).locator( '.column-posts' ) )
					.toHaveText( count );
			}
		}
	} );

	test( 'the sitemap index lists the CPT', async ( { request } ) => {
		const response = await request.get( '/wp-sitemap.xml' );
		const body = await response.text();

		expect( body ).toContain( 'wp-sitemap-posts-news-1.xml' );
	} );

	test( 'comments stay open and the comment feed renders', async ( { request, requestUtils } ) => {
		const state = await postState( requestUtils, newsItem.id );

		expect( state.commentsOpen ).toBe( true );
		await expectStatus( request, `${ newsItem.permalink }feed/`, 200 );
	} );

	test( 'the archive feed renders', async ( { request } ) => {
		const response = await expectStatus( request, '/news/feed/', 200 );

		expect( await response.text() ).toContain( newsItem.title );
	} );
} );
