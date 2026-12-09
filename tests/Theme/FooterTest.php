<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The site footer template part.
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * The footer every page shares.
 */
class FooterTest extends TestCase {

	/**
	 * Google's branding check for the "Log in with Google" consent screen
	 * fails when the home page does not link to the privacy policy.
	 */
	public function test_footer_links_to_the_privacy_policy(): void {
		$file = dirname( __DIR__, 2 ) . '/wp-content/themes/vandrekalender-theme/parts/footer.html';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		$this->assertStringContainsString( 'href="/privatlivspolitik/"', (string) file_get_contents( $file ) );
	}
}
