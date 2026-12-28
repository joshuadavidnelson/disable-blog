import fs from 'node:fs';

export interface Run {
	name?: string | null;
	run_number: number;
	status: string | null;
	conclusion: string | null;
}

export interface GitHub {
	paginate: ( method: any, params: object ) => Promise<any[]>;
	rest: { actions: { listWorkflowRunsForRepo: any } };
}

export interface Context {
	repo: { owner: string; repo: string };
	ref: string;
	sha: string;
}

export function findVersionProblems( tag: string, plugin: string, readme: string ): string[] {
	const find = ( text: string, pattern: RegExp ) => text.match( pattern )?.[ 1 ] || 'missing';

	return Object.entries( {
		'Version in the plugin header': find( plugin, /^ \* Version:[ \t]*(.*?)[ \t]*$/m ),
		'Version constant': find( plugin, /define\(\s*'\w+_VERSION',\s*'([^'\n]*)'/ ),
		'Stable tag in readme.txt': find( readme, /^Stable tag:[ \t]*(.*?)[ \t]*$/m ),
	} )
		.filter( ( [ , version ] ) => version !== tag )
		.map( ( [ place, version ] ) => `${ place } is ${ version }, but the tag is ${ tag }.` );
}

export function findCiProblems( runs: Run[], workflows: string[] ): string[] {
	const newest = [ ...runs ].sort( ( a, b ) => b.run_number - a.run_number );

	return workflows.flatMap( ( workflow ) => {
		const run = newest.find( ( { name } ) => name === workflow );

		if ( ! run ) {
			return [ `${ workflow } has not run on this commit.` ];
		}
		if ( run.status !== 'completed' ) {
			return [ `${ workflow } has not finished. Re-run this job when it has.` ];
		}
		return run.conclusion === 'success' ? [] : [ `${ workflow } did not pass (${ run.conclusion }).` ];
	} );
}

/** Returns the reasons not to deploy the tagged commit, or none. */
export async function verifyRelease( github: GitHub, context: Context, pluginFile: string, workflows: string[] ): Promise<string[]> {
	const runs: Run[] = await github.paginate( github.rest.actions.listWorkflowRunsForRepo, {
		...context.repo,
		head_sha: context.sha,
		// A pull request's run tests a merge commit, not the commit itself.
		event: 'push',
		branch: 'stable',
		per_page: 100,
	} );

	return [
		...findVersionProblems(
			context.ref.replace( 'refs/tags/', '' ),
			fs.readFileSync( pluginFile, 'utf8' ),
			fs.readFileSync( 'readme.txt', 'utf8' )
		),
		...findCiProblems( runs, workflows ),
	];
}
