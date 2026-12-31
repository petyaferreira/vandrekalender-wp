<?php
/**
 * Test content for ./site-test.sh, run with `wp eval-file` on a new site.
 *
 * Makes one page with every block (blocks.html, passed as the first argument),
 * one page per theme pattern, made-up walks and the two pages that list them,
 * then prints the pages and the walks as JSON for the tests. A pattern made for a
 * post type (the organiser sections) gets a post of that type.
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

/**
 * Inserts a post, or stops with the error.
 *
 * @param array<string,mixed> $post Post fields, unslashed.
 * @return array{id: int, path: string}
 */
$site_test_insert = static function ( array $post ): array {
	$id = wp_insert_post( wp_slash( $post + [ 'post_status' => 'publish' ] ), true );

	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $post['post_title'] . ': ' . $id->get_error_message() );
	}

	return [
		'id'   => $id,
		'path' => wp_make_link_relative( (string) get_permalink( $id ) ),
	];
};

$site_test_pages = [];

foreach ( $site_test_content as $site_test_slug => $site_test_page ) {
	$site_test_pages[] = [ 'slug' => $site_test_slug ] + $site_test_insert(
		[
			'post_type'    => $site_test_page['type'] ?? 'page',
			'post_name'    => $site_test_slug,
			'post_title'   => $site_test_page['title'],
			'post_content' => $site_test_page['content'],
		]
	);
}

// Someone who runs a walk, and two people who can join it.
$site_test_users = [];

foreach ( [ 'arrangoer', 'deltager1', 'deltager2' ] as $site_test_user ) {
	$site_test_users[ $site_test_user ] = wp_insert_user(
		[
			'user_login' => $site_test_user,
			'user_pass'  => 'site-test',
			'user_email' => "$site_test_user@example.com",
			'role'       => 'subscriber',
		]
	);

	if ( is_wp_error( $site_test_users[ $site_test_user ] ) ) {
		WP_CLI::error( $site_test_user . ': ' . $site_test_users[ $site_test_user ]->get_error_message() );
	}
}

// Made-up walks (decision 0029: no real walks, people or places to meet). Every
// month in $site_test_months has these ten, so the tests know what to expect
// whatever day they run. None is in the current month: how many of its days have
// passed changes from day to day. Day 5 has two walks from different organisers.
// One organiser has five walks a month, enough for "Vis flere" after a filter.
$site_test_walks = [
	// Day, name, municipality, organiser, price in kroner per km ('' is not listed).
	[ 5, 'Skovtur', 'København', 'Testvandrerne', [ 8 => '0' ] ],
	[ 5, 'Strandtur', 'Aarhus', 'Prøveholdet', [ 18 => '100' ] ],
	[ 8, 'Bytur', 'København', 'Testvandrerne', [ 8 => '50' ] ],
	[ 11, 'Bakketur', 'Aarhus', 'Testvandrerne', [ 30 => '200' ] ],
	[ 14, 'Søtur', 'Aalborg', 'Prøveholdet', [ 12 => '' ] ],
	[ 17, 'Hedetur', 'Aarhus', 'Testvandrerne', [ 18 => '0' ] ],
	[
		20,
		'Fjordtur',
		'Aalborg',
		'Øvelsesklubben',
		[
			9  => '0',
			27 => '150',
		],
	],
	[ 23, 'Mosetur', 'København', 'Testvandrerne', [ 14 => '75' ] ],
	[ 25, 'Engtur', 'Aarhus', 'Øvelsesklubben', [ 6 => '0' ] ],
	[ 28, 'Nattur', 'København', 'Prøveholdet', [ 42 => '300' ] ],
];

// Where the walks of a municipality are on the map: far enough apart to be three
// separate places when the whole country shows.
$site_test_places = [
	'København' => [ 55.68, 12.57 ],
	'Aarhus'    => [ 56.15, 10.2 ],
	'Aalborg'   => [ 57.05, 9.92 ],
];

// Months from now. 14 months ago is before what the past walks page lists.
$site_test_months = [ -14, -3, -2, -1, 1, 2, 3 ];

$site_test_first_day = new DateTimeImmutable( 'first day of this month', wp_timezone() );
$site_test_events    = [];

foreach ( $site_test_months as $site_test_month ) {
	$site_test_year_month = $site_test_first_day->modify( "$site_test_month months" )->format( 'Y-m' );

	foreach ( $site_test_walks as [ $site_test_day, $site_test_name, $site_test_municipality, $site_test_organiser, $site_test_prices ] ) {
		$site_test_date   = sprintf( '%s-%02d', $site_test_year_month, $site_test_day );
		$site_test_title  = "$site_test_name $site_test_year_month";
		$site_test_routes = [];

		foreach ( $site_test_prices as $site_test_km => $site_test_price ) {
			$site_test_routes[] = [
				'id'          => "route-$site_test_km",
				'distance_km' => (string) $site_test_km,
				'start_time'  => '10:00',
				'cutoff_time' => '',
				'price'       => $site_test_price,
			];
		}

		// Søtur has no coordinates, so it is not on the map.
		[ $site_test_lat, $site_test_lng ] = 'Søtur' === $site_test_name ? [ 0, 0 ] : $site_test_places[ $site_test_municipality ];

		$site_test_event = $site_test_insert(
			[
				'post_type'    => \Vandrekalender\Event::CUSTOMPOSTTYPE,
				'post_author'  => $site_test_users['arrangoer'],
				'post_title'   => $site_test_title,
				'post_content' => '<!-- wp:paragraph --><p>En opdigtet tur.</p><!-- /wp:paragraph -->',
				// Saving these also gives the walk its region and lengths.
				'meta_input'   => [
					\Vandrekalender\Event::META_DATE   => $site_test_date,
					\Vandrekalender\Event::META_ROUTES => $site_test_routes,
					\Vandrekalender\Event::META_MUNICIPALITY => $site_test_municipality,
					\Vandrekalender\Event::META_LAT    => $site_test_lat,
					\Vandrekalender\Event::META_LNG    => $site_test_lng,
				],
			]
		);

		wp_set_object_terms( $site_test_event['id'], $site_test_organiser, \Vandrekalender\Event::TAX_ORGANISER );

		$site_test_events[] = $site_test_event + [
			'title'        => $site_test_title,
			'month'        => $site_test_month,
			'date'         => $site_test_date,
			'municipality' => $site_test_municipality,
			'organiser'    => $site_test_organiser,
			'km'           => array_keys( $site_test_prices ),
			'prices'       => array_values( $site_test_prices ),
			'onMap'        => 0 !== $site_test_lat,
		];
	}
}

// The two pages that list walks, as on the live site. The upcoming ones have the
// same blocks as the front page, in the pattern the organiser pages use; on a page
// they are not limited to one organiser.
$site_test_insert(
	[
		'post_type'    => 'page',
		'post_name'    => 'kommende-ture',
		'post_title'   => 'Kommende ture',
		'post_content' => $site_test_content['pattern-organiser-walks']['content'],
	]
);
$site_test_insert(
	[
		'post_type'    => 'page',
		'post_name'    => Vandrekalender_Past_Walks::SLUG,
		'post_title'   => 'Tidligere vandreture',
		'post_content' => '<!-- wp:vandrekalender/event-filters {"walks":"past"} /--><!-- wp:vandrekalender/month-quick-filter {"direction":"past"} /--><!-- wp:vandrekalender/past-walks /-->',
	]
);

echo wp_json_encode(
	[
		'pages' => $site_test_pages,
		'walks' => $site_test_events,
	]
);
