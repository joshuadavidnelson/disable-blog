import { request } from '@playwright/test';
import type { FullConfig } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { resetFixtures } from './fixtures';
import { resetFilterOverrides } from './filter-overrides';
import { ADMIN_STORAGE_STATE, PLUGIN_SLUG, THEME_SLUG } from './roles';
import { resetContent, setupSite } from './seed';

/**
 * The order matters: the plugin must be active before content changes, and its
 * redirects need the pages from `setupSite()`. Content and fixtures are reset
 * for a run that died before its own cleanup.
 */
async function globalSetup( config: FullConfig ): Promise< void > {
	const { baseURL } = config.projects[ 0 ].use;

	const requestContext = await request.newContext( { baseURL } );
	const requestUtils = new RequestUtils( requestContext, {
		baseURL,
		storageStatePath: ADMIN_STORAGE_STATE,
	} );

	await requestUtils.setupRest();

	// The default theme differs between WordPress versions, and specs assert on its
	// markup.
	try {
		await requestUtils.activateTheme( THEME_SLUG );
	} catch ( error ) {
		throw new Error(
			`Failed to activate the "${ THEME_SLUG }" theme required by the e2e suite. ` +
				'Every spec asserts against this theme\'s markup, so the run cannot ' +
				'continue against whatever theme is currently active.',
			{ cause: error }
		);
	}

	await requestUtils.activatePlugin( PLUGIN_SLUG );

	await setupSite( requestUtils );

	await resetContent( requestUtils );
	await resetFixtures( requestUtils );
	await resetFilterOverrides( requestUtils );

	await requestContext.dispose();
}

export default globalSetup;
