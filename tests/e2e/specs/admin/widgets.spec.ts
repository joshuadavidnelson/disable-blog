/**
 * The Widgets screen doesn't load with the pinned theme, so the registry is
 * checked instead. The custom post type fixture can't be used here: WordPress
 * registers widgets on `init` priority 1, before that post type exists.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { registeredWidgets } from '../../config/widgets';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';

const REMOVED_BY_DEFAULT = [
	'WP_Widget_Tag_Cloud',
	'WP_Widget_Categories',
	'WP_Widget_Archives',
	'WP_Widget_Calendar',
	'WP_Widget_Recent_Posts',
	'WP_Widget_RSS',
] as const;

test.describe( 'admin: widgets registry (default state)', () => {
	test( 'the widgets removed by default are unregistered', async ( { requestUtils } ) => {
		const registered = await registeredWidgets( requestUtils );

		for ( const widget of REMOVED_BY_DEFAULT ) {
			expect( registered ).not.toContain( widget );
		}

		expect( registered ).toContain( 'WP_Widget_Search' );
		expect( registered ).toContain( 'WP_Widget_Pages' );
	} );

	test( 'Recent Comments stays registered because page/attachment already support comments', async ( {
		requestUtils,
	} ) => {
		const registered = await registeredWidgets( requestUtils );

		expect( registered ).toContain( 'WP_Widget_Recent_Comments' );
	} );
} );

test.describe( 'admin: widgets registry — conditional widgets restored', () => {
	test.describe( 'a taxonomy shared with another post type (dwpb_taxonomy_support override)', () => {
		test.beforeAll( async ( { requestUtils } ) => {
			await setFilterOverrides( requestUtils, {
				dwpb_taxonomy_support: { set: [ 'page' ] },
			} );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await resetFilterOverrides( requestUtils );
		} );

		test( 'the Categories and Tag Cloud widgets come back', async ( { requestUtils } ) => {
			const registered = await registeredWidgets( requestUtils );

			expect( registered ).toContain( 'WP_Widget_Categories' );
			expect( registered ).toContain( 'WP_Widget_Tag_Cloud' );

			expect( registered ).not.toContain( 'WP_Widget_Archives' );
		} );
	} );

	test.describe( 'comments unsupported by any other post type (dwpb_post_types_supporting_comments override)', () => {
		test.beforeAll( async ( { requestUtils } ) => {
			await setFilterOverrides( requestUtils, {
				dwpb_post_types_supporting_comments: false,
			} );
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await resetFilterOverrides( requestUtils );
		} );

		test( 'Recent Comments is unregistered once forced false', async ( { requestUtils } ) => {
			const registered = await registeredWidgets( requestUtils );

			expect( registered ).not.toContain( 'WP_Widget_Recent_Comments' );

			expect( registered ).not.toContain( 'WP_Widget_Archives' );
		} );
	} );
} );

test.describe( 'admin: widgets registry — dwpb_unregister_widgets override', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_unregister_widgets: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'forcing the filter false keeps every targeted widget registered', async ( {
		requestUtils,
	} ) => {
		const registered = await registeredWidgets( requestUtils );

		for ( const widget of REMOVED_BY_DEFAULT ) {
			expect( registered ).toContain( widget );
		}
	} );
} );
