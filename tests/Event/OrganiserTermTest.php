<?php
/**
 * Which event_organiser term a scraped event gets from its source (#32).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;
use Vandrekalender\Event;

/**
 * Event::organiser_term_for_source().
 */
class OrganiserTermTest extends TestCase {

	/**
	 * Each organisation's scraper gets a term named after its source, so
	 * renaming a SOURCE_NAME without updating ORGANISER_SOURCES fails here.
	 * Every DVL chapter shares the Dansk Vandrelaug term.
	 */
	public function test_organisation_scrapers_get_a_term_named_after_the_source(): void {
		$this->assertSame( 'Dansk Vandrelaug', Event::organiser_term_for_source( Vandrekalender_Scraper_DVL::SOURCE_NAME ) );
		$this->assertSame( 'Mammutmarch', Event::organiser_term_for_source( Vandrekalender_Scraper_Mammut::SOURCE_NAME ) );
		$this->assertSame( 'Opdag Verden', Event::organiser_term_for_source( Vandrekalender_Scraper_Opdagverden::SOURCE_NAME ) );
	}

	/**
	 * Sportstiming is a sign-up platform, not an organiser (#88): its events
	 * get a term named after the event's own organiser, trimmed.
	 */
	public function test_platform_events_get_a_term_from_the_organiser_name(): void {
		$source = Vandrekalender_Scraper_Sportstiming::SOURCE_NAME;

		$this->assertSame( 'Over stok og sten', Event::organiser_term_for_source( $source, 'Over stok og sten' ) );
		$this->assertSame( 'Over stok og sten', Event::organiser_term_for_source( $source, ' Over stok og sten ' ) );
	}

	/**
	 * A platform event with no organiser name gets no term, and never one
	 * named after the platform.
	 */
	public function test_platform_event_without_organiser_gets_no_term(): void {
		$this->assertSame( '', Event::organiser_term_for_source( Vandrekalender_Scraper_Sportstiming::SOURCE_NAME, '' ) );
		$this->assertSame( '', Event::organiser_term_for_source( Vandrekalender_Scraper_Sportstiming::SOURCE_NAME, '  ' ) );
	}

	/**
	 * Events scraped before #88 still have "Sportstiming" as organiser name:
	 * the backfill must not create a term from it.
	 */
	public function test_platform_name_is_not_an_organiser(): void {
		$source = Vandrekalender_Scraper_Sportstiming::SOURCE_NAME;

		$this->assertSame( '', Event::organiser_term_for_source( $source, 'Sportstiming' ) );
		$this->assertSame( '', Event::organiser_term_for_source( $source, ' sportstiming ' ) );
	}

	/**
	 * An organisation's scraper keeps its source name, whatever the event's
	 * organiser name says (a DVL chapter belongs to Dansk Vandrelaug).
	 */
	public function test_organisation_source_ignores_the_organiser_name(): void {
		$this->assertSame( 'Dansk Vandrelaug', Event::organiser_term_for_source( Vandrekalender_Scraper_DVL::SOURCE_NAME, 'DVL Herning Ikast' ) );
	}

	/**
	 * Any other source gets no term, also with an organiser name.
	 */
	public function test_other_sources_get_no_term(): void {
		$this->assertSame( '', Event::organiser_term_for_source( 'Facebook', 'Someone' ) );
	}

	/**
	 * Manual events have no source name.
	 */
	public function test_no_source_gets_no_term(): void {
		$this->assertSame( '', Event::organiser_term_for_source( '' ) );
	}

	/**
	 * The backfill clears the organiser of platform events scraped
	 * before #88, which name the platform itself (#88).
	 */
	public function test_platform_named_as_organiser_is_detected(): void {
		$source = Vandrekalender_Scraper_Sportstiming::SOURCE_NAME;

		$this->assertTrue( Event::is_platform_as_organiser( $source, 'Sportstiming' ) );
		$this->assertTrue( Event::is_platform_as_organiser( $source, ' sportstiming ' ) );
		$this->assertFalse( Event::is_platform_as_organiser( $source, 'Over stok og sten' ) );
		$this->assertFalse( Event::is_platform_as_organiser( $source, '' ) );
	}

	/**
	 * Only platform sources: an organisation's source name as organiser is
	 * the real organiser and is kept.
	 */
	public function test_organisation_named_as_organiser_is_kept(): void {
		$this->assertFalse( Event::is_platform_as_organiser( Vandrekalender_Scraper_Mammut::SOURCE_NAME, 'Mammutmarch' ) );
		$this->assertFalse( Event::is_platform_as_organiser( 'Facebook', 'Facebook' ) );
	}

	/**
	 * Branches of one organisation share its term, as DVL chapters share
	 * Dansk Vandrelaug (decision 0024).
	 */
	public function test_branches_get_the_organisation_term(): void {
		$source = Vandrekalender_Scraper_Sportstiming::SOURCE_NAME;

		$this->assertSame( 'DGI', Event::organiser_term_for_source( $source, 'DGI Midtjylland' ) );
		$this->assertSame( 'DGI', Event::organiser_term_for_source( $source, 'DGI Midt- og Vestsjælland ' ) );
		$this->assertSame( 'DGI', Event::organiser_term_for_source( $source, 'DGI' ) );
		$this->assertSame( 'Eventyrsport', Event::organiser_term_for_source( $source, 'Eventyrsport Events' ) );
		$this->assertSame( 'Eventyrsport', Event::organiser_term_for_source( $source, 'eventyrsport' ) );
	}

	/**
	 * Only the whole word counts: a name that merely starts with the same
	 * letters is its own organiser.
	 */
	public function test_branch_match_needs_the_whole_word(): void {
		$this->assertSame( 'DGIX Løb', Event::organiser_term_for_source( Vandrekalender_Scraper_Sportstiming::SOURCE_NAME, 'DGIX Løb' ) );
	}

	/**
	 * A platform page without an organiser keeps one set by hand (#360).
	 */
	public function test_hand_set_organiser_is_kept_when_page_names_none(): void {
		$this->assertTrue( Event::keeps_stored_organiser( Vandrekalender_Scraper_Sportstiming::SOURCE_NAME, '', 'Wolf Team Glyngøre Outdoor' ) );
		$this->assertTrue( Event::keeps_stored_organiser( Vandrekalender_Scraper_Sportstiming::SOURCE_NAME, '  ', 'Wolf Team Glyngøre Outdoor' ) );
	}

	/**
	 * The page wins when it names an organiser; nothing stored, or the
	 * platform's own name (old data), is not kept.
	 */
	public function test_stored_organiser_is_not_kept_otherwise(): void {
		$source = Vandrekalender_Scraper_Sportstiming::SOURCE_NAME;

		$this->assertFalse( Event::keeps_stored_organiser( $source, 'Over stok og sten', 'Wolf Team Glyngøre Outdoor' ) );
		$this->assertFalse( Event::keeps_stored_organiser( $source, '', '' ) );
		$this->assertFalse( Event::keeps_stored_organiser( $source, '', 'Sportstiming' ) );
	}

	/**
	 * Only platform sources: an organisation's scraper always writes its own
	 * organiser.
	 */
	public function test_organisation_source_does_not_keep_a_stored_organiser(): void {
		$this->assertFalse( Event::keeps_stored_organiser( Vandrekalender_Scraper_DVL::SOURCE_NAME, '', 'Someone' ) );
	}
}
