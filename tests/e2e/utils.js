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
 * Container that runs WP-CLI, once it is known.
 *
 * @type {string|undefined}
 */
let container;

/**
 * Runs PHP on the test site.
 *
 * Only looks up the container with wp-env, which takes longer than talking to Docker directly.
 *
 * @param {string} code PHP code.
 * @return {string} Its output.
 */
function php( code ) {
	container ??= execFileSync(
		'wp-env',
		[
			'run',
			'cli',
			`--config=${ process.env.E2E_WP_ENV_CONFIG || '.wp-env.json' }`,
			'hostname',
		],
		{ encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] }
	).trim();

	return execFileSync( 'docker', [ 'exec', container, 'wp', 'eval', code ], {
		encoding: 'utf8',
		stdio: [ 'ignore', 'pipe', 'inherit' ],
	} ).trim();
}

/**
 * Replaces all users other than the admin, and what they wrote.
 *
 * @param {Object} users Display names by username. Each user gets a post titled "Post 1", "Post 2", and so on.
 * @return {Object} User IDs by username.
 */
function setUsers( users ) {
	const ids = php( `
		require_once ABSPATH . 'wp-admin/includes/user.php';
		require_once ABSPATH . 'wp-admin/includes/ms.php';
		foreach ( get_users( array( 'blog_id' => 0, 'login__not_in' => array( 'admin' ) ) ) as $user ) {
			foreach ( get_posts( array( 'author' => $user->ID, 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1 ) ) as $post ) {
				wp_delete_post( $post->ID, true );
			}
			is_multisite() ? wpmu_delete_user( $user->ID ) : wp_delete_user( $user->ID );
		}
		$ids    = array();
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
			$ids[ $login ] = $id;
		}
		echo wp_json_encode( $ids );
	` );

	return JSON.parse( ids );
}

/**
 * Signs in as another user in a new browser session.
 *
 * @param {import('@playwright/test').Browser} browser  Browser.
 * @param {string}                             username Username.
 * @return {Promise<import('@playwright/test').Page>} The user's profile screen.
 */
async function openOwnProfile( browser, username ) {
	const context = await browser.newContext( {
		storageState: { cookies: [], origins: [] },
	} );
	await context.request.post( '/wp-login.php', {
		form: { log: username, pwd: PASSWORD },
		maxRedirects: 0,
	} );
	const page = await context.newPage();
	await page.goto( '/wp-admin/profile.php' );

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
