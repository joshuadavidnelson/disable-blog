/** Requests rather than page.goto(), because Chromium caches a 301. */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { adminUrl, editPhp, postNewPhp, postPhp, editTagsPhp, termPhp } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { wpCliOk } from '../../config/wp-cli';

test.describe( 'admin: redirects (default state)', () => {
	let editPageTarget: string;
	let postNewPageTarget: string;
	let dashboardTarget: string;
	let seededPost: SeededPost;
	let seededPage: SeededPost;
	let categoryTerm: { termId: number; slug: string; link: string };

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );

		editPageTarget = `${ config.homeUrl }${ editPhp( 'page' ) }`;
		postNewPageTarget = `${ config.homeUrl }${ postNewPhp( 'page' ) }`;
		dashboardTarget = `${ config.homeUrl }${ adminUrl( 'index.php' ) }`;

		seededPost = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'admin redirects post' ),
		} );

		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'admin redirects page' ),
		} );

		categoryTerm = await content.seedTerm( requestUtils, {
			taxonomy: 'category',
			name: uniqueTitle( 'admin redirects category' ),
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

	test( 'the pages list is not redirected', async ( { request } ) => {
		await expectStatus( request, editPhp( 'page' ), 200 );
	} );

	test( 'the comments and discussion screens are not redirected by default', async ( {
		request,
	} ) => {
		await expectStatus( request, adminUrl( 'edit-comments.php' ), 200 );
		await expectStatus( request, adminUrl( 'options-discussion.php' ), 200 );
	} );

	test( 'regression guard: term.php redirects to the dashboard', async ( { request } ) => {
		await expectRedirect(
			request,
			termPhp( 'category', categoryTerm.termId ),
			dashboardTarget
		);
	} );

	test( 'regression guard: tools.php redirects to the dashboard', async ( { request } ) => {
		await expectRedirect( request, adminUrl( 'tools.php' ), dashboardTarget );
	} );

	test( 'regression guard control: a third-party tools.php subpage is not redirected by the plugin', async ( {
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

	test( 'regression guard: editing a post redirects to the dashboard, not bare /wp-admin/', async ( {
		request,
	} ) => {
		await expectRedirect( request, postPhp( seededPost.id ), dashboardTarget );
	} );

	test( 'regression guard control: editing a page is still not redirected', async ( {
		request,
	} ) => {
		await expectStatus( request, postPhp( seededPage.id ), 200 );
	} );

	test( 'regression guard: a category edit-tags.php screen redirects to the dashboard, not bare /wp-admin/', async ( {
		request,
	} ) => {
		await expectRedirect( request, editTagsPhp( 'category' ), dashboardTarget );
	} );

	test( 'regression guard: a post_tag edit-tags.php screen redirects to the dashboard, not bare /wp-admin/', async ( {
		request,
	} ) => {
		await expectRedirect( request, editTagsPhp( 'post_tag' ), dashboardTarget );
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
			await expectStatus(
				request,
				termPhp( 'link_category', linkCategory.termId ),
				200
			);
		} finally {
			await wpCliOk( [ 'option', 'update', 'link_manager_enabled', '0' ] );
		}
	} );
} );
