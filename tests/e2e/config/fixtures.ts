/**
 * Toggles for the mu-plugin fixtures mapped into `wp-content/mu-plugins/`.
 *
 * Each fixture registers its hooks unconditionally and stays inert until its
 * option is switched on, so a spec can flip one with a single
 * `PUT /wp/v2/settings` instead of a WP-CLI round trip.
 *
 * `.wp-env.test.json` mounts `tests/e2e/fixtures/` into the test site and
 * defines `DWPB_TEST_FIXTURES`, without which each fixture file is inert.
 *
 * A toggle exists only where a spec needs behaviour the plugin cannot reach
 * on its own; for a one-off filter value, prefer `setFilterOverrides()` in
 * `config/filter-overrides.ts`, which needs no new fixture.
 *
 * @see tests/e2e/fixtures/
 * @see tests/e2e/config/filter-overrides.ts
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Option name of each fixture toggle, keyed by a readable alias.
 */
export const FIXTURE_TOGGLES = {
	cptEnabled: 'dwpb_test_cpt_enabled',
	cptFeatures: 'dwpb_test_cpt_features',
	integrationsDisableComments: 'dwpb_test_integrations_disable_comments',
	integrationsWoocommerce: 'dwpb_test_integrations_woocommerce',
} as const;

export type FixtureToggle =
	( typeof FIXTURE_TOGGLES )[ keyof typeof FIXTURE_TOGGLES ];

/**
 * Value each toggle returns to when a spec is done with it. All are
 * boolean except `cptFeatures`, a comma separated list.
 */
const TOGGLE_OFF: Record< FixtureToggle, boolean | string > = {
	[ FIXTURE_TOGGLES.cptEnabled ]: false,
	[ FIXTURE_TOGGLES.cptFeatures ]: 'category,post_tag,comments',
	[ FIXTURE_TOGGLES.integrationsDisableComments ]: false,
	[ FIXTURE_TOGGLES.integrationsWoocommerce ]: false,
};

/**
 * Switch one or more fixture toggles.
 *
 * @param requestUtils Admin request utils.
 * @param toggles      Map of option name to value.
 */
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

/**
 * Switch the named toggles back off.
 *
 * @param requestUtils Admin request utils.
 * @param toggles      Toggles to reset. Defaults to every known toggle.
 */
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
