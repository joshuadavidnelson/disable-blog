const V = '[0-9]+\\.[0-9]+(?:\\.[0-9]+)?';
// Whitespace without \n, since matching runs line by line.
const S = '[ \\t\\v\\f\\r]';

const README_TXT = new RegExp( `^(Tested up to:${ S }*)${ V }${ S }*$` );
const README_MD = new RegExp( `(\\*\\*Tested up to WordPress:\\*\\*${ S }*)${ V }` );
const WP_ENV = new RegExp( `(https://wordpress\\.org/wordpress-)${ V }(\\.zip)` );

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

/** WordPress.org and Plugin Check expect the minor version in readme.txt. */
export function rewriteReadmeTxt( text: string, minor: string ): string {
	return replacePerLine( text, README_TXT, ( [ , prefix ] ) => `${ prefix }${ minor }` );
}

export function rewriteReadmeMd( text: string, full: string ): string {
	return replacePerLine( text, README_MD, ( [ , prefix ] ) => `${ prefix }${ full }` );
}

export function rewriteWpEnv( text: string, full: string ): string {
	return replacePerLine( text, WP_ENV, ( [ , prefix, zip ] ) => `${ prefix }${ full }${ zip }` );
}

/*
 * A pattern that no longer matches leaves the file unchanged, just like one that
 * is already up to date. These checks tell the two apart.
 */

export function verifyReadmeTxt( text: string, minor: string ): void {
	const expected = `Tested up to: ${ minor }`;
	const found = text.split( '\n' ).some( ( line ) => line.replace( /\r$/, '' ) === expected );
	if ( ! found ) {
		throw new Error( `readme.txt does not state '${ expected }'` );
	}
}

export function verifyReadmeMd( text: string, full: string ): void {
	if ( ! text.includes( `**Tested up to WordPress:** ${ full }` ) ) {
		throw new Error( `README.md does not state 'Tested up to WordPress: ${ full }'` );
	}
}

export function verifyWpEnv( text: string, full: string ): void {
	if ( ! text.includes( `wordpress-${ full }.zip` ) ) {
		throw new Error( `.wp-env.json core is not pinned to ${ full }` );
	}
}
