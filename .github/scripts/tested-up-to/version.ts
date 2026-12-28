const VERSION = /^[0-9]+\.[0-9]+(\.[0-9]+)?$/;

/** The API maps every release to "latest", "outdated" or "insecure". */
export function latestFromStableCheck( body: unknown ): string {
	if ( typeof body !== 'object' || body === null || Array.isArray( body ) ) {
		return '';
	}

	for ( const [ version, status ] of Object.entries( body ) ) {
		if ( status === 'latest' ) {
			return version;
		}
	}

	return '';
}

export function isVersion( value: string ): boolean {
	return VERSION.test( value );
}

/** Keeps an empty or malformed response out of the readmes. */
export function assertVersion( value: string ): string {
	if ( ! isVersion( value ) ) {
		throw new Error( `Unusable version from the WordPress.org API: '${ value }'` );
	}

	return value;
}

/** The major release a version belongs to, such as 7.2 for 7.2.1. */
export function majorOf( version: string ): string {
	return version.split( '.' ).slice( 0, 2 ).join( '.' );
}
