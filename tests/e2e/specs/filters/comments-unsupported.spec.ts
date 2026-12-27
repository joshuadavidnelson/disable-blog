/**
 * wp-admin behaviour when `dwpb_post_types_with_feature( 'comments' )` is
 * forced false via a `dwpb_post_types_supporting_comments` override.
 * `page`/`attachment` support comments by default, so this spec flips that
 * gate: the Comments menu, Discussion settings submenu, and admin-bar
 * comments bubble disappear.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import {
	MENU_COMMENTS,
	MENU_PAGES,
	MENU_SETTINGS,
	ADMIN_BAR_COMMENTS,
	menuLink,
} from '../../config/admin';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Parent "+ New" dropdown node, used as a control that the toolbar rendered.
const ADMIN_BAR_NEW_CONTENT = '#wp-admin-bar-new-content';

test.describe( 'filters: comments unsupported (dwpb_post_types_supporting_comments === false)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_post_types_supporting_comments: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the Comments menu is removed', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( page.locator( MENU_COMMENTS ) ).toHaveCount( 0 );
		await expect( page.locator( MENU_PAGES ) ).toBeVisible();
	} );

	test( 'the Discussion settings submenu is removed', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( menuLink( page, 'options-discussion.php' ) ).toHaveCount( 0 );
		await expect( page.locator( MENU_SETTINGS ) ).toBeVisible();
	} );

	test( 'the admin-bar comments bubble is removed', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( ADMIN_BAR_COMMENTS ) ).toHaveCount( 0 );
		await expect( page.locator( ADMIN_BAR_NEW_CONTENT ) ).toBeVisible();
	} );
} );
