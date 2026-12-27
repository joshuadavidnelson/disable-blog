/**
 * What a second post type ('news', from the `dwpb-test-cpt.php` mu-plugin
 * fixture) gets when it uses the built-in 'category'/'post_tag' taxonomies
 * and comments: its own content, without posts, on the screens and archives
 * the plugin keeps for it. Whether each of those is kept or disabled is in
 * post-type-features.spec.ts.
 *
 * Rewrite rules must be flushed after the fixture is toggled on (so
 * `/news/...` and the taxonomy archive URLs resolve) and again after it's
 * toggled off in `afterAll`, so no later spec inherits stale rules.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { siteConfig, uniqueTitle, flushRewrites, postState } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { termRowLocator } from '../../config/admin';
import { expectStatus } from '../../config/redirects';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';

test.describe( 'filters: CPT branches (dwpb_test_cpt_enabled)', () => {
	let newsItem: SeededPost;
	let otherPost: SeededPost;
	let categoryTerm: { termId: number; slug: string; link: string };
	let tagTerm: { termId: number; slug: string; link: string };

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		await siteConfig( requestUtils );

		await setFixtures( requestUtils, { [ FIXTURE_TOGGLES.cptEnabled ]: true } );

		// Required so /news/... and the taxonomy archive base URLs resolve.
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

		otherPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'cpt other post' ),
			categories: [ categoryTerm.termId ],
			tags: [ tagTerm.termId ],
		} );

		// A second 'post' on both terms, for the taxonomy-count test below:
		// the raw cached WP_Term->count only ever reflects 'news' (1), so two
		// 'post's on the term (2) is what makes the 'post'-scoped screen's
		// count observably different from that cached value, proving
		// get_term_post_count_by_type() actually re-queried.
		await content.seedPost( requestUtils, {
			title: uniqueTitle( 'cpt other post 2' ),
			categories: [ categoryTerm.termId ],
			tags: [ tagTerm.termId ],
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );

		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.cptEnabled ] );

		// Flush again so no later spec inherits rewrite rules built with 'news'.
		await flushRewrites( requestUtils );
	} );

	test( 'the news CPT is publicly reachable', async ( { request } ) => {
		// Proves the fixture itself works before anything else here is asserted.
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

	test( "edit-tags.php's Count column is scoped to the current screen's post type", async ( {
		admin,
		page,
	} ) => {
		// Both terms sit on 1 'news' post and 2 'post's. filter_taxonomy_count()
		// re-queries by $screen->post_type, so each screen shows only its own
		// share -- not the raw cached count (which is 1 either way; see the
		// beforeAll comment), and not the 3-post combined total.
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
