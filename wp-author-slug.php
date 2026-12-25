<?php
/**
 * Plugin Name: WP Author Slug
 * Plugin URI:  http://en.wp.obenland.it/wp-author-slug/?utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-author-slug
 * Description: Rewrites the author url to NOT display the username but the display name
 * Version:     6
 * Author:      Konstantin Obenland
 * Author URI:  http://en.wp.obenland.it/?utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-author-slug
 * Text Domain: wp-author-slug
 * Domain Path: /lang
 * License:     GPLv2
 *
 * @package wp-author-slug
 */

if ( ! class_exists( 'Obenland_Wp_Plugins_V5' ) ) {
	require_once 'class-obenland-wp-plugins-v5.php';
}

require_once 'class-obenland-wp-author-slug.php';
Obenland_Wp_Author_Slug::get_instance();

/**
 * Overwrites the users' nicenames with the users' display name.
 *
 * Only runs on activation of plugin.
 */
function wp_author_slug_activation() {
	$users = get_users(
		array(
			'blog_id' => '',
			'fields'  => array( 'ID', 'display_name' ),
		)
	);

	foreach ( $users as $user ) {
		if ( ! empty( $user->display_name ) ) {
			// Saving a user is enough, see Obenland_Wp_Author_Slug::wp_pre_insert_user_data().
			wp_update_user( array( 'ID' => $user->ID ) );
		}
	}
}
register_activation_hook( __FILE__, 'wp_author_slug_activation' );

/**
 * Restores users' nicenames.
 *
 * Only runs on deactivation of plugin. Nicenames that were chosen on purpose are kept.
 */
function wp_author_slug_deactivation() {
	$plugin = Obenland_Wp_Author_Slug::get_instance();
	$users  = get_users(
		array(
			'blog_id' => '',
			'fields'  => array( 'ID', 'user_login', 'user_nicename', 'display_name' ),
		)
	);

	remove_filter( 'wp_pre_insert_user_data', array( $plugin, 'wp_pre_insert_user_data' ) );

	foreach ( $users as $user ) {
		// Earlier versions stored nicenames that WordPress can't save again.
		$is_unusable = sanitize_user( $user->user_nicename, true ) !== $user->user_nicename;
		$login_slug  = $plugin->get_login_slug( $user->user_login );

		// Logins like "..." don't have a slug to go back to.
		if ( $login_slug && ( $is_unusable || $plugin->is_based_on( $user->user_nicename, $plugin->get_slug( $user->display_name ) ) ) ) {
			wp_update_user(
				array(
					'ID'            => $user->ID,
					'user_nicename' => $login_slug,
				)
			);
		}
	}

	// Earlier versions stored conflicts.
	delete_option( 'wp_author_slug_conflicts' );
}
register_deactivation_hook( __FILE__, 'wp_author_slug_deactivation' );
