/** The Activity widget stays, but lists no post. */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { DASHBOARD_QUICK_PRESS, DASHBOARD_ACTIVITY } from '../../config/admin';
import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';
import { makeMarker } from '../../config/leak';
import { wpCliOk } from '../../config/wp-cli';

test.describe( 'filters: dashboard quick press override (dwpb_disable_dashboard_quick_press)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_disable_dashboard_quick_press: false,
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'the Quick Draft widget reappears', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		await expect( page.locator( DASHBOARD_QUICK_PRESS ) ).toBeVisible();

		// The override affects one widget only.
		await expect( page.locator( DASHBOARD_ACTIVITY ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'filters: dashboard activity override (dwpb_disable_dashboard_activity)', () => {
	const marker = makeMarker( 'dwpbactivity' );
	let ids: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, {
			dwpb_disable_dashboard_activity: false,
		} );

		// One post for each section: published, scheduled, and published on this day in
		// an earlier year.
		const output = await wpCliOk( [
			'eval',
			[
				'$now = current_datetime();',
				'$add = function ( $status, $date ) {',
				`	return (int) wp_insert_post( array( 'post_title' => $status . ' ${ marker }', 'post_status' => $status, 'post_date' => $date->format( 'Y-m-d H:i:s' ) ) );`,
				'};',
				"echo wp_json_encode( array( $add( 'publish', $now ), $add( 'future', $now->modify( '+1 year' ) ), $add( 'publish', $now->modify( '-3 years' ) ) ) );",
			].join( ' ' ),
		] );

		ids = JSON.parse( output.match( /\[.*\]/s )?.[ 0 ] ?? '[]' ) as number[];

		expect( ids.length, output ).toBe( 3 );
		expect( ids.every( ( id ) => id > 0 ), output ).toBe( true );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( ids.length > 0 ) {
			await wpCliOk( [ 'post', 'delete', ...ids.map( String ), '--force' ] );
		}

		await resetFilterOverrides( requestUtils );
	} );

	test( 'the Activity widget lists no post', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );

		const activity = page.locator( DASHBOARD_ACTIVITY );

		await expect( activity.locator( '#activity-widget' ) ).toBeAttached();
		await expect( activity ).not.toContainText( marker );
	} );
} );
