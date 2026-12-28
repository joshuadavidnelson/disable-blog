/**
 * Reaches every filter the plugin fires, including those with names built at
 * runtime. Stored as one JSON string, because WordPress 5.9 doesn't reliably
 * save nested objects through REST settings.
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

export const FILTER_OVERRIDES_OPTION = 'dwpb_test_filter_overrides';

export type JsonValue = null | boolean | number | string | JsonValue[] | { [ key: string ]: JsonValue };

export interface SetFilterOverride {
	set: JsonValue;
}

export interface AppendFilterOverride {
	append: JsonValue[];
}

export type FilterOverrideValue =
	| boolean
	| number
	| string
	| SetFilterOverride
	| AppendFilterOverride;

/**
 * The fixture skips any hook without a `dwpb_` or `dpwb_` prefix. The second
 * is the spelling of two deprecated names.
 */
export type FilterOverrides = Record< string, FilterOverrideValue >;

/** Replaces the whole map, so pass every override a test needs in one call. */
export async function setFilterOverrides(
	requestUtils: RequestUtils,
	overrides: FilterOverrides
): Promise< void > {
	await requestUtils.rest( {
		method: 'PUT',
		path: '/wp/v2/settings',
		data: { [ FILTER_OVERRIDES_OPTION ]: JSON.stringify( overrides ) },
	} );
}

export async function resetFilterOverrides( requestUtils: RequestUtils ): Promise< void > {
	await requestUtils.rest( {
		method: 'PUT',
		path: '/wp/v2/settings',
		data: { [ FILTER_OVERRIDES_OPTION ]: '' },
	} );
}
