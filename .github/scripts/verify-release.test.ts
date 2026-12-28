import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { afterEach, beforeEach, describe, it } from 'node:test';

import { PLUGIN } from './plugin.ts';
import { findCiProblem, findVersionProblems, verifyRelease, type GitHub, type Run } from './verify-release.ts';

const plugin = ( header = '1.2.3', constant = header ) =>
	`<?php\n/**\n * Plugin Name: Example\n * Version:     ${ header }\n */\ndefine( 'EXAMPLE_VERSION', '${ constant }' );\n`;
const readme = ( version = '1.2.3' ) => `=== Example ===\nStable tag: ${ version }\n`;
const run = ( conclusion: string | null = 'success', run_number = 1 ): Run => ( {
	run_number,
	status: conclusion ? 'completed' : 'in_progress',
	conclusion,
} );

describe( 'findVersionProblems', () => {
	it( 'accepts a tag that matches all three versions', () => {
		assert.deepEqual( findVersionProblems( '1.2.3', plugin(), readme() ), [] );
	} );

	it( 'names each version that differs from the tag', () => {
		assert.match( findVersionProblems( '1.2.3', plugin( '1.2.2', '1.2.3' ), readme() ).join(), /^Version in \S+ is 1\.2\.2/ );
		assert.match( findVersionProblems( '1.2.3', plugin( '1.2.3', '1.2.2' ), readme() ).join(), /^Version constant in \S+ is 1\.2\.2/ );
		assert.match( findVersionProblems( '1.2.3', plugin(), readme( '1.2.2' ) ).join(), /^Stable tag in readme\.txt is 1\.2\.2/ );
	} );

	it( 'reports versions that are missing', () => {
		assert.equal( findVersionProblems( '1.2.3', '', '' ).filter( ( problem ) => problem.includes( 'is missing' ) ).length, 3 );
	} );
} );

describe( 'findCiProblem', () => {
	it( 'accepts a passing run', () => {
		assert.equal( findCiProblem( [ run() ] ), null );
	} );

	it( 'rejects a run that is missing, unfinished or not successful', () => {
		assert.match( findCiProblem( [] )!, /has not run/ );
		assert.match( findCiProblem( [ run( null ) ] )!, /has not finished/ );
		for ( const conclusion of [ 'failure', 'cancelled', 'skipped' ] ) {
			assert.match( findCiProblem( [ run( conclusion ) ] )!, new RegExp( conclusion ) );
		}
	} );

	it( 'uses the newest run, whatever the order', () => {
		const older = run( 'success', 1 );
		const newer = run( 'failure', 2 );

		assert.match( findCiProblem( [ older, newer ] )!, /failure/ );
		assert.match( findCiProblem( [ newer, older ] )!, /failure/ );
	} );
} );

describe( 'verifyRelease', () => {
	const cwd = process.cwd();
	let dir: string;

	beforeEach( () => {
		dir = fs.mkdtempSync( path.join( os.tmpdir(), 'verify-release-' ) );
		process.chdir( dir );
		fs.writeFileSync( PLUGIN, plugin() );
		fs.writeFileSync( 'readme.txt', readme() );
	} );
	afterEach( () => {
		process.chdir( cwd );
		fs.rmSync( dir, { recursive: true, force: true } );
	} );

	const verify = ( tag: string, runs: Run[] ) => {
		let query: any;
		const github: GitHub = {
			paginate: async ( _method, params ) => {
				query = params;
				return runs;
			},
			rest: { actions: { listWorkflowRuns: null } },
		};
		const context = { repo: { owner: 'o', repo: 'r' }, ref: `refs/tags/${ tag }`, sha: 'abc' };

		return verifyRelease( github, context ).then( ( problems ) => ( { problems, query } ) );
	};

	it( 'accepts a matching tag on a commit that passed', async () => {
		const { problems, query } = await verify( '1.2.3', [ run() ] );

		assert.deepEqual( problems, [] );
		assert.equal( query.workflow_id, 'ci.yml' );
		assert.equal( query.head_sha, 'abc' );
		assert.equal( query.event, 'push' );
		assert.equal( query.branch, 'stable' );
	} );

	it( 'reports version and CI problems together', async () => {
		const { problems } = await verify( '1.2.4', [] );

		assert.equal( problems.length, 4 );
	} );
} );
