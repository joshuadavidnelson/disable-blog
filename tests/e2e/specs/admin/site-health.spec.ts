/**
 * Core runs this test while it renders the page and has no REST route for it,
 * so the result is read from the screen.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { adminUrl } from '../../config/admin';
import { pluginStrings } from '../../config/strings';
import { coreVersionAtLeast } from '../../config/wp-cli';

test.describe( 'admin: site health (default state)', () => {
	test( 'the REST API check passes', async ( { admin, page } ) => {
		// The loopback request this page makes can be slow.
		test.setTimeout( 90_000 );

		await admin.visitAdminPage( 'site-health.php' );

		const restAvailabilitySelector =
			'button[aria-controls="health-check-accordion-block-rest_availability"]';

		await expect( page.locator( restAvailabilitySelector ) ).toHaveCount( 1, {
			timeout: 45_000,
		} );

		await page.getByRole( 'button', { name: 'Passed tests' } ).click();

		await expect(
			page.locator( '#health-check-issues-good' ).locator( restAvailabilitySelector )
		).toBeVisible();

		await expect(
			page.locator( '#health-check-issues-critical' ).locator( restAvailabilitySelector )
		).toHaveCount( 0 );
		await expect(
			page
				.locator( '#health-check-issues-recommended' )
				.locator( restAvailabilitySelector )
		).toHaveCount( 0 );

		// Core's wording since 6.1.
		if ( await coreVersionAtLeast( '6.1' ) ) {
			await page.locator( restAvailabilitySelector ).click();

			await expect(
				page.locator( '#health-check-accordion-block-rest_availability' )
			).toContainText( 'For example, the block editor screen relies on the REST API' );
		}
	} );

	test( 'Press This is disabled', async ( { request, requestUtils } ) => {
		const strings = await pluginStrings( requestUtils );

		const response = await request.get( adminUrl( 'press-this.php' ), { maxRedirects: 0 } );

		// wp_die() sends a 500 unless told otherwise.
		expect( response.status() ).toBe( 500 );

		const body = await response.text();
		expect( body ).toContain( strings.press_this_disabled );
	} );
} );
