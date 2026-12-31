<?php
/**
 * Upsert of events missing a date, a title or coordinates (#188).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;
use Vandrekalender\Event;

/**
 * What the scraper base saves, and what it only warns about.
 */
class UpsertRequiredFieldsTest extends TestCase {

	const URL = 'https://www.dvl.dk/ture/abc/lunteholdets-mandagstur';

	/**
	 * Start every test with an empty store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$GLOBALS['vandrekalender_test_inserts'] = [];
		$GLOBALS['vandrekalender_test_updates'] = [];
		$GLOBALS['vandrekalender_test_meta']    = [];
	}

	/**
	 * Run upsert_event() on one event and return the result and the warnings.
	 *
	 * @param array $event Event data.
	 * @return array{0: bool, 1: array<int, string>}
	 */
	private function upsert( array $event ): array {
		$scraper = new Test_Scraper_DVL();
		$saved   = $scraper->upsert_for_test( $event );
		return [ $saved, array_keys( $scraper->warnings_for_test() ) ];
	}

	/**
	 * An event with a title and a date, as a scraper returns it.
	 *
	 * @param array $overrides Fields to change.
	 * @return array
	 */
	private function event( array $overrides = [] ): array {
		return $overrides + [
			'post_title'            => 'Lunteholdets mandagstur',
			Event::META_DATE        => '2027-03-01',
			Event::META_SOURCE_URL  => self::URL,
			Event::META_SOURCE_NAME => 'DVL',
		];
	}

	/**
	 * No date: nothing is saved and one warning names the source URL.
	 */
	public function test_event_without_date_is_not_saved(): void {
		[ $saved, $warnings ] = $this->upsert( $this->event( [ Event::META_DATE => '' ] ) );

		$this->assertFalse( $saved );
		$this->assertSame( [], $GLOBALS['vandrekalender_test_inserts'] );
		$this->assertSame( [], $GLOBALS['vandrekalender_test_updates'] );
		$this->assertSame( [ 'Skipped a walk without a date: ' . self::URL ], $warnings );
	}

	/**
	 * No title: the same.
	 */
	public function test_event_without_title_is_not_saved(): void {
		[ $saved, $warnings ] = $this->upsert( $this->event( [ 'post_title' => '  ' ] ) );

		$this->assertFalse( $saved );
		$this->assertSame( [], $GLOBALS['vandrekalender_test_inserts'] );
		$this->assertSame( [ 'Skipped a walk without a title: ' . self::URL ], $warnings );
	}

	/**
	 * A date but no coordinates: still saved and published, no warning.
	 */
	public function test_event_without_coordinates_is_published(): void {
		[ $saved, $warnings ] = $this->upsert( $this->event() );

		$this->assertTrue( $saved );
		$this->assertCount( 1, $GLOBALS['vandrekalender_test_inserts'] );
		$this->assertSame( 'publish', $GLOBALS['vandrekalender_test_inserts'][0]['post_status'] );
		$this->assertSame( [], $warnings );
	}
}
