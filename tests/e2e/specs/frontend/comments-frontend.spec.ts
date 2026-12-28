/**
 * Checks the comment status, not the page: the pinned theme shows no comment
 * form and doesn't use the filters the plugin hooks.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { uniqueTitle, postState } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';

test.describe( 'frontend: comment status on posts vs. pages (default state)', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let seededPost: SeededPost;
	let seededPage: SeededPost;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		// Open, so that a closed status can only come from the plugin.
		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'comments post' ),
			commentStatus: 'open',
			pingStatus: 'open',
		} );

		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'comments page' ),
			commentStatus: 'open',
			pingStatus: 'open',
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'comments and pings are closed on posts', async ( { requestUtils } ) => {
		const postCommentState = await postState( requestUtils, seededPost.id );

		expect( postCommentState.commentsOpen ).toBe( false );
		expect( postCommentState.pingsOpen ).toBe( false );
	} );

	test( 'comments and pings stay open on pages', async ( { requestUtils } ) => {
		const pageCommentState = await postState( requestUtils, seededPage.id );

		expect( pageCommentState.commentsOpen ).toBe( true );
		expect( pageCommentState.pingsOpen ).toBe( true );
	} );
} );
