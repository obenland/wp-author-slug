/**
 * Playwright configuration for the development site.
 */

/**
 * External dependencies
 */
const path = require( 'path' );

// The base config assumes the port of the PHPUnit site.
process.env.WP_BASE_URL = process.env.WP_BASE_URL || 'http://localhost:8888';

const baseConfig = require( '@wordpress/scripts/config/playwright.config' );

module.exports = {
	...baseConfig,
	retries: 0,
	testDir: path.resolve( __dirname, 'tests/e2e/specs' ),
	use: {
		...baseConfig.use,
		launchOptions: {
			// Avatars must not make a test wait for another server.
			args: [
				'--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE localhost',
			],
		},
	},
};
