import assert from 'node:assert/strict';
import { after, before, describe, it } from 'node:test';

import { DISTIGNORE, plugin, readme, Repository, type Changes } from './release-check-fixture.ts';
import { releaseCheck } from './release-check.ts';

describe( 'releaseCheck', () => {
	let repo: Repository;

	before( () => {
		repo = new Repository();
	} );
	after( () => repo.remove() );

	const intoStable = ( changes: Changes ) => releaseCheck( repo.pullRequest( changes ).merge, 'stable', true, repo.dir );
	const intoRelease = ( changes: Changes ) =>
		releaseCheck( repo.pullRequest( changes ).merge, 'release/0.5.7', false, repo.dir );

	it( 'passes when only development files change', () => {
		const result = intoStable( { 'tests/new.php': '<?php\n', 'README.md': 'Changed' } );
		assert.equal( result.pass, true );
		assert.equal( result.title, 'No release needed' );
	} );

	it( 'fails on a plugin change without a version bump, and lists only what ships', () => {
		const result = intoStable( { 'includes/functions.php': 'changed', 'README.md': 'Changed' } );
		assert.equal( result.pass, false );
		assert.equal( result.title, 'Needs a release' );
		assert.match( result.body, /- `includes\/functions\.php`/ );
		assert.doesNotMatch( result.body, /README/ );
	} );

	it( 'fails when a plugin file is removed', () => {
		assert.equal( intoStable( { 'includes/functions.php': null } ).title, 'Needs a release' );
	} );

	it( 'fails on a new development file that .distignore leaves in', () => {
		assert.equal( intoStable( { 'phpunit.xml': 'x' } ).title, 'Needs a release' );
	} );

	it( "uses the pull request's own .distignore for its files", () => {
		assert.equal( intoStable( { 'phpunit.xml': 'x', '.distignore': `${ DISTIGNORE }/phpunit.xml\n` } ).pass, true );
	} );

	it( 'fails when .distignore drops a file that ships today', () => {
		const result = intoStable( { '.distignore': `${ DISTIGNORE }/includes/\n` } );
		assert.equal( result.title, 'Needs a release' );
		assert.match( result.body, /includes\/functions\.php/ );
	} );

	it( 'passes a full version bump, comparing the parts as numbers', () => {
		const result = intoStable( {
			'disable-blog.php': plugin( '0.5.10' ),
			'readme.txt': readme( '0.5.10' ),
			'includes/functions.php': 'changed',
		} );
		assert.equal( result.pass, true );
		assert.equal( result.title, 'Release 0.5.10' );
	} );

	for ( const [ name, changes ] of Object.entries< Changes >( {
		'only the header': { 'disable-blog.php': plugin( '0.5.7', '0.5.6' ) },
		'only the constant': { 'disable-blog.php': plugin( '0.5.6', '0.5.7' ) },
		'only the stable tag': { 'readme.txt': readme( '0.5.7' ) },
		'everything, to a lower version': { 'disable-blog.php': plugin( '0.5.5' ), 'readme.txt': readme( '0.5.5' ) },
	} ) ) {
		it( `fails when the version changes in ${ name }`, () => {
			const result = intoStable( changes );
			assert.equal( result.pass, false );
			assert.equal( result.title, 'Version bump is incomplete' );
		} );
	}

	for ( const version of [ '0.5.7.', '0.5.7-beta1', '7' ] ) {
		it( `fails on ${ version }, and shows it as written`, () => {
			const result = intoStable( { 'disable-blog.php': plugin( version ), 'readme.txt': readme( version ) } );
			assert.equal( result.title, 'Version bump is incomplete' );
			assert.equal( result.body.split( `: \`${ version }\`` ).length, 4 );
		} );
	}

	it( 'keeps version values from breaking out of the code formatting', () => {
		const result = intoStable( { 'readme.txt': readme( '1`@someone' ) } );
		assert.match( result.body, /Stable tag in readme\.txt: `1\?@someone`$/ );
	} );

	it( 'reports a version that is not there as missing', () => {
		assert.match( intoStable( { 'readme.txt': 'No tag' } ).body, /Stable tag in readme\.txt: `missing`/ );
	} );

	for ( const file of [ '.distignore', 'disable-blog.php', 'readme.txt' ] ) {
		it( `fails with a readable result when ${ file } is deleted`, () => {
			for ( const result of [ intoStable( { [ file ]: null } ), intoRelease( { [ file ]: null } ) ] ) {
				assert.equal( result.pass, false );
				assert.equal( result.title, 'Required files are missing' );
				assert.ok( result.body.endsWith( `\n\n- \`${ file }\`` ) );
			}
		} );

		it( `gives a result when ${ file } is added back`, () => {
			const other = new Repository();
			try {
				const contents = other.git( 'show', `stable:${ file }` );
				other.commit( { [ file ]: null } );
				const { merge } = other.pullRequest( { [ file ]: contents } );
				assert.ok( releaseCheck( merge, 'stable', true, other.dir ).title );
			} finally {
				other.remove();
			}
		} );
	}

	for ( const [ name, entry ] of Object.entries( {
		'a symlink': ( blob: string ) => `120000 blob ${ blob }\tlink`,
		'a submodule': () => `160000 commit ${ 'a'.repeat( 40 ) }\tmodule`,
	} ) ) {
		it( `ignores ${ name }, which the deploy skips`, () => {
			const merge = repo.pullRequestWithEntry( entry( repo.git( 'rev-parse', 'stable:readme.txt' ) ) );
			assert.equal( releaseCheck( merge, 'stable', true, repo.dir ).title, 'No release needed' );
		} );
	}

	it( 'stops on a path outside the repository', () => {
		const parent = repo.makeTree( `100644 blob ${ repo.git( 'rev-parse', 'stable:readme.txt' ) }\toutside.php\n` );
		const merge = repo.pullRequestWithEntry( `040000 tree ${ parent }\t..` );
		assert.throws( () => releaseCheck( merge, 'stable', true, repo.dir ), /Unexpected path in the repository: \.\.\/outside\.php/ );
	} );

	it( 'passes a change to only the WordPress.org readme or images', () => {
		const result = intoStable( { 'readme.txt': readme( '0.5.6', 'New FAQ' ), '.wordpress-org/icon.svg': 'new' } );
		assert.equal( result.pass, true );
		assert.equal( result.title, 'No version bump needed' );
		assert.match( result.body, /- `\.wordpress-org\/icon\.svg`\n- `readme\.txt`/ );
	} );

	it( 'passes a plugin change into another branch without a version bump', () => {
		const result = intoRelease( { 'includes/functions.php': 'changed' } );
		assert.equal( result.pass, true );
		assert.equal( result.title, 'Ships with a later release' );
		assert.match( result.body, /`release\/0\.5\.7`/ );
	} );

	it( 'keeps file names from breaking out of the list', () => {
		const result = intoStable( { 'a`@someone\n# b.php': 'x' } );
		assert.match( result.body, /- `a\?@someone\?# b\.php`/ );
	} );

	it( 'shortens a long list', () => {
		const files = Array.from( { length: 25 }, ( _, i ) => [ `includes/${ i }.php`, 'x' ] );
		const result = intoStable( Object.fromEntries( files ) );
		assert.equal( result.body.match( /^- `/gm )?.length, 20 );
		assert.match( result.body, /- and 5 more/ );
	} );
} );
