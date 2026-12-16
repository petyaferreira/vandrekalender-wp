<?php
/**
 * The removal sweep (Vandrekalender_Scraper_Base::unpublish_stale_events()).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;
use Vandrekalender\Event;

/**
 * Which events the sweep may draft.
 */
class RemovalSweepTest extends TestCase {

	/**
	 * The sweep's candidate query must start after today: a walk dated today
	 * that is missing from the run (sources drop a walk from the listing on its
	 * own day) is not a candidate and stays published (#350).
	 */
	public function test_event_dated_today_is_not_a_candidate(): void {
		$scraper = new Test_Scraper_DVL();
		$scraper->mark_seen_for_test( 'https://www.dvl.dk/ture/other' );
		$GLOBALS['vandrekalender_test_get_posts_args'] = [];

		$scraper->sweep_for_test();

		$args = $GLOBALS['vandrekalender_test_get_posts_args'][0] ?? [];
		$date = null;
		foreach ( $args['meta_query'] ?? [] as $clause ) {
			if ( Event::META_DATE === ( $clause['key'] ?? '' ) ) {
				$date = $clause;
			}
		}

		$this->assertNotNull( $date, 'The sweep filters on event_date.' );
		$this->assertSame( '>', $date['compare'], 'Events dated today are not candidates.' );
		$this->assertSame( current_time( 'Y-m-d' ), $date['value'] );
	}
}
