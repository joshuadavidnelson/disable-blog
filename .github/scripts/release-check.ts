/**
 * release-check-comment.yml runs this with write access on pull requests from
 * forks, so nothing here may run, or even write to disk, the contents of a file
 * from the pull request.
 */

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

export interface Result {
	pass: boolean;
	title: string;
	body: string;
}

type Files = Map<string, string>;
type Git = ( ...args: string[] ) => string;

// What deploy-readme.yml sends to WordPress.org on every push to stable.
const README = 'readme.txt';
const ASSETS = '.wordpress-org/';

const PLUGIN = 'disable-blog.php';
const DISTIGNORE = '.distignore';

const gitIn = ( cwd: string ): Git => ( ...args ) =>
	execFileSync( 'git', args, { cwd, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 } );

/** Maps each path to its blob hash. */
function listFiles( git: Git, commit: string ): Files {
	const files: Files = new Map();

	for ( const entry of git( 'ls-tree', '-r', '-z', commit ).split( '\0' ) ) {
		const [ , mode, hash, file ] = entry.match( /^(\d+) \w+ (\w+)\t(.+)$/s ) || [];

		// The deploy action's rsync skips symlinks and submodules.
		if ( file && mode.startsWith( '100' ) ) {
			files.set( file, hash );
		}
	}

	return files;
}

function read( git: Git, commit: string, files: Files, file: string ): string {
	return files.has( file ) ? git( 'show', `${ commit }:${ file }` ) : '';
}

/**
 * Uses rsync with .distignore, as the deploy action does, so the patterns mean
 * the same thing here.
 */
function listShipped( git: Git, commit: string, files: Files ): Files {
	const tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'release-check-' ) );
	const source = path.join( tmp, 'source' );
	const trunk = path.join( tmp, 'trunk' );
	const distignore = path.join( tmp, 'distignore' );

	try {
		fs.mkdirSync( source );
		fs.writeFileSync( distignore, read( git, commit, files, DISTIGNORE ) );

		for ( const file of files.keys() ) {
			const target = path.join( source, file );

			if ( ! target.startsWith( source + path.sep ) ) {
				throw new Error( `Unexpected path in the repository: ${ file }` );
			}

			fs.mkdirSync( path.dirname( target ), { recursive: true } );
			fs.writeFileSync( target, '' );
		}

		execFileSync( 'rsync', [ '-r', `--exclude-from=${ distignore }`, `${ source }/`, `${ trunk }/` ] );

		return new Map( [ ...files ].filter( ( [ file ] ) => fs.existsSync( path.join( trunk, file ) ) ) );
	} finally {
		fs.rmSync( tmp, { recursive: true, force: true } );
	}
}

function listChanges( before: Files, after: Files ): string[] {
	return [ ...new Set( [ ...before.keys(), ...after.keys() ] ) ]
		.filter( ( file ) => before.get( file ) !== after.get( file ) )
		.sort();
}

/** Returns the values as written, so they may not be valid versions. */
function readVersions( git: Git, commit: string, files: Files ): Record<string, string> {
	const plugin = read( git, commit, files, PLUGIN );
	const readme = read( git, commit, files, README );
	const find = ( text: string, pattern: RegExp ) => ( text.match( pattern ) || [] )[ 1 ] || 'missing';

	return {
		'Version in disable-blog.php': find( plugin, /^ \* Version:[ \t]*(.*?)[ \t]*$/m ),
		'DWPB_VERSION in disable-blog.php': find( plugin, /'DWPB_VERSION',\s*'([^'\n]*)'/ ),
		'Stable tag in readme.txt': find( readme, /^Stable tag:[ \t]*(.*?)[ \t]*$/m ),
	};
}

function isNewer( version: string, than: string ): boolean {
	const a = version.split( '.' ).map( Number );
	const b = than.split( '.' ).map( Number );

	for ( let i = 0; i < Math.max( a.length, b.length ); i++ ) {
		if ( ( a[ i ] || 0 ) !== ( b[ i ] || 0 ) ) {
			return ( a[ i ] || 0 ) > ( b[ i ] || 0 );
		}
	}

	return false;
}

/**
 * File names and versions come from the pull request, so anything that could
 * break out of the code formatting is replaced.
 */
function formatCode( text: string ): string {
	return `\`${ text.replace( /[`\p{C}]/gu, '?' ) }\``;
}

function formatFiles( files: string[] ): string {
	const shown = files.slice( 0, 20 ).map( ( file ) => `- ${ formatCode( file ) }` );

	if ( files.length > shown.length ) {
		shown.push( `- and ${ files.length - shown.length } more` );
	}

	return shown.join( '\n' );
}

/** `merge` is a merge commit whose first parent is the base branch. */
export function releaseCheck( merge: string, baseBranch: string, baseIsRelease: boolean, cwd = process.cwd() ): Result {
	const git = gitIn( cwd );
	const base = `${ merge }^1`;
	const filesBefore = listFiles( git, base );
	const filesAfter = listFiles( git, merge );
	const result = ( pass: boolean, title: string, ...body: string[] ): Result => ( { pass, title, body: body.join( '\n\n' ) } );
	const missing = [ DISTIGNORE, PLUGIN, README ].filter( ( file ) => ! filesAfter.has( file ) );

	if ( missing.length ) {
		return result( false, 'Required files are missing', 'A release needs these files:', formatFiles( missing ) );
	}

	const shipped = listChanges( listShipped( git, base, filesBefore ), listShipped( git, merge, filesAfter ) );
	const code = shipped.filter( ( file ) => file !== README );
	const synced = listChanges( filesBefore, filesAfter ).filter(
		( file ) => file === README || file.startsWith( ASSETS )
	);

	if ( ! code.length && ! synced.length ) {
		return result( true, 'No release needed', 'Nothing in this pull request goes to WordPress.org.' );
	}

	if ( ! baseIsRelease ) {
		return result(
			true,
			'Ships with a later release',
			`This changes files that go to WordPress.org. It merges into \`${ baseBranch }\`, so it doesn't need its own version bump. The pull request that takes it into stable does.`,
			formatFiles( [ ...new Set( [ ...code, ...synced ] ) ].sort() )
		);
	}

	const before = readVersions( git, base, filesBefore );
	const after = readVersions( git, merge, filesAfter );
	const places = Object.keys( after );
	const oldVersion = before[ places[ 0 ] ];
	const newVersion = after[ places[ 0 ] ];
	const matching = places.every( ( place ) => after[ place ] === newVersion );
	const valid = /^\d+(\.\d+)+$/.test( newVersion );

	if ( matching && valid && isNewer( newVersion, oldVersion ) ) {
		return result(
			true,
			`Release ${ newVersion }`,
			`This bumps the version from ${ oldVersion } to ${ newVersion }. After merging, wait for CI to pass on stable, then push the \`${ newVersion }\` tag to send it to WordPress.org.`
		);
	}

	if ( places.some( ( place ) => after[ place ] !== before[ place ] ) ) {
		return result(
			false,
			'Version bump is incomplete',
			`All three version numbers need to match, contain only numbers separated by dots, and be higher than ${ oldVersion }:`,
			places.map( ( place ) => `- ${ place }: ${ formatCode( after[ place ] ) }` ).join( '\n' )
		);
	}

	if ( code.length ) {
		return result(
			false,
			'Needs a release',
			`This changes files that go to WordPress.org, but the version is still ${ oldVersion }. Bump it here, or merge this into a release branch instead.`,
			formatFiles( code ),
			'If a file listed here is only for development, add it to `.distignore`.'
		);
	}

	return result(
		true,
		'No version bump needed',
		'This only changes the WordPress.org readme or images. They go live as soon as this is merged, without a release.',
		formatFiles( synced )
	);
}
