<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The organiser-walks pattern's blocks (#327).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * The "Kommende ture" section of an organiser page.
 */
class OrganiserWalksPatternTest extends TestCase {

	/**
	 * The Month Quick Filter sits between Event Filters and the tabs.
	 */
	public function test_month_quick_filter_between_filters_and_tabs(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		$pattern = (string) file_get_contents( dirname( __DIR__, 2 ) . '/wp-content/themes/vandrekalender-theme/patterns/organiser-walks.php' );

		$filters = strpos( $pattern, '<!-- wp:vandrekalender/event-filters ' );
		$months  = strpos( $pattern, '<!-- wp:vandrekalender/month-quick-filter ' );
		$tabs    = strpos( $pattern, '<!-- wp:vandrekalender/tabs ' );

		$this->assertNotFalse( $filters, 'Event Filters is missing.' );
		$this->assertNotFalse( $months, 'Month Quick Filter is missing.' );
		$this->assertNotFalse( $tabs, 'The tabs block is missing.' );
		$this->assertLessThan( $months, $filters, 'Month Quick Filter must come after Event Filters.' );
		$this->assertLessThan( $tabs, $months, 'Month Quick Filter must come before the tabs.' );
	}
}
