/**
 * The main feed once a site with zero 'post' content gets its first post.
 *
 * `beforeAll` wipes every post via `delete-all-posts` so the test starts from
 * a genuinely empty site rather than depending on other specs' cleanup --
 * every other spec tears down its own uniquely-titled content, so this is
 * safe.
 */

/**
 * WordPress dependencies
 */
import { test } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { siteConfig, deleteAllPosts, uniqueTitle } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { expectRedirect } from '../../config/redirects';

test.describe( 'feeds: empty site', () => {
	test.use( { storageState: { cookies: [], origins: [] } } );

	let homeUrl: string;

	const content = createContentTracker();

	test.beforeAll( async ( { requestUtils } ) => {
		const config = await siteConfig( requestUtils );
		homeUrl = config.homeUrl;

		await deleteAllPosts( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		// Cleans up whatever the test seeded, leaving the site at zero posts.
		await content.cleanup( requestUtils );
	} );

	test( 'the main feed redirects once a post exists', async ( { requestUtils, request } ) => {
		await content.seedPost( requestUtils, {
			title: uniqueTitle( 'empty-site restore post' ),
		} );

		await expectRedirect( request, '/feed/', homeUrl );
	} );
} );
