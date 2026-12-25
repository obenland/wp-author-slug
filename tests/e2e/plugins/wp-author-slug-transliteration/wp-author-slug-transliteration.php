<?php
/**
 * Plugin Name: WP Author Slug Transliteration
 * Description: Writes the Cyrillic name in the e2e tests with Latin characters, like transliteration plugins do.
 *
 * @package wp-author-slug
 */

declare( strict_types = 1 );

add_filter(
	'sanitize_title',
	static function ( string $title ): string {
		return str_replace( 'Иван', 'ivan', $title );
	},
	9
);
