/**
 * Seed through the test API where possible, which is much faster than starting
 * WP-CLI.
 */
import { execFile } from 'node:child_process';
import path from 'node:path';
import { promisify } from 'node:util';
import { expect } from '@playwright/test';

const execFileAsync = promisify( execFile );

/** wp-env looks for its config in the working directory. */
const REPO_ROOT = path.join( __dirname, '..', '..', '..' );

/** Skips npx's package lookup on every call. */
const WP_ENV_BIN = path.join( REPO_ROOT, 'node_modules', '.bin', 'wp-env' );

const WP_ENV_CONFIG = '.wp-env.test.json';

export interface WpCliResult {
	exitCode: number;
	stdout: string;
	stderr: string;
}

/** Never throws on a failed command; callers check the exit code. */
export async function wpCli( args: string[] ): Promise< WpCliResult > {
	try {
		const { stdout, stderr } = await execFileAsync(
			WP_ENV_BIN,
			[ `--config=${ WP_ENV_CONFIG }`, 'run', 'cli', '--', 'wp', ...args ],
			{ cwd: REPO_ROOT, maxBuffer: 10 * 1024 * 1024 }
		);

		return { exitCode: 0, stdout: stdout.trim(), stderr: stderr.trim() };
	} catch ( error ) {
		const failure = error as {
			code?: number;
			stdout?: string;
			stderr?: string;
		};

		return {
			exitCode: failure.code ?? 1,
			stdout: ( failure.stdout ?? '' ).trim(),
			stderr: ( failure.stderr ?? '' ).trim(),
		};
	}
}

export async function wpCliOk( args: string[] ): Promise< string > {
	const result = await wpCli( args );

	if ( 0 !== result.exitCode ) {
		throw new Error(
			`wp ${ args.join( ' ' ) } exited ${ result.exitCode }\n${
				result.stderr
			}`
		);
	}

	return result.stdout;
}

/**
 * Exit code 0 isn't enough, because an `exit` in the loaded PHP ends WP-CLI
 * with 0.
 */
export function expectCliSuccess( result: WpCliResult, label: string ): void {
	expect(
		result.exitCode,
		`${ label } exited ${ result.exitCode }:\n${ result.stderr }`
	).toBe( 0 );
	expect( result.stdout + result.stderr ).not.toMatch( /fatal error/i );
}

/** Compares only the numeric part, so `7.2-alpha-61000` counts as 7.2. */
export async function coreVersionAtLeast( minimum: string ): Promise< boolean > {
	const parse = ( version: string ): number[] =>
		( version.match( /^\d+(\.\d+)*/ )?.[ 0 ] ?? '0' )
			.split( '.' )
			.map( Number );

	const actual = parse( await wpCliOk( [ 'core', 'version' ] ) );
	const wanted = parse( minimum );

	for ( let i = 0; i < Math.max( actual.length, wanted.length ); i++ ) {
		const difference = ( actual[ i ] ?? 0 ) - ( wanted[ i ] ?? 0 );

		if ( 0 !== difference ) {
			return difference > 0;
		}
	}

	return true;
}
