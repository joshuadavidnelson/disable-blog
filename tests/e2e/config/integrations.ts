/**
 * Core always returns an object here. The plugin casts it to an array for
 * WooCommerce before 2.6.3, which has no visible effect on the test site, so
 * this route reports the type.
 */

import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { TEST_API } from './roles';

export async function wpCountCommentsType( requestUtils: RequestUtils ): Promise< string > {
	const response = await requestUtils.rest< { type: string } >( {
		path: `/${ TEST_API }/wp-count-comments-type`,
	} );

	return response.type;
}
