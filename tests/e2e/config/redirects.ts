/**
 * Redirects are checked on the raw response, because Chromium caches 301s and
 * can replay an old one. `Location` is compared exactly: page redirects end in
 * a slash and feed redirects don't, and both are correct.
 */

import { expect } from '@playwright/test';
import type { APIRequestContext, APIResponse } from '@playwright/test';

export async function expectRedirect(
	request: APIRequestContext,
	from: string,
	to: string,
	status = 301
): Promise< APIResponse > {
	const response = await request.get( from, { maxRedirects: 0 } );
	const actualStatus = response.status();
	const actualLocation = response.headers()[ 'location' ] ?? null;

	const message =
		`Redirect assertion failed for ${ from }\n` +
		`  expected status:   ${ status }\n` +
		`  actual status:     ${ actualStatus }\n` +
		`  expected Location: ${ to }\n` +
		`  actual Location:   ${ actualLocation ?? '(no Location header)' }`;

	expect( actualStatus, message ).toBe( status );
	expect( actualLocation, message ).toBe( to );

	return response;
}

/** Doesn't follow redirects, so an unexpected one fails the status check. */
export async function expectStatus(
	request: APIRequestContext,
	url: string,
	status: number
): Promise< APIResponse > {
	const response = await request.get( url, { maxRedirects: 0 } );
	const actualStatus = response.status();
	const actualLocation = response.headers()[ 'location' ] ?? null;

	const message =
		`Status assertion failed for ${ url }\n` +
		`  expected status: ${ status }\n` +
		`  actual status:   ${ actualStatus }` +
		( actualLocation ? `\n  actual Location: ${ actualLocation }` : '' );

	expect( actualStatus, message ).toBe( status );

	return response;
}

export async function expectNoRedirect(
	request: APIRequestContext,
	url: string
): Promise< APIResponse > {
	return expectStatus( request, url, 200 );
}
