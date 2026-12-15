<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * No block uses a directive suffix that WordPress ignores (#397).
 *
 * Reads the files only, no WordPress needed.
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * Interactivity API directives in the block templates, see docs/frontend.md.
 */
class BlockDirectivesTest extends TestCase {

	/**
	 * WordPress 7.2 skips these four when they have a suffix, so the callback never
	 * runs. A unique id (`data-wp-init---id`, three hyphens) is allowed.
	 */
	public function test_no_block_uses_a_suffix_wordpress_ignores(): void {
		$files = glob( dirname( __DIR__ ) . '/wp-content/plugins/vandrekalender-events/blocks/*/render.php' );
		$this->assertNotEmpty( $files, 'No render.php files found.' );

		foreach ( $files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file in a test.
			$template = (string) file_get_contents( $file );
			$this->assertDoesNotMatchRegularExpression(
				'/data-wp-(init|run|watch|router-region)--[^-]/',
				$template,
				$file . ' has a directive with a suffix that WordPress ignores: remove the suffix.'
			);
		}
	}
}
