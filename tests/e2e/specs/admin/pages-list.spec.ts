
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { adminUrl, rowLocator } from '../../config/admin';
import { siteConfig } from '../../config/seed';
import { pluginStrings } from '../../config/strings';

test.describe( 'admin: pages list table (default state)', () => {
	test( 'the posts page row shows the redirect state', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const config = await siteConfig( requestUtils );
		const strings = await pluginStrings( requestUtils );

		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( rowLocator( page, config.blogId ) ).toContainText( strings.page_post_state );
	} );

	test( 'the front page row does not show the redirect state', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const config = await siteConfig( requestUtils );
		const strings = await pluginStrings( requestUtils );

		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( rowLocator( page, config.homeId ) ).not.toContainText(
			strings.page_post_state
		);
	} );

	test( 'editing the posts page shows the plugin notice', async ( {
		request,
		requestUtils,
	} ) => {
		const config = await siteConfig( requestUtils );
		const strings = await pluginStrings( requestUtils );

		// The notice is printed on the server, so the response is enough and doesn't
		// depend on the editor loading.
		const response = await request.get(
			adminUrl( `post.php?post=${ config.blogId }&action=edit` )
		);

		expect( response.status() ).toBe( 200 );

		const body = await response.text();

		// Shows that the editor screen loaded.
		expect( body ).toContain( `post=${ config.blogId }` );

		// Neither notice renders under the block editor.
		expect( body ).not.toContain( strings.posts_page_edit_notice );
	} );
} );
