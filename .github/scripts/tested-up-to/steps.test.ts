import assert from 'node:assert/strict';
import { mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { afterEach, beforeEach, describe, it } from 'node:test';

import {
	majorFromEnv,
	resolveLatest,
	STABLE_CHECK_URL,
	updateFiles,
	verifyFiles,
	writeOutput,
	type Fetch,
} from './steps.ts';

function stubFetch( body: string, status = 200 ): Fetch & { urls: string[] } {
	const urls: string[] = [];
	const stub = async ( url: string ) => {
		urls.push( url );
		return new Response( body, { status } );
	};
	return Object.assign( stub, { urls } );
}

describe( 'resolveLatest', () => {
	it( 'resolves a minor release from the stable-check API to its major one', async () => {
		const fetchStub = stubFetch( '{"7.1.4":"insecure","7.1.5":"latest"}' );
		assert.equal( await resolveLatest( fetchStub ), '7.1' );
		assert.deepEqual( fetchStub.urls, [ STABLE_CHECK_URL ] );
	} );

	it( 'resolves a major release', async () => {
		assert.equal( await resolveLatest( stubFetch( '{"7.1.5":"outdated","7.2":"latest"}' ) ), '7.2' );
	} );

	it( 'rejects a response with no latest release', async () => {
		await assert.rejects(
			resolveLatest( stubFetch( '{"7.1.5":"outdated"}' ) ),
			{ message: "Unusable version from the WordPress.org API: ''" },
		);
	} );

	it( 'rejects a latest key that is not a version', async () => {
		await assert.rejects(
			resolveLatest( stubFetch( '{"7.2-RC1":"latest"}' ) ),
			{ message: "Unusable version from the WordPress.org API: '7.2-RC1'" },
		);
	} );

	it( 'rejects an empty or malformed body', async () => {
		await assert.rejects( resolveLatest( stubFetch( '' ) ), SyntaxError );
		await assert.rejects( resolveLatest( stubFetch( '<html>' ) ), SyntaxError );
		await assert.rejects( resolveLatest( stubFetch( '[]' ) ), /Unusable version/ );
		await assert.rejects( resolveLatest( stubFetch( 'null' ) ), /Unusable version/ );
	} );

	it( 'rejects an HTTP error', async () => {
		await assert.rejects( resolveLatest( stubFetch( '{"7.2":"latest"}', 503 ) ), { message: `${ STABLE_CHECK_URL } returned HTTP 503` } );
	} );
} );

describe( 'majorFromEnv', () => {
	it( 'reads MAJOR', () => {
		assert.equal( majorFromEnv( { MAJOR: '7.2' } ), '7.2' );
	} );

	it( 'rejects a missing or minor version', () => {
		assert.throws( () => majorFromEnv( {} ), /Unusable version/ );
		assert.throws( () => majorFromEnv( { MAJOR: '7.1.5' } ), /MAJOR '7.1.5' is not a major release/ );
	} );
} );

describe( 'files on disk', () => {
	let dir: string;

	beforeEach( async () => {
		dir = await mkdtemp( join( tmpdir(), 'tested-up-to-' ) );
		await writeFile( join( dir, 'readme.txt' ), '=== Disable Blog ===\nTested up to: 7.1\n' );
		await writeFile( join( dir, 'README.md' ), '**Tested up to WordPress:** 7.1.4  \n' );
	} );

	afterEach( async () => {
		await rm( dir, { recursive: true, force: true } );
	} );

	it( 'writes the output the pull request step reads', async () => {
		const output = join( dir, 'output' );
		await writeFile( output, 'earlier=1\n' );
		await writeOutput( output, '7.2' );
		assert.equal( await readFile( output, 'utf8' ), 'earlier=1\nmajor=7.2\n' );
	} );

	it( 'updates both files, then verifies them', async () => {
		await updateFiles( dir, '7.2' );
		assert.equal( await readFile( join( dir, 'readme.txt' ), 'utf8' ), '=== Disable Blog ===\nTested up to: 7.2\n' );
		assert.equal( await readFile( join( dir, 'README.md' ), 'utf8' ), '**Tested up to WordPress:** 7.2  \n' );
		await verifyFiles( dir, '7.2' );
	} );

	it( 'changes neither file for a minor release', async () => {
		await updateFiles( dir, '7.1' );
		assert.equal( await readFile( join( dir, 'readme.txt' ), 'utf8' ), '=== Disable Blog ===\nTested up to: 7.1\n' );
		assert.equal( await readFile( join( dir, 'README.md' ), 'utf8' ), '**Tested up to WordPress:** 7.1.4  \n' );
		await verifyFiles( dir, '7.1' );
	} );

	it( 'fails verification when a readme line no longer matches', async () => {
		await writeFile( join( dir, 'readme.txt' ), 'Tested Up To: 7.1\n' );
		await updateFiles( dir, '7.2' );
		await assert.rejects( verifyFiles( dir, '7.2' ), { message: "readme.txt does not state 'Tested up to: 7.2'" } );
	} );
} );
