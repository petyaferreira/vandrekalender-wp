<?php
/**
 * Loaded only in preview containers (preview.sh mounts it as a must-use plugin).
 *
 * The preview shares the main database. Polylang caches each language's home,
 * search and flag URLs there (the pll_languages_list transient), with the main
 * site's address, so the menu's home link and the language switcher would lead
 * back to the main site. This swaps the main address for the preview's when the
 * cache is read, and back before it is saved, so the main site never gets the
 * preview's address.
 *
 * @package Vandrekalender
 */

/**
 * Replaces one site address with another in a cached value, at any depth.
 *
 * @param mixed  $value The cached value: a string, or arrays of them.
 * @param string $from  Address to replace, without trailing slash.
 * @param string $to    Address to put in its place, without trailing slash.
 * @return mixed The value with every $from replaced.
 */
function vandrekalender_preview_swap_url( $value, string $from, string $to ) {
	if ( '' === $from || $from === $to ) {
		return $value;
	}
	if ( is_string( $value ) ) {
		return str_replace( $from, $to, $value );
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $item ) {
			$value[ $key ] = vandrekalender_preview_swap_url( $item, $from, $to );
		}
	}
	return $value;
}

/**
 * The main site's address: the home option as stored in the database. WP_HOME
 * (set to the preview's port) hides it from get_option().
 *
 * @return string Address without trailing slash, or '' when it cannot be read.
 */
function vandrekalender_preview_main_url(): string {
	global $wpdb;
	static $url = null;
	if ( null === $url ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the raw option is the point; WP_HOME overrides get_option().
		$url = untrailingslashit( (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'home'" ) );
	}
	return $url;
}

if ( function_exists( 'add_filter' ) && defined( 'WP_HOME' ) ) {
	add_filter(
		'transient_pll_languages_list',
		static function ( $value ) {
			return vandrekalender_preview_swap_url( $value, vandrekalender_preview_main_url(), untrailingslashit( WP_HOME ) );
		}
	);
	add_filter(
		'pre_set_transient_pll_languages_list',
		static function ( $value ) {
			return vandrekalender_preview_swap_url( $value, untrailingslashit( WP_HOME ), vandrekalender_preview_main_url() );
		}
	);
}
