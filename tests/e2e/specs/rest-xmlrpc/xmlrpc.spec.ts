/**
 * A removed method answers with fault -32601 before WordPress reads any
 * parameters, so the calls can leave them out.
 */

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import {
	ADMIN_USERNAME,
	ADMIN_PASSWORD,
	callXmlRpc,
	expectXmlRpcFault,
} from '../../config/xmlrpc';

test.describe( 'XML-RPC: default state', () => {
	test( 'the endpoint still responds to GET', async ( { request } ) => {
		const response = await request.get( '/xmlrpc.php', { maxRedirects: 0 } );
		const body = await response.text();

		expect( body ).toContain( 'XML-RPC server accepts POST requests only.' );
		expect( response.status() ).toBe( 405 );
	} );

	test( 'wp.getPosts is removed', async ( { request } ) => {
		const body = await callXmlRpc( request, 'wp.getPosts' );

		expectXmlRpcFault( body, -32601 );
	} );

	test( 'pingback.ping and demo.sayHello are removed', async ( { request } ) => {
		// WordPress 7.1 removes `pingback.ping` itself outside production, so only
		// `demo.sayHello` shows what the plugin does there.
		const removedMethods = [ 'pingback.ping', 'demo.sayHello' ];

		for ( const methodName of removedMethods ) {
			const body = await callXmlRpc( request, methodName );

			expectXmlRpcFault( body, -32601 );
		}
	} );

	test( 'taxonomy methods are removed by default', async ( { request } ) => {
		const taxonomyMethods = [ 'metaWeblog.getCategories', 'wp.getTags' ];

		for ( const methodName of taxonomyMethods ) {
			const body = await callXmlRpc( request, methodName );

			expectXmlRpcFault( body, -32601 );
		}
	} );

	test( 'an unrelated method still works', async ( { request } ) => {
		// Shows that the endpoint works, so the faults above come from the plugin.
		const body = await callXmlRpc( request, 'wp.getOptions', [ 0, ADMIN_USERNAME, ADMIN_PASSWORD ] );

		expect( body ).toContain( '<methodResponse>' );
		expect( body ).not.toContain( '<name>faultCode</name>' );
		expect( body ).not.toContain( '-32601' );
	} );

	test( 'regression guard: wp.deleteCategory is removed', async ( { request } ) => {
		const body = await callXmlRpc( request, 'wp.deleteCategory' );

		expectXmlRpcFault( body, -32601 );
	} );

	test( 'N3: system.* introspection methods remain callable (documented constraint, not a defect)', async ( {
		request,
	} ) => {
		const systemMethods = [
			'system.listMethods',
			'system.multicall',
			'system.getCapabilities',
		];

		for ( const methodName of systemMethods ) {
			const body = await callXmlRpc( request, methodName );

			expect( body ).not.toContain( '<name>faultCode</name>' );
			expect( body ).not.toContain( '-32601' );
		}
	} );
} );
