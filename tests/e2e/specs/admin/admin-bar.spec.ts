/**
 * The comments bubble counts pending comments only, so these tests seed pending
 * ones. The dropdown links are hidden until hover, so they are counted rather
 * than checked for visibility.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import type { Page } from '@playwright/test';

import {
	seedPost,
	seedPage,
	seedComment,
	deletePosts,
	uniqueTitle,
} from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { ADMIN_BAR_NEW_POST, ADMIN_BAR_NEW_PAGE } from '../../config/admin';
import { storageStatePath } from '../../config/roles';

const ADMIN_BAR_NEW_CONTENT = '#wp-admin-bar-new-content';

// Core puts no bare `count` class on it.
const ADMIN_BAR_COMMENTS_LABEL = '#wp-admin-bar-comments .ab-label';

async function readCommentsBubbleCount( page: Page ): Promise< number > {
	const text = await page.locator( ADMIN_BAR_COMMENTS_LABEL ).textContent();

	return Number( text?.trim() );
}

test.describe( 'admin: admin bar — New Post (administrator)', () => {
	test( 'the New Post link is removed for administrators', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( ADMIN_BAR_NEW_POST ) ).toHaveCount( 0 );

		await expect( page.locator( ADMIN_BAR_NEW_PAGE ) ).toHaveCount( 1 );
		await expect( page.locator( ADMIN_BAR_NEW_CONTENT ) ).toBeVisible();
	} );
} );

test.describe( 'admin: admin bar — New Post (editor)', () => {
	test.use( { storageState: storageStatePath( 'editor' ) } );

	test( 'the New Post link is removed for editors', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( ADMIN_BAR_NEW_POST ) ).toHaveCount( 0 );

		await expect( page.locator( ADMIN_BAR_NEW_PAGE ) ).toHaveCount( 1 );
		await expect( page.locator( ADMIN_BAR_NEW_CONTENT ) ).toBeVisible();
	} );
} );

test.describe( 'admin: admin bar — comments bubble (administrator)', () => {
	test.describe( 'pending comment on a post (unsupported type)', () => {
		let seededPost: SeededPost;
		let before: number;

		test.beforeEach( async ( { admin, page, requestUtils } ) => {
			await admin.visitAdminPage( 'index.php' );

			await expect( page.locator( '#wp-admin-bar-comments' ) ).toBeVisible();

			before = await readCommentsBubbleCount( page );

			seededPost = await seedPost( requestUtils, {
				title: uniqueTitle( 'admin bar comments post' ),
			} );
			await seedComment( requestUtils, { postId: seededPost.id, approved: false } );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await deletePosts( requestUtils, [ seededPost.id ] );
		} );

		test( 'the comments bubble excludes pending comments on posts', async ( {
			admin,
			page,
		} ) => {
			await admin.visitAdminPage( 'index.php' );
			const after = await readCommentsBubbleCount( page );

			expect( after ).toBe( before );
		} );
	} );

	test.describe( 'pending comment on a page (supported type)', () => {
		let seededPage: SeededPost;
		let before: number;

		test.beforeEach( async ( { admin, page, requestUtils } ) => {
			await admin.visitAdminPage( 'index.php' );

			before = await readCommentsBubbleCount( page );

			seededPage = await seedPage( requestUtils, {
				title: uniqueTitle( 'admin bar comments page' ),
			} );
			await seedComment( requestUtils, { postId: seededPage.id, approved: false } );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await deletePosts( requestUtils, [ seededPage.id ] );
		} );

		test( 'page comments are counted in the bubble', async ( { admin, page } ) => {
			// Shows that the bubble does change when it should.
			await admin.visitAdminPage( 'index.php' );
			const after = await readCommentsBubbleCount( page );

			expect( after ).toBe( before + 1 );
		} );
	} );
} );
