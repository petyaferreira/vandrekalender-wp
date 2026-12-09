<?php

defined( 'ABSPATH' ) || exit;

/**
 * Keeps Rank Math Analytics' page list in step with events and organiser
 * pages saved outside wp-admin.
 *
 * Rank Math keeps its own list of the site's pages
 * (`rank_math_analytics_objects`) and, after every Search Console fetch,
 * deletes the data and URL inspections of pages that are not on it. It only
 * updates that list from a `save_post` hook in its Analytics module, which it
 * loads in wp-admin only. Scrapers, the Facebook importer and the archive job
 * save from cron and WP-CLI, so their events never reached the list and their
 * Google data was thrown away (#349, #366).
 *
 * After every save of an event or organiser page, in any context, this hands
 * the post to Rank Math's own Watcher, which adds, updates or (for a post that
 * is no longer published) removes its row. In wp-admin Rank Math has done the
 * same a moment earlier; doing it again is a no-op update.
 *
 * @package Vandrekalender
 */
class Vandrekalender_Rank_Math_Analytics {

	/**
	 * Rank Math classes this calls. Rank Math is not ours, so a rename on
	 * update is reported instead of silently skipped.
	 */
	const HELPER         = '\RankMath\Helper';
	const AUTHENTICATION = '\RankMath\Google\Authentication';
	const WATCHER        = '\RankMath\Analytics\Watcher';

	/**
	 * Hook after the post, its meta and its terms are saved, so the
	 * permalink Rank Math stores is the final one.
	 */
	public function __construct() {
		add_action( 'wp_after_insert_post', [ $this, 'sync_post' ], 20, 2 );
	}

	/**
	 * Hand a saved event or organiser page to Rank Math's page list.
	 *
	 * @param int    $post_id Post ID.
	 * @param object $post    The saved post.
	 * @return void
	 */
	public function sync_post( int $post_id, $post ): void {
		if ( ! in_array( $post->post_type ?? '', self::post_types(), true ) ) {
			return;
		}

		// No Rank Math (local, where it is off): there is no list to keep.
		if ( ! $this->rank_math_active() ) {
			return;
		}

		$missing = $this->missing_class();
		if ( '' !== $missing ) {
			$this->log(
				sprintf(
					'Vandrekalender: Rank Math is active but %s is missing, so post %d is not added to Rank Math Analytics\' page list and its Search Console data will be deleted. Update includes/class-rank-math-analytics.php to the new Rank Math code (#366), then run Rank Math → Status & Tools → Database Tools → Rebuild Index for Analytics.',
					$missing,
					$post_id
				)
			);
			return;
		}

		// Same conditions under which Rank Math hooks its own Watcher.
		$helper         = self::HELPER;
		$authentication = self::AUTHENTICATION;
		if ( ! $helper::is_module_active( 'analytics' ) || ! $authentication::is_authorized() ) {
			return;
		}

		$watcher = self::WATCHER;
		$watcher::get()->update_post_info( $post_id );
	}

	/**
	 * Post types the plugin creates outside wp-admin.
	 *
	 * @return string[]
	 */
	public static function post_types(): array {
		return [ \Vandrekalender\Event::CUSTOMPOSTTYPE, \Vandrekalender\Organiser::CUSTOMPOSTTYPE ];
	}

	/**
	 * Whether Rank Math is loaded.
	 *
	 * @return bool
	 */
	protected function rank_math_active(): bool {
		return defined( 'RANK_MATH_VERSION' );
	}

	/**
	 * The first Rank Math class this needs that does not exist, or ''.
	 *
	 * @return string
	 */
	protected function missing_class(): string {
		foreach ( [ self::HELPER, self::AUTHENTICATION, self::WATCHER ] as $class ) {
			if ( ! class_exists( $class ) ) {
				return $class;
			}
		}
		return '';
	}

	/**
	 * Write to the server log.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	protected function log( string $message ): void {
		error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- must reach the server log on production.
	}
}
