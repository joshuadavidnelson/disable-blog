
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

test.describe( 'admin: query block default post type (default state)', () => {
	test( 'the Query Loop block defaults to pages', async ( { requestUtils } ) => {
		const response = await requestUtils.rest< {
			attributes: { query: { default: { postType: string } } };
		} >( { path: '/wp/v2/block-types/core/query?context=edit' } );

		expect( response.attributes.query.default.postType ).toBe( 'page' );
	} );
} );
