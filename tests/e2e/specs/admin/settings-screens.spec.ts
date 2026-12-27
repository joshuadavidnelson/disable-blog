/**
 * Settings are restored in `afterEach`, because a test that times out never
 * reaches its last lines.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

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

		// This row has no label.
		const rssUseExcerptRow = page.locator( 'tr', {
			has: page.locator( 'input[name="rss_use_excerpt"]' ),
		} );
		await expect.soft( rssUseExcerptRow ).toBeHidden();

		await expect.soft( page.locator( '#front-static-pages' ) ).toBeVisible();
	} );

	test.describe( 'reading settings notices (mutates site-wide reading settings)', () => {
		let previous: ReadingSettings | undefined;

		test.afterEach( async ( { requestUtils } ) => {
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

			// The posts list redirects.
			await admin.visitAdminPage( 'edit.php', 'post_type=page' );

			await expect( noticeWith( page, STRINGS.no_front_page_notice ) ).toBeVisible();
			await expect( page.getByRole( 'link', { name: 'Reading Settings' } ) ).toBeVisible();
		} );
	} );

	test( 'the writing screen drops the blog-related settings', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-writing.php' );

		await expect.soft( formTableRow( page, 'default_post_format' ) ).toBeHidden();
		await expect.soft( formTableRow( page, 'default_category' ) ).toBeHidden();

		await expect.soft( page.locator( '#ping_sites' ) ).toHaveCount( 0 );
		await expect.soft( page.locator( '#mailserver_url' ) ).toHaveCount( 0 );

		// WordPress has no other row left on this screen.
		await expect
			.soft( page.getByRole( 'heading', { name: 'Writing Settings' } ) )
			.toBeVisible();
	} );

	test( 'the permalinks screen drops the category structure tag but keeps author', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-permalink.php' );

		// The Help tab mentions the tag too.
		const availableTags = page.locator( '.available-structure-tags' );
		const categoryButton = availableTags.locator( 'button', { hasText: '%category%' } );
		const authorButton = availableTags.locator( 'button', { hasText: '%author%' } );

		await expect( categoryButton ).toHaveCount( 0 );

		await expect( authorButton ).toBeVisible();
	} );
} );
