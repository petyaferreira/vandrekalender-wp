<?php
/**
 * The preview container's address swap in Polylang's cached language list.
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../preview/mu-plugin.php';

/**
 * Tests vandrekalender_preview_swap_url().
 */
class PreviewUrlsTest extends TestCase {

	private const MAIN    = 'http://localhost:8080';
	private const PREVIEW = 'http://localhost:9378';

	/**
	 * The languages as Polylang caches them, with the given site address.
	 *
	 * @param string $site Site address without trailing slash.
	 * @return array<int, array<string, mixed>>
	 */
	private function languages( string $site ): array {
		return array(
			array(
				'slug'       => 'da',
				'home_url'   => $site . '/',
				'search_url' => $site . '/',
				'flag_url'   => $site . '/wp-content/plugins/polylang/vendor/wpsyntex/flags/dk.svg',
				'term_id'    => 2,
			),
			array(
				'slug'       => 'en',
				'home_url'   => $site . '/en/frontpage-english/',
				'search_url' => $site . '/en/',
				'flag_url'   => $site . '/wp-content/plugins/polylang/vendor/wpsyntex/flags/us.svg',
				'term_id'    => 5,
			),
		);
	}

	/**
	 * Read: every cached main-site URL becomes the preview's, other fields stay.
	 */
	public function test_read_gives_the_preview_address(): void {
		$this->assertSame( $this->languages( self::PREVIEW ), vandrekalender_preview_swap_url( $this->languages( self::MAIN ), self::MAIN, self::PREVIEW ) );
	}

	/**
	 * Save: the preview's URLs go back to the main site's, so the shared database never holds them.
	 */
	public function test_save_gives_the_main_address_back(): void {
		$this->assertSame( $this->languages( self::MAIN ), vandrekalender_preview_swap_url( $this->languages( self::PREVIEW ), self::PREVIEW, self::MAIN ) );
	}

	/**
	 * No transient (false) and an unreadable main address change nothing.
	 */
	public function test_nothing_to_swap_changes_nothing(): void {
		$this->assertFalse( vandrekalender_preview_swap_url( false, self::MAIN, self::PREVIEW ) );
		$this->assertSame( $this->languages( self::MAIN ), vandrekalender_preview_swap_url( $this->languages( self::MAIN ), '', self::PREVIEW ) );
	}
}
