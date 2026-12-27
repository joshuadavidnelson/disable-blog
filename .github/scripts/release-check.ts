/**
 * Works out whether a pull request needs a plugin release.
 *
 * Used by release-check.yml, which passes or fails the pull request, and by
 * release-check-comment.yml, which leaves the comment. The second one runs with
 * write access on pull requests from forks, so nothing here may run, or even
 * write to disk, the contents of a file from the pull request.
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

const gitIn = ( cwd: string ): Git => ( ...args ) =>
	execFileSync( 'git', args, { cwd, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 } );

/**
 * Every regular file in a commit, as a map of path to blob hash.
 */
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

/**
 * The files in a commit that a release sends to the plugin's trunk.
 *
 * The deploy action copies the repository with rsync and .distignore. This does
 * the same with empty stand-ins, so the patterns mean the same thing here.
 */
function listShipped( git: Git, commit: string, files: Files ): Files {
	const tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'release-check-' ) );
	const source = path.join( tmp, 'source' );
	const trunk = path.join( tmp, 'trunk' );
	const distignore = path.join( tmp, 'distignore' );

	try {
		fs.mkdirSync( source );
		fs.writeFileSync( distignore, git( 'show', `${ commit }:.distignore` ) );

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

/**
 * Files that were added, removed or changed between two maps from listFiles().
 */
function listChanges( before: Files, after: Files ): string[] {
	return [ ...new Set( [ ...before.keys(), ...after.keys() ] ) ]
		.filter( ( file ) => before.get( file ) !== after.get( file ) )
		.sort();
}

/**
 * The three places that hold the released version number.
 */
function readVersions( git: Git, commit: string ): Record<string, string> {
	const plugin = git( 'show', `${ commit }:disable-blog.php` );
	const readme = git( 'show', `${ commit }:${ README }` );
	const find = ( text: string, pattern: RegExp ) => ( text.match( pattern ) || [] )[ 1 ] || 'missing';

	return {
		'Version in disable-blog.php': find( plugin, /^ \* Version:\s*([\d.]+)\s*$/m ),
		'DWPB_VERSION in disable-blog.php': find( plugin, /'DWPB_VERSION',\s*'([\d.]+)'/ ),
		'Stable tag in readme.txt': find( readme, /^Stable tag:\s*([\d.]+)\s*$/m ),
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
 * A Markdown list of files. File names come from the pull request, so anything
 * that could break out of the code formatting is replaced.
 */
function formatFiles( files: string[] ): string {
	const shown = files.slice( 0, 20 ).map( ( file ) => `- \`${ file.replace( /[`\p{C}]/gu, '?' ) }\`` );

	if ( files.length > shown.length ) {
		shown.push( `- and ${ files.length - shown.length } more` );
	}

	return shown.join( '\n' );
}

/**
 * Checks a pull request's merge commit against the branch it merges into.
 *
 * The merge commit's first parent is that branch. `baseIsRelease` says whether
 * it is the branch releases come from.
 */
export function releaseCheck( merge: string, baseBranch: string, baseIsRelease: boolean, cwd = process.cwd() ): Result {
	const git = gitIn( cwd );
	const base = `${ merge }^1`;
	const filesBefore = listFiles( git, base );
	const filesAfter = listFiles( git, merge );
	const shipped = listChanges( listShipped( git, base, filesBefore ), listShipped( git, merge, filesAfter ) );
	const code = shipped.filter( ( file ) => file !== README );
	const synced = listChanges( filesBefore, filesAfter ).filter(
		( file ) => file === README || file.startsWith( ASSETS )
	);
	const result = ( pass: boolean, title: string, ...body: string[] ): Result => ( { pass, title, body: body.join( '\n\n' ) } );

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

	const before = readVersions( git, base );
	const after = readVersions( git, merge );
	const places = Object.keys( after );
	const oldVersion = before[ places[ 0 ] ];
	const newVersion = after[ places[ 0 ] ];
	const matching = places.every( ( place ) => after[ place ] === newVersion );

	if ( matching && isNewer( newVersion, oldVersion ) ) {
		return result(
			true,
			`Release ${ newVersion }`,
			`This bumps the version from ${ oldVersion } to ${ newVersion }. After merging, push the \`${ newVersion }\` tag to send it to WordPress.org.`
		);
	}

	if ( places.some( ( place ) => after[ place ] !== before[ place ] ) ) {
		return result(
			false,
			'Version bump is incomplete',
			`All three version numbers need to match and be higher than ${ oldVersion }:`,
			places.map( ( place ) => `- ${ place }: ${ after[ place ] }` ).join( '\n' )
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
