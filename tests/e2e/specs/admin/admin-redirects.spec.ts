
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { adminUrl, editPhp, editTagsPhp, postNewPhp, postPhp } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';

test.describe( 'admin: redirects (default state)', () => {
	let editPageTarget: string;
	let postNewPageTarget: string;
	let dashboardTarget: string;
	let adminHome: string;
	let seededPage: SeededPost;
	let seededPost: SeededPost;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );

		editPageTarget = `${ config.homeUrl }${ editPhp( 'page' ) }`;
		postNewPageTarget = `${ config.homeUrl }${ postNewPhp( 'page' ) }`;
		dashboardTarget = `${ config.homeUrl }${ adminUrl( 'index.php' ) }`;
		adminHome = `${ config.homeUrl }${ adminUrl( '' ) }`;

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

	test( 'editing a post and the category and tag screens redirect to the dashboard', async ( {
		request,
	} ) => {
		for ( const url of [
			postPhp( seededPost.id ),
			editTagsPhp( 'category' ),
			editTagsPhp( 'post_tag' ),
		] ) {
			await expectRedirect( request, url, adminHome, 301 );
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

	test( 'a third-party tools.php subpage is not redirected by the plugin', async ( {
		request,
	} ) => {
		// WordPress itself sends a 302 for an unknown tools page, so a status check
		// alone isn't enough.
		const response = await request.get(
			adminUrl( 'tools.php?page=some-plugin-page' ),
			{ maxRedirects: 0 }
		);
		const status = response.status();
		const location = response.headers()[ 'location' ] ?? null;
		const isPluginDashboardRedirect = 301 === status && location === dashboardTarget;

		expect(
			isPluginDashboardRedirect,
			'Expected tools.php?page=some-plugin-page NOT to be redirected by the ' +
				`plugin to the dashboard, but got status ${ status } with ` +
				`Location: ${ location ?? '(none)' }`
		).toBe( false );
	} );

	test( 'editing a page is not redirected', async ( {
		request,
	} ) => {
		await expectStatus( request, postPhp( seededPage.id ), 200 );
	} );
} );
