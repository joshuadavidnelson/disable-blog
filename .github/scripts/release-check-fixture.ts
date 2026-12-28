import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

import { PLUGIN } from './plugin.ts';

/** File contents by path; null removes the file. */
export type Changes = Record<string, string | null>;

export const plugin = ( version: string, constant = version ) =>
	`<?php\n/**\n * Version:     ${ version }\n */\ndefine( 'EXAMPLE_VERSION', '${ constant }' );\n`;

export const readme = ( version: string, text = '' ) => `=== Example ===\nStable tag: ${ version }\n${ text }`;

export const DISTIGNORE = '/.distignore\n/.wordpress-org\n/tests/\n/README.md\n';

const START: Changes = {
	'.distignore': DISTIGNORE,
	'.wordpress-org/icon.svg': '<svg/>',
	'README.md': 'For developers',
	[ PLUGIN ]: plugin( '0.5.6' ),
	'includes/functions.php': '<?php\n',
	'readme.txt': readme( '0.5.6' ),
	'tests/bootstrap.php': '<?php\n',
};

export class Repository {
	readonly dir = fs.mkdtempSync( path.join( os.tmpdir(), 'release-check-test-' ) );

	constructor() {
		this.git( 'init', '--quiet', '--initial-branch=stable' );
		this.commit( START );
	}

	git( ...args: string[] ): string {
		const identity = [ '-c', 'user.name=Test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false' ];

		return execFileSync( 'git', [ ...identity, ...args ], { cwd: this.dir, encoding: 'utf8' } ).trim();
	}

	commit( changes: Changes ): string {
		for ( const [ file, contents ] of Object.entries( changes ) ) {
			const target = path.join( this.dir, file );

			if ( contents === null ) {
				fs.rmSync( target );
			} else {
				fs.mkdirSync( path.dirname( target ), { recursive: true } );
				fs.writeFileSync( target, contents );
			}
		}

		this.git( 'add', '--all' );
		this.git( 'commit', '--quiet', '--message=Test' );

		return this.git( 'rev-parse', 'HEAD' );
	}

	/** Merges the way GitHub does for a pull request, with stable as the first parent. */
	pullRequest( changes: Changes ): { head: string; merge: string } {
		this.git( 'checkout', '--quiet', '-B', 'change', 'stable' );
		const head = this.commit( changes );
		this.git( 'checkout', '--quiet', '--detach', 'stable' );
		this.git( 'merge', '--quiet', '--no-ff', '--message=Merge', head );

		return { head, merge: this.git( 'rev-parse', 'HEAD' ) };
	}

	/** Adds a raw tree entry, for modes and names that `git add` can't create. */
	pullRequestWithEntry( entry: string ): string {
		const tree = this.makeTree( `${ this.git( 'ls-tree', 'stable' ) }\n${ entry }\n` );
		const head = this.git( 'commit-tree', tree, '-p', 'stable', '-m', 'Test' );

		return this.git( 'commit-tree', tree, '-p', 'stable', '-p', head, '-m', 'Merge' );
	}

	makeTree( entries: string ): string {
		return execFileSync( 'git', [ 'mktree' ], { cwd: this.dir, input: entries, encoding: 'utf8' } ).trim();
	}

	remove(): void {
		fs.rmSync( this.dir, { recursive: true, force: true } );
	}
}
