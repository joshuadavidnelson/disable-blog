/**
 * WordPress skips the deprecated notice while nothing uses the old filter name,
 * and here also because wp-env turns WP_DEBUG off. The filter still applies.
 */

import { test } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig } from '../../config/seed';
import { adminUrl } from '../../config/admin';
import { expectRedirect } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Same host, because wp_safe_redirect() rejects any other.
const OVERRIDE_PATH_EDIT = '/dwpb-test-filter-override-admin-edit/';
const OVERRIDE_PATH_TOOLS_DEPRECATED = '/dwpb-test-filter-override-tools-deprecated/';

test.describe( 'filters: dwpb_redirect_admin_edit (one of the nine dynamic admin redirect filters)', () => {
	let overrideUrl: string;
	let dashboardTarget: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH_EDIT }`;
		dashboardTarget = `${ config.homeUrl }${ adminUrl( 'index.php' ) }`;

		await setFilterOverrides( requestUtils, {
			dwpb_redirect_admin_edit: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'edit.php redirects to the overridden URL', async ( { request } ) => {
		await expectRedirect( request, adminUrl( 'edit.php' ), overrideUrl );
	} );

	test( 'tools.php still redirects to its own default target', async ( { request } ) => {
		// Each screen has its own filter.
		await expectRedirect( request, adminUrl( 'tools.php' ), dashboardTarget );
	} );
} );

test.describe( 'filters: dwpb_redirect_admin_options_tools (deprecated alias)', () => {
	let overrideUrl: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH_TOOLS_DEPRECATED }`;

		await setFilterOverrides( requestUtils, {
			dwpb_redirect_admin_options_tools: overrideUrl,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'tools.php honours the deprecated filter name', async ( { request } ) => {
		// Only the old name is set, so this target can only come through the deprecated
		// filter.
		await expectRedirect( request, adminUrl( 'tools.php' ), overrideUrl );
	} );
} );
