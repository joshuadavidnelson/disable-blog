/**
 * For behavior the plugin can't reach on its own. For a filter value, use
 * `setFilterOverrides()`. The fixtures do nothing on the development site,
 * which doesn't define `DWPB_TEST_FIXTURES`.
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

export const FIXTURE_TOGGLES = {
	cptEnabled: 'dwpb_test_cpt_enabled',
	integrationsDisableComments: 'dwpb_test_integrations_disable_comments',
	integrationsWoocommerce: 'dwpb_test_integrations_woocommerce',
} as const;

export type FixtureToggle =
	( typeof FIXTURE_TOGGLES )[ keyof typeof FIXTURE_TOGGLES ];

const TOGGLE_OFF: Record< FixtureToggle, boolean > = {
	[ FIXTURE_TOGGLES.cptEnabled ]: false,
	[ FIXTURE_TOGGLES.integrationsDisableComments ]: false,
	[ FIXTURE_TOGGLES.integrationsWoocommerce ]: false,
};

export async function setFixtures(
	requestUtils: RequestUtils,
	toggles: Partial< Record< FixtureToggle, boolean > >
): Promise< void > {
	await requestUtils.rest( {
		method: 'PUT',
		path: '/wp/v2/settings',
		data: toggles,
	} );
}

export async function resetFixtures(
	requestUtils: RequestUtils,
	toggles: FixtureToggle[] = Object.values( FIXTURE_TOGGLES )
): Promise< void > {
	const payload: Partial< Record< FixtureToggle, boolean > > = {};

	for ( const toggle of toggles ) {
		payload[ toggle ] = TOGGLE_OFF[ toggle ];
	}

	await setFixtures( requestUtils, payload );
}
