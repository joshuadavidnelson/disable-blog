import { majorOf } from './version.ts';

const V = '[0-9]+\\.[0-9]+(?:\\.[0-9]+)?';
// Whitespace without \n, since matching runs line by line.
const S = '[ \\t\\v\\f\\r]';

const README_TXT = new RegExp( `^(Tested up to:${ S }*)${ V }${ S }*$` );
const README_MD = new RegExp( `(\\*\\*Tested up to WordPress:\\*\\*${ S }*)(${ V })` );

/** Leaves \r out of the match, so CRLF files keep their line endings. */
function replacePerLine( text: string, pattern: RegExp, replace: ( match: RegExpExecArray ) => string ): string {
	return text
		.split( '\n' )
		.map( ( line ) => {
			const cr = line.endsWith( '\r' ) ? '\r' : '';
			const body = cr ? line.slice( 0, -1 ) : line;
			const match = pattern.exec( body );
			if ( ! match ) {
				return line;
			}
			return body.slice( 0, match.index ) + replace( match ) + body.slice( match.index + match[ 0 ].length ) + cr;
		} )
		.join( '\n' );
}

/** WordPress.org and Plugin Check expect the major version in readme.txt. */
export function rewriteReadmeTxt( text: string, major: string ): string {
	return replacePerLine( text, README_TXT, ( [ , prefix ] ) => `${ prefix }${ major }` );
}

/** Keeps a more exact version of the same release, such as 7.2.1 for 7.2. */
export function rewriteReadmeMd( text: string, major: string ): string {
	return replacePerLine( text, README_MD, ( [ line, prefix, version ] ) =>
		majorOf( version ) === major ? line : `${ prefix }${ major }`
	);
}

/*
 * A pattern that no longer matches leaves the file unchanged, just like one that
 * is already up to date. These checks tell the two apart.
 */

export function verifyReadmeTxt( text: string, major: string ): void {
	const expected = `Tested up to: ${ major }`;
	const found = text.split( '\n' ).some( ( line ) => line.replace( /\r$/, '' ) === expected );
	if ( ! found ) {
		throw new Error( `readme.txt does not state '${ expected }'` );
	}
}

export function verifyReadmeMd( text: string, major: string ): void {
	const version = README_MD.exec( text )?.[ 2 ];
	if ( ! version || majorOf( version ) !== major ) {
		throw new Error( `README.md does not state 'Tested up to WordPress: ${ major }'` );
	}
}
