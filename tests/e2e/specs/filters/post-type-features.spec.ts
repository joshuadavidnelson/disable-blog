/**
 * Each gate is checked with a post type that uses the feature and with one that
 * uses only the other features, so a gate that reads the wrong feature fails
 * too.
 */

import type { APIRequestContext, Page } from '@playwright/test';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { test, expect } from '@wordpress/e2e-test-utils-playwright';

import { siteConfig, uniqueTitle, flushRewrites } from '../../config/seed';
import { createContentTracker } from '../../config/content-tracker';
import { adminUrl, editTagsPhp, termPhp, formTableRow } from '../../config/admin';
import { setFixtures, resetFixtures, FIXTURE_TOGGLES } from '../../config/fixtures';
import { ADMIN_USERNAME, ADMIN_PASSWORD, callXmlRpc } from '../../config/xmlrpc';

interface Context {
	request: APIRequestContext;
	requestUtils: RequestUtils;
	page: Page;
	terms: Record< string, { termId: number; link: string } >;
}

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
	async ( { request } ) => {
		const body = await callXmlRpc( request, method, [ 0, ADMIN_USERNAME, ADMIN_PASSWORD ] );

		if ( body.includes( '-32601' ) ) {
			return false;
		}

		// Any other fault, such as a failed login, says nothing about the method.
		expect( body, method ).toContain( '<methodResponse>' );
		expect( body, method ).not.toContain( 'faultCode' );
		return true;
	};

// The widget factory alone would miss widgets a sidebar can still show.
const offersWidget =
	( type: string ): Probe =>
	async ( { requestUtils } ) =>
		( await requestUtils.rest< { id: string }[] >( { path: '/wp/v2/widget-types' } ) ).some(
			( { id } ) => id === type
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
		'the widget': offersWidget( 'categories' ),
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
		'the widget': offersWidget( 'tag_cloud' ),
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

			test( `${ feature } ${ kept ? 'is kept' : 'stays disabled' }`, async ( {
				page,
				request,
				requestUtils,
			} ) => {
				for ( const [ name, probe ] of Object.entries( gates ) ) {
					expect.soft( await probe( { page, request, requestUtils, terms } ), name ).toBe( kept );
				}
			} );
		}
	} );
}
