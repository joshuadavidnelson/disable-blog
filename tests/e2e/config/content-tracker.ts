/**
 * A plain object rather than a Playwright fixture, so one instance can span
 * `beforeAll` and `afterAll`.
 */

import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import {
	seedPost as seedPostRaw,
	seedPage as seedPageRaw,
	seedTerm as seedTermRaw,
	seedComment as seedCommentRaw,
	deletePosts,
	deleteTerms,
} from './seed';
import type {
	SeedPostArgs,
	SeedPageArgs,
	SeedTermArgs,
	SeedCommentArgs,
	SeededPost,
} from './seed';

type SeededTerm = { termId: number; slug: string; link: string };
type SeededComment = { id: number; approved: boolean };

export interface ContentTracker {
	seedPost: ( requestUtils: RequestUtils, args: SeedPostArgs ) => Promise< SeededPost >;
	seedPage: ( requestUtils: RequestUtils, args: SeedPageArgs ) => Promise< SeededPost >;
	seedTerm: ( requestUtils: RequestUtils, args: SeedTermArgs ) => Promise< SeededTerm >;
	/** Not tracked, because deleting its post deletes it too. */
	seedComment: ( requestUtils: RequestUtils, args: SeedCommentArgs ) => Promise< SeededComment >;
	/**
	 * Never throws, so it is safe in an `afterAll` even when seeding failed
	 * partway.
	 */
	cleanup: ( requestUtils: RequestUtils ) => Promise< void >;
}

export function createContentTracker(): ContentTracker {
	const postIds: number[] = [];
	const termIds: number[] = [];

	return {
		async seedPost( requestUtils, args ) {
			const post = await seedPostRaw( requestUtils, args );
			postIds.push( post.id );

			return post;
		},

		async seedPage( requestUtils, args ) {
			const page = await seedPageRaw( requestUtils, args );
			postIds.push( page.id );

			return page;
		},

		async seedTerm( requestUtils, args ) {
			const term = await seedTermRaw( requestUtils, args );
			termIds.push( term.termId );

			return term;
		},

		seedComment: seedCommentRaw,

		async cleanup( requestUtils ) {
			await Promise.all( [
				deletePosts( requestUtils, postIds.splice( 0 ) ),
				deleteTerms( requestUtils, termIds.splice( 0 ) ),
			] );
		},
	};
}
