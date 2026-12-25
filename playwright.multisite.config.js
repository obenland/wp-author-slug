/**
 * Playwright configuration for the network.
 */

/**
 * External dependencies
 */
const path = require( 'path' );

// The helpers in tests/e2e/utils.js set up data on this site.
process.env.E2E_WP_ENV_CONFIG = '.wp-env.multisite.json';
// Both suites run at the same time on GitHub.
process.env.WP_ARTIFACTS_PATH = path.resolve(
	__dirname,
	'artifacts/multisite'
);
process.env.WP_BASE_URL = process.env.WP_BASE_URL || 'http://localhost:8890';

const config = require( './playwright.config' );

module.exports = {
	...config,
	testDir: path.resolve( __dirname, 'tests/e2e/multisite' ),
	webServer: { ...config.webServer, command: 'npm run start:multisite' },
};
