/**
 * The Customizer's Homepage Settings section, default plugin state. The
 * plugin hides two of its controls while a static front page is set, and
 * replaces its description.
 */

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Admin } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { setReadingSettings } from '../../config/seed';
import type { ReadingSettings } from '../../config/seed';
import { STRINGS } from '../../config/strings';

const SECTION = '#sub-accordion-section-static_front_page';
const SHOW_ON_FRONT = '#customize-control-show_on_front';
const PAGE_ON_FRONT = '#customize-control-page_on_front';
const PAGE_FOR_POSTS = '#customize-control-page_for_posts';

async function openHomepageSettings( admin: Admin, page: Page ): Promise< void > {
	await admin.visitAdminPage(
		'customize.php',
		'autofocus[section]=static_front_page'
	);
	await expect( page.locator( SECTION ) ).toBeVisible();
}

test.describe( 'admin: customizer homepage settings (default state)', () => {
	let previous: ReadingSettings | undefined;

	test.afterEach( async ( { requestUtils } ) => {
		if ( previous ) {
			await setReadingSettings( requestUtils, previous );
			previous = undefined;
		}
	} );

	test( 'only the homepage can be chosen, under the plugin\'s description', async ( {
		admin,
		page,
	} ) => {
		await openHomepageSettings( admin, page );

		await expect
			.soft( page.locator( `${ SECTION } .customize-section-description` ) )
			.toHaveText( STRINGS.homepage_settings_text );
		await expect.soft( page.locator( PAGE_ON_FRONT ) ).toBeVisible();

		for ( const hidden of [ SHOW_ON_FRONT, PAGE_FOR_POSTS ] ) {
			await expect.soft( page.locator( hidden ) ).toHaveCount( 1 );
			await expect.soft( page.locator( hidden ) ).toBeHidden();
		}
	} );

	test( 'the homepage choice returns once the front page setting is cleared', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		( { previous } = await setReadingSettings( requestUtils, { showOnFront: 'posts' } ) );

		await openHomepageSettings( admin, page );

		await expect( page.locator( SHOW_ON_FRONT ) ).toBeVisible();
	} );
} );
