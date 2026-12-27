/**
 * Reaches every filter the plugin fires, including those with names built at
 * runtime. Stored as one JSON string, because WordPress 5.9 doesn't reliably
 * save nested objects through REST settings.
 */
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { TEST_API } from './roles';

export const FILTER_OVERRIDES_OPTION = 'dwpb_test_filter_overrides';

export type JsonValue = null | boolean | number | string | JsonValue[] | { [ key: string ]: JsonValue };

interface FilterOverridePriority {
	priority?: number;
}

export interface SetFilterOverride extends FilterOverridePriority {
	set: JsonValue;
}

export interface AppendFilterOverride extends FilterOverridePriority {
	append: JsonValue[];
}

export interface RemoveFilterOverride extends FilterOverridePriority {
	remove: JsonValue[];
}

export type FilterOverrideValue =
	| boolean
	| number
	| string
	| SetFilterOverride
	| AppendFilterOverride
	| RemoveFilterOverride;

/**
 * Not exhaustive. Names the plugin builds at runtime are listed as the hooks
 * they produce.
 */
export const KNOWN_HOOKS = [
	'dwpb_disable_user_post_column',
	'dpwb_disable_user_post_column', // deprecated
	'dwpb_create_user_page_column',
	'dpwb_create_user_page_column', // deprecated
	'dwpb_admin_user_post_types',
	'dwpb_admin_redirect_url',
	'dwpb_redirect_admin',
	'dwpb_redirect_admin_post',
	'dwpb_redirect_admin_edit',
	'dwpb_redirect_admin_post_new',
	'dwpb_redirect_admin_edit_tags',
	'dwpb_redirect_admin_term',
	'dwpb_redirect_admin_edit_comments',
	'dwpb_redirect_admin_options_discussion',
	'dwpb_redirect_admin_options_writing',
	'dwpb_redirect_admin_tools',
	'dwpb_redirect_admin_options_tools',
	'dwpb_menu_pages_to_remove',
	'dwpb_menu_subpages_to_remove',
	'dwpb_remove_options_writing',
	'dwpb_disable_dashboard_quick_press',
	'dwpb_disable_dashboard_activity',
	'dwpb_unregister_widgets',
	'dwpb_unregister_blocks',

	'dwpb_pass_query_string_on_redirect',
	'dwpb_allowed_query_vars',
	'dwpb_redirect_status_code',
	'dwpb_author_archive_post_types',
	'dwpb_disable_author_archives',
	'dwpb_disable_feed',
	'dwpb_filter_comment_queries',

	'dwpb_redirect_post',
	'dwpb_redirect_post_tag_archive',
	'dwpb_redirect_category_archive',
	'dwpb_redirect_blog_page',
	'dwpb_redirect_date_archive',
	'dwpb_redirect_author_archive',
	'dwpb_redirect_front_end',
	'dwpb_front_end_redirect_url',
	'dwpb_redirect_feeds',
	'dwpb_feed_message',
	'dwpb_feed_die_message',
	'dwpb_disabled_xmlrpc_methods',
	'dwpb_remove_pingback_header',
	'dwpb_disable_user_sitemap',
	'dwpb_disable_removed_sitemaps',

	'dwpb_taxonomy_support',
	'dwpb_post_types_supporting_comments',
] as const;

export type KnownHook = ( typeof KNOWN_HOOKS )[ number ];

/**
 * The fixture skips any hook without a `dwpb_` or `dpwb_` prefix. The plugin
 * really does use both spellings.
 */
export type FilterOverrides = Partial<
	Record< KnownHook | ( string & {} ), FilterOverrideValue >
>;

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

/**
 * Skips `JSON.stringify()`, so a spec can store broken JSON and check that the
 * site still responds.
 */
export async function setRawFilterOverridesOption(
	requestUtils: RequestUtils,
	raw: string
): Promise< void > {
	await requestUtils.rest( {
		method: 'PUT',
		path: '/wp/v2/settings',
		data: { [ FILTER_OVERRIDES_OPTION ]: raw },
	} );
}

export interface ResolveFilterOverrideResult {
	skipped: boolean;
	output: JsonValue | null;
	priority: number | null;
}

/**
 * Runs the fixture's own functions, without its check on the hook's name.
 * `override` accepts any JSON, so a spec can pass a shape the fixture doesn't
 * know.
 */
export async function resolveFilterOverride(
	requestUtils: RequestUtils,
	override: JsonValue,
	incoming: JsonValue
): Promise< ResolveFilterOverrideResult > {
	return requestUtils.rest< ResolveFilterOverrideResult >( {
		method: 'POST',
		path: `/${ TEST_API }/resolve-filter-override`,
		data: { override, incoming },
	} );
}
