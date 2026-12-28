/**
 * Decides whether a push may sync the readme to WordPress.org. A push that
 * changes the Stable tag is a release, which deploy.yml ships. Syncing its
 * readme first would point WordPress.org at a version that isn't there yet.
 */

import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

export interface Decision {
	skip: boolean;
	reason: string;
}

export function stableTag( readme: string ): string | null {
	return readme.match( /^[ \t]*stable[ \t]+tag[ \t]*:[ \t]*(\S.*?)[ \t]*\r?$/im )?.[ 1 ] ?? null;
}

/** Skips when it can't tell, because a missed readme sync is fixed by pushing again. */
export function decide( before: string, after: string ): Decision {
	const from = stableTag( before );
	const to = stableTag( after );

	if ( from === null || to === null ) {
		return { skip: true, reason: "The Stable tag before or after this push can't be read, so it may be a release." };
	}
	if ( from !== to ) {
		return { skip: true, reason: `The Stable tag changed from ${ from } to ${ to }. The readme ships when the ${ to } tag is deployed.` };
	}
	return { skip: false, reason: `The Stable tag is still ${ to }.` };
}

/** `before` is the commit the branch was on before the push. */
export function guard( before: string, cwd = process.cwd() ): Decision {
	let readme = '';

	try {
		// The full hash check keeps an empty value from reading the index instead.
		if ( /^[0-9a-f]{40}$/.test( before ) ) {
			readme = execFileSync( 'git', [ 'show', `${ before }:readme.txt` ], { cwd, encoding: 'utf8' } );
		}
	} catch {
		// The commit is unknown, as after a force push.
	}

	return decide( readme, fs.readFileSync( `${ cwd }/readme.txt`, 'utf8' ) );
}
