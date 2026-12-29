/**
 * Runs beside the real plugins, because what matters is which post types they
 * remove comment support from, and when. In the 'lifecycle' project because it
 * changes which plugins are active.
 */

import { request as playwrightRequest } from '@playwright/test';
import type { APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { adminUrl, MENU_COMMENTS, MENU_PAGES } from '../../config/admin';
import { createContentTracker } from '../../config/content-tracker';
import { uniqueTitle } from '../../config/seed';
import type { SeededPost } from '../../config/seed';
import { wpCli, wpCliOk } from '../../config/wp-cli';

/** Pinned, so a release of one of them can't fail an unrelated pull request. */
const PLUGINS = {
	'disable-comments': { version: '2.9.3', option: 'disable_comments_options' },
	'disable-comments-rb': { version: '2.1.0', option: 'rb_disable_comments' },
};

type Slug = keyof typeof PLUGINS;

interface Setup {
	name: string;
	slug: Slug;
	/** As the plugin saves them, or null before its first save. */
	settings: Record< string, unknown > | null;
	pageAcceptsComments: boolean;
	commentsScreen: boolean;
}

// Disable Comments doesn't offer posts, because they aren't public here. Without
// its db_version, it treats the settings as an old version's and changes them.
const PAGES_ONLY = { db_version: 8, remove_everywhere: false, disabled_post_types: [ 'page' ] };
const EVERYWHERE = { db_version: 8, remove_everywhere: true, disabled_post_types: [ 'page', 'attachment' ] };

const SETUPS: Setup[] = [
	{
		name: 'Disable Comments, not set up',
		slug: 'disable-comments',
		settings: null,
		pageAcceptsComments: true,
		commentsScreen: true,
	},
	{
		// Media still supports comments, so the screen stays.
		name: 'Disable Comments, on pages only',
		slug: 'disable-comments',
		settings: PAGES_ONLY,
		pageAcceptsComments: false,
		commentsScreen: true,
	},
	{
		name: 'Disable Comments, everywhere',
		slug: 'disable-comments',
		settings: EVERYWHERE,
		pageAcceptsComments: false,
		commentsScreen: false,
	},
	{
		name: 'Disable Comments, everywhere but showing existing comments',
		slug: 'disable-comments',
		settings: { ...EVERYWHERE, show_existing_comments: true },
		pageAcceptsComments: false,
		commentsScreen: true,
	},
	{
		name: 'Disable Comments RB, on pages only',
		slug: 'disable-comments-rb',
		settings: PAGES_ONLY,
		pageAcceptsComments: false,
		commentsScreen: true,
	},
	{
		name: 'Disable Comments RB, everywhere',
		slug: 'disable-comments-rb',
		settings: EVERYWHERE,
		pageAcceptsComments: false,
		commentsScreen: false,
	},
];

test.describe( 'lifecycle: beside plugins that disable comments', () => {
	const content = createContentTracker();
	let visitor: APIRequestContext;
	let post: SeededPost;
	let seededPage: SeededPost;

	/** Whether WordPress takes a visitor's comment. It answers 403 when they are closed. */
	async function acceptsComment( id: number ): Promise< boolean > {
		const response = await visitor.post( '/wp-comments-post.php', {
			form: {
				comment_post_ID: id,
				comment: uniqueTitle( 'comment' ),
				author: 'Visitor',
				email: 'visitor@example.com',
			},
			maxRedirects: 0,
		} );

		if ( 403 === response.status() ) {
			return false;
		}

		expect( response.status() ).toBe( 302 );

		// Left in place, WordPress would refuse the visitor's next one as too quick.
		const commentId = response.headers().location.match( /#comment-(\d+)$/ )?.[ 1 ];
		await wpCliOk( [ 'comment', 'delete', `${ commentId }`, '--force' ] );

		return true;
	}

	test.beforeAll( async ( { requestUtils, baseURL } ) => {
		visitor = await playwrightRequest.newContext( {
			baseURL,
			storageState: { cookies: [], origins: [] },
		} );

		post = await content.seedPost( requestUtils, {
			title: uniqueTitle( 'comment plugins post' ),
			commentStatus: 'open',
		} );
		seededPage = await content.seedPage( requestUtils, {
			title: uniqueTitle( 'comment plugins page' ),
			commentStatus: 'open',
		} );

		for ( const [ slug, { version } ] of Object.entries( PLUGINS ) ) {
			await wpCliOk( [ 'plugin', 'install', slug, `--version=${ version }`, '--force' ] );
		}
	} );

	test.afterEach( async () => {
		await wpCliOk( [ 'plugin', 'deactivate', ...Object.keys( PLUGINS ) ] );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await wpCli( [ 'plugin', 'delete', ...Object.keys( PLUGINS ) ] );
		for ( const { option } of Object.values( PLUGINS ) ) {
			await wpCli( [ 'option', 'delete', option ] );
		}

		await content.cleanup( requestUtils );
		await visitor?.dispose();
	} );

	for ( const { name, slug, settings, pageAcceptsComments, commentsScreen } of SETUPS ) {
		test( name, async ( { admin, page, request } ) => {
			const { option } = PLUGINS[ slug ];

			await wpCli( [ 'option', 'delete', option ] );
			if ( settings ) {
				await wpCliOk( [ 'option', 'update', option, JSON.stringify( settings ), '--format=json' ] );
			}
			await wpCliOk( [ 'plugin', 'activate', slug ] );

			expect( await acceptsComment( post.id ), 'on a post' ).toBe( false );
			expect( await acceptsComment( seededPage.id ), 'on a page' ).toBe( pageAcceptsComments );

			await admin.visitAdminPage( 'edit.php', 'post_type=page' );
			await expect( page.locator( MENU_PAGES ) ).toBeVisible();
			await expect( page.locator( MENU_COMMENTS ) ).toHaveCount( commentsScreen ? 1 : 0 );

			const screen = await request.get( adminUrl( 'edit-comments.php' ), { maxRedirects: 0 } );
			expect( 200 === screen.status(), 'the Comments screen' ).toBe( commentsScreen );
		} );
	}
} );
