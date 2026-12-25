/**
 * Tests for the plugin on a network.
 */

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

test.describe( 'Network Admin', () => {
	test.afterAll( () => {
		php( `
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			activate_plugin( 'wp-author-slug/wp-author-slug.php', '', true );
		` );
		setUsers( {} );
	} );

	test( 'deactivating restores the author slugs of the whole network, and activating replaces them', async ( {
		page,
	} ) => {
		setUsers( { 'secret-login': 'Jane Doe', 'secret-loner': 'John Doe' } );
		php( `
			remove_user_from_blog( get_user_by( 'login', 'secret-loner' )->ID, 1 );
		` );

		await page.goto( '/wp-admin/network/plugins.php' );
		await changePluginStatus( page, 'Network Deactivate' );

		await expectAuthorSlug( page, 'secret-login', 'secret-login' );
		// This user isn't on any site, so there is no link to follow.
		expect(
			php( `
				echo get_user_by( 'login', 'secret-loner' )->user_nicename;
			` )
		).toBe( 'secret-loner' );

		await page.goto( '/wp-admin/network/plugins.php' );
		await changePluginStatus( page, 'Network Activate' );

		await expectAuthorSlug( page, 'secret-login', 'jane-doe' );
		expect(
			php( `
				echo get_user_by( 'login', 'secret-loner' )->user_nicename;
			` )
		).toBe( 'john-doe' );
	} );

	test( 'the author slug follows a display name that is changed in the network’s user list', async ( {
		page,
	} ) => {
		setUsers( { 'secret-login': 'Jane Doe' } );

		await page.goto( '/wp-admin/network/users.php' );
		await editUser( page, 'secret-login' );
		await changeDisplayName( page, 'Jane Smith' );

		await expectAuthorSlug( page, 'secret-login', 'jane-smith' );
		await expect(
			page.getByRole( 'link', { name: 'Post 1' } ).first()
		).toBeVisible();
	} );
} );
