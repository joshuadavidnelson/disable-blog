
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { adminUrl, editPhp, editTagsPhp, postNewPhp, postPhp, termPhp } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { wpCliOk } from '../../config/wp-cli';

test.describe( 'admin: redirects (default state)', () => {
	let editPageTarget: string;
	let postNewPageTarget: string;
	let dashboardTarget: string;
	let seededPage: SeededPost;
	let seededPost: SeededPost;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );

		editPageTarget = `${ config.homeUrl }${ editPhp( 'page' ) }`;
		postNewPageTarget = `${ config.homeUrl }${ postNewPhp( 'page' ) }`;
		dashboardTarget = `${ config.homeUrl }${ adminUrl( 'index.php' ) }`;

		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'admin redirects page' ),
		} );
		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'admin redirects post' ),
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await content.cleanup( requestUtils );
	} );

	test( 'the posts list redirects to the pages list', async ( { request } ) => {
		await expectRedirect( request, adminUrl( 'edit.php' ), editPageTarget, 301 );
	} );

	test( 'an explicit post_type=post list redirects to the pages list', async ( {
		request,
	} ) => {
		await expectRedirect(
			request,
			editPhp( 'post' ),
			editPageTarget,
			301
		);
	} );

	test( 'the new post screen redirects to the new page screen', async ( {
		request,
	} ) => {
		await expectRedirect( request, adminUrl( 'post-new.php' ), postNewPageTarget, 301 );
	} );

	test( 'an explicit post_type=post new screen redirects', async ( { request } ) => {
		await expectRedirect(
			request,
			postNewPhp( 'post' ),
			postNewPageTarget,
			301
		);
	} );

	test( 'editing a post, the category and tag screens and Available Tools redirect to the dashboard', async ( {
		request,
		requestUtils,
	} ) => {
		const category = await content.seedTerm( requestUtils, {
			taxonomy: 'category',
			name: uniqueTitle( 'admin redirects category' ),
		} );

		for ( const url of [
			postPhp( seededPost.id ),
			editTagsPhp( 'category' ),
			editTagsPhp( 'post_tag' ),
			termPhp( 'category', category.termId ),
			adminUrl( 'tools.php' ),
		] ) {
			await expectRedirect( request, url, dashboardTarget, 301 );
		}
	} );

	test( 'the pages list is not redirected', async ( { request } ) => {
		await expectStatus( request, editPhp( 'page' ), 200 );
	} );

	test( 'the comments and discussion screens are not redirected by default', async ( {
		request,
	} ) => {
		await expectStatus( request, adminUrl( 'edit-comments.php' ), 200 );
		await expectStatus( request, adminUrl( 'options-discussion.php' ), 200 );
	} );

	test( 'editing a page is not redirected', async ( {
		request,
	} ) => {
		await expectStatus( request, postPhp( seededPage.id ), 200 );
	} );

	test( "another plugin's page under Tools is not redirected", async ( { request } ) => {
		await expectStatus( request, adminUrl( 'tools.php?page=dwpb-test-tools' ), 200 );
	} );

	test( 'link categories stay editable', async ( { request, requestUtils } ) => {
		const linkCategory = await content.seedTerm( requestUtils, {
			taxonomy: 'link_category',
			name: uniqueTitle( 'admin redirects link category' ),
		} );

		// WordPress blocks both screens while the link manager is off.
		await wpCliOk( [ 'option', 'update', 'link_manager_enabled', '1' ] );

		try {
			await expectStatus( request, editTagsPhp( 'link_category' ), 200 );
			await expectStatus( request, termPhp( 'link_category', linkCategory.termId ), 200 );
		} finally {
			await wpCliOk( [ 'option', 'update', 'link_manager_enabled', '0' ] );
		}
	} );
} );
