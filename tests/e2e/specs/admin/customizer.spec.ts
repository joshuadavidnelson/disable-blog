
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { setReadingSettings } from '../../config/seed';
import type { ReadingSettings } from '../../config/seed';
import { pluginStrings } from '../../config/strings';

/**
 * Specific to the Genesis theme, so nothing else on this screen can contain it.
 */
const HIDDEN_CONTROL_MARKER = 'customize-control-genesis_trackbacks_posts';

const CUSTOMIZER_SCRIPT_SRC = 'assets/js/disable-blog-customizer.js';

test.describe( 'admin: customizer styles (default state)', () => {
	test( 'the homepage-settings controls are hidden when a static front page is set', async ( {
		admin,
		page,
	} ) => {
		await admin.visitAdminPage( 'customize.php' );

		expect( await page.content() ).toContain( HIDDEN_CONTROL_MARKER );
	} );

	test.describe( 'no static front page set (mutates site-wide reading settings)', () => {
		let previous: ReadingSettings | undefined;

		test.afterEach( async ( { requestUtils } ) => {
			if ( previous ) {
				await setReadingSettings( requestUtils, previous );
				previous = undefined;
			}
		} );

		test( 'the style block disappears once the front page setting is cleared', async ( {
			admin,
			page,
			requestUtils,
		} ) => {
			( { previous } = await setReadingSettings( requestUtils, {
				showOnFront: 'posts',
			} ) );

			await admin.visitAdminPage( 'customize.php' );

			expect( await page.content() ).not.toContain( HIDDEN_CONTROL_MARKER );
		} );
	} );
} );

test.describe( 'admin: customizer scripts (default state)', () => {
	test( 'the customizer script and its localized homepage-settings text are enqueued', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		await admin.visitAdminPage( 'customize.php' );

		const content = await page.content();
		const strings = await pluginStrings( requestUtils );

		expect( content ).toContain( CUSTOMIZER_SCRIPT_SRC );
		expect( content ).toContain( 'dwpbCustomizer' );
		expect( content ).toContain( strings.homepage_settings_text );
	} );

	test( 'control: neither is enqueued on an unrelated admin screen', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'options-general.php' );

		const content = await page.content();

		expect( content ).not.toContain( CUSTOMIZER_SCRIPT_SRC );
		expect( content ).not.toContain( 'dwpbCustomizer' );
	} );
} );
