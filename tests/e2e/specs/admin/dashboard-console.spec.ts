/**
 * WordPress 6.1 removed the welcome panel markup the script looks for. An error
 * there would stop the script for the rest of the page. An uncaught error
 * arrives as `pageerror`, not on the console.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { formTableRow } from '../../config/admin';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

test.describe( 'admin: dashboard console (commentsSupported === false)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_post_types_supporting_comments: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'regression guard (D6): the dashboard throws no TypeError when comments are unsupported', async ( {
		page,
		admin,
	} ) => {
		const consoleErrors: string[] = [];
		const pageErrors: string[] = [];

		page.on( 'console', ( message ) => {
			if ( 'error' === message.type() ) {
				consoleErrors.push( message.text() );
			}
		} );
		page.on( 'pageerror', ( error ) => {
			pageErrors.push( error.message );
		} );

		await admin.visitAdminPage( 'index.php' );

		expect(
			pageErrors,
			'Uncaught page error(s) on the Dashboard with commentsSupported === false ' +
				'(expected: assets/js/disable-blog-admin.js:14 throws ' +
				"TypeError: Cannot read properties of null (reading 'parentNode') " +
				"because document.querySelector( '.welcome-icon.welcome-comments' ) " +
				'returns null on WP 6.1+):\n' +
				pageErrors.join( '\n' ) +
				( consoleErrors.length
					? `\n\nconsole error(s) also seen:\n${ consoleErrors.join( '\n' ) }`
					: '' )
		).toEqual( [] );
	} );

	test( 'regression guard (D6) control: the writing screen still hides the post format row in this state', async ( {
		page,
		admin,
	} ) => {
		// The script still runs with the filter set, so the check above isn't passing
		// because it never loaded.
		await admin.visitAdminPage( 'options-writing.php' );

		await expect( formTableRow( page, 'default_post_format' ) ).toBeHidden();
		await expect(
			page.getByRole( 'heading', { name: 'Writing Settings' } )
		).toBeVisible();
	} );
} );
