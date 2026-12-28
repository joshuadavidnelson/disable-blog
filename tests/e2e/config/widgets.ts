/**
 * The Widgets screen doesn't load with the pinned theme, which has no sidebars,
 * so the registry is the only place to see what the plugin removed.
 */

import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { TEST_API } from './roles';

export async function registeredWidgets( requestUtils: RequestUtils ): Promise< string[] > {
	const response = await requestUtils.rest< { registered: string[] } >( {
		path: `/${ TEST_API }/widgets`,
	} );

	return response.registered;
}
