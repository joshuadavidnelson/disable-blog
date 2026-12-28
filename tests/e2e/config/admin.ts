/**
 * The plugin has no test ids, so these are WordPress core ids and classes, kept
 * here so a core markup change touches one file.
 */

import type { Locator, Page } from '@playwright/test';

export function adminUrl( path: string ): string {
	return `/wp-admin/${ path.replace( /^\//, '' ) }`;
}

export function editPhp( postType = 'post' ): string {
	return adminUrl( `edit.php?post_type=${ postType }` );
}

export function postNewPhp( postType = 'post' ): string {
	return adminUrl( `post-new.php?post_type=${ postType }` );
}

export function postPhp( id: number ): string {
	return adminUrl( `post.php?post=${ id }&action=edit` );
}

export function editTagsPhp( taxonomy: string ): string {
	return adminUrl( `edit-tags.php?taxonomy=${ taxonomy }` );
}

export function termPhp( taxonomy: string, termId: number ): string {
	return adminUrl( `term.php?taxonomy=${ taxonomy }&tag_ID=${ termId }` );
}

export const MENU_POSTS = '#menu-posts';
export const MENU_PAGES = '#menu-pages';
export const MENU_MEDIA = '#menu-media';
export const MENU_COMMENTS = '#menu-comments';
export const MENU_TOOLS = '#menu-tools';
export const MENU_SETTINGS = '#menu-settings';

/**
 * Tools > Available Tools. Scoped to `.wp-submenu`, because the top-level
 * Tools link also points at tools.php and stays when the submenu entry goes.
 */
export const MENU_AVAILABLE_TOOLS = '#menu-tools .wp-submenu a[href="tools.php"]';

/**
 * Suffix match, because core renders some of these links relative and some
 * absolute.
 */
export function menuLink( page: Page, href: string ): Locator {
	return page.locator( `#adminmenu a[href$="${ href }"]` );
}

export const ADMIN_BAR_NEW_CONTENT = '#wp-admin-bar-new-content';
export const ADMIN_BAR_NEW_POST = '#wp-admin-bar-new-post';
export const ADMIN_BAR_NEW_PAGE = '#wp-admin-bar-new-page';
export const ADMIN_BAR_COMMENTS = '#wp-admin-bar-comments';

/** Counts pending comments only. Core puts no bare `count` class on it. */
export const ADMIN_BAR_COMMENTS_LABEL = '#wp-admin-bar-comments .ab-label';

export const DASHBOARD_QUICK_PRESS = '#dashboard_quick_press';
export const DASHBOARD_ACTIVITY = '#dashboard_activity';
export const DASHBOARD_PRIMARY = '#dashboard_primary';
export const DASHBOARD_SITE_HEALTH = '#dashboard_site_health';
export const DASHBOARD_RIGHT_NOW = '#dashboard_right_now';

export function rightNowPostCount( page: Page ): Locator {
	return page.locator( `${ DASHBOARD_RIGHT_NOW } .post-count` );
}

export function rightNowPageCount( page: Page ): Locator {
	return page.locator( `${ DASHBOARD_RIGHT_NOW } .page-count` );
}

export function rightNowCommentCount( page: Page ): Locator {
	return page.locator( `${ DASHBOARD_RIGHT_NOW } .comment-count` );
}

function noticeLocator( page: Page ): Locator {
	return page.locator( '.notice' );
}

export function noticeWith( page: Page, text: string | RegExp ): Locator {
	return noticeLocator( page ).filter( { hasText: text } );
}

export function rowLocator( page: Page, id: number ): Locator {
	return page.locator( `#post-${ id }` );
}

export function userRowLocator( page: Page, userId: number ): Locator {
	return page.locator( `#user-${ userId }` );
}

export function termRowLocator( page: Page, termId: number ): Locator {
	return page.locator( `#tag-${ termId }` );
}

/**
 * Matched by its label, since a row's position changes between WordPress
 * versions.
 */
export function formTableRow( page: Page, labelFor: string ): Locator {
	return page.locator( 'tr', { has: page.locator( `label[for="${ labelFor }"]` ) } );
}
