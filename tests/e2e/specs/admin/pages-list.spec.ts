
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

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
