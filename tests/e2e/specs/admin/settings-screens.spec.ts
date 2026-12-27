/**
 * Settings screens (Reading, Writing, Permalinks) and their notices, default
 * plugin state.
 *
 * On the permalinks screen, available_permalink_structure_tags() drops the
 * %category% button server-side.
 *
 * Default state leaves `%author%` in place (dwpb_disable_author_archives
 * defaults false) while `%category%` goes, which is what makes the author
 * assertions usable as controls.
 *
 * The reading-settings describe restores in afterEach, not the test body: a
 * body is abandoned mid-unwind on timeout, stranding the setting for every
 * later spec.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { formTableRow, noticeWith } from '../../config/admin';
import { setReadingSettings, siteConfig } from '../../config/seed';
import type { ReadingSettings } from '../../config/seed';
import { STRINGS } from '../../config/strings';

test.describe( 'admin: settings screens (default state)', () => {
	test( 'the reading screen hides the blog-related rows', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-reading.php' );

		await expect.soft( page.locator( 'body' ) ).toHaveClass( /(^|\s)disabled-blog(\s|$)/ );
		await expect.soft( formTableRow( page, 'posts_per_page' ) ).toBeHidden();
		await expect.soft( formTableRow( page, 'posts_per_rss' ) ).toBeHidden();

		// rss_use_excerpt's row has no <label for>, only a <legend>, so match
		// on its radio inputs instead.
		const rssUseExcerptRow = page.locator( 'tr', {
			has: page.locator( 'input[name="rss_use_excerpt"]' ),
		} );
		await expect.soft( rssUseExcerptRow ).toBeHidden();

		// Control: the front-page chooser row is excluded from the hide rule.
		await expect.soft( page.locator( '#front-static-pages' ) ).toBeVisible();
	} );

	test.describe( 'reading settings notices (mutates site-wide reading settings)', () => {
		let previous: ReadingSettings | undefined;

		test.afterEach( async ( { requestUtils } ) => {
			// Restore the exact prior value rather than re-running setupSite().
			if ( previous ) {
				await setReadingSettings( requestUtils, previous );
				previous = undefined;
			}
		} );

		test( 'the front-page-equals-posts-page notice appears', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			const config = await siteConfig( requestUtils );

			( { previous } = await setReadingSettings( requestUtils, {
				pageForPosts: config.homeId,
			} ) );

			await admin.visitAdminPage( 'options-reading.php' );

			await expect( noticeWith( page, STRINGS.front_equals_posts_notice ) ).toBeVisible();
		} );

		test( 'the no-front-page notice appears on the plugins screen', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			( { previous } = await setReadingSettings( requestUtils, {
				showOnFront: 'posts',
			} ) );

			await admin.visitAdminPage( 'plugins.php' );

			await expect( noticeWith( page, STRINGS.no_front_page_notice ) ).toBeVisible();
		} );

		test( 'the no-front-page notice on options-reading.php points at the form below it, not itself', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			( { previous } = await setReadingSettings( requestUtils, {
				showOnFront: 'posts',
			} ) );

			await admin.visitAdminPage( 'options-reading.php' );

			await expect( noticeWith( page, STRINGS.no_front_page_notice ) ).toBeVisible();

			// On options-reading.php the notice tells the user to pick a page
			// right here rather than linking to Reading Settings.
			await expect(
				noticeWith( page, 'Select a page for your homepage below.' )
			).toBeVisible();
			await expect( page.getByRole( 'link', { name: 'Reading Settings' } ) ).toHaveCount( 0 );
		} );

		test( 'the no-front-page notice appears on a post type list screen too', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			( { previous } = await setReadingSettings( requestUtils, {
				showOnFront: 'posts',
			} ) );

			// post_type=post/no post_type redirects elsewhere via
			// redirect_admin_edit(), so post_type=page is required to reach
			// the 'edit' screen base at all.
			await admin.visitAdminPage( 'edit.php', 'post_type=page' );

			await expect( noticeWith( page, STRINGS.no_front_page_notice ) ).toBeVisible();
			await expect( page.getByRole( 'link', { name: 'Reading Settings' } ) ).toBeVisible();
		} );
	} );

	test( 'the writing screen drops the blog-related settings', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-writing.php' );

		await expect.soft( formTableRow( page, 'default_post_format' ) ).toBeHidden();
		await expect.soft( formTableRow( page, 'default_category' ) ).toBeHidden();

		// Removed server-side, not just hidden, hence toHaveCount( 0 ).
		await expect.soft( page.locator( '#ping_sites' ) ).toHaveCount( 0 );
		await expect.soft( page.locator( '#mailserver_url' ) ).toHaveCount( 0 );

		// Control: modern WordPress has no other row left here to check.
		await expect
			.soft( page.getByRole( 'heading', { name: 'Writing Settings' } ) )
			.toBeVisible();
	} );

	test( 'the permalinks screen drops the category structure tag but keeps author', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-permalink.php' );

		// Scoped to .available-structure-tags: the Help tab also mentions
		// "%category%" in prose, which an unscoped match would hit too.
		const availableTags = page.locator( '.available-structure-tags' );
		const categoryButton = availableTags.locator( 'button', { hasText: '%category%' } );
		const authorButton = availableTags.locator( 'button', { hasText: '%author%' } );

		await expect( categoryButton ).toHaveCount( 0 );

		// Control: author archives stay enabled by default.
		await expect( authorButton ).toBeVisible();
	} );
} );
