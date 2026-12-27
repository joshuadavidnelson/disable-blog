import assert from 'node:assert/strict';
import { afterEach, beforeEach, describe, it } from 'node:test';

import { MARKER, updateComments, type Context, type GitHub } from './release-check-comment.ts';
import { Repository } from './release-check-fixture.ts';

const BOT = 'github-actions[bot]';

describe( 'updateComments', () => {
	let repo: Repository;
	let head: string;
	let comments: { id: number; body: string; user: { login: string } }[];
	let writes: string[];
	let listed: any;

	beforeEach( () => {
		repo = new Repository();
		comments = [];
		writes = [];

		const pull = repo.pullRequest( { 'includes/functions.php': 'changed' } );
		head = pull.head;
		repo.git( 'update-ref', 'refs/pull/7/merge', pull.merge );
		repo.git( 'remote', 'add', 'origin', repo.dir );
	} );
	afterEach( () => repo.remove() );

	/** Runs it for a finished check on `sha`, with a stand-in for GitHub's API. */
	const run = ( sha = head ) => {
		const github: GitHub = {
			paginate: ( method, params ) => method( params ),
			rest: {
				pulls: {
					list: async ( params: any ) => {
						listed = params;
						return [
							{ number: 7, head: { sha }, base: { ref: 'stable' } },
							{ number: 8, head: { sha: 'another' }, base: { ref: 'stable' } },
						];
					},
				},
				issues: {
					listComments: async () => comments,
					createComment: async ( { issue_number, body }: any ) => {
						writes.push( `create on ${ issue_number }` );
						comments.push( { id: 100, body, user: { login: BOT } } );
					},
					updateComment: async ( { comment_id, body }: any ) => {
						writes.push( `update ${ comment_id }` );
						comments.find( ( { id } ) => id === comment_id )!.body = body;
					},
				},
			},
		};
		const context: Context = {
			repo: { owner: 'owner', repo: 'disable-blog' },
			payload: {
				repository: { default_branch: 'stable' },
				workflow_run: { head_sha: sha, head_branch: 'change', head_repository: { owner: { login: 'contributor' } } },
			},
		};

		return updateComments( github, context, repo.dir );
	};

	it( 'comments once on the matching pull request, also from a fork', async () => {
		await run();
		await run();
		assert.equal( listed.head, 'contributor:change' );
		assert.deepEqual( writes, [ 'create on 7' ] );
		assert.ok( comments[ 0 ].body.startsWith( `${ MARKER }\n### ❌ Needs a release` ) );
	} );

	it( 'updates its own comment when the result changes', async () => {
		comments.push( { id: 5, body: `${ MARKER }\nold`, user: { login: BOT } } );
		await run();
		assert.deepEqual( writes, [ 'update 5' ] );
	} );

	it( "leaves someone else's comment alone, even with the marker", async () => {
		comments.push( { id: 6, body: `${ MARKER }\nfake`, user: { login: 'someone' } } );
		await run();
		assert.deepEqual( writes, [ 'create on 7' ] );
	} );

	it( "stays quiet when GitHub's merge commit is for other code", async () => {
		await run( 'b'.repeat( 40 ) );
		assert.deepEqual( writes, [] );
	} );
} );
