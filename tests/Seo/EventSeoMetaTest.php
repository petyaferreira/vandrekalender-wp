<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The title and meta description of a walk (#97).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * Vandrekalender_Event_Seo_Meta: the pure text builders.
 */
class EventSeoMetaTest extends TestCase {

	/**
	 * The Danish translations of the plugin's .po file the builders use.
	 */
	const DANISH = [
		'Past walk'      => 'Tidligere vandretur',
		'Free walk'      => 'Gratis vandretur',
		'Walk'           => 'Vandretur',
		'near %s'        => 'ved %s',
		'at %s'          => 'kl. %s',
		'by %s'          => 'med %s',
		'%s km'          => '%s km',
		'%1$s–%2$s km'   => '%1$s–%2$s km',
		'%1$d %2$s %3$d' => '%1$d. %2$s %3$d',
		'January'        => 'januar',
		'February'       => 'februar',
		'March'          => 'marts',
		'April'          => 'april',
		'May'            => 'maj',
		'June'           => 'juni',
		'July'           => 'juli',
		'August'         => 'august',
		'September'      => 'september',
		'October'        => 'oktober',
		'November'       => 'november',
		'December'       => 'december',
		'Dec.'           => 'dec.',
		'Monday'         => 'mandag',
	];

	/**
	 * Run in Danish, as the site does.
	 */
	protected function setUp(): void {
		$GLOBALS['vk_test_translations'] = self::DANISH;
	}

	/**
	 * Back to untranslated.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['vk_test_translations'] );
	}

	/**
	 * Without a translation the text is English.
	 */
	public function test_english_without_translation(): void {
		unset( $GLOBALS['vk_test_translations'] );
		$this->assertSame(
			'Free walk 8 km near Aarhus Monday 14 December 2026 at 10.00 by DVL Aarhus. Mandagsture er rundture på 8-10 km.',
			Vandrekalender_Event_Seo_Meta::description( self::data() )
		);
		$this->assertSame(
			'Tur · 14 Dec. 2026 - Alle Vandreture',
			Vandrekalender_Event_Seo_Meta::title( 'Tur', '2026-12-14', '' )
		);
	}

	/**
	 * A complete upcoming walk.
	 *
	 * @param array<string,mixed> $override Values to change.
	 * @return array<string,mixed>
	 */
	private static function data( array $override = [] ): array {
		return array_merge(
			[
				'date'      => '2026-12-14',
				'today'     => '2026-12-08',
				'town'      => 'Aarhus',
				'organiser' => 'DVL Aarhus',
				'routes'    => [
					[
						'distance_km' => '8',
						'start_time'  => '10:00',
						'price'       => '0',
					],
				],
				'free'      => true,
				'text'      => 'Mandagsture er rundture på 8-10 km. Vi mødes ved søen.',
			],
			$override
		);
	}

	/**
	 * Title with date and town.
	 */
	public function test_title_all_data(): void {
		$this->assertSame(
			'Mandagstur fra Lystrup · 14. dec. 2026 · Aarhus - Alle Vandreture',
			Vandrekalender_Event_Seo_Meta::title( 'Mandagstur fra Lystrup', '2026-12-14', 'Aarhus' )
		);
	}

	/**
	 * No town: the part is left out.
	 */
	public function test_title_without_town(): void {
		$this->assertSame(
			'Mandagstur · 14. dec. 2026 - Alle Vandreture',
			Vandrekalender_Event_Seo_Meta::title( 'Mandagstur', '2026-12-14', '' )
		);
	}

	/**
	 * A title that already ends with the date does not get it twice.
	 */
	public function test_title_already_ending_with_date(): void {
		$this->assertSame(
			'Røsnæs Rundt (25km) – 19. juni 2027 · Kalundborg - Alle Vandreture',
			Vandrekalender_Event_Seo_Meta::title( 'Røsnæs Rundt (25km) – 19. juni 2027', '2027-06-19', 'Kalundborg' )
		);
	}

	/**
	 * On /en/ pages the title still ends with the Danish date that
	 * disambiguate_title() saved; it is not added a second time in English.
	 */
	public function test_title_already_ending_with_date_on_english_page(): void {
		unset( $GLOBALS['vk_test_translations'] );
		$this->assertSame(
			'Røsnæs Rundt (25km) – 19. juni 2027 · Kalundborg - Alle Vandreture',
			Vandrekalender_Event_Seo_Meta::title( 'Røsnæs Rundt (25km) – 19. juni 2027', '2027-06-19', 'Kalundborg' )
		);
	}

	/**
	 * An invalid date gives '' so Rank Math's own title stays.
	 */
	public function test_title_invalid_date(): void {
		$this->assertSame( '', Vandrekalender_Event_Seo_Meta::title( 'Tur', '2026-13-40', 'Aarhus' ) );
		$this->assertSame( '', Vandrekalender_Event_Seo_Meta::title( 'Tur', '', 'Aarhus' ) );
	}

	/**
	 * The example from the issue.
	 */
	public function test_description_all_data(): void {
		$this->assertSame(
			'Gratis vandretur 8 km ved Aarhus mandag 14. december 2026 kl. 10.00 med DVL Aarhus. Mandagsture er rundture på 8-10 km.',
			Vandrekalender_Event_Seo_Meta::description( self::data() )
		);
	}

	/**
	 * Each missing part is left out.
	 */
	public function test_description_missing_parts(): void {
		$this->assertSame(
			'Gratis vandretur mandag 14. december 2026. Mandagsture er rundture på 8-10 km.',
			Vandrekalender_Event_Seo_Meta::description(
				self::data(
					[
						'town'      => '',
						'organiser' => '',
						'routes'    => [ [ 'price' => '0' ] ],
					]
				)
			)
		);
		$this->assertSame(
			'Gratis vandretur 8 km ved Aarhus mandag 14. december 2026 med DVL Aarhus.',
			Vandrekalender_Event_Seo_Meta::description(
				self::data(
					[
						'text'   => '',
						'routes' => [ [ 'distance_km' => '8' ] ],
					]
				)
			)
		);
	}

	/**
	 * Several routes give a range; the earliest start is used.
	 */
	public function test_description_several_routes(): void {
		$description = Vandrekalender_Event_Seo_Meta::description(
			self::data(
				[
					'routes' => [
						[
							'distance_km' => '25',
							'start_time'  => '9:30',
						],
						[
							'distance_km' => '7.5',
							'start_time'  => '10:00',
						],
					],
				]
			)
		);
		$this->assertStringContainsString( 'vandretur 7,5–25 km ved Aarhus', $description );
		$this->assertStringContainsString( 'kl. 09.30', $description );
	}

	/**
	 * Free only when the price is known to be 0.
	 */
	public function test_description_free_versus_unknown_price(): void {
		$this->assertStringStartsWith( 'Gratis vandretur', Vandrekalender_Event_Seo_Meta::description( self::data() ) );
		$this->assertStringStartsWith( 'Vandretur', Vandrekalender_Event_Seo_Meta::description( self::data( [ 'free' => false ] ) ) );
	}

	/**
	 * A past walk says so and keeps the date.
	 */
	public function test_description_past_walk(): void {
		$description = Vandrekalender_Event_Seo_Meta::description( self::data( [ 'today' => '2026-12-20' ] ) );
		$this->assertStringStartsWith( 'Tidligere vandretur 8 km ved Aarhus mandag 14. december 2026', $description );
	}

	/**
	 * A long text is cut at 155 characters on a word.
	 */
	public function test_description_long_text_cut_on_word(): void {
		$description = Vandrekalender_Event_Seo_Meta::description( self::data( [ 'text' => str_repeat( 'ordlang ', 40 ) . 'slut.' ] ) );
		$this->assertLessThanOrEqual( 155, mb_strlen( $description ) );
		$this->assertStringEndsWith( 'ordlang…', $description );
	}

	/**
	 * A text under the limit is not changed.
	 */
	public function test_cut_short_text_unchanged(): void {
		$this->assertSame( 'Kort tekst.', Vandrekalender_Event_Seo_Meta::cut( 'Kort tekst.', 155 ) );
	}

	/**
	 * Only the first sentence of the walk text is used.
	 */
	public function test_first_sentence(): void {
		$this->assertSame( 'Første.', Vandrekalender_Event_Seo_Meta::first_sentence( 'Første. Anden.' ) );
		$this->assertSame( 'Uden punktum', Vandrekalender_Event_Seo_Meta::first_sentence( "Uden\npunktum" ) );
	}

	/**
	 * An invalid date gives '' so Rank Math's own description stays.
	 */
	public function test_description_invalid_date(): void {
		$this->assertSame( '', Vandrekalender_Event_Seo_Meta::description( self::data( [ 'date' => '' ] ) ) );
	}
}
