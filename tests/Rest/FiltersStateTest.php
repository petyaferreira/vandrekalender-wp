<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The first state of the shared filters store (#324).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * Vandrekalender_Event_Rest_Api::filters_state().
 */
class FiltersStateTest extends TestCase {

	/**
	 * No filters in the URL: every key is there, empty.
	 */
	public function test_no_filters_gives_empty_state(): void {
		$this->assertSame(
			[
				'region'    => '',
				'organiser' => '',
				'length'    => [],
				'date_from' => '',
				'date_to'   => '',
				'is_free'   => false,
			],
			Vandrekalender_Event_Rest_Api::filters_state( [] )
		);
	}

	/**
	 * Filters from the URL: length becomes a list, is_free a boolean.
	 */
	public function test_filters_from_url(): void {
		$state = Vandrekalender_Event_Rest_Api::filters_state(
			[
				'region'    => 'hovedstaden',
				'organiser' => 'mammutmarch',
				'length'    => 'kort,lang',
				'date_from' => '2027-02-01',
				'date_to'   => '2027-02-28',
				'is_free'   => 'true',
			]
		);

		$this->assertSame( 'hovedstaden', $state['region'] );
		$this->assertSame( 'mammutmarch', $state['organiser'] );
		$this->assertSame( [ 'kort', 'lang' ], $state['length'] );
		$this->assertSame( '2027-02-01', $state['date_from'] );
		$this->assertSame( '2027-02-28', $state['date_to'] );
		$this->assertTrue( $state['is_free'] );
	}

	/**
	 * Only the string "true" counts as free, and stray commas leave no empty length.
	 */
	public function test_odd_values(): void {
		$state = Vandrekalender_Event_Rest_Api::filters_state(
			[
				'length'  => ',kort,',
				'is_free' => 'yes',
			]
		);

		$this->assertSame( [ 'kort' ], $state['length'] );
		$this->assertFalse( $state['is_free'] );
	}
}
