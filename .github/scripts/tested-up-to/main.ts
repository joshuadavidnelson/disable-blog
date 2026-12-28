// Usage: node .github/scripts/tested-up-to/main.ts <resolve|update|verify>
// Run it from the repository root.
import { majorFromEnv, resolveLatest, updateFiles, verifyFiles, writeOutput } from './steps.ts';

const command = process.argv[ 2 ];

try {
	if ( command === 'resolve' ) {
		const outputPath = process.env.GITHUB_OUTPUT;
		if ( ! outputPath ) {
			throw new Error( 'GITHUB_OUTPUT is not set' );
		}
		const major = await resolveLatest();
		await writeOutput( outputPath, major );
		console.log( `Latest major WordPress release: ${ major }` );
	} else if ( command === 'update' ) {
		await updateFiles( process.cwd(), majorFromEnv( process.env ) );
	} else if ( command === 'verify' ) {
		await verifyFiles( process.cwd(), majorFromEnv( process.env ) );
	} else {
		throw new Error( `Unknown command '${ command ?? '' }'; expected resolve, update or verify` );
	}
} catch ( error ) {
	console.error( error instanceof Error ? error.message : error );
	process.exit( 1 );
}
