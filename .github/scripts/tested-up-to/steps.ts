import { appendFile, readFile, writeFile } from 'node:fs/promises';
import { join } from 'node:path';

import { rewriteReadmeMd, rewriteReadmeTxt, verifyReadmeMd, verifyReadmeTxt } from './files.ts';
import { assertVersion, latestFromStableCheck, majorOf } from './version.ts';

export const STABLE_CHECK_URL = 'https://api.wordpress.org/core/stable-check/1.0/';

export type Fetch = ( url: string ) => Promise<Response>;

/**
 * A minor release resolves to its major one, which the readmes already state, so
 * it opens no pull request.
 */
export async function resolveLatest( fetchImpl: Fetch = fetch ): Promise<string> {
	const response = await fetchImpl( STABLE_CHECK_URL );
	if ( ! response.ok ) {
		throw new Error( `${ STABLE_CHECK_URL } returned HTTP ${ response.status }` );
	}

	return majorOf( assertVersion( latestFromStableCheck( await response.json() ) ) );
}

export async function writeOutput( outputPath: string, major: string ): Promise<void> {
	await appendFile( outputPath, `major=${ major }\n` );
}

export function majorFromEnv( env: NodeJS.ProcessEnv ): string {
	const major = assertVersion( env.MAJOR ?? '' );
	if ( major !== majorOf( major ) ) {
		throw new Error( `MAJOR '${ major }' is not a major release` );
	}

	return major;
}

async function edit( path: string, rewrite: ( text: string ) => string ): Promise<void> {
	await writeFile( path, rewrite( await readFile( path, 'utf8' ) ) );
}

export async function updateFiles( dir: string, major: string ): Promise<void> {
	await edit( join( dir, 'readme.txt' ), ( text ) => rewriteReadmeTxt( text, major ) );
	await edit( join( dir, 'README.md' ), ( text ) => rewriteReadmeMd( text, major ) );
}

export async function verifyFiles( dir: string, major: string ): Promise<void> {
	verifyReadmeTxt( await readFile( join( dir, 'readme.txt' ), 'utf8' ), major );
	verifyReadmeMd( await readFile( join( dir, 'README.md' ), 'utf8' ), major );
}
