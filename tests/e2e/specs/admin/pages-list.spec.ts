/**
 * The Pages list table (`edit.php?post_type=page`) and the Blog page's own
 * edit screen, default plugin state.
 *
 * `page_post_states()` adds the `page_post_state` copy ("Redirected to the
 * homepage") to the `page_for_posts` row whenever `has_front_page()` is
 * true -- only the Blog page's row, never the Home page's.
 *
 * `posts_page_notice()` shows only in the classic edit form, which the block
 * editor replaces for `page` unless a plugin switches it off.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { postPhp, rowLocator } from '../../config/admin';
import { siteConfig } from '../../config/seed';
import { STRINGS } from '../../config/strings';

test.describe( 'admin: pages list table (default state)', () => {
	test( 'the posts page row shows the redirect state', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const config = await siteConfig( requestUtils );
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( rowLocator( page, config.blogId ) ).toContainText( STRINGS.page_post_state );
	} );

	test( 'the front page row does not show the redirect state', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		// Control: the Home row must never carry this state.
		const config = await siteConfig( requestUtils );
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( rowLocator( page, config.homeId ) ).not.toContainText(
			STRINGS.page_post_state
		);
	} );

	test( 'the classic form of the posts page shows the plugin notice', async ( {
		request,
		requestUtils,
	} ) => {
		const { blogId } = await siteConfig( requestUtils );
		const editor = await ( await request.get( postPhp( blogId ) ) ).text();

		// The block editor loads the classic form for meta boxes, at an
		// address with a nonce that it prints in the page.
		const [ , url ] = editor.match( /_wpMetaBoxUrl = (".*?");/ ) ?? [];
		const form = await ( await request.get( JSON.parse( url ) ) ).text();

		expect( form ).toContain( STRINGS.posts_page_edit_notice );
	} );
} );
