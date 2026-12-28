import path from 'node:path';

/** Git-ignored, because it holds live session cookies. */
export const AUTH_DIR = path.join( __dirname, '..', '..', '..', 'playwright', '.auth' );

export const ROLES = [ 'administrator', 'editor', 'author', 'subscriber' ] as const;

export type Role = ( typeof ROLES )[ number ];

/** `auth.setup.ts` finds these users by their `dwpb_` prefix. */
export const ROLE_USERS: Record<
	Exclude< Role, 'administrator' >,
	{ username: string; password: string; email: string; roles: string[] }
> = {
	editor: {
		username: 'dwpb_editor',
		password: 'dwpb-editor-password',
		email: 'dwpb_editor@example.com',
		roles: [ 'editor' ],
	},
	author: {
		username: 'dwpb_author',
		password: 'dwpb-author-password',
		email: 'dwpb_author@example.com',
		roles: [ 'author' ],
	},
	subscriber: {
		username: 'dwpb_subscriber',
		password: 'dwpb-subscriber-password',
		email: 'dwpb_subscriber@example.com',
		roles: [ 'subscriber' ],
	},
};

export function storageStatePath( role: Role ): string {
	return path.join( AUTH_DIR, `${ role }.json` );
}

export const ADMIN_STORAGE_STATE = storageStatePath( 'administrator' );

export const PLUGIN_SLUG = 'disable-blog';

export const PLUGIN_FILE = 'disable-blog/disable-blog.php';

/** Runs on every WordPress version the plugin supports. */
export const THEME_SLUG = 'twentytwentytwo';

export const TEST_API = 'dwpb-test/v1';
