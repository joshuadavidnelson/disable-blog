import fs from 'node:fs';

import { PLUGIN, README, readVersions } from './plugin.ts';

export interface Run {
	run_number: number;
	status: string | null;
	conclusion: string | null;
}

export interface GitHub {
	paginate: ( method: any, params: object ) => Promise<any[]>;
	rest: { actions: { listWorkflowRuns: any } };
}

export interface Context {
	repo: { owner: string; repo: string };
	ref: string;
	sha: string;
}

export function findVersionProblems( tag: string, plugin: string, readme: string ): string[] {
	return Object.entries( readVersions( plugin, readme ) )
		.filter( ( [ , version ] ) => version !== tag )
		.map( ( [ place, version ] ) => `${ place } is ${ version }, but the tag is ${ tag }.` );
}

export function findCiProblem( runs: Run[] ): string | null {
	const [ run ] = [ ...runs ].sort( ( a, b ) => b.run_number - a.run_number );

	if ( ! run ) {
		return 'CI has not run on this commit.';
	}
	if ( run.status !== 'completed' ) {
		return 'CI has not finished. Re-run this job when it has.';
	}
	return run.conclusion === 'success' ? null : `CI did not pass (${ run.conclusion }).`;
}

/** Returns the reasons not to deploy the tagged commit, or none. */
export async function verifyRelease( github: GitHub, context: Context ): Promise<string[]> {
	const runs: Run[] = await github.paginate( github.rest.actions.listWorkflowRuns, {
		...context.repo,
		workflow_id: 'ci.yml',
		head_sha: context.sha,
		// A pull request's run tests a merge commit, not the commit itself.
		event: 'push',
		branch: 'stable',
	} );
	const ciProblem = findCiProblem( runs );

	return [
		...findVersionProblems(
			context.ref.replace( 'refs/tags/', '' ),
			fs.readFileSync( PLUGIN, 'utf8' ),
			fs.readFileSync( README, 'utf8' )
		),
		...( ciProblem ? [ ciProblem ] : [] ),
	];
}
