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
	let pulls: { number: number; state: string; head: { sha: string }; base: { ref: string } }[];
	let broken: number | undefined;

	beforeEach( () => {
		repo = new Repository();
		comments = [];
		writes = [];
		broken = undefined;

		const pull = repo.pullRequest( { 'includes/functions.php': 'changed' } );
		head = pull.head;
		repo.git( 'update-ref', 'refs/pull/7/merge', pull.merge );
		pulls = [ open( 7 ), open( 8, 'another' ) ];
		repo.git( 'remote', 'add', 'origin', repo.dir );
	} );
	afterEach( () => repo.remove() );

	const open = ( number: number, sha = head, ref = 'stable' ) => ( { number, state: 'open', head: { sha }, base: { ref } } );

	const run = ( sha = head ) => {
		const github: GitHub = {
			paginate: ( method, params ) => method( params ),
			rest: {
				pulls: {
					list: async ( { state }: any ) => pulls.filter( ( pull ) => state === 'all' || pull.state === state ),
				},
				issues: {
					listComments: async () => comments,
					createComment: async ( { issue_number, body }: any ) => {
						if ( issue_number === broken ) {
							throw new Error( 'Not available' );
						}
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
				workflow_run: { head_sha: sha, head_branch: 'change', head_repository: null },
			},
		};

		return updateComments( github, context, repo.dir );
	};

	it( 'comments once on the matching pull request, also when its fork is deleted', async () => {
		await run();
		await run();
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
		pulls = [ open( 7, 'b'.repeat( 40 ) ) ];
		await run( 'b'.repeat( 40 ) );
		assert.deepEqual( writes, [] );
	} );

	it( 'skips a closed pull request with the same commit', async () => {
		pulls = [ { ...open( 7 ), state: 'closed' } ];
		await run();
		assert.deepEqual( writes, [] );
	} );

	it( "doesn't ask for a version bump when the base isn't stable", async () => {
		pulls = [ open( 7, head, 'release/0.5.7' ) ];
		await run();
		assert.ok( comments[ 0 ].body.startsWith( `${ MARKER }\n### ✅ Ships with a later release` ) );
	} );

	it( 'skips a pull request without a merge commit, and updates the others', async () => {
		pulls = [ open( 8 ), open( 7 ) ];
		await run();
		assert.deepEqual( writes, [ 'create on 7' ] );
	} );

	it( 'updates the others before failing on an unexpected error', async () => {
		broken = 8;
		repo.git( 'update-ref', 'refs/pull/8/merge', 'refs/pull/7/merge' );
		pulls = [ open( 8 ), open( 7 ) ];
		await assert.rejects( run(), { message: "Couldn't update the comment on #8." } );
		assert.deepEqual( writes, [ 'create on 7' ] );
	} );
} );
