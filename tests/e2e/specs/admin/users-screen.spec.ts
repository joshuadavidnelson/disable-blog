/**
 * The Users list table (`users.php`), default plugin state.
 *
 * `user_row_actions()` unsets the `view` row action only when
 * `dwpb_disable_author_archives` is true — false by default, so `view`
 * stays.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { userRowLocator } from '../../config/admin';
import { STRINGS } from '../../config/strings';

test( 'admin: the users screen counts pages instead of posts (default state)', async ( {
	admin,
	page,
	request,
	requestUtils,
} ) => {
	const me = await requestUtils.rest< { id: number } >( { path: '/wp/v2/users/me' } );

	await admin.visitAdminPage( 'users.php' );

	await expect.soft( page.locator( '#posts' ) ).toHaveCount( 0 );

	// The new column's header id is the post type slug itself ('page').
	await expect.soft( page.locator( 'th#page' ) ).toHaveText( STRINGS.users_pages_column_label );

	const row = userRowLocator( page, me.id );
	const pagesLink = row.locator( '.column-page a' );
	const pages = await request.get( `/wp-json/wp/v2/pages?author=${ me.id }` );
	await expect
		.soft( pagesLink.locator( '[aria-hidden]' ) )
		.toHaveText( pages.headers()[ 'x-wp-total' ] );
	await expect
		.soft( pagesLink )
		.toHaveAttribute( 'href', new RegExp( `edit\\.php\\?post_type=page&author=${ me.id }$` ) );

	// Row actions are hidden until hover, so assert presence, not visibility.
	await expect.soft( row.locator( '.row-actions .view a' ) ).toHaveCount( 1 );
} );
