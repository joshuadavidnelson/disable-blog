/**
 * An author can't edit pages, so the redirect from the posts list to the pages
 * list ends in WordPress's 403 screen. That is expected.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { adminUrl, ADMIN_BAR_NEW_POST } from '../../config/admin';
import { storageStatePath } from '../../config/roles';

const ADMIN_BAR_NEW_CONTENT = '#wp-admin-bar-new-content';

const WP_ADMIN_BAR = '#wpadminbar';

test.describe( 'roles: author', () => {
	test.use( { storageState: storageStatePath( 'author' ) } );

	test( 'an author hitting the posts list lands on a permission error', async ( {
		request,
	} ) => {
		const response = await request.get( adminUrl( 'edit.php' ) );
		const body = await response.text();

		expect( body ).toContain( 'You need a higher level of permission.' );
		expect( body ).toContain( 'Sorry, you are not allowed to edit posts in this post type.' );

		expect( response.status() ).toBe( 403 );
	} );
} );

test.describe( 'roles: editor', () => {
	test.use( { storageState: storageStatePath( 'editor' ) } );

	test( 'an editor hitting the posts list reaches the pages list', async ( { request } ) => {
		const response = await request.get( adminUrl( 'edit.php' ) );
		const body = await response.text();

		expect( response.url() ).toContain( 'post_type=page' );
		expect( body ).toContain( 'wp-list-table' );
		expect( body ).toContain( 'id="the-list"' );

		expect( response.status() ).toBe( 200 );
	} );
} );

test.describe( 'roles: subscriber', () => {
	test.use( { storageState: storageStatePath( 'subscriber' ) } );

	test( 'a subscriber sees no content-creation nodes in the front-end admin bar', async ( {
		page,
	} ) => {
		await page.goto( '/' );

		// A subscriber can create nothing, so WordPress leaves out the whole "+ New"
		// menu.
		await expect( page.locator( ADMIN_BAR_NEW_POST ) ).toHaveCount( 0 );
		await expect( page.locator( ADMIN_BAR_NEW_CONTENT ) ).toHaveCount( 0 );

		await expect( page.locator( WP_ADMIN_BAR ) ).toBeVisible();
	} );
} );

test.describe( 'roles: anonymous', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	test( 'an anonymous request to the posts list is sent to wp-login', async ( { request } ) => {
		const response = await request.get( adminUrl( 'edit.php' ), { maxRedirects: 0 } );
		const location = response.headers()[ 'location' ] ?? null;

		// WordPress adds a redirect_to argument, which isn't checked.
		expect(
			location,
			`Expected a redirect to wp-login.php, got status ${ response.status() } with ` +
				`Location: ${ location ?? '(none)' }`
		).toContain( 'wp-login.php' );

		expect( response.status() ).toBe( 302 );
	} );
} );
