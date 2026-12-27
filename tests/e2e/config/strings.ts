/** Fetched from a fixture, so a changed string is updated in one place. */

import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { TEST_API } from './roles';

export interface PluginStrings {
	no_front_page_notice: string;
	front_equals_posts_notice: string;
	posts_page_edit_notice: string;
	press_this_disabled: string;
	page_post_state: string;
	/** The label of core's page post type, not a string of the plugin. */
	users_pages_column_label: string;
	homepage_settings_text: string;
}

let cached: PluginStrings | null = null;

export async function pluginStrings(
	requestUtils: RequestUtils
): Promise< PluginStrings > {
	if ( ! cached ) {
		const fetched = await requestUtils.rest< PluginStrings >( {
			path: `/${ TEST_API }/strings`,
		} );

		// An empty string would match any text.
		for ( const [ key, value ] of Object.entries( fetched ) ) {
			if ( ! value ) {
				throw new Error(
					`${ TEST_API }/strings returned an empty value for "${ key }".`
				);
			}
		}

		cached = fetched;
	}

	return cached;
}
