
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'REST API: default state', () => {
	test( 'the posts route is gone', async ( { request } ) => {
		const response = await request.get( '/wp-json/wp/v2/posts' );

		expect( response.status() ).toBe( 404 );

		const body = await response.json();

		expect( body.code ).toBe( 'rest_no_route' );
	} );

	test( 'the categories route is gone', async ( { request } ) => {
		const response = await request.get( '/wp-json/wp/v2/categories' );

		expect( response.status() ).toBe( 404 );

		const body = await response.json();

		expect( body.code ).toBe( 'rest_no_route' );
	} );

	test( 'the tags route is gone', async ( { request } ) => {
		const response = await request.get( '/wp-json/wp/v2/tags' );

		expect( response.status() ).toBe( 404 );

		const body = await response.json();

		expect( body.code ).toBe( 'rest_no_route' );
	} );

	test( 'the types collection omits post but keeps page', async ( { request } ) => {
		const response = await request.get( '/wp-json/wp/v2/types' );

		expect( response.status() ).toBe( 200 );

		const body = await response.json();

		expect( body ).not.toHaveProperty( 'post' );
		expect( body ).toHaveProperty( 'page' );
	} );

	test( 'the post type route is forbidden', async ( { request } ) => {
		const response = await request.get( '/wp-json/wp/v2/types/post' );

		// A signed-out visitor gets a 401, not a 403.
		expect( response.status() ).toBe( 401 );

		const body = await response.json();

		expect( body.code ).toBe( 'rest_cannot_read_type' );
	} );

	test( 'untouched core routes still work', async ( { request } ) => {
		const untouchedRoutes = [ '/wp-json/wp/v2/pages', '/wp-json/wp/v2/users', '/wp-json/wp/v2/comments' ];

		for ( const route of untouchedRoutes ) {
			const response = await request.get( route );

			expect( response.status(), route ).toBe( 200 );
		}
	} );

	test( 'the REST index advertises no posts route', async ( { request } ) => {
		const response = await request.get( '/wp-json/wp/v2' );

		expect( response.status() ).toBe( 200 );

		const body = await response.json();

		expect( body.routes ).not.toHaveProperty( '/wp/v2/posts' );
	} );
} );
