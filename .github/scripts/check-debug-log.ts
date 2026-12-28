/**
 * PHP warnings, deprecations and notices only add a warning. A fatal error, or
 * a log that can't show one, fails the step.
 */
import { readFileSync } from 'node:fs';

import { isMain } from './actions.ts';

export const LOG_PATH = 'artifacts/debug.log';
const DIAGNOSTIC = /PHP (Warning|Deprecated|Notice)/;
const FATAL = 'PHP Fatal error';
/** The workflow writes this line before it collects the log. */
export const LOGGING_ON = 'Debug log check';

export function logLines( text: string ): string[] {
	const lines = text.split( '\n' );
	if ( lines.at( -1 ) === '' ) {
		lines.pop();
	}
	return lines;
}

/** Byte order, so the result doesn't depend on the locale. */
export function uniqueSorted( lines: string[] ): string[] {
	return [ ...new Set( lines ) ].sort( ( a, b ) => Buffer.compare( Buffer.from( a ), Buffer.from( b ) ) );
}

export interface DebugLogResult {
	output: string[];
	failed: boolean;
}

/** Null when there is no log. */
export function checkDebugLog( text: string | null, leg: string ): DebugLogResult {
	const lines = logLines( text ?? '' );
	const output: string[] = [];

	// Without the line, a clean log could mean that nothing was logged at all.
	const logging = lines.some( ( line ) => line.includes( LOGGING_ON ) );
	if ( ! logging ) {
		output.push( `::error title=Debug log::${ leg } has no usable debug.log, so PHP errors were not checked.` );
	}

	const diagnostics = lines.filter( ( line ) => DIAGNOSTIC.test( line ) );
	if ( diagnostics.length > 0 ) {
		output.push( `::warning title=PHP diagnostics::${ leg } logged PHP diagnostics; see the debug.log artifact.` );
		output.push( ...uniqueSorted( diagnostics ).slice( 0, 40 ) );
	}

	const fatals = lines.filter( ( line ) => line.includes( FATAL ) );
	if ( fatals.length > 0 ) {
		output.push( '::error title=PHP fatal::A PHP fatal error was logged during the run.' );
		output.push( ...uniqueSorted( fatals ).slice( 0, 20 ) );
	}

	return { output, failed: ! logging || fatals.length > 0 };
}

export function legName( env: NodeJS.ProcessEnv ): string {
	return `WP ${ env.DWPB_WP_LABEL ?? '' } / PHP ${ env.DWPB_PHP_VERSION ?? '' }`;
}

function readLog(): string | null {
	try {
		return readFileSync( LOG_PATH, 'utf8' );
	} catch {
		return null;
	}
}

if ( isMain( import.meta.url ) ) {
	const result = checkDebugLog( readLog(), legName( process.env ) );
	for ( const line of result.output ) {
		console.log( line );
	}
	process.exitCode = result.failed ? 1 : 0;
}
