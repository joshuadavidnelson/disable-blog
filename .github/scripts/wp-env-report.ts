import { execFileSync } from 'node:child_process';

import { setOutput, isMain } from './actions.ts';

/** wp-env prints its own status lines before the command's output. */
export function parseCoreVersion( output: string ): string {
	const text = output.endsWith( '\n' ) ? output.slice( 0, -1 ) : output;
	return text.slice( text.lastIndexOf( '\n' ) + 1 ).replaceAll( '\r', '' );
}

export function isCoreVersion( version: string ): boolean {
	return /^[0-9]+\.[0-9]+/.test( version );
}

export interface Deps {
	env: NodeJS.ProcessEnv;
	/** Throws when the command exits non-zero. */
	capture: ( command: string, args: string[] ) => string;
	stream: ( command: string, args: string[] ) => void;
	log: ( line: string ) => void;
}

export function report( deps: Deps ): number {
	const version = parseCoreVersion(
		deps.capture( 'npx', [ 'wp-env', '--config=.wp-env.test.json', 'run', 'cli', '--', 'wp', 'core', 'version' ] )
	);
	if ( ! isCoreVersion( version ) ) {
		deps.log( `::error title=wp-env::Unexpected output from wp core version: ${ version }` );
		return 1;
	}
	deps.log( `WordPress ${ version }` );
	setOutput( 'version', version, deps.env );
	deps.stream( 'npx', [ 'wp-env', '--config=.wp-env.test.json', 'run', 'cli', '--', 'php', '-r', 'echo PHP_VERSION, PHP_EOL;' ] );
	return 0;
}

if ( isMain( import.meta.url ) ) {
	process.exitCode = report( {
		env: process.env,
		capture: ( command, args ) =>
			execFileSync( command, args, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] } ),
		stream: ( command, args ) => {
			execFileSync( command, args, { stdio: [ 'ignore', 'inherit', 'inherit' ] } );
		},
		log: console.log,
	} );
}
