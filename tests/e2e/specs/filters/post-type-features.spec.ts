/**
 * Every place the plugin keeps categories or tags because another post type
 * uses them, checked in both directions with a real post type. Each gate below is
 * probed with 'news' using the feature (must be kept) and with 'news' using
 * only the other features (must stay disabled), so a gate that ignores the
 * post type, or reads the wrong feature, fails one of the two.
 *
 * What each kept screen or archive then shows is in cpt-branches.spec.ts. The
 * widget gates are unit tested only: core registers widgets on `init`
 * priority 1, before a post type registered at the usual time exists.
 */

/**
 * External dependencies
 */
import type { APIRequestContext, Page } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { siteConfig, uniqueTitle, flushRewrites } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { adminUrl, editTagsPhp, termPhp, formTableRow } from '../../config/admin';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';
import { ADMIN_USERNAME, ADMIN_PASSWORD, callXmlRpc } from '../../config/xmlrpc';

interface Context {
	request: APIRequestContext;
	page: Page;
	terms: Record< string, { termId: number; link: string } >;
}

/** Whether the feature is available through this gate. */
type Probe = ( context: Context ) => Promise< boolean >;

const loads =
	( url: ( context: Context ) => string ): Probe =>
	async ( context ) =>
		200 === ( await context.request.get( url( context ), { maxRedirects: 0 } ) ).status();

const contains =
	( url: string, text: string ): Probe =>
	async ( { request } ) =>
		( await ( await request.get( url ) ).text() ).includes( text );

const showsRow =
	( screen: string, labelFor: string ): Probe =>
	async ( { page } ) => {
		await page.goto( adminUrl( screen ) );
		return formTableRow( page, labelFor ).isVisible();
	};

const allowsMethod =
	( method: string ): Probe =>
	async ( { request } ) =>
		! ( await callXmlRpc( request, method, [ 0, ADMIN_USERNAME, ADMIN_PASSWORD ] ) ).includes(
			'-32601'
		);

const taxonomyGates = ( taxonomy: string ): Record< string, Probe > => ( {
	'the archive': loads( ( { terms } ) => terms[ taxonomy ].link ),
	'the term list screen': loads( () => editTagsPhp( taxonomy ) ),
	'the term edit screen': loads( ( { terms } ) => termPhp( taxonomy, terms[ taxonomy ].termId ) ),
	'the admin menu link': contains(
		adminUrl( 'edit.php?post_type=page' ),
		`edit-tags.php?taxonomy=${ taxonomy }`
	),
	'the sitemap': contains( '/wp-sitemap.xml', `wp-sitemap-taxonomies-${ taxonomy }-1.xml` ),
} );

const GATES: Record< string, Record< string, Probe > > = {
	category: {
		...taxonomyGates( 'category' ),
		'the REST route': loads( () => '/wp-json/wp/v2/categories' ),
		'the XML-RPC method': allowsMethod( 'metaWeblog.getCategories' ),
		'the permalink tag': async ( { page } ) => {
			await page.goto( adminUrl( 'options-permalink.php' ) );
			return page
				.locator( '.available-structure-tags button', { hasText: '%category%' } )
				.isVisible();
		},
		'the category base setting': showsRow( 'options-permalink.php', 'category_base' ),
		'the default category setting': showsRow( 'options-writing.php', 'default_category' ),
	},
	post_tag: {
		...taxonomyGates( 'post_tag' ),
		'the REST route': loads( () => '/wp-json/wp/v2/tags' ),
		'the XML-RPC method': allowsMethod( 'wp.getTags' ),
		'the tag base setting': showsRow( 'options-permalink.php', 'tag_base' ),
	},
};

for ( const used of [ 'category', 'post_tag', 'comments' ] ) {
	test.describe( `filters: a post type that uses only ${ used }`, () => {
		const content = createContentTracker();
		const terms: Context[ 'terms' ] = {};

		test.beforeAll( async ( { requestUtils } ) => {
			await siteConfig( requestUtils );
			await setFixtures( requestUtils, {
				[ FIXTURE_TOGGLES.cptEnabled ]: true,
				[ FIXTURE_TOGGLES.cptFeatures ]: used,
			} );
			await flushRewrites( requestUtils );

			const { id } = await content.seedPost( requestUtils, {
				title: uniqueTitle( `news using ${ used }` ),
				postType: 'news',
			} );

			for ( const taxonomy of [ 'category', 'post_tag' ] as const ) {
				terms[ taxonomy ] = await content.seedTerm( requestUtils, {
					taxonomy,
					name: uniqueTitle( `gate ${ taxonomy }` ),
					assignTo: id,
				} );
			}
		} );

		test.afterAll( async ( { requestUtils } ) => {
			await content.cleanup( requestUtils );
			await resetFixtures( requestUtils );
			await flushRewrites( requestUtils );
		} );

		for ( const [ feature, gates ] of Object.entries( GATES ) ) {
			const kept = feature === used;

			test( `${ feature } ${ kept ? 'is kept' : 'stays disabled' }`, async ( { page, request } ) => {
				for ( const [ name, probe ] of Object.entries( gates ) ) {
					expect.soft( await probe( { page, request, terms } ), name ).toBe( kept );
				}
			} );
		}
	} );
}
