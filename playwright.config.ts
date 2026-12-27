import path from 'node:path';
import { defineConfig, devices } from '@playwright/test';

import { ADMIN_STORAGE_STATE } from './tests/e2e/config/roles';

/** As set in `.wp-env.json`. */
const TESTS_PORT = 8889;

// Read by `@wordpress/e2e-test-utils-playwright`.
process.env.WP_ARTIFACTS_PATH ??= path.join( __dirname, 'artifacts' );
process.env.STORAGE_STATE_PATH ??= ADMIN_STORAGE_STATE;

export default defineConfig( {
	reporter: process.env.CI ? [ [ 'github' ] ] : [ [ 'list' ] ],
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 2 : 0,
	timeout: parseInt( process.env.TIMEOUT || '', 10 ) || 100_000,
	reportSlowTests: null,
	outputDir: path.join( process.env.WP_ARTIFACTS_PATH, 'test-results' ),
	snapshotPathTemplate:
		'{testDir}/{testFileDir}/__snapshots__/{arg}-{projectName}{ext}',

	testDir: path.join( __dirname, 'tests', 'e2e' ),

	globalSetup: './tests/e2e/config/global-setup.ts',
	globalTeardown: './tests/e2e/config/global-teardown.ts',

	// The suite shares one site.
	workers: 1,

	use: {
		baseURL: process.env.WP_BASE_URL || `http://localhost:${ TESTS_PORT }`,
		headless: true,
		viewport: {
			width: 960,
			height: 700,
		},
		ignoreHTTPSErrors: true,
		locale: 'en-US',
		contextOptions: {
			reducedMotion: 'reduce',
			strictSelectors: true,
		},
		storageState: ADMIN_STORAGE_STATE,
		actionTimeout: 10_000,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'on-first-retry',
	},

	webServer: {
		command: 'npm run env:start',
		port: TESTS_PORT,
		timeout: 600_000,
		reuseExistingServer: true,
	},

	projects: [
		{
			name: 'auth',
			testMatch: /auth\.setup\.ts$/,
		},
		// Stops the run early when the site itself isn't set up correctly.
		{
			name: 'smoke',
			use: {
				...devices[ 'Desktop Chrome' ],
				storageState: ADMIN_STORAGE_STATE,
			},
			testMatch: /\/smoke\.spec\.ts$/,
			dependencies: [ 'auth' ],
		},
		{
			name: 'chromium',
			use: {
				...devices[ 'Desktop Chrome' ],
				storageState: ADMIN_STORAGE_STATE,
			},
			testMatch: /.*\.spec\.ts$/,
			testIgnore: [ /\/smoke\.spec\.ts$/, /\/specs\/lifecycle\// ],
			dependencies: [ 'smoke' ],
		},
		// These specs deactivate and uninstall the plugin, so they run after all
		// others.
		{
			name: 'lifecycle',
			use: {
				...devices[ 'Desktop Chrome' ],
				storageState: ADMIN_STORAGE_STATE,
			},
			testMatch: /\/specs\/lifecycle\/.*\.spec\.ts$/,
			dependencies: [ 'chromium' ],
		},
	],
} );
