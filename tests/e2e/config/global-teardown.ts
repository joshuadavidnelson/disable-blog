import { request } from '@playwright/test';
import type { FullConfig } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { resetFixtures } from './fixtures';
import { resetFilterOverrides } from './filter-overrides';
import { ADMIN_STORAGE_STATE } from './roles';
import { resetContent } from './seed';

/** For cleanup that a killed or timed-out worker never reached. */
async function globalTeardown( config: FullConfig ): Promise< void > {
	const { baseURL } = config.projects[ 0 ].use;

	const requestContext = await request.newContext( { baseURL } );
	const requestUtils = new RequestUtils( requestContext, {
		baseURL,
		storageStatePath: ADMIN_STORAGE_STATE,
	} );

	await requestUtils.setupRest();

	await resetContent( requestUtils );
	await resetFixtures( requestUtils );
	await resetFilterOverrides( requestUtils );

	await requestContext.dispose();
}

export default globalTeardown;
