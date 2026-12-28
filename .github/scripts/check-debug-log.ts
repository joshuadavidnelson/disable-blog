/**
 * Fails on a fatal error, on a PHP diagnostic or database error from the plugin,
 * and on a log that can't show one. Diagnostics from elsewhere are only listed.
 */
import { readFileSync } from 'node:fs';

import { isMain } from './actions.ts';

export const LOG_PATH = 'artifacts/debug.log';
const DIAGNOSTIC = /PHP (Warning|Deprecated|Notice)/;
const PLUGIN_PATH = '/plugins/disable-blog/';
const FATAL = /PHP (Fatal|Parse) error/;
const DATABASE = /WordPress database error.*Disable_Blog/;
const MAX_LINES = 40;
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

/** A logged query can span several lines, so each entry is joined into one. */
export function logEntries( lines: string[] ): string[] {
	const entries: string[] = [];
	for ( const line of lines ) {
		if ( entries.length === 0 || line.startsWith( '[' ) ) {
			entries.push( line );
		} else {
			entries.push( `${ entries.pop() } ${ line }` );
		}
	}
	return entries;
}

/** Null when there is no log. */
export function checkDebugLog( text: string | null, leg: string ): DebugLogResult {
	const lines = logLines( text ?? '' );
	const output: string[] = [];
	const problems = [
		{
			title: 'PHP diagnostics',
			message: 'The plugin logged PHP warnings, notices or deprecations.',
			found: lines.filter( ( line ) => DIAGNOSTIC.test( line ) && line.includes( PLUGIN_PATH ) ),
		},
		{
			title: 'PHP fatal',
			message: 'A PHP fatal error was logged during the run.',
			found: lines.filter( ( line ) => FATAL.test( line ) ),
		},
		{
			title: 'Database errors',
			message: 'The plugin logged database errors.',
			found: logEntries( lines ).filter( ( entry ) => DATABASE.test( entry ) ),
		},
	].filter( ( { found } ) => found.length > 0 );

	// Without the line, a clean log could mean that nothing was logged at all.
	const logging = lines.some( ( line ) => line.includes( LOGGING_ON ) );
	if ( ! logging ) {
		output.push( `::error title=Debug log::${ leg } has no usable debug.log, so PHP errors were not checked.` );
	}

	const others = lines.filter( ( line ) => DIAGNOSTIC.test( line ) && ! line.includes( PLUGIN_PATH ) );
	if ( others.length > 0 ) {
		output.push( `${ leg } logged PHP diagnostics outside the plugin:` );
		output.push( ...uniqueSorted( others ).slice( 0, MAX_LINES ) );
	}

	for ( const { title, message, found } of problems ) {
		output.push( `::error title=${ title }::${ message }` );
		output.push( ...uniqueSorted( found ).slice( 0, MAX_LINES ) );
	}

	return { output, failed: ! logging || problems.length > 0 };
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
