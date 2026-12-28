/**
 * The status counts come from `wp_count_comments()`, which follows the same
 * rule as the list.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { seedComment, uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';

test.describe( 'admin: comments list table (default state)', () => {
	test.describe( 'filtering by post type', () => {
		let seededPage: SeededPost;
		let seededPost: SeededPost;
		let pageCommentContent: string;
		let postCommentContent: string;

		const content = createContentTracker();

		test.beforeAll( async ( { requestUtils } ) => {
			seededPage = await content.seedPage( requestUtils, {
				title: uniqueTitle( 'comments screen page' ),
			} );

			seededPost = await content.seedPost( requestUtils, {
				title: uniqueTitle( 'comments screen post' ),
			} );

			pageCommentContent = uniqueTitle( 'page comment body' );
			postCommentContent = uniqueTitle( 'post comment body' );

			await seedComment( requestUtils, {
				postId: seededPage.id,
				content: pageCommentContent,
				approved: true,
			} );

			await seedComment( requestUtils, {
				postId: seededPost.id,
				content: postCommentContent,
				approved: true,
			} );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await content.cleanup( requestUtils );
		} );

		test( 'post comments are filtered out of the comments list', async ( { admin, page } ) => {
			await admin.visitAdminPage( 'edit-comments.php' );

			// WordPress repeats each comment in a hidden textarea, which an unscoped match
			// would also find.

			await expect(
				page.locator( '#the-comment-list tr', { hasText: pageCommentContent } )
			).toHaveCount( 1 );

			await expect(
				page.locator( '#the-comment-list tr', { hasText: postCommentContent } )
			).toHaveCount( 0 );
		} );
	} );

	test.describe( 'empty state (only unsupported-type comments exist)', () => {
		let seededPage: SeededPost;
		let seededPost: SeededPost;
		let pageCommentId: number;

		const content = createContentTracker();

		test.beforeEach( async ( { requestUtils } ) => {
			seededPage = await content.seedPage( requestUtils, {
				title: uniqueTitle( 'comments screen empty-state page' ),
			} );
			seededPost = await content.seedPost( requestUtils, {
				title: uniqueTitle( 'comments screen empty-state post' ),
			} );

			const pageComment = await seedComment( requestUtils, {
				postId: seededPage.id,
				approved: true,
			} );
			pageCommentId = pageComment.id;

			await seedComment( requestUtils, { postId: seededPost.id, approved: true } );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await content.cleanup( requestUtils );
		} );

		test( 'the list reports no comments when only post comments exist', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			// Leaves only the comment on a post, which no view shows.
			await requestUtils.rest( {
				method: 'DELETE',
				path: `/wp/v2/comments/${ pageCommentId }?force=true`,
			} );

			await admin.visitAdminPage( 'edit-comments.php' );

			// WordPress repeats this text in a hidden second list.
			await expect(
				page.locator( '#the-comment-list' ).getByText( 'No comments found.' )
			).toBeVisible();
		} );
	} );

	test.describe( 'view counts', () => {
		const content = createContentTracker();

		test.afterEach( async ( { requestUtils } ) => {
			await content.cleanup( requestUtils );
		} );

		test( 'the view counts exclude post comments', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			// The count covers the whole site, so compare before and after.
			await admin.visitAdminPage( 'edit-comments.php' );

			const allCount = page.locator( '.subsubsub .all-count' );
			const before = Number( await allCount.innerText() );

			const extraPage = await content.seedPage( requestUtils, {
				title: uniqueTitle( 'comment count control page' ),
			} );

			const extraPost = await content.seedPost( requestUtils, {
				title: uniqueTitle( 'comment count control post' ),
			} );

			await seedComment( requestUtils, { postId: extraPage.id, approved: true } );
			await seedComment( requestUtils, { postId: extraPost.id, approved: true } );

			await admin.visitAdminPage( 'edit-comments.php' );
			const after = Number( await allCount.innerText() );

			expect( after ).toBe( before + 1 );
		} );
	} );
} );
