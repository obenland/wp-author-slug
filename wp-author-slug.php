<?php
/**
 * Plugin Name: WP Author Slug
 * Plugin URI:  http://en.wp.obenland.it/wp-author-slug/?utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-author-slug
 * Description: Rewrites the author url to NOT display the username but the display name
 * Version:     7
 * Author:      Konstantin Obenland
 * Author URI:  http://en.wp.obenland.it/?utm_source=wordpress&utm_medium=plugin&utm_campaign=wp-author-slug
 * Text Domain: wp-author-slug
 * Domain Path: /lang
 * License:     GPLv2
 * Requires at least: 4.9
 * Requires PHP: 7.4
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
	$plugin = Obenland_Wp_Author_Slug::get_instance();

	$plugin->update_nicenames( array( $plugin, 'get_display_name_nicename' ) );
}
register_activation_hook( __FILE__, 'wp_author_slug_activation' );

/**
 * Restores users' nicenames.
 *
 * Only runs on deactivation of plugin. Nicenames that were chosen on purpose are kept.
 */
function wp_author_slug_deactivation() {
	$plugin = Obenland_Wp_Author_Slug::get_instance();

	remove_filter( 'wp_pre_insert_user_data', array( $plugin, 'wp_pre_insert_user_data' ) );
	$plugin->update_nicenames( array( $plugin, 'get_login_nicename' ) );

	// Earlier versions stored conflicts.
	delete_option( 'wp_author_slug_conflicts' );
}
register_deactivation_hook( __FILE__, 'wp_author_slug_deactivation' );
