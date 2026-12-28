import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { afterEach, beforeEach, describe, it } from 'node:test';

import { decide, guard, stableTag } from './stable-tag-guard.ts';

const readme = ( version: string, text = '' ) => `=== Example ===\nStable tag: ${ version }\n${ text }`;

describe( 'stableTag', () => {
	it( 'reads the value whatever the case, spacing or line ending', () => {
		assert.equal( stableTag( 'Name\r\n  STABLE Tag :  1.2.3 \t\r\nLicense: GPL\r\n' ), '1.2.3' );
	} );

	it( 'reads the header, not a later line', () => {
		assert.equal( stableTag( readme( '1.2.3', 'Stable tag: 1.0\n' ) ), '1.2.3' );
	} );

	it( 'returns null when there is no value', () => {
		assert.equal( stableTag( '' ), null );
		assert.equal( stableTag( 'Stable tag:  \nLicense: GPL\n' ), null );
	} );
} );

describe( 'decide', () => {
	it( 'syncs when the Stable tag is unchanged', () => {
		assert.equal( decide( readme( '1.2.3' ), readme( '1.2.3', 'Edited.' ) ).skip, false );
	} );

	it( 'skips a release and names both versions', () => {
		const { skip, reason } = decide( readme( '1.2.3' ), readme( '1.2.4' ) );

		assert.equal( skip, true );
		assert.match( reason, /1\.2\.3 to 1\.2\.4/ );
	} );

	it( 'skips when either side has no Stable tag', () => {
		assert.equal( decide( '', readme( '1.2.3' ) ).skip, true );
		assert.equal( decide( readme( '1.2.3' ), '' ).skip, true );
	} );
} );

describe( 'guard', () => {
	let dir: string;
	let before: string;

	const git = ( ...args: string[] ) =>
		execFileSync( 'git', [ '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', ...args ], { cwd: dir, encoding: 'utf8' } ).trim();
	const commit = ( content: string ) => {
		fs.writeFileSync( path.join( dir, 'readme.txt' ), content );
		git( 'add', '.' );
		git( 'commit', '-qm', 'Test' );
		return git( 'rev-parse', 'HEAD' );
	};

	beforeEach( () => {
		dir = fs.mkdtempSync( path.join( os.tmpdir(), 'stable-tag-guard-' ) );
		git( 'init', '-q' );
		before = commit( readme( '1.2.3' ) );
	} );
	afterEach( () => fs.rmSync( dir, { recursive: true, force: true } ) );

	it( 'compares the whole push, not only its last commit', () => {
		commit( readme( '1.2.4' ) );
		commit( readme( '1.2.4', 'Edited.' ) );

		assert.equal( guard( before, dir ).skip, true );
	} );

	it( 'syncs an edit that leaves the version alone', () => {
		commit( readme( '1.2.3', 'Edited.' ) );

		assert.equal( guard( before, dir ).skip, false );
	} );

	it( 'skips when the earlier commit is missing or unknown', () => {
		for ( const unknown of [ '', '0'.repeat( 40 ) ] ) {
			assert.equal( guard( unknown, dir ).skip, true );
		}
	} );
} );
