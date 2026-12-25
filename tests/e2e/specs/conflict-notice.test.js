/**
 * Tests for the notice about pages with the same address as an author archive.
 */

/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { php, setUsers, editUser, changeDisplayName } = require( '../utils' );

test.describe( 'Conflicts between author archives and pages', () => {
	test.beforeEach( () => {
		setUsers( { 'secret-login': 'About Us' } );
		php( `
			wp_insert_post( array(
				'post_type'   => 'page',
				'post_title'  => 'Our Story',
				'post_name'   => 'about-us',
				'post_status' => 'publish',
				'post_parent' => wp_insert_post( array(
					'post_type'   => 'page',
					'post_title'  => 'Author',
					'post_status' => 'publish',
				) ),
			) );
		` );
	} );

	test.afterEach( () => {
		php( `
			foreach ( array( 'author/about-us', 'author' ) as $path ) {
				wp_delete_post( get_page_by_path( $path )->ID, true );
			}
		` );
		setUsers( {} );
	} );

	test( 'a notice names them until they are resolved', async ( { page } ) => {
		const notice = page.getByText(
			'User "About Us" (slug: about-us) conflicts with page: Our Story.'
		);

		await page.goto( '/author/about-us/' );
		await expect(
			page.getByRole( 'link', { name: 'Post 1' } ).first()
		).toBeVisible();

		await page.goto( '/wp-admin/' );
		await expect( notice ).toBeVisible();
		await expect(
			notice.getByRole( 'link', { name: 'Our Story' } )
		).toHaveAttribute( 'href', /\/post\.php\?post=\d+&action=edit$/ );

		await page.goto( '/wp-admin/users.php' );
		await expect( notice ).toBeVisible();
		await editUser( page, 'secret-login' );
		await changeDisplayName( page, 'Jane Doe' );

		await page.goto( '/wp-admin/users.php' );
		await expect(
			page.getByRole( 'heading', { name: 'Users', exact: true } )
		).toBeVisible();
		await expect( notice ).toHaveCount( 0 );
	} );
} );
