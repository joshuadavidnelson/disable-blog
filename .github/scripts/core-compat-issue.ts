import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFileSync, statSync } from 'node:fs';
import { posix } from 'node:path';

import { isMain } from './actions.ts';

export const LABEL = 'core-compat';
export const LABEL_COLOR = 'd93f0b';
export const LABEL_DESCRIPTION = 'A WordPress release changed something Disable Blog depends on';
export const REPORT_PATH = 'artifacts/surface-diff.md';
export const TRUNK_VERSION_URL =
	'https://raw.githubusercontent.com/WordPress/WordPress/master/wp-includes/version.php';
// GitHub's limit is 65536.
export const BODY_LIMIT = 65000;
export const TRUNCATION_NOTE = '_Report truncated; see the run artifact for the full diff._';

/**
 * Drops the nightly build number, so that one issue follows a version from week
 * to week.
 */
export function normalizeVersion( version: string ): string {
	return version.replace( /^([0-9]+\.[0-9]+(\.[0-9]+)?-[A-Za-z]+[0-9]*)-[0-9]+$/, '$1' );
}

export function versionFromWp( wp: string ): string {
	let name = posix.basename( wp );
	if ( name.startsWith( 'wordpress-' ) ) {
		name = name.slice( 'wordpress-'.length );
	}
	if ( name.endsWith( '.zip' ) ) {
		name = name.slice( 0, -'.zip'.length );
	}
	return name;
}

export function parseVersionPhp( source: string ): string {
	const match = /^\$wp_version = '([^'\n]+)';/m.exec( source );
	return match ? match[ 1 ] : '';
}

export function needsTrunkVersion( fullVersion: string, matrixWp: string ): boolean {
	return fullVersion === '' && matrixWp === 'master';
}

/**
 * Without a running site the version comes from the matrix. `master` names no
 * version, so its version.php is read.
 */
export function targetVersion( fullVersion: string, matrixWp: string, trunkVersion = '' ): string {
	if ( fullVersion !== '' ) {
		return normalizeVersion( fullVersion );
	}
	if ( needsTrunkVersion( fullVersion, matrixWp ) && trunkVersion !== '' ) {
		return normalizeVersion( trunkVersion );
	}
	return normalizeVersion( versionFromWp( matrixWp ) );
}

export function issueTitle( target: string ): string {
	return `Core compat: WordPress ${ target }`;
}

export interface RunInfo {
	envOutcome: string;
	snapshot: string;
	/** Off for a WordPress version that isn't expected to match the baseline. */
	snapshotRequired: boolean;
	suite: string;
	debuglog: string;
	fullVersion: string;
	matrixWp: string;
	runUrl: string;
}

/** Null for a run that neither failed nor finished, such as a cancelled one. */
export function runResult( info: RunInfo ): 'failed' | 'passed' | null {
	const required = [ info.envOutcome, info.suite, info.debuglog, ...( info.snapshotRequired ? [ info.snapshot ] : [] ) ];
	if ( required.includes( 'failure' ) ) {
		return 'failed';
	}
	return required.every( ( outcome ) => outcome === 'success' ) ? 'passed' : null;
}

/**
 * Identifies what a run reported. Leaves out the run URL and the nightly build
 * number, which differ in every run.
 */
export function reportMarker( info: RunInfo, report: string | null ): string {
	const { runUrl, fullVersion, ...outcomes } = info;
	const text = fullVersion === '' ? report : report?.replaceAll( fullVersion, normalizeVersion( fullVersion ) );
	const hash = createHash( 'sha256' ).update( JSON.stringify( [ outcomes, text ?? null ] ) ).digest( 'hex' );
	return `<!-- core-compat-report: ${ hash } -->`;
}

/** The marker of the newest report on an issue. */
export function lastMarker( issueJson: string ): string | null {
	const issue = JSON.parse( issueJson ) as { body?: string; comments?: Array<{ body?: string }> };
	const text = [ issue, ...( issue.comments ?? [] ) ].map( ( entry ) => entry.body ?? '' ).join( '\n' );
	return text.match( /<!-- core-compat-report: [0-9a-f]{64} -->/g )?.at( -1 ) ?? null;
}

export function bodyHead( info: RunInfo ): string {
	return (
		`Environment: ${ info.envOutcome }. Snapshot check: ${ info.snapshot }${ info.snapshotRequired ? '' : ' (for information)' }. Browser suite: ${ info.suite }. PHP fatals: ${ info.debuglog }.\n` +
		'\n' +
		`WordPress: ${ info.fullVersion || info.matrixWp }\n` +
		'\n' +
		`Run: ${ info.runUrl }\n` +
		'\n'
	);
}

/** Counts code points, as GitHub's limit does. */
export function buildIssueBody( head: string, report: string | null, limit = BODY_LIMIT ): string {
	if ( report === null ) {
		return head;
	}
	const text = report.replace( /\n+$/, '' );
	const room = limit - Array.from( head ).length - 100;
	const chars = Array.from( text );
	if ( chars.length > room ) {
		return `${ head }${ chars.slice( 0, room ).join( '' ) }\n\n${ TRUNCATION_NOTE }\n`;
	}
	return `${ head }${ text }\n`;
}

export function findIssue( issuesJson: string, title: string ): number | null {
	const issues = JSON.parse( issuesJson ) as Array<{ number?: number; title?: string }>;
	return issues.find( ( issue ) => issue.title === title )?.number ?? null;
}

export interface RunOptions {
	input?: string;
	quiet?: boolean;
}

/** Throws when the command exits non-zero. */
export type Runner = ( command: string, args: string[], options?: RunOptions ) => string;

export interface Deps {
	env: NodeJS.ProcessEnv;
	fetch: typeof fetch;
	run: Runner;
	readReport: () => string | null;
	log: ( text: string ) => void;
}

export async function fetchTrunkVersion( fetchFn: typeof fetch ): Promise<string> {
	try {
		const response = await fetchFn( TRUNK_VERSION_URL );
		return response.ok ? parseVersionPhp( await response.text() ) : '';
	} catch {
		return '';
	}
}

/**
 * Opens an issue for a failed run, comments on it when a later run reports
 * something else, and closes it when a run passes.
 */
export async function updateIssue( deps: Deps ): Promise<void> {
	const env = deps.env;
	const info: RunInfo = {
		envOutcome: env.ENV_OUTCOME ?? '',
		snapshot: env.SNAPSHOT ?? '',
		snapshotRequired: env.SNAPSHOT_REQUIRED === 'true',
		suite: env.SUITE ?? '',
		debuglog: env.DEBUGLOG ?? '',
		fullVersion: env.FULL_VERSION ?? '',
		matrixWp: env.MATRIX_WP ?? '',
		runUrl: env.RUN_URL ?? '',
	};

	const result = runResult( info );
	if ( result === null ) {
		deps.log( 'The run did not finish, so no issue changes.\n' );
		return;
	}

	const trunk = needsTrunkVersion( info.fullVersion, info.matrixWp )
		? await fetchTrunkVersion( deps.fetch )
		: '';
	const title = issueTitle( targetVersion( info.fullVersion, info.matrixWp, trunk ) );

	const existing = findIssue(
		deps.run( 'gh', [ 'issue', 'list', '--label', LABEL, '--state', 'open', '--limit', '100', '--json', 'number,title' ] ),
		title
	);

	if ( result === 'passed' ) {
		if ( existing !== null ) {
			deps.log( deps.run( 'gh', [ 'issue', 'close', String( existing ), '--comment', `The checks pass again: ${ info.runUrl }` ] ) );
		}
		return;
	}

	const report = deps.readReport();
	const marker = reportMarker( info, report );
	const body = buildIssueBody( `${ marker }\n${ bodyHead( info ) }`, report );

	if ( existing !== null ) {
		if ( lastMarker( deps.run( 'gh', [ 'issue', 'view', String( existing ), '--json', 'body,comments' ] ) ) === marker ) {
			deps.log( `Issue ${ existing } already has this report.\n` );
			return;
		}
		deps.log( deps.run( 'gh', [ 'issue', 'comment', String( existing ), '--body-file', '-' ], { input: body } ) );
		return;
	}

	// The label usually exists already, so a failure here is expected.
	try {
		deps.run( 'gh', [ 'label', 'create', LABEL, '--color', LABEL_COLOR, '--description', LABEL_DESCRIPTION ], { quiet: true } );
	} catch {}
	deps.log( deps.run( 'gh', [ 'issue', 'create', '--title', title, '--label', LABEL, '--body-file', '-' ], { input: body } ) );
}

function readReport(): string | null {
	try {
		return statSync( REPORT_PATH ).size > 0 ? readFileSync( REPORT_PATH, 'utf8' ) : null;
	} catch {
		return null;
	}
}

const run: Runner = ( command, args, options = {} ) =>
	execFileSync( command, args, {
		encoding: 'utf8',
		input: options.input,
		stdio: [ 'pipe', 'pipe', options.quiet ? 'ignore' : 'inherit' ],
	} );

if ( isMain( import.meta.url ) ) {
	await updateIssue( {
		env: process.env,
		fetch,
		run,
		readReport,
		log: ( text ) => process.stdout.write( text ),
	} );
}
