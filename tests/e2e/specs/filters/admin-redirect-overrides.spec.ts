
import { test } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig } from '../../config/seed';
import { adminUrl } from '../../config/admin';
import { expectRedirect } from '../../config/redirects';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

// Same host, because wp_safe_redirect() rejects any other.
const OVERRIDE_PATH_EDIT = '/dwpb-test-filter-override-admin-edit/';

test.describe( 'filters: dwpb_redirect_admin_edit (one of the dynamic admin redirect filters)', () => {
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

test( 'filters: tools.php honours dwpb_redirect_admin_tools and its deprecated name', async ( {
	request,
	requestUtils,
} ) => {
	const { homeUrl } = await siteConfig( requestUtils );

	try {
		for ( const filter of [ 'dwpb_redirect_admin_tools', 'dwpb_redirect_admin_options_tools' ] ) {
			const target = `${ homeUrl }/${ filter }/`;
			await setFilterOverrides( requestUtils, { [ filter ]: target } );

			await expectRedirect( request, adminUrl( 'tools.php' ), target );
		}
	} finally {
		await resetFilterOverrides( requestUtils );
	}
} );
