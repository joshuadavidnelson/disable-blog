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
