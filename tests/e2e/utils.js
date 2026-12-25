/**
 * Helpers for the Playwright tests.
 */

/**
 * External dependencies
 */
const { execFileSync } = require( 'node:child_process' );

/**
 * WordPress dependencies
 */
const { expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Password of the users that setUsers() creates.
 *
 * @type {string}
 */
const PASSWORD = 'Correct-Horse-Battery-Staple-1';

/**
 * Runs PHP on the test site.
 *
 * @param {string} code PHP code.
 * @return {string} Its output.
 */
function php( code ) {
	return execFileSync(
		'wp-env',
		[
			'run',
			'cli',
			`--config=${ process.env.E2E_WP_ENV_CONFIG || '.wp-env.json' }`,
			...[ 'wp', 'eval', code.replace( /\s+/g, ' ' ) ],
		],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'inherit' ] }
	).trim();
}

/**
 * Replaces all users other than the admin, and what they wrote.
 *
 * @param {Object} users Display names by username. Each user gets a post titled "Post 1", "Post 2", and so on.
 */
function setUsers( users ) {
	php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		foreach ( get_users( array( 'blog_id' => 0, 'login__not_in' => array( 'admin' ) ) ) as $user ) {
			foreach ( get_posts( array( 'author' => $user->ID, 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) {
				wp_delete_post( $post->ID, true );
			}
			is_multisite() ? wpmu_delete_user( $user->ID ) : wp_delete_user( $user->ID );
		}
		$number = 0;
		foreach ( json_decode( '${ JSON.stringify( users ) }', true ) as $login => $display_name ) {
			$id = wp_insert_user( array(
				'user_login'   => $login,
				'user_email'   => $login . '@example.test',
				'user_pass'    => '${ PASSWORD }',
				'display_name' => $display_name,
				'role'         => 'author',
			) );
			wp_insert_post( array(
				'post_author' => $id,
				'post_title'  => 'Post ' . ++$number,
				'post_status' => 'publish',
			) );
		}
	` );
}

/**
 * Submits the login form in a new browser session.
 *
 * @param {import('@playwright/test').Browser} browser  Browser.
 * @param {string}                             username Username.
 * @return {Promise<import('@playwright/test').Page>} The user's profile screen.
 */
async function openOwnProfile( browser, username ) {
	const context = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	const page = await context.newPage();

	await page.goto( '/wp-login.php?redirect_to=/wp-admin/profile.php' );
	// WordPress moves the focus after a delay, which could redirect what gets filled in.
	await expect(
		page.getByLabel( 'Username or Email Address' )
	).toBeFocused();
	await page.getByLabel( 'Username or Email Address' ).fill( username );
	await page.getByLabel( 'Password', { exact: true } ).fill( PASSWORD );
	await page.getByRole( 'button', { name: 'Log In' } ).click();
	await page.waitForURL( /\/profile\.php/ );

	return page;
}

/**
 * Finds a user's row on a Users screen.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          username Username.
 * @return {import('@playwright/test').Locator} Row.
 */
function getRow( page, username ) {
	return page
		.getByRole( 'row' )
		.filter( { has: page.getByText( username, { exact: true } ) } );
}

/**
 * Follows the link to a user's edit screen.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          username Username.
 */
async function editUser( page, username ) {
	await getRow( page, username )
		.getByRole( 'link', { name: username, exact: true } )
		.click();
	// Waits until the page has loaded, because its script updates the list of names to choose from.
	await page.waitForURL( /\/user-edit\.php/ );
}

/**
 * Chooses a new display name on a profile screen, which only offers names from the fields above it, and saves.
 *
 * @param {import('@playwright/test').Page} page        Page with a profile screen.
 * @param {string}                          displayName Display name.
 */
async function changeDisplayName( page, displayName ) {
	await page.getByLabel( 'Nickname (required)' ).fill( displayName );
	await page.getByLabel( 'Nickname (required)' ).blur();
	await page
		.getByLabel( 'Display name publicly as' )
		.selectOption( displayName );
	await page
		.getByRole( 'button', { name: /^Update (Profile|User)$/ } )
		.click();
	await expect(
		page.getByText( /^(Profile|User) updated\.$/ )
	).toBeVisible();
}

/**
 * Follows the link to a user's author archive on the Users screen, and expects a certain address.
 *
 * @param {import('@playwright/test').Page} page     Page.
 * @param {string}                          username Username.
 * @param {string}                          slug     Expected author slug.
 */
async function expectAuthorSlug( page, username, slug ) {
	await page.goto( `/wp-admin/users.php?s=${ username }` );
	await getRow( page, username ).hover();
	await getRow( page, username )
		.getByRole( 'link', { name: /^View posts by / } )
		.click();
	// The main site of a network has /blog in front.
	await expect( page ).toHaveURL( new RegExp( `/author/${ slug }/$` ) );
}

/**
 * Clicks a link on the Plugins screen that changes the status of WP Author Slug.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          action Name of the link, without the plugin's name.
 */
async function changePluginStatus( page, action ) {
	await page
		.getByRole( 'link', {
			name: `${ action } WP Author Slug`,
			exact: true,
		} )
		.click();
	await expect( page.getByText( /^Plugin (de)?activated\.$/ ) ).toBeVisible();
}

module.exports = {
	php,
	setUsers,
	openOwnProfile,
	getRow,
	editUser,
	changeDisplayName,
	expectAuthorSlug,
	changePluginStatus,
};
