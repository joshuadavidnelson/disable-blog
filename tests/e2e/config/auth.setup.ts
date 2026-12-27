import { test as setup, expect } from '@playwright/test';
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

import { ADMIN_STORAGE_STATE, ROLE_USERS, storageStatePath } from './roles';
import type { Role } from './roles';

interface UserRecord {
	username?: string;
}

/**
 * `RequestUtils.rest()` throws the parsed error body, so the code is on the
 * thrown value.
 */
function isExistingUserError( error: unknown ): boolean {
	return (
		typeof error === 'object' &&
		error !== null &&
		( error as { code?: string } ).code === 'existing_user_login'
	);
}

/**
 * The storage state is refreshed on every run, so its cookies are never stale.
 */
setup( 'create role users and store their authenticated state', async ( {
	baseURL,
} ) => {
	const admin = await RequestUtils.setup( {
		baseURL,
		storageStatePath: ADMIN_STORAGE_STATE,
	} );
	await admin.setupRest();

	// `search` keeps our three logins on the first page no matter how many
	// users a spec has left behind.
	const existingUsers: UserRecord[] = await admin.rest( {
		path: '/wp/v2/users',
		params: { per_page: 100, context: 'edit', search: 'dwpb_' },
	} );
	const existingLogins = new Set(
		existingUsers.map( ( user ) => user.username )
	);

	for ( const [ role, user ] of Object.entries( ROLE_USERS ) ) {
		if ( ! existingLogins.has( user.username ) ) {
			try {
				await admin.createUser( {
					username: user.username,
					email: user.email,
					password: user.password,
					roles: user.roles,
				} );
			} catch ( error ) {
				// The user exists but the listing missed it, so carry on and refresh its
				// storage state.
				if ( ! isExistingUserError( error ) ) {
					throw error;
				}
			}
		}

		const roleUtils = await RequestUtils.setup( {
			baseURL,
			user: { username: user.username, password: user.password },
			storageStatePath: storageStatePath( role as Role ),
		} );

		const storageState = await roleUtils.setupRest();

		// No cookies means the login failed without an error, which would mislead every
		// spec that uses this role.
		expect( storageState.cookies.length ).toBeGreaterThan( 0 );

		await roleUtils.request.dispose();
	}

	await admin.request.dispose();
} );
