
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig } from '../../config/seed';
import { adminUrl, editPhp } from '../../config/admin';
import { expectRedirect } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Same host, because wp_safe_redirect() rejects any other.
const OVERRIDE_PATH = '/dwpb-test-filter-override-admin-url/';

test.describe( 'filters: admin redirect filters (override-driven)', () => {
	let editPageTarget: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );

		editPageTarget = `${ config.homeUrl }${ editPhp( 'page' ) }`;
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the admin kill switch disables admin redirects', async ( {
		request,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_admin: false,
		} );

		const response = await request.get( adminUrl( 'edit.php' ), {
			maxRedirects: 0,
		} );

		expect( response.status(), 'plugin redirect must not fire' ).not.toBe( 301 );
		expect(
			response.headers()[ 'location' ] ?? null,
			'plugin redirect must not fire'
		).not.toBe( editPageTarget );

		// Still not a 200: with the redirect off, WordPress blocks the screen itself
		// with a 500.
		const status = response.status();
		expect( status ).toBe( 500 );

		const body = await response.text();
		expect( body ).toContain(
			'Sorry, you are not allowed to edit posts in this post type.'
		);

		await resetFilterOverrides( requestUtils );

		await expectRedirect( request, adminUrl( 'edit.php' ), editPageTarget, 301 );
	} );

	test( 'the redirect status code filter also governs admin redirects', async ( {
		request,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_status_code: 302,
		} );

		await expectRedirect( request, adminUrl( 'edit.php' ), editPageTarget, 302 );
	} );

	test( 'the front-end kill switch leaves admin redirects intact', async ( {
		request,
		requestUtils,
	} ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_redirect_front_end: false,
		} );

		await expectRedirect( request, adminUrl( 'edit.php' ), editPageTarget, 301 );
	} );
} );

test.describe( 'filters: global admin redirect override (dwpb_admin_redirect_url)', () => {
	let overrideUrl: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH }`;

		await setFilterOverrides( requestUtils, {
			dwpb_admin_redirect_url: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'edit.php redirects to the overridden URL instead of the pages list', async ( {
		request,
	} ) => {
		await expectRedirect( request, adminUrl( 'edit.php' ), overrideUrl );
	} );

	test( 'the override reaches a screen the plugin would not otherwise redirect', async ( {
		request,
	} ) => {
		// This filter runs even when no screen matched, so it can redirect one the
		// plugin leaves alone.
		await expectRedirect( request, editPhp( 'page' ), overrideUrl );
	} );
} );
