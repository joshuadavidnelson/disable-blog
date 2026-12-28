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

// The `system.*` methods are missing because IXR_Server adds them back, and
// `wp.deleteCategory` because the plugin misspells it, so both stay callable.
const REMOVED_METHODS = [
	'wp.getUsersBlogs',
	'wp.newPost',
	'wp.editPost',
	'wp.deletePost',
	'wp.getPost',
	'wp.getPosts',
	'blogger.getPost',
	'blogger.getRecentPosts',
	'blogger.newPost',
	'blogger.editPost',
	'blogger.deletePost',
	'metaWeblog.newPost',
	'metaWeblog.editPost',
	'metaWeblog.getPost',
	'metaWeblog.getRecentPosts',
	'metaWeblog.deletePost',
	'mt.getRecentPostTitles',
	'mt.getTrackbackPings',
	'mt.publishPost',
	'pingback.ping',
	'pingback.extensions.getPingbacks',
	'demo.sayHello',
	'demo.addTwoNumbers',
	'wp.newCategory',
	'mt.getCategoryList',
	'wp.suggestCategories',
	'mt.getPostCategories',
	'mt.setPostCategories',
	'metaWeblog.getCategories',
	'wp.getTags',
];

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

	test( 'every blog-related method is gone from the list of methods', async ( { request } ) => {
		const body = await callXmlRpc( request, 'system.listMethods' );
		const methods = [ ...body.matchAll( /<string>([^<]+)<\/string>/g ) ].map( ( [ , name ] ) => name );

		expect( methods ).toContain( 'wp.getOptions' );
		expect( methods.filter( ( name ) => REMOVED_METHODS.includes( name ) ) ).toEqual( [] );
	} );

	test( 'an unrelated method still works', async ( { request } ) => {
		// Shows that the endpoint works, so the faults above come from the plugin.
		const body = await callXmlRpc( request, 'wp.getOptions', [ 0, ADMIN_USERNAME, ADMIN_PASSWORD ] );

		expect( body ).toContain( '<methodResponse>' );
		expect( body ).not.toContain( '<name>faultCode</name>' );
		expect( body ).not.toContain( '-32601' );
	} );
} );
