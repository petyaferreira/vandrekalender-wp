<?php
/**
 * Failed image downloads: the Scraper Log warning and the email (#358).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * Warning per failed image, one email at 5 or more per source and run.
 */
class ImageFailureAlertTest extends TestCase {

	/**
	 * Start every test with no options, no mails and a working mailer.
	 */
	protected function setUp(): void {
		$GLOBALS['vandrekalender_test_options']         = [];
		$GLOBALS['vandrekalender_test_mails']           = [];
		$GLOBALS['vandrekalender_test_mail_ok']         = true;
		$GLOBALS['vandrekalender_test_sideload_result'] = new WP_Error( 'http_request_failed', 'Not Found' );
		$GLOBALS['vandrekalender_test_posts']           = [ 7 => (object) [ 'post_title' => 'Walk with Santa' ] ];
	}

	/**
	 * A failed download gives one warning with event, URL and error.
	 */
	public function test_failed_download_is_a_warning(): void {
		$scraper = new Test_Scraper_DVL();

		$this->assertFalse( $scraper->sideload_image_for_test( 7, 'https://cdn.example/a.avif' ) );

		$this->assertSame(
			[ 'Could not download the image for "Walk with Santa" from https://cdn.example/a.avif: Not Found' ],
			$scraper->take_warnings()
		);
		$this->assertSame(
			[
				[
					'event' => 'Walk with Santa',
					'url'   => 'https://cdn.example/a.avif',
					'error' => 'Not Found',
				],
			],
			$scraper->take_image_failures()
		);
		$this->assertSame( [], $scraper->take_image_failures(), 'taking clears them' );
	}

	/**
	 * Four failures: no email. Five: one email naming the source and examples.
	 */
	public function test_threshold_is_five(): void {
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 4 ) ] );
		$this->assertSame( [], $GLOBALS['vandrekalender_test_mails'] );

		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 5 ) ] );
		$this->assertCount( 1, $GLOBALS['vandrekalender_test_mails'] );

		$mail = $GLOBALS['vandrekalender_test_mails'][0];
		$this->assertSame( Vandrekalender_Scraper_Alerts::EMAIL, $mail['to'] );
		$this->assertStringContainsString( 'Sportstiming', $mail['subject'] );
		$this->assertStringContainsString( 'Sportstiming: 5 images failed', $mail['message'] );
		$this->assertStringContainsString( 'Event 0: https://cdn.example/0.avif (Not Found)', $mail['message'] );
		$this->assertStringNotContainsString( 'Event 5', $mail['message'], 'only a few examples' );
	}

	/**
	 * A second night with 5 or more gives no email.
	 */
	public function test_no_repeat_while_it_stays_at_five(): void {
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 5 ) ] );
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 8 ) ] );

		$this->assertCount( 1, $GLOBALS['vandrekalender_test_mails'] );
	}

	/**
	 * After a night below 5, 5 failures email again.
	 */
	public function test_below_five_rearms_the_alert(): void {
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 5 ) ] );
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 4 ) ] );
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 5 ) ] );

		$this->assertCount( 2, $GLOBALS['vandrekalender_test_mails'] );
	}

	/**
	 * When the email fails, the next night tries again.
	 */
	public function test_failed_email_is_retried(): void {
		$GLOBALS['vandrekalender_test_mail_ok'] = false;
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 5 ) ] );

		$GLOBALS['vandrekalender_test_mail_ok'] = true;
		Vandrekalender_Scraper_Alerts::notify( $this->entry(), [ 'Sportstiming' => $this->failures( 5 ) ] );

		$this->assertCount( 2, $GLOBALS['vandrekalender_test_mails'], 'one failed, one sent' );
		$this->assertSame( [ 'Sportstiming' ], get_option( Vandrekalender_Scraper_Alerts::IMAGES_OPTION ) );
	}

	/**
	 * A run summary with one working source.
	 *
	 * @return array
	 */
	private function entry(): array {
		return [
			'scrapers' => [
				[
					'name'    => 'Sportstiming',
					'count'   => 10,
					'status'  => 'ok',
					'error'   => '',
					'problem' => '',
				],
			],
		];
	}

	/**
	 * Failed images.
	 *
	 * @param int $count How many.
	 * @return array
	 */
	private function failures( int $count ): array {
		$failures = [];
		for ( $i = 0; $i < $count; $i++ ) {
			$failures[] = [
				'event' => 'Event ' . $i,
				'url'   => 'https://cdn.example/' . $i . '.avif',
				'error' => 'Not Found',
			];
		}
		return $failures;
	}
}
