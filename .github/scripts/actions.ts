import { appendFileSync, realpathSync } from 'node:fs';
import { pathToFileURL } from 'node:url';

/** Values must be single-line. */
export function setOutput(
	name: string,
	value: string,
	env: NodeJS.ProcessEnv = process.env
): void {
	const file = env.GITHUB_OUTPUT;
	if ( ! file ) {
		throw new Error( 'GITHUB_OUTPUT is not set.' );
	}
	appendFileSync( file, `${ name }=${ value }\n` );
}

/** Keeps a script from running when a test imports it. */
export function isMain( moduleUrl: string ): boolean {
	const script = process.argv[ 1 ];
	if ( ! script ) {
		return false;
	}
	// import.meta.url holds the real path, while argv can go through a symlink such
	// as macOS /tmp.
	return pathToFileURL( realpathSync( script ) ).href === moduleUrl;
}
