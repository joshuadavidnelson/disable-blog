/**
 * For behavior the plugin can't reach on its own. For a filter value, use
 * `setFilterOverrides()`.
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

export const FIXTURE_TOGGLES = {
	cptEnabled: 'dwpb_test_cpt_enabled',
	cptFeatures: 'dwpb_test_cpt_features',
	integrationsDisableComments: 'dwpb_test_integrations_disable_comments',
	integrationsWoocommerce: 'dwpb_test_integrations_woocommerce',
} as const;

export type FixtureToggle =
	( typeof FIXTURE_TOGGLES )[ keyof typeof FIXTURE_TOGGLES ];

const TOGGLE_OFF: Record< FixtureToggle, boolean | string > = {
	[ FIXTURE_TOGGLES.cptEnabled ]: false,
	[ FIXTURE_TOGGLES.cptFeatures ]: 'category,post_tag,comments',
	[ FIXTURE_TOGGLES.integrationsDisableComments ]: false,
	[ FIXTURE_TOGGLES.integrationsWoocommerce ]: false,
};

export async function setFixtures(
	requestUtils: RequestUtils,
	toggles: Partial< Record< FixtureToggle, boolean | string > >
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
	const payload: Partial< Record< FixtureToggle, boolean | string > > = {};

	for ( const toggle of toggles ) {
		payload[ toggle ] = TOGGLE_OFF[ toggle ];
	}

	await setFixtures( requestUtils, payload );
}
