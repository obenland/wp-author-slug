/**
 * Tests for the author slugs that users get.
 */

/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	setUsers,
	openOwnProfile,
	editUser,
	changeDisplayName,
	expectAuthorSlug,
} = require( '../utils' );

/**
 * Fills in and submits the Add User screen.
 *
 * @param {import('@playwright/test').Page} page      Page.
 * @param {string}                          username  Username.
 * @param {string}                          firstName First name.
 * @param {string}                          lastName  Last name.
 */
async function addUser( page, username, firstName, lastName ) {
	await page.goto( '/wp-admin/user-new.php' );
	await page.getByLabel( 'Username (required)' ).fill( username );
	await page
		.getByLabel( 'Email (required)' )
		.fill( `${ username }@example.test` );
	await page.getByLabel( 'First Name' ).fill( firstName );
	await page.getByLabel( 'Last Name' ).fill( lastName );
	// The form can't be sent before WordPress has suggested a password.
	await expect(
		page.getByRole( 'textbox', { name: 'Password' } )
	).not.toHaveValue( '' );
	await page.getByRole( 'button', { name: 'Add User' } ).click();
	await expect( page.getByText( 'New user created.' ) ).toBeVisible();
}

test.describe( 'Author slugs', () => {
	test.afterAll( () => {
		setUsers( {} );
	} );

	test( 'a user added on the Add User screen gets their name, or a numbered one if it’s taken', async ( {
		page,
	} ) => {
		setUsers( { 'secret-first': 'Jane Doe' } );

		await addUser( page, 'secret-second', 'Jane', 'Doe' );

		await expectAuthorSlug( page, 'secret-second', 'jane-doe-2' );
		await expect( page.getByText( 'Post 1' ) ).toHaveCount( 0 );
		await expectAuthorSlug( page, 'secret-first', 'jane-doe' );
		await expect(
			page.getByRole( 'link', { name: 'Post 1' } ).first()
		).toBeVisible();
	} );

	test( 'changing the display name on the profile screen moves the author archive away from the login', async ( {
		page,
		browser,
	} ) => {
		setUsers( { 'secret-login': 'secret-login' } );
		await expectAuthorSlug( page, 'secret-login', 'secret-login' );

		const profile = await openOwnProfile( browser, 'secret-login' );
		await changeDisplayName( profile, 'Jane Doe' );

		await expectAuthorSlug( page, 'secret-login', 'jane-doe' );
		await expect(
			page.getByRole( 'link', { name: 'Post 1' } ).first()
		).toBeVisible();
		const response = await page.goto( '/author/secret-login/' );
		expect( response.status() ).toBe( 404 );
	} );

	test( 'visitors who look for an author by ID don’t learn the login', async ( {
		page,
		context,
	} ) => {
		const ids = setUsers( { 'secret-login': 'Jane Doe' } );
		await context.clearCookies();

		await page.goto( `/?author=${ ids[ 'secret-login' ] }` );

		await expect( page ).toHaveURL( '/author/jane-doe/' );
		await expect(
			page.getByRole( 'link', { name: 'Post 1' } ).first()
		).toBeVisible();
		expect( await page.content() ).not.toContain( 'secret-login' );
	} );

	test( 'names that WordPress can’t use as they are still make a slug, and can be saved', async ( {
		page,
	} ) => {
		setUsers( { 'secret-login': 'Jane Doe' } );
		await page.goto( '/wp-admin/users.php' );
		await editUser( page, 'secret-login' );
		const editUrl = page.url();

		for ( const [ displayName, slug ] of [
			[ 'Иван', 'author-acd41b5f' ],
			[
				'Jane Wilhelmina Alexandra von und zu Hohenlohe-Langenburg',
				'jane-wilhelmina-alexandra-von-und-zu-hohenlohe-lan',
			],
		] ) {
			await page.goto( editUrl );
			await changeDisplayName( page, displayName );
			// WordPress sanitizes the stored slug each time it saves the user.
			await page.goto( editUrl );
			await page.getByRole( 'button', { name: 'Update User' } ).click();
			await expect( page.getByText( 'User updated.' ) ).toBeVisible();

			await expectAuthorSlug( page, 'secret-login', slug );
			await expect(
				page.getByRole( 'link', { name: 'Post 1' } ).first()
			).toBeVisible();
		}
	} );

	test.describe( 'with a transliteration plugin', () => {
		test.beforeEach( async ( { requestUtils } ) => {
			await requestUtils.activatePlugin(
				'wp-author-slug-transliteration'
			);
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await requestUtils.deactivatePlugin(
				'wp-author-slug-transliteration'
			);
		} );

		test( 'a transliteration plugin also changes author slugs', async ( {
			page,
		} ) => {
			setUsers( {} );

			await addUser( page, 'secret-login', 'Иван', '' );

			await expectAuthorSlug( page, 'secret-login', 'ivan' );
		} );
	} );

	test( 'a user created through the REST API gets their name, until a slug is chosen there on purpose', async ( {
		page,
		requestUtils,
	} ) => {
		setUsers( {} );
		const user = await requestUtils.createUser( {
			username: 'secret-login',
			email: 'secret-login@example.test',
			firstName: 'Jane',
			lastName: 'Doe',
			password: 'password',
			roles: [ 'author' ],
		} );
		await expectAuthorSlug( page, 'secret-login', 'jane-doe' );

		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/users/${ user.id }`,
			data: { slug: 'editor-in-chief' },
		} );
		await page.goto( '/wp-admin/users.php' );
		await editUser( page, 'secret-login' );
		await changeDisplayName( page, 'Jane Smith' );

		await expectAuthorSlug( page, 'secret-login', 'editor-in-chief' );
	} );
} );
