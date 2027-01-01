<?php
/**
 * Sportstiming scraper on saved copies of the search JSON and three event
 * pages (tests/fixtures/sportstiming/, fetched 2026-10-23 with the scraper's
 * user agent): the search trimmed to four events, and the pages of the three
 * walks and hikes among them.
 *
 * - 17385 Lundhags EventyrHike: one distance with an expired price tier, a
 *   schema.org place.
 * - 18672 Long Lonely Wolf Walk: listed on two dates, three distances.
 * - 19811 Vandretur på Jyske Ås: no place on the page.
 * - 19426 Egeskovløbet is typed "Løb, Walk" and must be dropped.
 * - 17291, 17622 and 19828 (fetched 2026-12-07) are organiser cases: panel
 *   without a JSON-LD organiser, panel without a website, and a name with a
 *   trailing space. 99002 is event-19828 without the panel.
 * - 20280 Over stok og sten – 24 timer (fetched 2026-12-20): a timed lap
 *   walk, the distance panel reads "5666 meter" under the heading "24 timer".
 * - 19965 Over stok og sten - Brahetrolleborg 12 timer (fetched 2026-12-25):
 *   a timed lap walk with text after the hours in the heading.
 * - 99001 is event-17385 with its address changed to Ostseebad Binz,
 *   Tyskland (an edited copy, not a real event): it is outside Denmark and
 *   must be skipped.
 * - 99003 is event-17291 and 99004 is event-18672, each without the banner
 *   in its first slide (edited copies): the og:image fallback (#354).
 *
 * When Sportstiming changes its JSON or markup, save fresh copies and update
 * the expected values here on purpose (docs/contributing/tests.md).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;
use Vandrekalender\Event;

/**
 * Sportstiming scraper on the saved copies.
 */
class SportstimingScraperTest extends TestCase {

	const HIKE     = 'https://www.sportstiming.dk/event/17385#2026-10-25';
	const WOLF_1   = 'https://www.sportstiming.dk/event/18672#2027-05-07';
	const WOLF_2   = 'https://www.sportstiming.dk/event/18672#2027-05-08';
	const JYSKE_AS = 'https://www.sportstiming.dk/event/19811#2027-06-12';

	/**
	 * Scraper reading the fixtures.
	 *
	 * @var Test_Scraper_Sportstiming
	 */
	private Test_Scraper_Sportstiming $scraper;

	/**
	 * Events parsed from the saved search, keyed by source URL.
	 *
	 * @var array<string, array>
	 */
	private array $events;

	/**
	 * Parse the saved search with a fresh scraper.
	 */
	protected function setUp(): void {
		Vandrekalender_Geocoder::$addresses   = [];
		Vandrekalender_Geocoder::$approximate = false;

		$this->scraper = new Test_Scraper_Sportstiming();
		$this->events  = array_column(
			$this->scraper->parse_search( Test_Scraper_Sportstiming::fixture( 'search.json' ) ),
			null,
			Event::META_SOURCE_URL
		);
	}

	/**
	 * Only events typed exactly Walk or Hike become events.
	 */
	public function test_walk_and_hike_only(): void {
		$this->assertSame( [ self::HIKE, self::WOLF_1, self::WOLF_2, self::JYSKE_AS ], array_keys( $this->events ) );
		$this->assertNotContains( 'https://www.sportstiming.dk/event/19426#2026-11-01', $this->scraper->seen_urls() );
		$this->assertNotContains( Test_Scraper_Sportstiming::BASE_URL . '/event/19426', $this->scraper->requests, 'a dropped event is not fetched' );
	}

	/**
	 * Every field of a hike with a place and a price that changed on 2 January.
	 */
	public function test_hike_with_place_and_price(): void {
		$event = $this->events[ self::HIKE ];

		$this->assertSame( 'Lundhags EventyrHike Svanninge Bakker 2026', $event['post_title'] );
		$this->assertSame( '2026-10-25', $event[ Event::META_DATE ], 'the listing says 25 Oct 2026' );

		// The page: "Til og med 1. jan 2026 299,00 DKK" (struck through) and
		// "Fra 2. jan 2026 399,00 DKK". Only the current tier counts.
		$this->assertSame(
			[
				[
					'id'          => 'dist-15',
					'distance_km' => '15',
					'start_time'  => '08:00',
					'cutoff_time' => '',
					'price'       => '399',
				],
			],
			$event[ Event::META_ROUTES ]
		);

		// JSON-LD: Place "Odensevej 150", Odensevej 150, Faaborg.
		$this->assertSame( 'Odensevej 150', $event[ Event::META_PLACE_NAME ] );
		$this->assertSame( 'Odensevej 150, Faaborg', $event[ Event::META_ADDRESS ] );
		$this->assertContains( 'Odensevej 150, Faaborg', Vandrekalender_Geocoder::$addresses );
		$this->assertSame( Vandrekalender_Geocoder::TEST_LAT, $event[ Event::META_LAT ] );
		$this->assertSame( Vandrekalender_Geocoder::TEST_LNG, $event[ Event::META_LNG ] );
		$this->assertSame( Vandrekalender_Geocoder::TEST_MUNICIPALITY, $event[ Event::META_MUNICIPALITY ] );
		$this->assertFalse( $event[ Event::META_LOCATION_APPROXIMATE ] );

		$description = 'Jeg har netop tilmeldt mig Lundhags EventyrHike Svanninge Bakker 2026. Du kan tilmelde dig eller læse mere på https://www.sportstiming.dk/event/17385';
		$this->assertSame( $description, $event['post_excerpt'] );
		$this->assertSame( '<p>' . $description . '</p>', $event['post_content'] );
		$this->assertSame(
			'https://www.sportstiming.dk/images/uploaded/17385/Sportstiming_Eventside_Banner_EH_SvanningeBakker_2026.avif',
			$event['featured_image_url'],
			'the banner in the first slide (a relative src), not the og:image, which is the Sportstiming logo'
		);

		$this->assertSame( 'Sportstiming', $event[ Event::META_SOURCE_NAME ] );
		// Panel "Arrangør" and JSON-LD agree: the panel wins, its website row
		// gives the URL.
		$this->assertSame( 'Eventyrsport', $event[ Event::META_ORGANISER_NAME ] );
		$this->assertSame( 'http://www.eventyrsport.dk/events.html', $event[ Event::META_ORGANISER_URL ] );
	}

	/**
	 * The banner in the first slide is the image, whatever the og:image is
	 * (#354): the Sportstiming logo (17622, absolute CDN src) or a Facebook
	 * group link (18672).
	 */
	public function test_image_is_the_banner(): void {
		$this->assertSame(
			'https://cdn.sportstiming.dk/st/images/uploaded/17622/Walk_With_Santa_-_Gratis.avif',
			$this->parse_pages( [ 17622 => 'event-17622.html' ] )[17622]['featured_image_url']
		);
		$this->assertSame(
			'https://www.sportstiming.dk/images/uploaded/18672/Wolf_Banner_2027.avif',
			$this->events[ self::WOLF_1 ]['featured_image_url']
		);
	}

	/**
	 * The banners are mostly AVIF, which media_sideload_image() refuses by
	 * default; the scrapers add it to the allowed extensions for the download.
	 */
	public function test_avif_images_can_be_downloaded(): void {
		$default = [ 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp' ];

		$this->assertSame( [ 'jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'avif' ], Vandrekalender_Scraper_Base::allow_avif( $default ) );
		$this->assertSame( [ 'avif', 'png' ], Vandrekalender_Scraper_Base::allow_avif( [ 'avif', 'png' ] ), 'added once' );
	}

	/**
	 * Without a banner the og:image is used, but only when it is an image
	 * file: not the Sportstiming logo, not a Facebook page.
	 */
	public function test_image_falls_back_to_og_image(): void {
		$events = $this->parse_pages(
			[
				99003 => 'event-99003-og-image-only.html',
				99004 => 'event-99004-no-image.html',
			]
		);

		$this->assertSame(
			'https://coast2coast.nu/wp-content/uploads/2025/12/2026_1.-5.-etape_Walk-the-Coast_Facebook-begivenheds_cover_m_byerne.jpg',
			$events[99003]['featured_image_url']
		);
		$this->assertSame( '', $events[99004]['featured_image_url'], 'og:image is https://www.facebook.com/groups/619619362172212' );
	}

	/**
	 * Parse extra saved pages as one-event searches.
	 *
	 * @param array<string, string> $pages Event id => fixture file.
	 * @return array<string, array> Events keyed by event id.
	 */
	private function parse_pages( array $pages ): array {
		$scraper = new Test_Scraper_Sportstiming();
		$items   = [];
		foreach ( $pages as $id => $file ) {
			$scraper->pages[ Test_Scraper_Sportstiming::BASE_URL . '/event/' . $id ] = $file;
			$items[] = [
				'Date'          => '2027-06-20',
				'Name'          => 'Event ' . $id,
				'EventTypeName' => 'Walk',
				'LinkEvent'     => '/event/' . $id,
			];
		}

		$events = $scraper->parse_search( (string) wp_json_encode( [ 'Events' => $items ] ) );

		return array_combine( array_keys( $pages ), $events );
	}

	/**
	 * A page with the panel but no JSON-LD organiser: the panel gives the
	 * name (multi-line markup, no website).
	 */
	public function test_organiser_from_panel_only(): void {
		$event = $this->parse_pages( [ 17291 => 'event-17291.html' ] )[17291];

		$this->assertSame( 'Coast2Coast', $event[ Event::META_ORGANISER_NAME ] );
		$this->assertSame( '', $event[ Event::META_ORGANISER_URL ], 'the panel has an empty contact table' );
	}

	/**
	 * A panel without a website row gives a name and no URL, never the
	 * Sportstiming page.
	 */
	public function test_organiser_from_panel_without_website(): void {
		$event = $this->parse_pages( [ 17622 => 'event-17622.html' ] )[17622];

		$this->assertSame( 'DGI Midt- og Vestsjælland', $event[ Event::META_ORGANISER_NAME ] );
		$this->assertSame( '', $event[ Event::META_ORGANISER_URL ] );
	}

	/**
	 * A name with a trailing space in the page is trimmed.
	 */
	public function test_organiser_name_is_trimmed(): void {
		$event = $this->parse_pages( [ 19828 => 'event-19828.html' ] )[19828];

		$this->assertSame( 'Eventyrsport Events', $event[ Event::META_ORGANISER_NAME ] );
	}

	/**
	 * JSON-LD is the second source, used when a page has no panel
	 * (event-99002 is event-19828 with the panel heading renamed, an edited
	 * copy, not a real event).
	 */
	public function test_organiser_from_jsonld_when_no_panel(): void {
		$event = $this->parse_pages( [ 99002 => 'event-99002-jsonld-only.html' ] )[99002];

		$this->assertSame( 'Eventyrsport Events', $event[ Event::META_ORGANISER_NAME ] );
		$this->assertSame( 'http://www.eventyrsport.dk/events.html', $event[ Event::META_ORGANISER_URL ] );
	}

	/**
	 * A page with neither panel nor JSON-LD organiser gets no organiser, not
	 * "Sportstiming".
	 */
	public function test_no_organiser_when_page_has_none(): void {
		$event = $this->events[ self::JYSKE_AS ];

		$this->assertSame( '', $event[ Event::META_ORGANISER_NAME ] );
		$this->assertSame( '', $event[ Event::META_ORGANISER_URL ] );
		$this->assertSame( 'Sportstiming', $event[ Event::META_SOURCE_NAME ] );
	}

	/**
	 * A page that could not be loaded gets no organiser either.
	 */
	public function test_no_organiser_when_page_fails(): void {
		$scraper        = new Test_Scraper_Sportstiming();
		$scraper->pages = [];

		$events = $scraper->parse_search( Test_Scraper_Sportstiming::fixture( 'search.json' ) );

		$this->assertSame( '', $events[0][ Event::META_ORGANISER_NAME ] );
		$this->assertSame( '', $events[0][ Event::META_ORGANISER_URL ] );
	}

	/**
	 * A past walk, no longer in the listing, reads its organiser from its own
	 * page, the same way as a scrape: panel first, JSON-LD second (#355).
	 */
	public function test_organiser_from_page_for_a_past_walk(): void {
		$scraper        = new Test_Scraper_Sportstiming();
		$scraper->pages = [
			Test_Scraper_Sportstiming::BASE_URL . '/event/17622' => 'event-17622.html',
			Test_Scraper_Sportstiming::BASE_URL . '/event/99002' => 'event-99002-jsonld-only.html',
		];

		$this->assertSame(
			[
				'name' => 'DGI Midt- og Vestsjælland',
				'url'  => '',
			],
			$scraper->organiser_from_page( Test_Scraper_Sportstiming::BASE_URL . '/event/17622' )
		);
		$this->assertSame(
			[
				'name' => 'Eventyrsport Events',
				'url'  => 'http://www.eventyrsport.dk/events.html',
			],
			$scraper->organiser_from_page( Test_Scraper_Sportstiming::BASE_URL . '/event/99002' )
		);
	}

	/**
	 * A past walk whose page names no organiser gets none.
	 */
	public function test_no_organiser_from_page_that_has_none(): void {
		$this->assertSame(
			[
				'name' => '',
				'url'  => '',
			],
			( new Test_Scraper_Sportstiming() )->organiser_from_page( Test_Scraper_Sportstiming::BASE_URL . '/event/19811' )
		);
	}

	/**
	 * A page that could not be loaded is null, not "no organiser", so the
	 * backfill can warn about it instead of passing silently.
	 */
	public function test_organiser_from_page_that_fails_is_null(): void {
		$this->assertNull( ( new Test_Scraper_Sportstiming() )->organiser_from_page( Test_Scraper_Sportstiming::BASE_URL . '/event/1' ) );
	}

	/**
	 * Three distances, each with its own start time and price.
	 */
	public function test_event_with_three_distances(): void {
		$event = $this->events[ self::WOLF_1 ];

		$this->assertSame( 'Long Lonely Wolf Walk 2027', $event['post_title'] );
		$this->assertSame(
			[
				[
					'id'          => 'dist-100',
					'distance_km' => '100',
					'start_time'  => '19:00',
					'cutoff_time' => '',
					'price'       => '699',
				],
				[
					'id'          => 'dist-50',
					'distance_km' => '50',
					'start_time'  => '07:00',
					'cutoff_time' => '',
					'price'       => '599',
				],
				[
					'id'          => 'dist-25',
					'distance_km' => '25',
					'start_time'  => '13:00',
					'cutoff_time' => '',
					'price'       => '399',
				],
			],
			$event[ Event::META_ROUTES ]
		);

		// JSON-LD: Place "Ringvej 24", Ringvej 24, Roslev.
		$this->assertSame( 'Ringvej 24', $event[ Event::META_PLACE_NAME ] );
		$this->assertSame( 'Ringvej 24, Roslev', $event[ Event::META_ADDRESS ] );
	}

	/**
	 * A timed lap walk (#352): the road row is a lap in metres, the heading
	 * says "24 timer". One route with no distance and cutoff_time 24 and the
	 * lap length in metres (5666) in lap_m, never in distance_km.
	 */
	public function test_timed_walk_has_duration_not_distance(): void {
		$event = $this->parse_pages( [ 20280 => 'event-20280.html' ] )[20280];

		$this->assertSame(
			[
				[
					'id'          => 'timed-24',
					'distance_km' => '',
					'start_time'  => '10:00',
					'cutoff_time' => '24',
					'lap_m'       => '5666',
					'price'       => '595',
				],
			],
			$event[ Event::META_ROUTES ]
		);
	}

	/**
	 * The heading can go on after the hours: "12 timer - Gå så langt du kan".
	 */
	public function test_timed_walk_heading_with_text_after_the_hours(): void {
		$event = $this->parse_pages( [ 19965 => 'event-19965.html' ] )[19965];

		$this->assertSame(
			[
				[
					'id'          => 'timed-12',
					'distance_km' => '',
					'start_time'  => '07:00',
					'cutoff_time' => '12',
					'lap_m'       => '7823',
					'price'       => '475',
				],
			],
			$event[ Event::META_ROUTES ]
		);
	}

	/**
	 * An event listed on two dates under one link gives one event per date.
	 */
	public function test_two_dates_under_one_link(): void {
		$this->assertSame( '2027-05-07', $this->events[ self::WOLF_1 ][ Event::META_DATE ] );
		$this->assertSame( '2027-05-08', $this->events[ self::WOLF_2 ][ Event::META_DATE ] );
		$this->assertSame( $this->events[ self::WOLF_1 ][ Event::META_ROUTES ], $this->events[ self::WOLF_2 ][ Event::META_ROUTES ] );
		$this->assertContains( self::WOLF_1, $this->scraper->seen_urls() );
		$this->assertContains( self::WOLF_2, $this->scraper->seen_urls() );
	}

	/**
	 * A page with neither a schema.org place nor a "Sted:" line is published
	 * without a place and is not geocoded.
	 */
	public function test_event_without_place(): void {
		$event = $this->events[ self::JYSKE_AS ];

		$this->assertSame( 'Vandretur På Jyske Ås - Klokkerholm - Østervrå', $event['post_title'] );
		$this->assertSame( '2027-06-12', $event[ Event::META_DATE ] );
		$this->assertSame( '', $event[ Event::META_PLACE_NAME ] );
		$this->assertSame( '', $event[ Event::META_ADDRESS ] );
		$this->assertArrayNotHasKey( Event::META_LAT, $event );
		$this->assertNotContains( '', Vandrekalender_Geocoder::$addresses );

		$this->assertSame( '25', $event[ Event::META_ROUTES ][0]['distance_km'] );
		$this->assertSame( '08:00', $event[ Event::META_ROUTES ][0]['start_time'] );
		$this->assertSame( '150', $event[ Event::META_ROUTES ][0]['price'] );
	}

	/**
	 * When the geocoder only finds the postcode area (#112), the pin is
	 * marked approximate.
	 */
	public function test_postcode_area_pin_is_approximate(): void {
		Vandrekalender_Geocoder::$approximate = true;

		$events = array_column(
			( new Test_Scraper_Sportstiming() )->parse_search( Test_Scraper_Sportstiming::fixture( 'search.json' ) ),
			null,
			Event::META_SOURCE_URL
		);

		$this->assertTrue( $events[ self::HIKE ][ Event::META_LOCATION_APPROXIMATE ] );
	}

	/**
	 * An event page that fails to load still gives an event, with the title
	 * from the listing, and is still seen so it is not drafted.
	 */
	public function test_failed_page_falls_back_to_listing(): void {
		$scraper        = new Test_Scraper_Sportstiming();
		$scraper->pages = [];

		$events = $scraper->parse_search( Test_Scraper_Sportstiming::fixture( 'search.json' ) );

		$this->assertCount( 4, $events );
		$this->assertSame( 'Lundhags EventyrHike Svanninge Bakker 2026', $events[0]['post_title'] );
		$this->assertSame( [], $events[0][ Event::META_ROUTES ] );
		$this->assertSame( '', $events[0]['post_content'] );
		$this->assertSame( '', $events[0]['featured_image_url'] );
		$this->assertContains( self::HIKE, $scraper->seen_urls() );
	}

	/**
	 * An event whose page names another country is skipped and not marked as
	 * seen, so an earlier import of it is unpublished. Danish events stay.
	 */
	public function test_event_outside_denmark_is_skipped(): void {
		$search = json_decode( Test_Scraper_Sportstiming::fixture( 'search.json' ), true );
		array_unshift(
			$search['Events'],
			[
				'Date'          => '2027-06-20',
				'Name'          => 'BALTIC X HORIZON HIKE 2027',
				'EventTypeName' => 'Hike',
				'LinkEvent'     => '/event/99001',
			]
		);

		$scraper = new Test_Scraper_Sportstiming();
		$scraper->pages[ Test_Scraper_Sportstiming::BASE_URL . '/event/99001' ] = 'event-99001-germany.html';

		$events = array_column( $scraper->parse_search( (string) wp_json_encode( $search ) ), null, Event::META_SOURCE_URL );

		$this->assertSame( [ self::HIKE, self::WOLF_1, self::WOLF_2, self::JYSKE_AS ], array_keys( $events ) );
		$this->assertNotContains( 'https://www.sportstiming.dk/event/99001#2027-06-20', $scraper->seen_urls() );
		$this->assertContains( self::HIKE, $scraper->seen_urls() );
	}

	/**
	 * A body that is not JSON gives no events and no seen URLs.
	 */
	public function test_broken_search_gives_no_events(): void {
		$scraper = new Test_Scraper_Sportstiming();

		$this->assertSame( [], $scraper->parse_search( '<html>Not JSON</html>' ) );
		$this->assertSame( [], $scraper->seen_urls() );
	}
}
