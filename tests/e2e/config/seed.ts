/**
 * Posts are created through the test API, because the plugin removes them from
 * core's REST API. Pages use core's.
 */

import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { TEST_API } from './roles';

export interface SiteConfig {
	homeId: number;
	blogId: number;
	frontPageUrl: string;
	homeUrl: string;
	permalinkStructure: string;
}

export interface SeededPost {
	id: number;
	permalink: string;
	title: string;
	postType: string;
	postStatus: string;
}

export interface PostState {
	id: number;
	postStatus: string;
	postType: string;
	commentsOpen: boolean;
	pingsOpen: boolean;
	permalink: string;
	commentCount: number;
}

let titleCounter = 0;

/**
 * The counter only separates calls within one process, so the process id is
 * added for shards that start in the same millisecond.
 */
export function uniqueTitle( prefix: string ): string {
	titleCounter += 1;

	return `${ prefix } ${ Date.now().toString( 36 ) }-${ process.pid.toString( 36 ) }-${ titleCounter }`;
}

let cachedSiteConfig: SiteConfig | null = null;

export async function setupSite( requestUtils: RequestUtils ): Promise< SiteConfig > {
	const response = await requestUtils.rest< {
		home_id: number;
		blog_id: number;
		front_page_url: string;
		home_url: string;
		permalink_structure: string;
	} >( {
		method: 'POST',
		path: `/${ TEST_API }/setup`,
	} );

	cachedSiteConfig = {
		homeId: response.home_id,
		blogId: response.blog_id,
		frontPageUrl: response.front_page_url,
		homeUrl: response.home_url,
		permalinkStructure: response.permalink_structure,
	};

	return cachedSiteConfig;
}

/** Restore any setting a spec changes, or this cached copy goes stale. */
export async function siteConfig( requestUtils: RequestUtils ): Promise< SiteConfig > {
	if ( ! cachedSiteConfig ) {
		return setupSite( requestUtils );
	}

	return cachedSiteConfig;
}

export interface ReadingSettings {
	showOnFront: string;
	pageOnFront: number;
	pageForPosts: number;
}

export interface SetReadingSettingsArgs {
	showOnFront?: string;
	pageOnFront?: number;
	pageForPosts?: number;
}

/** WordPress 5.9 ignores these keys in `/wp/v2/settings` without an error. */
export async function setReadingSettings(
	requestUtils: RequestUtils,
	args: SetReadingSettingsArgs
): Promise< { previous: ReadingSettings; current: ReadingSettings } > {
	const response = await requestUtils.rest< {
		previous: { show_on_front: string; page_on_front: number; page_for_posts: number };
		current: { show_on_front: string; page_on_front: number; page_for_posts: number };
	} >( {
		method: 'POST',
		path: `/${ TEST_API }/reading-settings`,
		data: {
			...( undefined !== args.showOnFront && { show_on_front: args.showOnFront } ),
			...( undefined !== args.pageOnFront && { page_on_front: args.pageOnFront } ),
			...( undefined !== args.pageForPosts && { page_for_posts: args.pageForPosts } ),
		},
	} );

	return {
		previous: {
			showOnFront: response.previous.show_on_front,
			pageOnFront: response.previous.page_on_front,
			pageForPosts: response.previous.page_for_posts,
		},
		current: {
			showOnFront: response.current.show_on_front,
			pageOnFront: response.current.page_on_front,
			pageForPosts: response.current.page_for_posts,
		},
	};
}

export async function resetContent( requestUtils: RequestUtils ): Promise< void > {
	await requestUtils.rest( {
		method: 'POST',
		path: `/${ TEST_API }/reset-content`,
	} );
}

export async function deleteAllPosts( requestUtils: RequestUtils ): Promise< number > {
	const response = await requestUtils.rest< { deleted: number } >( {
		method: 'POST',
		path: `/${ TEST_API }/delete-all-posts`,
	} );

	return response.deleted;
}

export interface SeedPostArgs {
	title: string;
	status?: string;
	content?: string;
	author?: number;
	commentStatus?: 'open' | 'closed';
	pingStatus?: 'open' | 'closed';
	postType?: string;
	postDate?: string;
	categories?: number[];
	tags?: number[];
}

export async function seedPost(
	requestUtils: RequestUtils,
	args: SeedPostArgs
): Promise< SeededPost > {
	const response = await requestUtils.rest< {
		id: number;
		permalink: string;
		post_type: string;
		post_status: string;
	} >( {
		method: 'POST',
		path: `/${ TEST_API }/create-post`,
		data: {
			title: args.title,
			...( undefined !== args.status && { status: args.status } ),
			...( undefined !== args.content && { content: args.content } ),
			...( undefined !== args.author && { author: args.author } ),
			...( undefined !== args.commentStatus && {
				comment_status: args.commentStatus,
			} ),
			...( undefined !== args.pingStatus && {
				ping_status: args.pingStatus,
			} ),
			...( undefined !== args.postType && { post_type: args.postType } ),
			...( undefined !== args.postDate && { post_date: args.postDate } ),
			...( undefined !== args.categories && {
				categories: args.categories,
			} ),
			...( undefined !== args.tags && { tags: args.tags } ),
		},
	} );

	return {
		id: response.id,
		permalink: response.permalink,
		title: args.title,
		postType: response.post_type,
		postStatus: response.post_status,
	};
}

export interface SeedPageArgs {
	title: string;
	status?: string;
	content?: string;
	author?: number;
	commentStatus?: 'open' | 'closed';
	pingStatus?: 'open' | 'closed';
	parent?: number;
	date?: string;
}

export async function seedPage(
	requestUtils: RequestUtils,
	args: SeedPageArgs
): Promise< SeededPost > {
	const response = await requestUtils.rest< {
		id: number;
		link: string;
		type: string;
		status: string;
	} >( {
		method: 'POST',
		path: '/wp/v2/pages',
		data: {
			title: args.title,
			status: args.status ?? 'publish',
			...( undefined !== args.content && { content: args.content } ),
			...( undefined !== args.author && { author: args.author } ),
			...( undefined !== args.commentStatus && {
				comment_status: args.commentStatus,
			} ),
			...( undefined !== args.pingStatus && {
				ping_status: args.pingStatus,
			} ),
			...( undefined !== args.parent && { parent: args.parent } ),
			...( undefined !== args.date && { date: args.date } ),
		},
	} );

	return {
		id: response.id,
		permalink: response.link,
		title: args.title,
		postType: response.type,
		postStatus: response.status,
	};
}

export interface SeedCommentArgs {
	postId: number;
	content?: string;
	approved?: boolean;
	authorName?: string;
	authorEmail?: string;
	type?: string;
	parent?: number;
}

export async function seedComment(
	requestUtils: RequestUtils,
	args: SeedCommentArgs
): Promise< { id: number; approved: boolean } > {
	return requestUtils.rest< { id: number; approved: boolean } >( {
		method: 'POST',
		path: `/${ TEST_API }/create-comment`,
		data: {
			post_id: args.postId,
			...( undefined !== args.content && { content: args.content } ),
			...( undefined !== args.approved && { approved: args.approved } ),
			...( undefined !== args.authorName && {
				author_name: args.authorName,
			} ),
			...( undefined !== args.authorEmail && {
				author_email: args.authorEmail,
			} ),
			...( undefined !== args.type && { type: args.type } ),
			...( undefined !== args.parent && { parent: args.parent } ),
		},
	} );
}

export interface SeedTermArgs {
	taxonomy: string;
	name: string;
	assignTo?: number;
}

export async function seedTerm(
	requestUtils: RequestUtils,
	args: SeedTermArgs
): Promise< { termId: number; slug: string; link: string } > {
	const response = await requestUtils.rest< {
		term_id: number;
		slug: string;
		link: string;
	} >( {
		method: 'POST',
		path: `/${ TEST_API }/create-term`,
		data: {
			taxonomy: args.taxonomy,
			name: args.name,
			...( undefined !== args.assignTo && { assign_to: args.assignTo } ),
		},
	} );

	return {
		termId: response.term_id,
		slug: response.slug,
		link: response.link,
	};
}

/**
 * `commentsOpen` and `pingsOpen` are what WordPress evaluates, not the stored
 * status.
 */
export async function postState(
	requestUtils: RequestUtils,
	id: number
): Promise< PostState > {
	const response = await requestUtils.rest< {
		id: number;
		post_status: string;
		post_type: string;
		comments_open: boolean;
		pings_open: boolean;
		permalink: string;
		comment_count: number;
	} >( {
		path: `/${ TEST_API }/post-state/${ id }`,
	} );

	return {
		id: response.id,
		postStatus: response.post_status,
		postType: response.post_type,
		commentsOpen: response.comments_open,
		pingsOpen: response.pings_open,
		permalink: response.permalink,
		commentCount: response.comment_count,
	};
}

/** Never throws, because a failed cleanup would fail a test that passed. */
export async function deletePosts(
	requestUtils: RequestUtils,
	ids: number[]
): Promise< void > {
	await Promise.all(
		ids.map( async ( id ) => {
			try {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/${ TEST_API }/post/${ id }`,
				} );
			} catch {
			}
		} )
	);
}

/** Never throws, like `deletePosts()`. */
export async function deleteTerms(
	requestUtils: RequestUtils,
	ids: number[]
): Promise< void > {
	await Promise.all(
		ids.map( async ( id ) => {
			try {
				await requestUtils.rest( {
					method: 'DELETE',
					path: `/${ TEST_API }/term/${ id }`,
				} );
			} catch {
			}
		} )
	);
}

/**
 * Needed for a new post type or permalink structure to take effect in the same
 * test.
 */
export async function flushRewrites( requestUtils: RequestUtils ): Promise< void > {
	await requestUtils.rest( {
		method: 'POST',
		path: `/${ TEST_API }/flush-rewrites`,
	} );
}
