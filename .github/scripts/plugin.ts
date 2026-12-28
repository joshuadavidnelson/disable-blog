/** The only part of these scripts that differs between plugins. */
export const PLUGIN = 'disable-blog.php';

export const README = 'readme.txt';

/** Returns the values as written, so they may not be valid versions. */
export function readVersions( plugin: string, readme: string ): Record<string, string> {
	const find = ( text: string, pattern: RegExp ) => text.match( pattern )?.[ 1 ] || 'missing';

	return {
		[ `Version in ${ PLUGIN }` ]: find( plugin, /^ \* Version:[ \t]*(.*?)[ \t]*$/m ),
		[ `Version constant in ${ PLUGIN }` ]: find( plugin, /define\(\s*'\w+_VERSION',\s*'([^'\n]*)'/ ),
		[ `Stable tag in ${ README }` ]: find( readme, /^Stable tag:[ \t]*(.*?)[ \t]*$/m ),
	};
}
