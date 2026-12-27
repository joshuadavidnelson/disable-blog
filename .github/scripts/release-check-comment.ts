/**
 * Leaves the release check's result on the pull request, in one comment that is
 * updated in place. Used by release-check-comment.yml through github-script.
 *
 * This runs with write access on pull requests from forks: their commits are
 * only ever read as data, never checked out.
 */

import { execFileSync } from 'node:child_process';

import { releaseCheck } from './release-check.ts';

export const MARKER = '<!-- release-check -->';

interface Pull {
	number: number;
	head: { sha: string };
	base: { ref: string };
}

interface Comment {
	id: number;
	body?: string;
	user: { login: string } | null;
}

// The parts of github-script's `github` and `context` used here.
export interface GitHub {
	paginate: ( method: any, params: object ) => Promise<any[]>;
	rest: {
		pulls: { list: any };
		issues: {
			listComments: any;
			createComment: ( params: object ) => Promise<unknown>;
			updateComment: ( params: object ) => Promise<unknown>;
		};
	};
}

export interface Context {
	repo: { owner: string; repo: string };
	payload: any;
}

export async function updateComments( github: GitHub, context: Context, cwd = process.cwd() ): Promise<void> {
	const { workflow_run: run, repository } = context.payload;
	const { pulls, issues } = github.rest;
	const git = ( ...args: string[] ) => execFileSync( 'git', args, { cwd, encoding: 'utf8' } ).trim();

	// The event doesn't name the pull request when it comes from a fork.
	const open: Pull[] = await github.paginate( pulls.list, {
		...context.repo,
		state: 'open',
		head: `${ run.head_repository.owner.login }:${ run.head_branch }`,
	} );

	for ( const { number, base } of open.filter( ( { head } ) => head.sha === run.head_sha ) ) {
		git( 'fetch', '--quiet', '--depth=2', 'origin', `+refs/pull/${ number }/merge:refs/release-check` );

		if ( git( 'rev-parse', 'refs/release-check^2' ) !== run.head_sha ) {
			console.log( `#${ number } has changed since this run, or has conflicts.` );
			continue;
		}

		const { pass, title, body } = releaseCheck( 'refs/release-check', base.ref, base.ref === repository.default_branch, cwd );
		const text = `${ MARKER }\n### ${ pass ? '✅' : '❌' } ${ title }\n\n${ body }`;

		const comments: Comment[] = await github.paginate( issues.listComments, { ...context.repo, issue_number: number } );
		const existing = comments.find(
			( comment ) => comment.user?.login === 'github-actions[bot]' && comment.body?.startsWith( MARKER )
		);

		if ( ! existing ) {
			await issues.createComment( { ...context.repo, issue_number: number, body: text } );
		} else if ( existing.body !== text ) {
			await issues.updateComment( { ...context.repo, comment_id: existing.id, body: text } );
		}
	}
}
