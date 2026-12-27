/**
 * An admin-redirect filter reachable only through the generic filter-override
 * mechanism (`config/filter-overrides.ts` + `dwpb-test-filters.php`), since
 * its name is not spelled out as a string literal in the plugin.
 *
 * `dwpb_redirect_admin_edit` is one of nine per-screen filters
 * `redirect_admin_pages()` builds as `'dwpb_redirect_admin_' .
 * str_replace( '-', '_', $pagename )`.
 */

/**
 * WordPress dependencies
 */
import { test } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { siteConfig } from '../../config/seed';
import { adminUrl } from '../../config/admin';
import { expectRedirect } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Same host as home_url(): wp_safe_redirect() rejects an off-site Location.
const OVERRIDE_PATH_EDIT = '/dwpb-test-filter-override-admin-edit/';

test.describe( 'filters: dwpb_redirect_admin_edit (one of the nine dynamic admin redirect filters)', () => {
	let overrideUrl: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		overrideUrl = `${ config.homeUrl }${ OVERRIDE_PATH_EDIT }`;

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
} );
