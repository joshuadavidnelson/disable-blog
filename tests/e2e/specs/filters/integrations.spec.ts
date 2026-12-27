/**
 * The cast to an array for an old WooCommerce shows nowhere else. From
 * WordPress 6.0 the plugin leaves the site-wide count to core, which returns an
 * object.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig } from '../../config/seed';
import { MENU_COMMENTS, MENU_PAGES, adminUrl } from '../../config/admin';
import { expectRedirect, expectStatus } from '../../config/redirects';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';
import { wpCountCommentsType } from '../../config/integrations';
import { versionAtLeast, wpVersion } from '../../config/leak';

test.describe( 'filters: Disable Comments integration (is_disable_comments_active)', () => {
	let dashboardTarget: string;

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		dashboardTarget = `${ config.homeUrl }${ adminUrl( 'index.php' ) }`;

		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.integrationsDisableComments ]: true,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.integrationsDisableComments ] );
	} );

	test( 'the Comments menu is removed', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );

		await expect( page.locator( MENU_COMMENTS ) ).toHaveCount( 0 );
		await expect( page.locator( MENU_PAGES ) ).toBeVisible();
	} );

	test( 'edit-comments.php redirects to the dashboard', async ( { request } ) => {
		await expectRedirect( request, adminUrl( 'edit-comments.php' ), dashboardTarget, 301 );
	} );

	test( 'toggling the stub off restores the screen', async ( { request, requestUtils } ) => {
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.integrationsDisableComments ] );

		// Shows that the redirect comes from the Disable Comments stand-in.
		await expectStatus( request, adminUrl( 'edit-comments.php' ), 200 );
	} );
} );

test.describe( 'filters: WooCommerce integration (filter_woocommerce_comment_count)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFixtures( requestUtils, {
			[ FIXTURE_TOGGLES.integrationsWoocommerce ]: true,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.integrationsWoocommerce ] );
	} );

	test( 'wp_count_comments( 0 ) is cast back into an array where the plugin counts', async ( { requestUtils } ) => {
		const coreCounts = versionAtLeast( await wpVersion(), '6.0' );

		expect( await wpCountCommentsType( requestUtils ) ).toBe( coreCounts ? 'object' : 'array' );
	} );

	test( 'toggling the stub off returns the type WordPress core itself always produces', async ( {
		requestUtils,
	} ) => {
		await resetFixtures( requestUtils, [ FIXTURE_TOGGLES.integrationsWoocommerce ] );

		// Shows that the array comes from the WooCommerce stand-in.
		expect( await wpCountCommentsType( requestUtils ) ).toBe( 'object' );
	} );
} );
