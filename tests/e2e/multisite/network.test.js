/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	php,
	setUsers,
	editUser,
	changeDisplayName,
	expectAuthorSlug,
	changePluginStatus,
} = require( '../utils' );

/**
 * Returns the author slug of a user who isn't on any site, so there is no link to look at.
 *
 * @param {string} username Username.
 * @return {string} Author slug.
 */
function getAuthorSlug( username ) {
	return php( `
		echo get_user_by( 'login', '${ username }' )->user_nicename;
	` );
}

test.describe( 'Network Admin', () => {
	test.beforeEach( () => {
		setUsers( { 'secret-login': 'Jane Doe', 'secret-loner': 'John Doe' } );
		php( `
			remove_user_from_blog( get_user_by( 'login', 'secret-loner' )->ID, 1 );
		` );
	} );

	test.afterEach( () => {
		php( `
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			activate_plugin( 'wp-author-slug/wp-author-slug.php', '', true );
		` );
		setUsers( {} );
	} );

	test( 'deactivating restores the author slugs of the whole network, and activating replaces them', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/network/plugins.php' );
		await changePluginStatus( page, 'Network Deactivate' );

		await expectAuthorSlug( page, 'secret-login', 'secret-login' );
		expect( getAuthorSlug( 'secret-loner' ) ).toBe( 'secret-loner' );

		await page.goto( '/wp-admin/network/plugins.php' );
		await changePluginStatus( page, 'Network Activate' );

		await expectAuthorSlug( page, 'secret-login', 'jane-doe' );
		expect( getAuthorSlug( 'secret-loner' ) ).toBe( 'john-doe' );
	} );

	test( 'the author slug follows a display name that is changed in the network’s user list', async ( {
		page,
	} ) => {
		await page.goto( '/wp-admin/network/users.php' );
		await editUser( page, 'secret-login' );
		await changeDisplayName( page, 'Jane Smith' );

		await expectAuthorSlug( page, 'secret-login', 'jane-smith' );
		await expect(
			page.getByRole( 'link', { name: 'Post 1' } ).first()
		).toBeVisible();
	} );
} );
