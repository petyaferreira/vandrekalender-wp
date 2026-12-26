<?php
/**
 * Test content for ./site-test.sh, run with `wp eval-file` on a new site.
 *
 * Makes one page with every block (blocks.html, passed as the first argument)
 * and one page per theme pattern, then prints them as JSON for the tests. A
 * pattern made for a post type (the organiser sections) gets a post of that type.
 *
 * @package Vandrekalender
 */

// The header and the footer each show the menu with their ID (parts/*.html), as on
// the live site. Without them they would show nothing, or whatever post got that ID here.
$site_test_menus = [
	4    => 'Header',
	4865 => 'Footer',
];

foreach ( $site_test_menus as $site_test_menu => $site_test_title ) {
	if ( wp_insert_post(
		[
			'import_id'    => $site_test_menu,
			'post_type'    => 'wp_navigation',
			'post_status'  => 'publish',
			'post_title'   => $site_test_title,
			'post_content' => '<!-- wp:navigation-link {"label":"' . $site_test_title . ' link","url":"/","kind":"custom"} /-->',
		]
	) !== $site_test_menu ) {
		WP_CLI::error( "Post ID $site_test_menu is taken, so the menu cannot get it. Make the menu earlier." );
	}
}

$site_test_content = [
	'blocks' => [
		'title'   => 'All blocks',
		'content' => (string) base64_decode( $args[0] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Keeps the markup intact on the command line.
	],
];

foreach ( WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $site_test_pattern ) {
	if ( str_starts_with( $site_test_pattern['name'], 'vandrekalender-theme/' ) ) {
		$site_test_slug = 'pattern-' . basename( $site_test_pattern['name'] );

		$site_test_content[ $site_test_slug ] = [
			'title'   => $site_test_pattern['title'],
			'content' => $site_test_pattern['content'],
			'type'    => $site_test_pattern['postTypes'][0] ?? 'page',
		];
	}
}

$site_test_pages = [];

foreach ( $site_test_content as $site_test_slug => $site_test_page ) {
	$site_test_id = wp_insert_post(
		wp_slash(
			[
				'post_type'    => $site_test_page['type'] ?? 'page',
				'post_status'  => 'publish',
				'post_name'    => $site_test_slug,
				'post_title'   => $site_test_page['title'],
				'post_content' => $site_test_page['content'],
			]
		),
		true
	);

	if ( is_wp_error( $site_test_id ) ) {
		WP_CLI::error( $site_test_slug . ': ' . $site_test_id->get_error_message() );
	}

	$site_test_pages[] = [
		'id'   => $site_test_id,
		'slug' => $site_test_slug,
		'path' => wp_make_link_relative( (string) get_permalink( $site_test_id ) ),
	];
}

echo wp_json_encode( $site_test_pages );
