/**
 * Uses `demo.sayHello`, because WordPress 7.1 removes `pingback.ping` itself
 * outside production.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { setFilterOverrides, resetFilterOverrides } from '../../config/filter-overrides';
import { ADMIN_USERNAME, ADMIN_PASSWORD, callXmlRpc } from '../../config/xmlrpc';

test.describe( 'filters: XML-RPC restore (dwpb_disabled_xmlrpc_methods)', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setFilterOverrides( requestUtils, { dwpb_disabled_xmlrpc_methods: false } );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await resetFilterOverrides( requestUtils );
	} );

	test( 'wp.getPosts is restored', async ( { request } ) => {
		const body = await callXmlRpc( request, 'wp.getPosts', [
			0,
			ADMIN_USERNAME,
			ADMIN_PASSWORD,
		] );

		expect( body ).not.toContain( '<name>faultCode</name>' );
		expect( body ).not.toContain( '-32601' );
	} );

	test( 'demo.sayHello is restored', async ( { request } ) => {
		const body = await callXmlRpc( request, 'demo.sayHello' );

		expect( body ).not.toContain( '-32601' );
	} );
} );
