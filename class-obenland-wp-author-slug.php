<?php
/**
 * Obenland_Wp_Author_Slug file.
 *
 * @package wp-author-slug
 */

/**
 * Class Obenland_Wp_Author_Slug.
 */
class Obenland_Wp_Author_Slug {

	/**
	 * Class instance.
	 *
	 * @since   4 - 08.11.2022
	 * @access  public
	 * @static
	 *
	 * @var Obenland_Wp_Author_Slug
	 */
	public static $instance;

	/**
	 * Stand-in for nicenames WordPress would reject as empty.
	 *
	 * Never stored: wp_pre_insert_user_data() replaces it before the user is saved.
	 *
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @var string
	 */
	const PLACEHOLDER = 'wp-author-slug';

	/**
	 * The plugin's name, as used on the Plugins screen.
	 *
	 * @author Konstantin Obenland
	 * @since  1.0 - 23.03.2011
	 * @access protected
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * The donate link for the plugin.
	 *
	 * @author Konstantin Obenland
	 * @since  1.0 - 23.03.2011
	 * @access protected
	 *
	 * @var string
	 */
	protected $donate_link = 'https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=XVPLJZ3VH4GCN';

	/**
	 * Last number added to each slug while updating all users, so the search for a free one doesn't start over.
	 *
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @var int[]
	 */
	protected $suffixes = array();

	/**
	 * Constructor.
	 *
	 * @author Konstantin Obenland
	 * @since  1.1 - 03.04.2011
	 * @access public
	 */
	public function __construct() {
		$this->plugin_name = plugin_basename( __DIR__ . '/wp-author-slug.php' );

		add_action( 'plugins_loaded', array( $this, 'parent_plugins_loaded' ) );
		add_filter( 'pre_user_nicename', array( $this, 'pre_user_nicename' ) );
		add_filter( 'wp_pre_insert_user_data', array( $this, 'wp_pre_insert_user_data' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	/**
	 * Singleton.
	 *
	 * @return Obenland_Wp_Author_Slug
	 */
	public static function get_instance() {
		if ( ! static::$instance ) {
			static::$instance = new static();
		}

		return static::$instance;
	}

	/**
	 * Hooks in the donate link.
	 *
	 * @author Konstantin Obenland
	 * @since  2.0.0 - 12.04.2012
	 * @access public
	 */
	public function parent_plugins_loaded() {
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Adds a Donate link to our plugin row.
	 *
	 * @author Konstantin Obenland
	 * @since  1.0 - 23.03.2011
	 * @access public
	 *
	 * @param  array  $plugin_meta Existing plugin meta.
	 * @param  string $plugin_file Plugin slug.
	 * @return array
	 */
	public function plugin_row_meta( $plugin_meta, $plugin_file ) {
		if ( $this->plugin_name === $plugin_file ) {
			$label         = __( 'Donate', 'wp-author-slug' );
			$plugin_meta[] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer" title="%2$s">%3$s</a>',
				esc_url( $this->donate_link ),
				esc_attr( $label ),
				esc_html( $label )
			);
		}

		return $plugin_meta;
	}

	/**
	 * Keeps WordPress from rejecting a user over an empty nicename.
	 *
	 * Nicenames in non-Latin scripts are empty once WordPress has sanitized them.
	 *
	 * @author Konstantin Obenland
	 * @since  1.0 - 19.02.2011
	 * @access public
	 *
	 * @param string $name The sanitized nicename.
	 * @return string The nicename, or a stand-in if it is empty.
	 */
	public function pre_user_nicename( $name ) {
		return empty( $name ) ? self::PLACEHOLDER : $name;
	}

	/**
	 * Bases the user's nicename on their display name.
	 *
	 * Runs every time a user is created or updated. Nicenames that were chosen on purpose are kept.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param array    $data    Values for the users table.
	 * @param bool     $update  Whether the user is being updated rather than created.
	 * @param int|null $user_id ID of the user being updated, or null for new users.
	 * @return array Values for the users table.
	 */
	public function wp_pre_insert_user_data( $data, $update, $user_id ) {
		$user = $update ? get_userdata( $user_id ) : (object) $data;

		if ( $this->is_replaceable( $data['user_nicename'], $data['display_name'], $user, $update ) ) {
			$data['user_nicename'] = $this->get_unique_slug( $this->get_slug( $data['display_name'] ), (int) $user_id, $this->get_login_slug( $user->user_login ) );
		}

		return $data;
	}

	/**
	 * Checks whether a nicename should be replaced with the slug for the display name.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string           $nicename     The nicename WordPress is about to save.
	 * @param string           $display_name The display name WordPress is about to save.
	 * @param WP_User|stdClass $user         The user as currently stored, or the data of a new user.
	 * @param bool             $update       Whether the user exists already.
	 * @return bool Whether the nicename should be replaced.
	 */
	protected function is_replaceable( $nicename, $display_name, $user, $update ) {
		$slug       = $this->get_slug( $display_name );
		$login_slug = $this->get_login_slug( $user->user_login );

		// After a rename, a number at the end can also be what's left of the old display name.
		$is_current = $this->is_based_on( $nicename, $slug ) && ( $user->display_name === $display_name || $this->get_slug( $user->display_name ) === $slug );

		if ( $nicename === $slug || ( $slug === $login_slug && $is_current ) ) {
			return false;
		}

		if ( $this->is_based_on( $nicename, $login_slug ) || $this->is_based_on( $nicename, self::PLACEHOLDER ) ) {
			return true;
		}

		if ( ! $update || $is_current ) {
			return false;
		}

		// WordPress sanitized the stored nicename again, which leaves only fragments of the percent-encoded ones of earlier versions.
		$old_nicename = $this->sanitize_nicename( $user->user_nicename );
		$is_automatic = $this->is_unusable( $user->user_nicename ) || $this->is_generated( $old_nicename, $user->display_name );

		return $is_automatic && $this->is_based_on( $nicename, $old_nicename );
	}

	/**
	 * Sanitizes a nicename the way WordPress does each time it saves the user.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string $nicename The nicename.
	 * @return string The sanitized nicename.
	 */
	protected function sanitize_nicename( $nicename ) {
		return sanitize_title( sanitize_user( $nicename, true ) );
	}

	/**
	 * Returns the slug for a display name.
	 *
	 * Limited to characters and a length that WordPress accepts each time it saves the user.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param string $display_name The user's display name.
	 * @return string The slug.
	 */
	public function get_slug( $display_name ) {
		$slug = $this->sanitize_nicename( sanitize_title( $display_name ) );
		$slug = trim( substr( $slug, 0, 50 ), '-' );

		// Names without any Latin characters.
		if ( empty( $slug ) ) {
			$slug = $this->get_fallback_slug( $display_name );
		}

		return $slug;
	}

	/**
	 * Returns the slug for a display name without any Latin characters.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string $display_name The user's display name.
	 * @return string The slug.
	 */
	protected function get_fallback_slug( $display_name ) {
		return 'author-' . substr( md5( $display_name ), 0, 8 );
	}

	/**
	 * Returns the slug WordPress creates from a login name.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param string $user_login The user's login name.
	 * @return string The slug.
	 */
	public function get_login_slug( $user_login ) {
		return sanitize_title( mb_substr( $user_login, 0, 50 ) );
	}

	/**
	 * Checks whether a nicename is a slug, or that slug with a number added to make it unique.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param string $nicename The nicename to check.
	 * @param string $slug     The slug it may be based on.
	 * @return bool Whether the nicename is based on the slug.
	 */
	public function is_based_on( $nicename, $slug ) {
		if ( $nicename === $slug ) {
			return true;
		}

		return preg_match( '/-([1-9]\d*)$/', $nicename, $matches ) && $this->add_suffix( $slug, $matches[1] ) === $nicename;
	}

	/**
	 * Checks whether a nicename was created from a display name.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string $nicename     The nicename to check.
	 * @param string $display_name The display name.
	 * @return bool Whether the nicename was created from the display name.
	 */
	protected function is_generated( $nicename, $display_name ) {
		// The fallback may predate a plugin that transliterates slugs.
		return $this->is_based_on( $nicename, $this->get_slug( $display_name ) ) || $this->is_based_on( $nicename, $this->get_fallback_slug( $display_name ) );
	}

	/**
	 * Adds a number to a slug, shortening the slug if needed.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string     $slug   The slug.
	 * @param int|string $suffix The number to add.
	 * @return string The slug with the number added.
	 */
	protected function add_suffix( $slug, $suffix ) {
		return rtrim( substr( $slug, 0, 49 - strlen( $suffix ) ), '-' ) . "-$suffix";
	}

	/**
	 * Returns a slug that no other user has.
	 *
	 * WordPress only checks the nicename it came up with itself.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string $slug       The slug.
	 * @param int    $user_id    ID of the user the slug is for, 0 for new users.
	 * @param string $login_slug Slug of the user's login, which numbers must not lead to.
	 * @param int    $suffix     Optional. The number after which to start looking.
	 * @param array  $taken      Optional. Slugs that are about to be used, as keys.
	 * @return string The unique slug.
	 */
	protected function get_unique_slug( $slug, $user_id, $login_slug, $suffix = 1, $taken = array() ) {
		global $wpdb;

		$unique_slug = $slug;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		while ( ( $unique_slug === $login_slug && $slug !== $login_slug ) || isset( $taken[ $unique_slug ] ) || $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $wpdb->users WHERE user_nicename = %s AND ID != %d LIMIT 1", $unique_slug, $user_id ) ) ) {
			++$suffix;
			$unique_slug = $this->add_suffix( $slug, $suffix );
		}

		return $unique_slug;
	}

	/**
	 * Returns the nicename an existing user should have while the plugin is active.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param stdClass $user Row from the users table.
	 * @return string The nicename, which may not be unique if it's a new one.
	 */
	public function get_display_name_nicename( $user ) {
		if ( '' === $user->display_name ) {
			return $user->user_nicename;
		}

		// What WordPress would make of it if the user was saved.
		$nicename = $this->pre_user_nicename( $this->sanitize_nicename( $user->user_nicename ) );

		if ( $this->is_replaceable( $nicename, $user->display_name, $user, true ) ) {
			return $this->get_slug( $user->display_name );
		}

		return $this->is_unusable( $user->user_nicename ) ? $nicename : $user->user_nicename;
	}

	/**
	 * Returns the nicename an existing user should have without the plugin.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param stdClass $user Row from the users table.
	 * @return string The nicename, which may not be unique if it's a new one.
	 */
	public function get_login_nicename( $user ) {
		$slug = $this->get_login_slug( $user->user_login );

		// WordPress wouldn't accept it, for example for logins like "...".
		if ( empty( $slug ) || strlen( $slug ) > 50 ) {
			return $user->user_nicename;
		}

		$is_automatic = $this->is_unusable( $user->user_nicename ) || $this->is_generated( $user->user_nicename, $user->display_name );

		return $is_automatic ? $slug : $user->user_nicename;
	}

	/**
	 * Checks whether a nicename is percent-encoded.
	 *
	 * Earlier versions stored those, but WordPress can't save them again.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string $nicename The nicename.
	 * @return bool Whether the nicename is unusable.
	 */
	protected function is_unusable( $nicename ) {
		return false !== strpos( $nicename, '%' );
	}

	/**
	 * Updates the nicenames of all users, in batches.
	 *
	 * Users that already have the right nicename are skipped, so if this gets interrupted, running it again updates
	 * the rest.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @param callable $get_nicename Receives a row from the users table and returns the nicename the user should have.
	 */
	public function update_nicenames( $get_nicename ) {
		global $wpdb;

		$last_id        = 0;
		$this->suffixes = array();

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$users = $wpdb->get_results( $wpdb->prepare( "SELECT ID, user_login, user_nicename, display_name FROM $wpdb->users WHERE ID > %d ORDER BY ID LIMIT 500", $last_id ) );
			$slugs = array();

			if ( $wpdb->last_error ) {
				$this->stop_updating();
			}

			foreach ( $users as $user ) {
				$last_id = (int) $user->ID;
				$slug    = call_user_func( $get_nicename, $user );

				if ( $slug !== $user->user_nicename ) {
					$slugs[ $last_id ] = $slug;
				}
			}

			if ( $slugs ) {
				$this->save_nicenames( $slugs );
			}
		} while ( $users );
	}

	/**
	 * Saves the nicenames of several users at once.
	 *
	 * Does the parts of wp_update_user() that matter for nicenames, in a fraction of the time.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 *
	 * @param string[] $slugs Slugs the nicenames should be based on, keyed by user ID.
	 */
	protected function save_nicenames( $slugs ) {
		global $wpdb;

		$user_ids = array_keys( $slugs );
		$id_list  = implode( ',', $user_ids );
		$updates  = array();
		$cases    = '';

		// Leaves out the users in this batch, since they are about to give up their nicename.
		$taken = $wpdb->get_col( $wpdb->prepare( "SELECT user_nicename FROM $wpdb->users WHERE user_nicename IN (" . implode( ',', array_fill( 0, count( $slugs ), '%s' ) ) . ") AND ID NOT IN ($id_list)", array_values( $slugs ) ) ); // phpcs:ignore WordPress.DB

		if ( $wpdb->last_error ) {
			$this->stop_updating();
		}

		// The database ignores case when it compares nicenames.
		$taken = array_fill_keys( array_map( 'strtolower', $taken ), true );

		cache_users( $user_ids );

		foreach ( $slugs as $user_id => $slug ) {
			$user     = get_userdata( $user_id );
			$userdata = $user->to_array();
			$nicename = $slug;

			if ( isset( $taken[ $slug ] ) ) {
				$suffix   = isset( $this->suffixes[ $slug ] ) ? $this->suffixes[ $slug ] : 1;
				$nicename = $this->get_unique_slug( $slug, $user_id, $this->get_login_slug( $user->user_login ), $suffix, $taken );

				$this->suffixes[ $slug ] = (int) substr( strrchr( $nicename, '-' ), 1 );
			}

			foreach ( _get_additional_user_keys( $user ) as $key ) {
				$userdata[ $key ] = get_user_meta( $user_id, $key, true );
			}

			$userdata                  = add_magic_quotes( $userdata );
			$userdata['ID']            = $user_id;
			$userdata['user_nicename'] = $nicename;

			$updates[]          = array( $user_id, $user, $userdata );
			$taken[ $nicename ] = true;
			$cases             .= $wpdb->prepare( ' WHEN %d THEN %s', $user_id, $nicename );
		}

		if ( false === $wpdb->query( "UPDATE $wpdb->users SET user_nicename = CASE ID $cases END WHERE ID IN ($id_list)" ) ) { // phpcs:ignore WordPress.DB
			$this->stop_updating();
		}

		foreach ( $updates as $update ) {
			clean_user_cache( $update[1] );
		}

		// Callbacks are likely to load the user.
		cache_users( $user_ids );

		foreach ( $updates as $update ) {
			/** This action is documented in wp-includes/user.php */
			do_action( 'profile_update', $update[0], $update[1], $update[2] );

			// Frees up memory. WordPress only includes user meta since version 6.2.
			clean_user_cache( $update[1] );
			wp_cache_delete( $update[0], 'user_meta' );
		}
	}

	/**
	 * Ends the request after a database error, before WordPress changes the plugin's status.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access protected
	 */
	protected function stop_updating() {
		wp_die(
			esc_html__( 'WP Author Slug couldn’t update all users because of a database error. Please try again to continue where it stopped.', 'wp-author-slug' ),
			'',
			array( 'back_link' => true )
		);
	}

	/**
	 * Finds pages that share their URL with an author archive.
	 *
	 * @author Konstantin Obenland
	 * @since  7 - 24.12.2026
	 * @access public
	 *
	 * @return array[] Pairs of a `user` and the `page` it conflicts with.
	 */
	public function get_conflicts() {
		global $wp_rewrite;

		if ( ! $wp_rewrite->using_permalinks() ) {
			return array();
		}

		// Uses a real link, since plugins that remove the author base may only filter the link.
		$path = str_replace( home_url( '/' ), '', get_author_posts_url( get_current_user_id(), self::PLACEHOLDER ) );
		$path = trim( substr( $path, strlen( $wp_rewrite->root ) ), '/' );

		if ( ! preg_match( '#^(.*/)?' . self::PLACEHOLDER . '$#', $path, $matches ) ) {
			return array();
		}

		$parent_id = 0;

		if ( ! empty( $matches[1] ) ) {
			$parent = get_page_by_path( $matches[1] );

			if ( ! $parent ) {
				return array();
			}

			$parent_id = $parent->ID;
		}

		$pages = get_pages(
			array(
				'parent'       => $parent_id,
				'hierarchical' => false,
				'post_status'  => array( 'publish', 'private' ),
			)
		);

		if ( ! $pages ) {
			return array();
		}

		$pages     = array_column( $pages, null, 'post_name' );
		$conflicts = array();
		$users     = get_users(
			array(
				'nicename__in' => array_map( 'strval', array_keys( $pages ) ),
				'fields'       => array( 'ID', 'display_name', 'user_nicename' ),
			)
		);

		foreach ( $users as $user ) {
			$conflicts[] = array(
				'user' => $user,
				'page' => $pages[ $user->user_nicename ],
			);
		}

		return $conflicts;
	}

	/**
	 * Displays admin notices for slug conflicts.
	 *
	 * @author Konstantin Obenland
	 * @since  5 - 09.09.2025
	 * @access public
	 */
	public function admin_notices() {
		// Only show to users who can manage users, and where they can act on it.
		if ( ! current_user_can( 'edit_users' ) || ! in_array( get_current_screen()->id, array( 'dashboard', 'plugins', 'users', 'edit-page' ), true ) ) {
			return;
		}

		$conflicts = $this->get_conflicts();

		if ( empty( $conflicts ) ) {
			return;
		}

		echo '<div class="notice notice-error">';
		echo '<p><strong>' . esc_html__( 'WP Author Slug: Conflicts Detected', 'wp-author-slug' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'The following pages have the same URL as an author archive. Visitors may see the archive instead of the page:', 'wp-author-slug' ) . '</p>';
		echo '<ul>';

		foreach ( $conflicts as $conflict ) {
			printf(
				/* translators: 1: User name, 2: User slug, 3: Page edit link, 4: Page title */
				'<li>' . wp_kses_post( __( 'User "%1$s" (slug: <code>%2$s</code>) conflicts with page: <a href="%3$s">%4$s</a>.', 'wp-author-slug' ) ) . '</li>',
				esc_html( $conflict['user']->display_name ),
				esc_html( $conflict['user']->user_nicename ),
				esc_url( get_edit_post_link( $conflict['page']->ID ) ),
				esc_html( $conflict['page']->post_title )
			);
		}

		echo '</ul>';
		echo '<p>' . esc_html__( 'Please change the slug of the page or the display name of the user. This notice goes away once they no longer conflict.', 'wp-author-slug' ) . '</p>';
		echo '</div>';
	}
}
