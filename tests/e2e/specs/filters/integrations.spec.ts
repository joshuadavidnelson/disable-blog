
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { MENU_COMMENTS, MENU_PAGES } from '../../config/admin';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';
import { wpCountCommentsType } from '../../config/integrations';

test.describe( 'filters: Disable Comments integration (is_disable_comments_active)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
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

	test( 'wp_count_comments( 0 ) is cast back into an array', async ( { requestUtils } ) => {
		expect( await wpCountCommentsType( requestUtils ) ).toBe( 'array' );
	} );
} );
