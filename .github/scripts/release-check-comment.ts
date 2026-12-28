/**
 * Runs with write access on pull requests from forks, so their commits are only
 * read as data, never checked out.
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

// Only the parts of github-script's `github` and `context` used here.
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

	const failed: string[] = [];

	// The event doesn't name the pull request when it comes from a fork, and has
	// no head repository when the fork is deleted, so match on the commit.
	const open: Pull[] = await github.paginate( pulls.list, { ...context.repo, state: 'open' } );

	const update = async ( { number, base }: Pull ) => {
		if ( ! git( 'ls-remote', 'origin', `refs/pull/${ number }/merge` ) ) {
			console.log( `#${ number } has no merge commit, usually because of conflicts.` );
			return;
		}

		git( 'fetch', '--quiet', '--depth=2', 'origin', `+refs/pull/${ number }/merge:refs/release-check` );

		if ( git( 'rev-parse', 'refs/release-check^2' ) !== run.head_sha ) {
			console.log( `#${ number } has changed since this run, or has conflicts.` );
			return;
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
	};

	for ( const pull of open.filter( ( { head } ) => head.sha === run.head_sha ) ) {
		try {
			await update( pull );
		} catch ( error ) {
			console.error( `#${ pull.number }:`, error );
			failed.push( `#${ pull.number }` );
		}
	}

	if ( failed.length ) {
		throw new Error( `Couldn't update the comment on ${ failed.join( ', ' ) }.` );
	}
}
