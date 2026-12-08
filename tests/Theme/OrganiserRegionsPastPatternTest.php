<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The organiser-regions-past pattern's blocks (#363).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * The "Ture i hele landet" column of an organiser page.
 */
class OrganiserRegionsPastPatternTest extends TestCase {

	/**
	 * The heading and intro share one group, and the regions list sits in another.
	 */
	public function test_heading_and_intro_grouped_apart_from_regions(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
		$pattern = (string) file_get_contents( dirname( __DIR__, 2 ) . '/wp-content/themes/vandrekalender-theme/patterns/organiser-regions-past.php' );
		// Heading and intro in one group, closed before the regions list's own group opens.
		$intro = '#<!-- wp:group [^>]*"name":"Regions intro"[^>]*-->\s*<div class="wp-block-group"><!-- wp:heading -->\s*<h2 class="wp-block-heading">Ture i hele landet</h2>\s*<!-- /wp:heading -->\s*<!-- wp:paragraph [^>]*-->\s*<p>Vælg en region for at se turene i kalenderen\.</p>\s*<!-- /wp:paragraph --></div>\s*<!-- /wp:group -->#u';
		$list  = '#<!-- wp:group [^>]*"name":"Regions list"[^>]*-->\s*<div class="wp-block-group"><!-- wp:vandrekalender/organiser-regions /--></div>\s*<!-- /wp:group -->#';

		$this->assertMatchesRegularExpression( $intro, $pattern, 'The heading and the intro must share one group.' );
		$this->assertMatchesRegularExpression( $list, $pattern, 'The regions list must sit alone in its own group.' );
		$this->assertLessThan(
			strpos( $pattern, '"name":"Regions list"' ),
			strpos( $pattern, '"name":"Regions intro"' ),
			'The intro group must come before the regions list.'
		);
	}
}
