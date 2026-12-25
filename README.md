# WP Author Slug
Contributors: obenland
Tags: security, slug, author, author archive, url
Donate link: https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=XVPLJZ3VH4GCN
Requires at least: 4.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a layer of security and prevent your login name from being shown in the author archive's URL.

## Description

This plugin replaces the author slug with a sanitized version of the user’s display name, no matter how a user is
created or updated. Author slugs that were chosen on purpose, for example through the REST API or WP-CLI, are kept,
unless they consist of the login name or display name and a number, since WordPress creates such slugs itself.

This plugin will not prevent hackers from finding out your login name but the login name won't be visible
in the author archive's URL, which works towards your friendly URLs with using your display name.


## Installation

1. Download WP Author Slug.
2. Unzip the folder into the `/wp-content/plugins/` directory.
3. Activate the plugin through the 'Plugins' menu in WordPress.


## Frequently Asked Questions

### Why does the author slug still show the login name?
The display name of a user is their login name until they get a first name, last name, or a different display name. As
long as both are the same, the slug is too. It changes as soon as the user’s display name does.

### Can I use this on a site with many users?
Yes. Activating and deactivating the plugin updates all users at once, which took about 15 seconds for 100,000 users in
our tests. If your server stops it before it’s done, activate or deactivate the plugin again to update the remaining
author slugs.

### What happens to display names that aren’t in Latin script?
WordPress only accepts Latin letters, numbers, and a few symbols in author slugs. Other characters are left out, and if
nothing remains, the slug becomes “author-” and a short code, like “author-acd41b5f”. Plugins that transliterate slugs
are supported: with one of those active, author slugs are transliterated as well.


## Changelog

### 8
* Fixed the Donate link on the Plugins screen not being translated.

### 7
* New users now get an author slug from their display name, also when they’re created on the Add User screen, through the REST API, or by other plugins.
* Author slugs now follow every change to a display name, not only those made on the profile screen.
* Fixed long display names and names in non-Latin scripts keeping users from being saved.
* Author slugs that were chosen on purpose are no longer overwritten.
* The warning about conflicts with pages now only appears when an author archive and a page share a URL, and goes away once that’s resolved.
* Activating and deactivating the plugin is now safe on sites with many users.
* Users whose display name was changed outside the profile screen while version 6 was active may keep their old author slug, because it can’t be told apart from one that was chosen on purpose. To update it, enter the old name as the nickname on the profile screen, choose it as the display name, and save. Then do the same with the current name.
* Requires WordPress 4.9 and PHP 7.4.

### 6
* Escaped donate link output in `plugin_row_meta` to harden against malformed URLs.
* Tested with WordPress 6.9.

### 5
* Added conflict detection for author slugs that match existing page slugs. Props @knutsp.
* Tested with WordPress 6.8.

### 4
* Moved clean up to plugin deactivation. This makes sure author slugs are only modified with the plugin active.
* Updated utility class.
* Tested with WordPress 6.1.

### 3
* Maintenance release.
* Checks if keys and properties exist before using them.
* Tested with WordPress 5.6.

### 2
* Maintenance release.
* Updated code to adhere to WordPress Coding Standards.
* Tested with WordPress 5.0.

### 1.3.0
* Maintenance release.
* Tested with WordPress 4.0.

### 1.2.2
* Updated utility class.
* Tested with WordPress 3.4.1.

### 1.2.1
* Updated uninstall.php and activation hook to use WordPress User API instead of custom queries.
* Updated utility class.

### 1.2
* Tested for WordPress 3.3.1.

### 1.1
* Tested for WordPress 3.1.1.
* Added complete uninstall routine.
* Added compatibility for pre-3.1 multisite installs.

### 1.0
* Initial Release.


## Upgrade Notice
Author slugs now follow display names no matter how users are created or changed. Requires WordPress 4.9 and PHP 7.4.
