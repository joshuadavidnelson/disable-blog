import { test } from 'node:test';
import assert from 'node:assert/strict';

import { LOGGING_ON, checkDebugLog, legName, logEntries, logLines, uniqueSorted } from './check-debug-log.ts';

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

test( 'logEntries joins the lines of one entry', () => {
	assert.deepEqual( logEntries( [ '[1] SELECT', 'FROM x', '[2] b' ] ), [ '[1] SELECT FROM x', '[2] b' ] );
	assert.deepEqual( logEntries( [ 'a', 'b' ] ), [ 'a b' ] );
} );

test( 'diagnostics outside the plugin are listed once each and do not fail', () => {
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
			'WP latest / PHP 8.3 logged PHP diagnostics outside the plugin:',
			'[1] PHP Deprecated:  Creation of dynamic property',
			'[2] PHP Warning:  Undefined variable $x in /a.php on line 3',
			'[3] PHP Notice:  Trying to get property',
		],
		failed: false,
	} );
} );

test( 'diagnostics from the plugin fail', () => {
	for ( const kind of [ 'Warning', 'Deprecated', 'Notice' ] ) {
		const line = `[1] PHP ${ kind }:  x in /var/www/html/wp-content/plugins/disable-blog/includes/a.php on line 3`;
		assert.deepEqual( checkDebugLog( ON + line, LEG ), {
			output: [ '::error title=PHP diagnostics::The plugin logged PHP warnings, notices or deprecations.', line ],
			failed: true,
		} );
	}
} );

test( 'fatal and parse errors fail wherever they come from', () => {
	for ( const line of [ 'PHP Fatal error:  Uncaught Error', 'PHP Parse error:  syntax error' ] ) {
		const result = checkDebugLog( `${ ON }[1] ${ line }`, LEG );
		assert.deepEqual( result, {
			output: [ '::error title=PHP fatal::A PHP fatal error was logged during the run.', `[1] ${ line }` ],
			failed: true,
		} );
	}
} );

test( 'only database errors from the plugin fail', () => {
	const query = '[1] WordPress database error Unknown column for query SELECT x\nFROM wp_posts made by ';
	assert.equal( checkDebugLog( `${ ON }${ query }WP_Query->get_posts`, LEG ).failed, false );
	assert.deepEqual( checkDebugLog( `${ ON }${ query }Disable_Blog_Admin->x`, LEG ), {
		output: [
			'::error title=Database errors::The plugin logged database errors.',
			'[1] WordPress database error Unknown column for query SELECT x FROM wp_posts made by Disable_Blog_Admin->x',
		],
		failed: true,
	} );
} );

test( 'each list is capped at 40 lines', () => {
	const warnings = Array.from( { length: 50 }, ( _, i ) => `[1] PHP Warning: w${ String( i ).padStart( 2, '0' ) }` );
	const fatals = Array.from( { length: 50 }, ( _, i ) => `[1] PHP Fatal error: f${ String( i ).padStart( 2, '0' ) }` );
	const result = checkDebugLog( ON + [ ...warnings, ...fatals ].join( '\n' ), LEG );
	assert.equal( result.output.length, 1 + 40 + 1 + 40 );
	assert.equal( result.output.at( -1 ), '[1] PHP Fatal error: f39' );
} );

test( 'legName names the WordPress target and PHP version', () => {
	assert.equal( legName( { DWPB_WP_LABEL: 'beta', DWPB_PHP_VERSION: '8.4' } ), 'WP beta / PHP 8.4' );
} );
