<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * Events and organiser pages saved outside wp-admin reach Rank Math
 * Analytics' page list, or its Search Console data for them is deleted (#366).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * Vandrekalender_Rank_Math_Analytics::sync_post() with Rank Math stand-ins
 * (tests/fakes/rank-math.php).
 */
class RankMathAnalyticsTest extends TestCase {

	/**
	 * Rank Math active and connected, all classes present.
	 */
	protected function setUp(): void {
		$GLOBALS['vandrekalender_test_rank_math'] = [
			'module_active' => true,
			'authorized'    => true,
			'synced'        => [],
		];
	}

	/**
	 * The object under test, with Rank Math active or not and an optional
	 * missing class; log lines are kept in ->logged.
	 *
	 * @param bool   $active  Whether Rank Math is loaded.
	 * @param string $missing A Rank Math class to report as missing.
	 * @return Vandrekalender_Rank_Math_Analytics
	 */
	private function sync( bool $active = true, string $missing = '' ) {
		return new class( $active, $missing ) extends Vandrekalender_Rank_Math_Analytics {

			/**
			 * Lines written to the log.
			 *
			 * @var string[]
			 */
			public array $logged = [];

			/**
			 * Set the environment; skip the hook.
			 *
			 * @param bool   $active  Whether Rank Math is loaded.
			 * @param string $missing Missing class, or ''.
			 */
			public function __construct( private bool $active, private string $missing ) {} // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod.Found -- skips add_action().

			/**
			 * Whether Rank Math is loaded.
			 *
			 * @return bool
			 */
			protected function rank_math_active(): bool {
				return $this->active;
			}

			/**
			 * The missing class, or '' to check the stand-ins for real.
			 *
			 * @return string
			 */
			protected function missing_class(): string {
				return '' !== $this->missing ? $this->missing : parent::missing_class();
			}

			/**
			 * Keep log lines.
			 *
			 * @param string $message Message.
			 * @return void
			 */
			protected function log( string $message ): void {
				$this->logged[] = $message;
			}
		};
	}

	/**
	 * A post of a type.
	 *
	 * @param string $post_type Post type.
	 * @return object
	 */
	private function post( string $post_type ): object {
		return (object) [ 'post_type' => $post_type ];
	}

	/**
	 * A saved event goes to Rank Math's Watcher.
	 */
	public function test_event_is_handed_to_rank_math(): void {
		$this->sync()->sync_post( 12, $this->post( 'event' ) );

		$this->assertSame( [ 12 ], $GLOBALS['vandrekalender_test_rank_math']['synced'] );
	}

	/**
	 * A saved organiser page goes to Rank Math's Watcher too.
	 */
	public function test_organiser_is_handed_to_rank_math(): void {
		$this->sync()->sync_post( 34, $this->post( 'organiser' ) );

		$this->assertSame( [ 34 ], $GLOBALS['vandrekalender_test_rank_math']['synced'] );
	}

	/**
	 * Other post types and revisions are left to Rank Math.
	 */
	public function test_other_post_types_are_skipped(): void {
		$sync = $this->sync();
		$sync->sync_post( 1, $this->post( 'page' ) );
		$sync->sync_post( 2, $this->post( 'revision' ) );

		$this->assertSame( [], $GLOBALS['vandrekalender_test_rank_math']['synced'] );
	}

	/**
	 * Without Rank Math (local) nothing happens and nothing is logged.
	 */
	public function test_without_rank_math_nothing_happens(): void {
		$sync = $this->sync( false );
		$sync->sync_post( 12, $this->post( 'event' ) );

		$this->assertSame( [], $GLOBALS['vandrekalender_test_rank_math']['synced'] );
		$this->assertSame( [], $sync->logged );
	}

	/**
	 * Analytics off or Google not connected: Rank Math keeps no list, so skip.
	 */
	public function test_skips_when_analytics_is_off_or_not_connected(): void {
		$GLOBALS['vandrekalender_test_rank_math']['module_active'] = false;
		$this->sync()->sync_post( 12, $this->post( 'event' ) );

		$GLOBALS['vandrekalender_test_rank_math']['module_active'] = true;
		$GLOBALS['vandrekalender_test_rank_math']['authorized']    = false;
		$this->sync()->sync_post( 13, $this->post( 'event' ) );

		$this->assertSame( [], $GLOBALS['vandrekalender_test_rank_math']['synced'] );
	}

	/**
	 * A Rank Math update that renames a class is logged with the fix.
	 */
	public function test_missing_rank_math_class_is_logged(): void {
		$sync = $this->sync( true, '\RankMath\Analytics\Watcher' );
		$sync->sync_post( 12, $this->post( 'event' ) );

		$this->assertSame( [], $GLOBALS['vandrekalender_test_rank_math']['synced'] );
		$this->assertCount( 1, $sync->logged );
		$this->assertStringContainsString( '\RankMath\Analytics\Watcher is missing', $sync->logged[0] );
		$this->assertStringContainsString( 'Rebuild Index for Analytics', $sync->logged[0] );
	}
}
