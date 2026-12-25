/**
 * Tests for the Plugins screen: changing the plugin's status, and its row.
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
	expectAuthorSlug,
	changePluginStatus,
} = require( '../utils' );

test.describe( 'Plugins screen', () => {
	test.afterAll( () => {
		php( `
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->users} WHERE user_login LIKE 'many-%'" );
			delete_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale' );
			wp_cache_flush();
			activate_plugin( 'wp-author-slug/wp-author-slug.php' );
		` );
		setUsers( {} );
	} );

	test( 'deactivating restores the author slugs of all users, activating replaces them, and both keep those chosen on purpose', async ( {
		page,
	} ) => {
		setUsers( { 'secret-login': 'Jane Doe', 'secret-custom': 'John Doe' } );
		// The plugin updates 500 users at a time, so the last ones are in the second batch.
		php( `
			wp_update_user( array(
				'ID'            => get_user_by( 'login', 'secret-custom' )->ID,
				'user_nicename' => 'editor-in-chief',
			) );
			$users = array();
			foreach ( range( 1, 500 ) as $number ) {
				$users[] = "( 'many-$number', 'person-$number', 'Person $number' )";
			}
			$GLOBALS['wpdb']->query( "INSERT INTO {$GLOBALS['wpdb']->users} ( user_login, user_nicename, display_name ) VALUES " . implode( ',', $users ) );
		` );

		await page.goto( '/wp-admin/plugins.php' );
		await changePluginStatus( page, 'Deactivate' );

		await expectAuthorSlug( page, 'secret-login', 'secret-login' );
		await expectAuthorSlug( page, 'many-500', 'many-500' );
		await expectAuthorSlug( page, 'secret-custom', 'editor-in-chief' );

		await page.goto( '/wp-admin/plugins.php' );
		await changePluginStatus( page, 'Activate' );

		await expectAuthorSlug( page, 'secret-login', 'jane-doe' );
		await expectAuthorSlug( page, 'many-500', 'person-500' );
		await expectAuthorSlug( page, 'secret-custom', 'editor-in-chief' );
	} );

	test( 'the plugin has a donate link', async ( { page } ) => {
		await page.goto( '/wp-admin/plugins.php' );

		await expect(
			page
				.getByRole( 'row', { name: 'WP Author Slug' } )
				.getByRole( 'link', { name: 'Donate' } )
		).toHaveAttribute(
			'href',
			'https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=XVPLJZ3VH4GCN'
		);
	} );

	test( 'the user’s language applies to the plugin’s row', async ( {
		page,
	} ) => {
		php( `
			update_user_meta( get_user_by( 'login', 'admin' )->ID, 'locale', 'de_DE' );
		` );

		await page.goto( '/wp-admin/plugins.php' );

		await expect(
			page.getByText( 'Schreibt die Autoren-URL so um' )
		).toBeVisible();
		await expect(
			page
				.getByRole( 'row', { name: 'WP Author Slug' } )
				.getByRole( 'link', { name: 'Spenden' } )
		).toBeVisible();
	} );
} );
