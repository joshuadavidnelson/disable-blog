/**
 * Works out whether a pull request needs a plugin release.
 *
 * Used by release-check.yml, which passes or fails the pull request, and by
 * release-check-comment.yml, which leaves the comment. The second one runs with
 * write access on pull requests from forks, so nothing here may run, or even
 * write to disk, the contents of a file from the pull request.
 */

const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );

// What deploy-readme.yml sends to WordPress.org on every push to stable.
const README = 'readme.txt';
const ASSETS = '.wordpress-org/';

const git = ( ...args ) =>
	execFileSync( 'git', args, { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 } );

/**
 * Every regular file in a commit, as a map of path to blob hash.
 */
function listFiles( commit ) {
	const files = new Map();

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
function listShipped( commit, files ) {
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
function listChanges( before, after ) {
	return [ ...new Set( [ ...before.keys(), ...after.keys() ] ) ]
		.filter( ( file ) => before.get( file ) !== after.get( file ) )
		.sort();
}

/**
 * The three places that hold the released version number.
 */
function readVersions( commit ) {
	const plugin = git( 'show', `${ commit }:disable-blog.php` );
	const readme = git( 'show', `${ commit }:${ README }` );
	const find = ( text, pattern ) => ( text.match( pattern ) || [] )[ 1 ] || 'missing';

	return {
		'Version in disable-blog.php': find( plugin, /^ \* Version:\s*([\d.]+)\s*$/m ),
		'DWPB_VERSION in disable-blog.php': find( plugin, /'DWPB_VERSION',\s*'([\d.]+)'/ ),
		'Stable tag in readme.txt': find( readme, /^Stable tag:\s*([\d.]+)\s*$/m ),
	};
}

function isNewer( version, than ) {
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
function formatFiles( files ) {
	const shown = files.slice( 0, 20 ).map( ( file ) => `- \`${ file.replace( /[`\p{C}]/gu, '?' ) }\`` );

	if ( files.length > shown.length ) {
		shown.push( `- and ${ files.length - shown.length } more` );
	}

	return shown.join( '\n' );
}

/**
 * Checks a pull request's merge commit against the branch it merges into.
 *
 * @param {string}  merge         The merge commit; its first parent is the base.
 * @param {string}  baseBranch    Name of the branch the pull request targets.
 * @param {boolean} baseIsRelease Whether that is the branch releases come from.
 * @return {{pass: boolean, title: string, body: string}} The result.
 */
module.exports = function releaseCheck( merge, baseBranch, baseIsRelease ) {
	const base = `${ merge }^1`;
	const filesBefore = listFiles( base );
	const filesAfter = listFiles( merge );
	const shipped = listChanges( listShipped( base, filesBefore ), listShipped( merge, filesAfter ) );
	const code = shipped.filter( ( file ) => file !== README );
	const synced = listChanges( filesBefore, filesAfter ).filter(
		( file ) => file === README || file.startsWith( ASSETS )
	);
	const result = ( pass, title, ...body ) => ( { pass, title, body: body.join( '\n\n' ) } );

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

	const before = readVersions( base );
	const after = readVersions( merge );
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
};
