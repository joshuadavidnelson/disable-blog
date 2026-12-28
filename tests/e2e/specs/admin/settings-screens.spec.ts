/**
 * Settings are restored in `afterEach`, because a test that times out never
 * reaches its last lines.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { formTableRow, noticeWith } from '../../config/admin';
import { setReadingSettings, siteConfig } from '../../config/seed';
import type { ReadingSettings } from '../../config/seed';
import { pluginStrings } from '../../config/strings';

test.describe( 'admin: settings screens (default state)', () => {
	test( 'the reading screen carries the plugin body class', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-reading.php' );

		await expect( page.locator( 'body' ) ).toHaveClass( /(^|\s)disabled-blog(\s|$)/ );
	} );

	test( 'the reading screen hides the blog-related rows', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-reading.php' );

		await expect( formTableRow( page, 'posts_per_page' ) ).toBeHidden();
		await expect( formTableRow( page, 'posts_per_rss' ) ).toBeHidden();

		// This row has no label.
		const rssUseExcerptRow = page.locator( 'tr', {
			has: page.locator( 'input[name="rss_use_excerpt"]' ),
		} );
		await expect( rssUseExcerptRow ).toBeHidden();

		await expect( page.locator( '#front-static-pages' ) ).toBeVisible();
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

			const strings = await pluginStrings( requestUtils );
			await expect( noticeWith( page, strings.front_equals_posts_notice ) ).toBeVisible();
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

			const strings = await pluginStrings( requestUtils );
			await expect( noticeWith( page, strings.no_front_page_notice ) ).toBeVisible();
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

			const strings = await pluginStrings( requestUtils );
			await expect( noticeWith( page, strings.no_front_page_notice ) ).toBeVisible();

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

			const strings = await pluginStrings( requestUtils );
			await expect( noticeWith( page, strings.no_front_page_notice ) ).toBeVisible();
			await expect( page.getByRole( 'link', { name: 'Reading Settings' } ) ).toBeVisible();
		} );
	} );

	// WordPress has no other row left on this screen.

	test( 'the writing screen hides the post format row', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-writing.php' );

		await expect( formTableRow( page, 'default_post_format' ) ).toBeHidden();

		await expect( page.getByRole( 'heading', { name: 'Writing Settings' } ) ).toBeVisible();
	} );

	test( 'the writing screen hides the default category row', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-writing.php' );

		await expect( formTableRow( page, 'default_category' ) ).toBeHidden();

		await expect( page.getByRole( 'heading', { name: 'Writing Settings' } ) ).toBeVisible();
	} );

	test( 'the writing screen drops update services and post-via-email', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-writing.php' );

		await expect( page.locator( '#ping_sites' ) ).toHaveCount( 0 );
		await expect( page.locator( '#mailserver_url' ) ).toHaveCount( 0 );

		await expect( page.getByRole( 'heading', { name: 'Writing Settings' } ) ).toBeVisible();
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

	test( 'the permalinks screen JS hides the category/tag base rows, and "Optional" when nothing else is in it', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'options-permalink.php' );

		// Without the field, the check for a hidden row would pass on any page.
		await expect( page.locator( '#category_base' ) ).toHaveCount( 1 );
		await expect( page.locator( '#tag_base' ) ).toHaveCount( 1 );

		// The class on the row itself, because the hidden table around it would hide
		// the row either way.
		await expect( formTableRow( page, 'category_base' ) ).toHaveClass(
			/(^|\s)hidden(\s|$)/
		);
		await expect( formTableRow( page, 'tag_base' ) ).toHaveClass( /(^|\s)hidden(\s|$)/ );
		await expect( formTableRow( page, 'category_base' ) ).toBeHidden();
		await expect( formTableRow( page, 'tag_base' ) ).toBeHidden();

		// CSS rather than a role or text query, which doesn't find hidden elements.
		const optionalHeading = page.locator( 'h2.title', { hasText: 'Optional' } );
		// By position, because WordPress names this paragraph only from 7.0.
		const optionalDescription = page.locator( 'h2.title:has-text("Optional") + p' );

		await expect( optionalHeading ).toHaveCount( 1 );
		await expect( optionalDescription ).toHaveCount( 1 );

		// WordPress 7.2 adds a "Random base" row, and the section stays for it.
		const hasOtherRows = ( await page.locator( '#wp_random_base' ).count() ) > 0;
		await expect( optionalHeading ).toBeVisible( { visible: hasOtherRows } );
		await expect( optionalDescription ).toBeVisible( { visible: hasOtherRows } );

		await expect( page.getByRole( 'heading', { name: 'Permalink Settings' } ) ).toBeVisible();
	} );
} );
