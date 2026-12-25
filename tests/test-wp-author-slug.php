<?php
/**
 * WP Author Slug tests.
 *
 * @package wp-author-slug
 */

/**
 * Tests for Obenland_Wp_Author_Slug + the activation/deactivation helpers.
 */
class Test_WP_Author_Slug extends WP_UnitTestCase {

	/**
	 * Writes a nicename to the database, as if it was saved without the plugin or by an earlier version of it.
	 *
	 * @param int    $user_id  User ID.
	 * @param string $nicename The nicename.
	 */
	private function set_nicename( int $user_id, string $nicename ): void {
		global $wpdb;

		$wpdb->update( $wpdb->users, array( 'user_nicename' => $nicename ), array( 'ID' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_user_cache( $user_id );
	}

	/**
	 * Returns the admin notice as seen on a screen.
	 *
	 * @param string $screen_id Optional. The screen's ID.
	 * @return string The notice's markup.
	 */
	private function get_notice( string $screen_id = 'plugins' ): string {
		set_current_screen( $screen_id );

		return get_echo( array( Obenland_Wp_Author_Slug::get_instance(), 'admin_notices' ) );
	}

	/**
	 * Tests that new users get a slug from their display name, and that it survives later updates.
	 *
	 * @dataProvider data_display_names
	 *
	 * @param string $display_name Display name.
	 * @param string $slug         Expected slug.
	 */
	public function test_new_user_slug_comes_from_display_name( string $display_name, string $slug ): void {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'secret-login',
				'display_name' => $display_name,
			)
		);

		$this->assertIsInt( $user_id );
		$this->assertSame( $slug, get_userdata( $user_id )->user_nicename );

		$updated = wp_update_user(
			array(
				'ID'         => $user_id,
				'user_email' => 'new@example.org',
			)
		);

		$this->assertSame( $user_id, $updated );
		$this->assertSame( $slug, get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Display names and their slugs.
	 *
	 * @return array[]
	 */
	public function data_display_names(): array {
		return array(
			'accents and symbols' => array( 'Über Café  &  More!', 'uber-cafe-more' ),
			'partly Latin'        => array( 'Иван Smith', 'smith' ),
			'no Latin characters' => array( 'Иван', 'author-' . substr( md5( 'Иван' ), 0, 8 ) ),
			'over 50 characters'  => array( str_repeat( 'long name ', 6 ), 'long-name-long-name-long-name-long-name-long-name' ),
		);
	}

	/**
	 * Tests that a login that looks like a numbered version of the display name slug is not kept or generated.
	 */
	public function test_replaces_login_that_is_display_name_and_number(): void {
		$first  = self::factory()->user->create(
			array(
				'user_login'   => 'jane-1985',
				'display_name' => 'Jane',
			)
		);
		$second = self::factory()->user->create(
			array(
				'user_login'   => 'jane-2',
				'display_name' => 'Jane',
			)
		);

		$this->assertSame( 'jane', get_userdata( $first )->user_nicename );
		$this->assertSame( 'jane-3', get_userdata( $second )->user_nicename );
	}

	/**
	 * Tests that the slug follows the display name, however the user is updated.
	 */
	public function test_slug_follows_display_name(): void {
		$user_id = self::factory()->user->create( array( 'user_login' => 'jane' ) );
		$this->assertSame( 'jane', get_userdata( $user_id )->user_nicename );

		foreach ( array(
			'Jane Doe'   => 'jane-doe',
			'Jane Smith' => 'jane-smith',
		) as $display_name => $slug ) {
			wp_update_user(
				array(
					'ID'           => $user_id,
					'display_name' => $display_name,
				)
			);

			$this->assertSame( $slug, get_userdata( $user_id )->user_nicename );
		}
	}

	/**
	 * Tests that removing a number from the display name removes it from the slug.
	 *
	 * @dataProvider data_logins
	 *
	 * @param string $user_login Login name.
	 */
	public function test_slug_follows_display_name_that_loses_its_number( string $user_login ): void {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => $user_login,
				'display_name' => 'WordCamp 2025',
			)
		);
		$this->assertSame( 'wordcamp-2025', get_userdata( $user_id )->user_nicename );

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => 'WordCamp',
			)
		);

		$this->assertSame( 'wordcamp', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Logins of a user who is renamed to “WordCamp”.
	 *
	 * @return array[]
	 */
	public function data_logins(): array {
		return array(
			'different from the new slug' => array( 'secret-login' ),
			'same as the new slug'        => array( 'wordcamp' ),
		);
	}

	/**
	 * Tests that slugs made without transliteration are replaced once a plugin adds it.
	 */
	public function test_transliteration_replaces_fallback_slug(): void {
		$saved       = self::factory()->user->create( array( 'display_name' => 'Иван' ) );
		$activated   = self::factory()->user->create( array( 'display_name' => 'Ива' ) );
		$deactivated = self::factory()->user->create(
			array(
				'user_login'   => 'anna-login',
				'display_name' => 'Анна',
			)
		);
		$fallback    = get_userdata( $deactivated )->user_nicename;

		$transliterate = static function ( string $title ): string {
			return strtr(
				$title,
				array(
					'И' => 'i',
					'в' => 'v',
					'а' => 'a',
					'н' => 'n',
				)
			);
		};
		add_filter( 'sanitize_title', $transliterate, 9 );

		wp_update_user( array( 'ID' => $saved ) );
		$saved_slug = get_userdata( $saved )->user_nicename;

		wp_author_slug_activation();
		$activated_slug = get_userdata( $activated )->user_nicename;

		$this->set_nicename( $deactivated, $fallback );
		wp_author_slug_deactivation();

		remove_filter( 'sanitize_title', $transliterate, 9 );

		$this->assertSame( 'ivan', $saved_slug );
		$this->assertSame( 'iva', $activated_slug );
		$this->assertSame( 'anna-login', get_userdata( $deactivated )->user_nicename );
	}

	/**
	 * Tests that a nicename that was chosen on purpose is never replaced.
	 */
	public function test_keeps_custom_nicename(): void {
		$user_id = self::factory()->user->create(
			array(
				'display_name'  => 'Jane Doe',
				'user_nicename' => 'custom',
			)
		);

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => 'Jane Smith',
			)
		);
		wp_author_slug_activation();
		wp_author_slug_deactivation();

		$this->assertSame( 'custom', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Tests that users with the same display name get different slugs, and keep them.
	 */
	public function test_slugs_are_unique(): void {
		$first  = self::factory()->user->create( array( 'display_name' => 'Jane Doe' ) );
		$second = self::factory()->user->create( array( 'display_name' => 'Jane Doe' ) );

		wp_update_user( array( 'ID' => $first ) );
		wp_update_user( array( 'ID' => $second ) );

		$this->assertSame( 'jane-doe', get_userdata( $first )->user_nicename );
		$this->assertSame( 'jane-doe-2', get_userdata( $second )->user_nicename );
	}

	/**
	 * Tests that users with a percent-encoded nicename from an earlier version can be updated again.
	 *
	 * @dataProvider data_suffixes
	 *
	 * @param string $suffix What WordPress added to the nicename to make it unique.
	 */
	public function test_repairs_percent_encoded_nicename( string $suffix ): void {
		$user_id = self::factory()->user->create( array( 'display_name' => 'Иван' ) );
		$this->set_nicename( $user_id, sanitize_title( 'Иван' ) . $suffix );

		$updated = wp_update_user(
			array(
				'ID'         => $user_id,
				'user_email' => 'new@example.org',
			)
		);

		$this->assertSame( $user_id, $updated );
		$this->assertSame( 'author-' . substr( md5( 'Иван' ), 0, 8 ), get_userdata( $user_id )->user_nicename );

		$this->set_nicename( $user_id, sanitize_title( 'Иван' ) . $suffix );
		wp_author_slug_activation();

		$this->assertSame( 'author-' . substr( md5( 'Иван' ), 0, 8 ), get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Suffixes of percent-encoded nicenames.
	 *
	 * @return array[]
	 */
	public function data_suffixes(): array {
		return array(
			'only user with the name'   => array( '' ),
			'second user with the name' => array( '-2' ),
		);
	}

	/**
	 * Tests that a partly percent-encoded nicename from an earlier version follows the display name right away.
	 */
	public function test_renaming_replaces_percent_encoded_nicename(): void {
		$user_id = self::factory()->user->create( array( 'display_name' => 'Иван Smith' ) );
		$this->set_nicename( $user_id, sanitize_title( 'Иван Smith' ) );

		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => 'Ivan Petrov',
			)
		);

		$this->assertSame( 'ivan-petrov', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Tests that deactivation leaves the slug alone if there is none for the login.
	 */
	public function test_deactivation_keeps_nicename_if_login_has_no_slug(): void {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => '...',
				'display_name' => 'Jane Doe',
			)
		);

		wp_author_slug_deactivation();

		$this->assertSame( 'jane-doe', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Tests that deactivation restores percent-encoded nicenames, which WordPress can't save by itself.
	 */
	public function test_deactivation_restores_percent_encoded_nicename(): void {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'ivan',
				'display_name' => 'Иван',
			)
		);
		$this->set_nicename( $user_id, sanitize_title( 'Иван' ) );

		wp_author_slug_deactivation();

		$this->assertSame( 'ivan', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Tests that the conflict notice shows only while a page and an author archive share a URL.
	 */
	public function test_conflict_notice_reflects_current_urls(): void {
		global $wp_rewrite;

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$page_id  = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'About Us Page',
				'post_name'  => 'about-us',
			)
		);
		self::factory()->user->create( array( 'display_name' => 'About Us' ) );

		wp_set_current_user( $admin_id );

		// On multisite the `edit_users` cap is restricted to super admins.
		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}

		$this->set_permalink_structure( '/%postname%/' );
		$this->assertSame( '', $this->get_notice(), 'Author archives live under /author/.' );

		$author_base             = $wp_rewrite->author_base;
		$wp_rewrite->author_base = '';
		unset( $wp_rewrite->author_structure );

		$conflict = $this->get_notice();
		wp_update_post(
			array(
				'ID'        => $page_id,
				'post_name' => 'about',
			)
		);
		$resolved = $this->get_notice();

		$wp_rewrite->author_base = $author_base;
		unset( $wp_rewrite->author_structure );

		$this->assertStringContainsString( '<code>about-us</code>', $conflict );
		$this->assertStringContainsString( 'About Us Page', $conflict );
		$this->assertSame( '', $resolved, 'The page has a different slug.' );
	}

	/**
	 * Creates a page and an author archive at /author/about-us/, and logs in an administrator.
	 *
	 * @return int ID of the page.
	 */
	private function create_conflict(): int {
		$this->set_permalink_structure( '/%postname%/' );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		// On multisite the `edit_users` cap is restricted to super admins.
		if ( is_multisite() ) {
			grant_super_admin( $admin_id );
		}

		self::factory()->user->create( array( 'display_name' => 'About Us' ) );

		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'about-us',
				'post_parent' => self::factory()->post->create(
					array(
						'post_type' => 'page',
						'post_name' => 'author',
					)
				),
			)
		);
	}

	/**
	 * Tests that pages below /author/ can conflict, until either URL changes.
	 */
	public function test_conflict_notice_for_pages_below_the_author_base(): void {
		$page_id = $this->create_conflict();
		$this->assertStringContainsString( '<code>about-us</code>', $this->get_notice() );

		$link_with_id = static function ( string $link, int $author_id ): string {
			return home_url( "/author/{$author_id}/" );
		};
		self::factory()->user->create( array( 'display_name' => 'Author' ) ); // The parent page's slug.
		add_filter( 'author_link', $link_with_id, 10, 2 );
		$notice = $this->get_notice();
		remove_filter( 'author_link', $link_with_id );
		$this->assertSame( '', $notice, 'Author links have the ID instead of the slug.' );

		$this->set_permalink_structure( '' );
		$this->assertSame( '', $this->get_notice(), 'Plain permalinks have no slugs.' );

		$this->set_permalink_structure( '/%postname%/' );
		wp_trash_post( $page_id );
		$this->assertSame( '', $this->get_notice(), 'The page is gone.' );
	}

	/**
	 * Tests that the conflict notice only shows to people who can change users, and where they work with them.
	 */
	public function test_conflict_notice_only_shows_to_people_who_can_resolve_it(): void {
		$this->create_conflict();

		$this->assertStringContainsString( '<code>about-us</code>', $this->get_notice( 'users' ) );
		$this->assertSame( '', $this->get_notice( 'options-general' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( '', $this->get_notice( 'edit-page' ) );
	}

	/**
	 * Tests that a database error stops the activation with a message, and that activating again finishes it.
	 *
	 * @dataProvider data_database_errors
	 *
	 * @param string $table         Definition of the damaged table that takes the place of the users table.
	 * @param bool   $after_reading Whether that happens only after the users were read.
	 */
	public function test_database_error_stops_activation( string $table, bool $after_reading ): void {
		global $wpdb;

		$user_id = self::factory()->user->create( array( 'display_name' => 'Jane Doe' ) );
		$login   = get_userdata( $user_id )->user_login;
		$this->set_nicename( $user_id, $login );

		$damage = static function ( string $title = '' ) use ( $wpdb, $table ): string {
			$wpdb->query( "CREATE TEMPORARY TABLE IF NOT EXISTS $wpdb->users $table" ); // phpcs:ignore WordPress.DB
			return $title;
		};

		$suppress = $wpdb->suppress_errors();
		$message  = '';

		if ( $after_reading ) {
			add_filter( 'sanitize_title', $damage );
		} else {
			$damage();
		}

		try {
			wp_author_slug_activation();
		} catch ( WPDieException $exception ) {
			$message = $exception->getMessage();
		}

		remove_filter( 'sanitize_title', $damage );
		$wpdb->query( "DROP TEMPORARY TABLE $wpdb->users" ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $suppress );
		clean_user_cache( $user_id );

		$this->assertStringContainsString( 'couldn’t update all users because of a database error', $message );
		$this->assertSame( $login, get_userdata( $user_id )->user_nicename );

		wp_author_slug_activation();

		$this->assertSame( 'jane-doe', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Users tables that fail in different places.
	 *
	 * @return array[]
	 */
	public function data_database_errors(): array {
		global $wpdb;

		return array(
			'reading users'       => array( '( ID int )', false ),
			'looking for a slug'  => array( '( ID int )', true ),
			'saving the new slug' => array( "( CHECK ( user_nicename = user_login ) ) SELECT * FROM $wpdb->users", false ),
		);
	}

	/**
	 * Tests that `wp_author_slug_activation` rewrites `user_nicename` to a
	 * sanitized version of `display_name` for users with one.
	 */
	public function test_activation_rewrites_user_nicename() {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'someone',
				'display_name' => 'Jane Doe',
			)
		);

		// Users that predate the plugin have their login as nicename.
		$this->set_nicename( $user_id, 'someone' );

		wp_author_slug_activation();

		$user_after = get_userdata( $user_id );
		$this->assertSame( 'jane-doe', $user_after->user_nicename );
	}

	/**
	 * Tests that activation finds free slugs for users that want the same one, even if it's stored with capitals.
	 */
	public function test_activation_gives_unique_slugs(): void {
		$other_id = self::factory()->user->create( array( 'display_name' => 'Someone Else' ) );
		$user_ids = self::factory()->user->create_many( 2, array( 'display_name' => 'Jane Doe' ) );
		$this->set_nicename( $other_id, 'Jane-Doe' );
		$this->set_nicename( $user_ids[0], sanitize_title( get_userdata( $user_ids[0] )->user_login ) );
		$this->set_nicename( $user_ids[1], sanitize_title( get_userdata( $user_ids[1] )->user_login ) );

		wp_author_slug_activation();

		$this->assertSame( 'jane-doe-2', get_userdata( $user_ids[0] )->user_nicename );
		$this->assertSame( 'jane-doe-3', get_userdata( $user_ids[1] )->user_nicename );
	}

	/**
	 * Tests that other plugins hear about every change, with the same data as from wp_update_user().
	 */
	public function test_activation_fires_profile_update_like_core(): void {
		$user_id      = self::factory()->user->create( array( 'display_name' => "Jane O'Doe" ) );
		$old_nicename = sanitize_title( get_userdata( $user_id )->user_login );
		$calls        = array();

		add_action(
			'profile_update',
			static function ( int $user_id, WP_User $old_user, array $userdata ) use ( &$calls ): void {
				ksort( $userdata );
				$calls[] = array( $old_user->user_nicename, get_userdata( $user_id )->user_nicename, $userdata );
			},
			10,
			3
		);

		$this->set_nicename( $user_id, $old_nicename );
		wp_author_slug_activation();

		$this->set_nicename( $user_id, $old_nicename );
		wp_update_user(
			array(
				'ID'            => $user_id,
				'user_nicename' => 'jane-odoe',
			)
		);

		$this->assertCount( 2, $calls );
		$this->assertSame( array( $old_nicename, 'jane-odoe' ), array_slice( $calls[0], 0, 2 ) );
		$this->assertSame( $calls[1], $calls[0] );
	}

	/**
	 * Tests that a slug is free for a user if its current owner gives it up in the same batch.
	 */
	public function test_deactivation_reuses_slugs_that_become_free(): void {
		$jane_id  = self::factory()->user->create(
			array(
				'user_login'   => 'jane-doe',
				'display_name' => 'Al',
			)
		);
		$other_id = self::factory()->user->create(
			array(
				'user_login'   => 'other',
				'display_name' => 'Jane Doe',
			)
		);

		wp_author_slug_deactivation();

		$this->assertSame( 'jane-doe', get_userdata( $jane_id )->user_nicename );
		$this->assertSame( 'other', get_userdata( $other_id )->user_nicename );
	}

	/**
	 * Tests that `wp_author_slug_deactivation` restores `user_nicename` to a
	 * sanitized version of `user_login` for all users.
	 */
	public function test_deactivation_restores_nicename_to_login() {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'janedoe',
				'display_name' => 'Jane Doe',
			)
		);

		update_option( 'wp_author_slug_conflicts', array( 'From version 6' ) );

		// First activate to set the display-name-based nicename.
		wp_author_slug_activation();
		$user_after_activate = get_userdata( $user_id );
		$this->assertSame( 'jane-doe', $user_after_activate->user_nicename );

		// Then deactivate; nicename should fall back to the sanitized login,
		// which differs from the display-name slug so a no-op deactivation
		// would not pass this assertion.
		wp_author_slug_deactivation();

		$user_after_deactivate = get_userdata( $user_id );
		$this->assertSame( 'janedoe', $user_after_deactivate->user_nicename );
		$this->assertFalse( get_option( 'wp_author_slug_conflicts' ) );
	}

	/**
	 * Tests that the login stays the nicename if another plugin saves the user during the deactivation.
	 */
	public function test_deactivation_survives_other_plugins_saving_users(): void {
		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'janedoe',
				'display_name' => 'Jane Doe',
			)
		);

		$save_user = static function ( int $user_id ) use ( &$save_user ): void {
			remove_action( 'profile_update', $save_user );
			wp_update_user( array( 'ID' => $user_id ) );
		};
		add_action( 'profile_update', $save_user );

		wp_author_slug_deactivation();

		$this->assertSame( 'janedoe', get_userdata( $user_id )->user_nicename );
	}

	/**
	 * Tests that `wp_author_slug_activation` skips users whose `display_name`
	 * is empty (the `! empty( $user->display_name )` guard).
	 */
	public function test_activation_skips_users_with_empty_display_name() {
		global $wpdb;

		$user_id = self::factory()->user->create(
			array(
				'user_login'   => 'emptydisplay',
				'display_name' => 'Will Be Erased',
			)
		);

		/*
		 * wp_update_user() falls back to user_login when display_name is empty,
		 * so write the empty value directly to bypass that guard.
		 */
		$wpdb->update( $wpdb->users, array( 'display_name' => '' ), array( 'ID' => $user_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->set_nicename( $user_id, 'emptydisplay' );

		$nicename_before = get_userdata( $user_id )->user_nicename;

		wp_author_slug_activation();

		$nicename_after = get_userdata( $user_id )->user_nicename;
		$this->assertSame( $nicename_before, $nicename_after );
	}

	/**
	 * Reads the protected `plugin_name` from the singleton via reflection so
	 * tests do not have to hard-code the basename WordPress uses to identify
	 * this plugin file (which depends on the test harness's plugin layout).
	 *
	 * @return string The plugin basename WordPress uses for plugin_row_meta.
	 */
	private function get_plugin_name() {
		$instance   = Obenland_Wp_Author_Slug::get_instance();
		$reflection = new ReflectionObject( $instance );
		$property   = $reflection->getProperty( 'plugin_name' );
		$property->setAccessible( true );
		return $property->getValue( $instance );
	}

	/**
	 * Tests that `plugin_row_meta` appends a Donate link when the file matches
	 * this plugin, the rendered URL points at PayPal, and the anchor carries
	 * `rel="noopener noreferrer"` to mitigate reverse-tabnabbing.
	 */
	public function test_plugin_row_meta_appends_donate_link_for_this_plugin() {
		$instance = Obenland_Wp_Author_Slug::get_instance();

		$meta = $instance->plugin_row_meta( array(), $this->get_plugin_name() );

		$this->assertCount( 1, $meta );
		$this->assertStringContainsString( '>Donate</a>', $meta[0] );
		$this->assertStringContainsString( 'paypal.com/cgi-bin/webscr', $meta[0] );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $meta[0] );
	}

	/**
	 * Tests that `plugin_row_meta` returns the existing meta unchanged when the
	 * row belongs to a different plugin.
	 */
	public function test_plugin_row_meta_passes_through_for_other_plugins() {
		$instance = Obenland_Wp_Author_Slug::get_instance();
		$existing = array( 'Existing meta' );

		$this->assertSame(
			$existing,
			$instance->plugin_row_meta( $existing, 'other-plugin/other-plugin.php' )
		);
	}

	/**
	 * Tests that `plugin_row_meta` escapes the donate URL through `esc_url()`
	 * so a compromised `donate_link` cannot inject the `javascript:` protocol
	 * or break out of the `href` attribute.
	 */
	public function test_plugin_row_meta_escapes_donate_url() {
		$instance   = Obenland_Wp_Author_Slug::get_instance();
		$reflection = new ReflectionObject( $instance );
		$property   = $reflection->getProperty( 'donate_link' );
		$property->setAccessible( true );
		$original = $property->getValue( $instance );

		try {
			$property->setValue( $instance, 'javascript:alert(1)" onclick="alert(2)' );

			$meta = $instance->plugin_row_meta( array(), $this->get_plugin_name() );

			$this->assertNotEmpty( $meta );
			/* esc_url() strips disallowed protocols entirely. */
			$this->assertStringNotContainsString( 'javascript:', $meta[0] );
			/* The injected attribute breakout must not survive escaping. */
			$this->assertStringNotContainsString( 'onclick="alert(2)"', $meta[0] );
		} finally {
			$property->setValue( $instance, $original );
		}
	}

	/**
	 * Tests that `plugin_row_meta` escapes the translated `Donate` label so a
	 * tampered translation cannot inject markup into the `title` attribute or
	 * the link text.
	 */
	public function test_plugin_row_meta_escapes_donate_label() {
		$malicious = '"><script>alert(1)</script>';
		$filter    = static function ( $translation, $text, $domain ) use ( $malicious ) {
			if ( 'wp-author-slug' === $domain && 'Donate' === $text ) {
				return $malicious;
			}
			return $translation;
		};
		add_filter( 'gettext', $filter, 10, 3 );

		try {
			$instance = Obenland_Wp_Author_Slug::get_instance();
			$meta     = $instance->plugin_row_meta( array(), $this->get_plugin_name() );

			$this->assertNotEmpty( $meta );
			/* The raw payload must never survive into the rendered markup. */
			$this->assertStringNotContainsString( $malicious, $meta[0] );
			$this->assertStringNotContainsString( '<script>', $meta[0] );
		} finally {
			remove_filter( 'gettext', $filter, 10 );
		}
	}
}
