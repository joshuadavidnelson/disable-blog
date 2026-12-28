import { test } from 'node:test';
import assert from 'node:assert/strict';

import { LOGGING_ON, checkDebugLog, legName, logLines, uniqueSorted } from './check-debug-log.ts';

const LEG = 'WP latest / PHP 8.3';
const ON = `[01-Jan-2026] ${ LOGGING_ON }\n`;

test( 'logLines splits on newlines and keeps a final unterminated line', () => {
	assert.deepEqual( logLines( 'a\nb\n' ), [ 'a', 'b' ] );
	assert.deepEqual( logLines( 'a\nb' ), [ 'a', 'b' ] );
	assert.deepEqual( logLines( 'a\n\nb\n' ), [ 'a', '', 'b' ] );
} );

test( 'uniqueSorted dedupes and sorts by byte', () => {
	assert.deepEqual( uniqueSorted( [ 'b', 'a', 'b', 'B', 'é', 'z' ] ), [ 'B', 'a', 'b', 'z', 'é' ] );
} );

test( 'a clean log passes silently', () => {
	assert.deepEqual( checkDebugLog( `${ ON }[01-Jan-2026] Something harmless\n`, LEG ), { output: [], failed: false } );
} );

test( 'a log that does not show logging is on fails', () => {
	const error = '::error title=Debug log::WP latest / PHP 8.3 has no usable debug.log, so PHP errors were not checked.';
	for ( const text of [ null, '', '\n', 'cat: debug.log: No such file or directory\n' ] ) {
		assert.deepEqual( checkDebugLog( text, LEG ), { output: [ error ], failed: true } );
	}
} );

test( 'diagnostics warn with sorted unique lines and do not fail', () => {
	const log = [
		'[2] PHP Warning:  Undefined variable $x in /a.php on line 3',
		'[1] PHP Deprecated:  Creation of dynamic property',
		'[2] PHP Warning:  Undefined variable $x in /a.php on line 3',
		'[3] PHP Notice:  Trying to get property',
		'[4] PHP Parse thing',
		'',
	].join( '\n' );
	assert.deepEqual( checkDebugLog( ON + log, LEG ), {
		output: [
			'::warning title=PHP diagnostics::WP latest / PHP 8.3 logged PHP diagnostics; see the debug.log artifact.',
			'[1] PHP Deprecated:  Creation of dynamic property',
			'[2] PHP Warning:  Undefined variable $x in /a.php on line 3',
			'[3] PHP Notice:  Trying to get property',
		],
		failed: false,
	} );
} );

test( 'diagnostics are capped at 40 lines and fatals at 20', () => {
	const warnings = Array.from( { length: 50 }, ( _, i ) => `PHP Warning: w${ String( i ).padStart( 2, '0' ) }` );
	const fatals = Array.from( { length: 25 }, ( _, i ) => `PHP Fatal error: f${ String( i ).padStart( 2, '0' ) }` );
	const result = checkDebugLog( ON + [ ...warnings, ...fatals ].join( '\n' ), LEG );
	assert.equal( result.failed, true );
	assert.equal( result.output.length, 1 + 40 + 1 + 20 );
	assert.equal( result.output[ 40 ], 'PHP Warning: w39' );
	assert.equal( result.output[ 41 ], '::error title=PHP fatal::A PHP fatal error was logged during the run.' );
	assert.equal( result.output.at( -1 ), 'PHP Fatal error: f19' );
} );

test( 'a fatal fails without a diagnostics warning', () => {
	assert.deepEqual( checkDebugLog( `${ ON }PHP Fatal error:  Uncaught Error`, LEG ), {
		output: [ '::error title=PHP fatal::A PHP fatal error was logged during the run.', 'PHP Fatal error:  Uncaught Error' ],
		failed: true,
	} );
} );

test( 'legName names the WordPress target and PHP version', () => {
	assert.equal( legName( { DWPB_WP_LABEL: 'beta', DWPB_PHP_VERSION: '8.4' } ), 'WP beta / PHP 8.4' );
} );
