<?php
/**
 * Plugin Name: Vandrekalender Events
 * Plugin URI:  https://allevandreture.dk
 * Description: Custom post type, blocks, REST API, and scraping pipeline for Vandrekalender.
 * Version:     1.0.0
 * Author:      Petya Ferreira
 * Text Domain: vandrekalender-events
 * Domain Path: /languages
 *
 * @package Vandrekalender
 */

defined( 'ABSPATH' ) || exit;

define( 'VANDREKALENDER_EVENTS_VERSION', '1.0.0' );
define( 'VANDREKALENDER_EVENTS_DIR', plugin_dir_path( __FILE__ ) );
define( 'VANDREKALENDER_EVENTS_URL', plugin_dir_url( __FILE__ ) );

require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-roles.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-breadcrumbs.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-gpx-uploads.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-author-dashboard.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-rest-api.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-attendees.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-join-mailer.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-join.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-schema.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/trait-polylang-language.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-past-events.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-past-walks.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-month-quick-filter.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-archived-walks.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-sitemap.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-event-seo-meta.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-rank-math-analytics.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-legacy-event-urls.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-municipalities.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-utm-converter.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-wkt.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-dar.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-geocoder.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-scraper-base.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-scraper-log.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-scraper-alerts.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-scraper-scheduler.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-archive-job.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-purge-job.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-scraper-admin.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-facebook-reminder.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/class-facebook-importer.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/scrapers/class-scraper-mammut.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/scrapers/class-scraper-sportstiming.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/scrapers/class-scraper-dvl.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/scrapers/class-scraper-opdagverden.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/event/class-event.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/organiser/class-organiser.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/organiser/class-organiser-walks.php';
require_once VANDREKALENDER_EVENTS_DIR . 'includes/organiser/class-organiser-schema.php';

new Vandrekalender_Roles();
new Vandrekalender_Breadcrumbs();
new Vandrekalender_Gpx_Uploads();
new Vandrekalender_Author_Dashboard();
new Vandrekalender_Event_Rest_Api();
new Vandrekalender_Event_Attendees();
new Vandrekalender_Event_Join();
new Vandrekalender_Event_Schema();
new Vandrekalender_Event_Past_Events();
new Vandrekalender_Past_Walks();
new Vandrekalender_Archived_Walks();
new Vandrekalender_Event_Sitemap();
new Vandrekalender_Event_Seo_Meta();
new Vandrekalender_Rank_Math_Analytics();
new Vandrekalender_Legacy_Event_Urls();
new Vandrekalender_Scraper_Scheduler();
new Vandrekalender_Archive_Job();
new Vandrekalender_Scraper_Admin();
new Vandrekalender_Facebook_Importer();

/**
 * Initialize classes.
 */
\Vandrekalender\Event::instance();
\Vandrekalender\Organiser::instance();
new \Vandrekalender\Organiser_Schema();

/**
 * Inline upcoming-events counter for use inside paragraph text, where a block
 * cannot be nested. Renders the same number as the Upcoming Events Count block
 * but inherits the surrounding text colour and size.
 *
 * Usage: Over [vk_upcoming_count] ture fra hele landet.
 */
add_shortcode(
	'vk_upcoming_count',
	function () {
		$count = Vandrekalender_Event_Rest_Api::count_events(
			[ 'date_from' => current_time( 'Y-m-d' ) ]
		);

		return '<span class="vk-upcoming-count">' . esc_html( number_format_i18n( $count ) ) . '</span>';
	}
);

/**
 * Register (but don't enqueue) the filtered-count frontend script, so the
 * shortcode below can enqueue it only on pages that actually use it. Its
 * version is the build's content hash, so a changed file gets a new URL.
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		$asset_file = VANDREKALENDER_EVENTS_DIR . 'build/resources/filtered-count/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			error_log( 'Vandrekalender: build/resources/filtered-count/ is missing, so [vk_filtered_count] does not update when filters change. Run npm run build in the plugin.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- must reach the server log on production.
			return;
		}

		$asset = require $asset_file;

		wp_register_script(
			'vandrekalender-filtered-count',
			VANDREKALENDER_EVENTS_URL . 'build/resources/filtered-count/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
	}
);

/**
 * Register Swiper styles and scripts. This is currently used by slider block.
 * The version is Swiper's own; change it when the files in
 * assets/vendor/swiper/ are upgraded.
 */
add_action(
	'wp_enqueue_scripts',
	function () {
		wp_register_style(
			'swiper',
			VANDREKALENDER_EVENTS_URL . 'assets/vendor/swiper/swiper-bundle.min.css',
			[],
			'12.0.3'
		);

		wp_register_script(
			'swiper',
			VANDREKALENDER_EVENTS_URL . 'assets/vendor/swiper/swiper-bundle.min.js',
			[],
			'12.0.3',
			true
		);
	}
);

/**
 * Inline filter-reactive counter for use inside paragraph text. The script
 * hydrates every .vk-filtered-count element on the page — the number updates
 * live as filters change, while inheriting the surrounding text colour and
 * size.
 *
 * Usage: Der er [vk_filtered_count] ture.
 */
add_shortcode(
	'vk_filtered_count',
	function () {
		// Same pinned filters as the cards (an organiser page counts only its
		// organiser's walks); the script merges them over the URL's.
		$presets = Vandrekalender_Event_Rest_Api::page_presets();
		$count   = Vandrekalender_Event_Rest_Api::count_events(
			array_merge( Vandrekalender_Event_Rest_Api::filters_from_query(), $presets )
		);

		wp_enqueue_script( 'vandrekalender-filtered-count' );

		return sprintf(
			'<span class="vk-filtered-count" role="status" data-rest-url="%s" data-presets="%s">%s</span>',
			esc_attr( esc_url_raw( rest_url( 'vandrekalender/v1/events/count' ) ) ),
			esc_attr( (string) wp_json_encode( (object) $presets ) ),
			esc_html( number_format_i18n( $count ) )
		);
	}
);

/**
 * Register the `wp vandrekalender scrape` command for manual runs.
 *
 * Runs the full scraping pipeline once and logs it as a manual run, so local
 * runs (via ./scrape.sh) appear in the Scraper Log alongside production's cron
 * runs.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender scrape',
		function () {
			$entry = Vandrekalender_Scraper_Scheduler::execute( 'manual' );

			foreach ( $entry['scrapers'] as $scraper ) {
				if ( 'error' === $scraper['status'] ) {
					WP_CLI::warning( sprintf( '%s: %s', $scraper['name'], $scraper['error'] ) );
				} else {
					WP_CLI::log( sprintf( '%s: %d events', $scraper['name'], $scraper['count'] ) );
				}

				foreach ( $scraper['warnings'] as $warning ) {
					WP_CLI::warning( sprintf( '%s: %s', $scraper['name'], $warning ) );
				}
			}

			WP_CLI::success( sprintf( '%d events updated in %ss.', $entry['total'], $entry['duration'] ) );
		}
	);
}

/**
 * Register the `wp vandrekalender archive-old` command (#267).
 *
 * Runs the weekly archive job by hand: archives every published walk dated
 * before the retention cutoff that is not kept, and prints them. --dry-run
 * only prints them. A real run is recorded in the Scraper Log.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender archive-old',
		function ( $args, $assoc_args ) {
			$dry_run = isset( $assoc_args['dry-run'] );
			$result  = Vandrekalender_Archive_Job::execute( 'manual', $dry_run );

			foreach ( $result['walks'] as $walk ) {
				WP_CLI::log( sprintf( '%d  %s  %s', $walk['id'], $walk['date'], $walk['title'] ) );
			}

			foreach ( $result['failed'] as $post_id => $message ) {
				WP_CLI::warning( sprintf( '%d: %s', $post_id, $message ) );
			}

			$count = count( $result['walks'] );
			WP_CLI::success( $dry_run ? sprintf( '%d walks would be archived (dry run).', $count ) : sprintf( '%d walks archived.', $count ) );

			if ( $result['failed'] ) {
				WP_CLI::halt( 1 );
			}
		}
	);
}

/**
 * Register the `wp vandrekalender purge-archived` command (#269).
 *
 * Deletes every walk archived ARCHIVE_PURGE_YEARS ago, with its attendees
 * and the files nothing else uses, and prints the walks, the files it
 * deletes and the files it keeps with what uses them. --dry-run only
 * prints. A real run is recorded in the Scraper Log.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender purge-archived',
		function ( $args, $assoc_args ) {
			$dry_run = isset( $assoc_args['dry-run'] );
			$result  = Vandrekalender_Purge_Job::execute( 'manual', $dry_run );

			foreach ( $result['walks'] as $walk ) {
				WP_CLI::log( sprintf( 'Walk %d  archived %s  %d attendees  %s', $walk['id'], $walk['archived_at'], $walk['attendees'], $walk['title'] ) );
			}
			foreach ( $result['delete'] as $file_id => $file ) {
				WP_CLI::log( sprintf( 'Delete file %d  %s', $file_id, $file ) );
			}
			foreach ( $result['keep'] as $file_id => $kept ) {
				WP_CLI::log( sprintf( 'Keep file %d  %s  used by %s', $file_id, $kept['file'], implode( ', ', $kept['users'] ) ) );
			}
			foreach ( $result['failed'] as $id => $message ) {
				WP_CLI::warning( sprintf( '%d: %s', $id, $message ) );
			}

			$walks = count( $result['walks'] );
			$files = count( $result['delete'] );
			WP_CLI::success(
				$dry_run
					? sprintf( '%d walks and %d files would be deleted (dry run).', $walks, $files )
					: sprintf( '%d walks and %d files deleted.', $walks, $files )
			);

			if ( $result['failed'] ) {
				WP_CLI::halt( 1 );
			}
		}
	);
}

/**
 * Register the `wp vandrekalender regeocode` command.
 *
 * Repair written for the DAWA shutdown (1 October 2026), for scraped
 * events created since then:
 * - an address but no coordinates (every geocode failed): geocodes it and
 *   sets lat/lng plus the municipality (which assigns the region);
 * - coordinates but no municipality (DVL, whose reverse lookup failed):
 *   looks the municipality up from the coordinates.
 *
 * Ran on production on 9 October 2026 and kept on purpose: it only touches
 * events missing coordinates or a municipality, so it is safe to run again
 * after any future geocoder outage.
 *
 * ## OPTIONS
 *
 * [--since=<date>]
 * : Only events created on or after this date (Y-m-d). Default: 2026-10-01.
 *
 * [--dry-run]
 * : Show what would change without saving.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender regeocode',
		function ( $args, $assoc_args ) {
			$dry_run = isset( $assoc_args['dry-run'] );
			$since   = isset( $assoc_args['since'] ) ? (string) $assoc_args['since'] : '2026-10-01';

			$post_ids = get_posts(
				[
					'post_type'      => \Vandrekalender\Event::CUSTOMPOSTTYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'date_query'     => [
						[
							'after'     => $since,
							'inclusive' => true,
						],
					],
					'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- repair command run by hand, not a request-time query.
						[
							'key'   => \Vandrekalender\Event::META_SOURCE,
							'value' => 'scraped',
						],
					],
				]
			);

			$geocoder = new Vandrekalender_Geocoder();
			$fixed    = 0;
			$missed   = 0;
			$verb     = $dry_run ? 'Would fix' : 'Fixed';

			foreach ( $post_ids as $post_id ) {
				$address = trim( (string) get_post_meta( $post_id, \Vandrekalender\Event::META_ADDRESS, true ) );
				$coords  = \Vandrekalender\Event::coordinates( $post_id );

				if ( null !== $coords ) {
					if ( '' !== (string) get_post_meta( $post_id, \Vandrekalender\Event::META_MUNICIPALITY, true ) ) {
						continue;
					}
					$municipality = $geocoder->municipality_from_coords( $coords['lat'], $coords['lng'] );
					if ( '' === $municipality ) {
						WP_CLI::log( sprintf( 'No municipality %d: %s, %s', $post_id, $coords['lat'], $coords['lng'] ) );
						++$missed;
						continue;
					}
					WP_CLI::log( sprintf( '%s %d: %s, %s → %s', $verb, $post_id, $coords['lat'], $coords['lng'], $municipality ) );
					if ( ! $dry_run ) {
						update_post_meta( $post_id, \Vandrekalender\Event::META_MUNICIPALITY, $municipality );
					}
					++$fixed;
					continue;
				}

				if ( '' === $address ) {
					continue;
				}

				$geo = $geocoder->geocode( $address );
				if ( null === $geo ) {
					WP_CLI::log( sprintf( 'No match %d: %s', $post_id, $address ) );
					++$missed;
					continue;
				}

				WP_CLI::log( sprintf( '%s %d: %s → %s, %s (%s)%s', $verb, $post_id, $address, $geo['lat'], $geo['lng'], $geo['municipality'], $geo['approximate'] ? ', approximate' : '' ) );
				if ( ! $dry_run ) {
					update_post_meta( $post_id, \Vandrekalender\Event::META_LAT, $geo['lat'] );
					update_post_meta( $post_id, \Vandrekalender\Event::META_LNG, $geo['lng'] );
					update_post_meta( $post_id, \Vandrekalender\Event::META_LOCATION_APPROXIMATE, $geo['approximate'] );
					// '' would clear a municipality the post already has.
					if ( '' !== $geo['municipality'] ) {
						update_post_meta( $post_id, \Vandrekalender\Event::META_MUNICIPALITY, $geo['municipality'] );
					}
				}
				++$fixed;
			}

			foreach ( Vandrekalender_Geocoder::take_issues() as $issue ) {
				WP_CLI::warning( $issue );
			}

			WP_CLI::success( sprintf( '%d events %s, %d without a match.', $fixed, $dry_run ? 'would be fixed' : 'fixed', $missed ) );
		}
	);
}

/**
 * Register the `wp vandrekalender backfill-series-key` command.
 *
 * Sets event_series_key on scraped, unclaimed events created before the
 * meta existed, so the past-event redirect (see docs/history/past-events-brief.md)
 * can find sibling occurrences for posts scraped before this change.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender backfill-series-key',
		function ( $args, $assoc_args ) {
			$dry_run = isset( $assoc_args['dry-run'] );

			// Build the "strip a trailing date suffix" pattern from the site's
			// own month names — disambiguate_title() appended the suffix with
			// date_i18n(), so this matches whatever locale wrote the title.
			$months = [];
			for ( $m = 1; $m <= 12; $m++ ) {
				$months[] = preg_quote( date_i18n( 'F', mktime( 0, 0, 0, $m, 1 ) ), '/' );
			}
			$suffix_pattern = '/\s+–\s+\d{1,2}\.\s+(?:' . implode( '|', $months ) . ')\s+\d{4}$/u';

			$post_ids = get_posts(
				[
					'post_type'      => \Vandrekalender\Event::CUSTOMPOSTTYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off migration command, not a request-time query.
						[
							'key'   => \Vandrekalender\Event::META_SOURCE,
							'value' => 'scraped',
						],
					],
				]
			);

			$updated = 0;
			$skipped = 0;

			foreach ( $post_ids as $post_id ) {
				if ( get_post_meta( $post_id, \Vandrekalender\Event::META_CLAIMED, true ) ) {
					++$skipped;
					continue;
				}

				$source_name = (string) get_post_meta( $post_id, \Vandrekalender\Event::META_SOURCE_NAME, true );
				$base_title  = preg_replace( $suffix_pattern, '', get_the_title( $post_id ) );
				$series_key  = sanitize_title( $source_name . ' ' . $base_title );

				if ( $dry_run ) {
					WP_CLI::log( sprintf( '%d: "%s" -> %s', $post_id, $base_title, $series_key ) );
				} else {
					update_post_meta( $post_id, \Vandrekalender\Event::META_SERIES_KEY, $series_key );
				}

				++$updated;
			}

			if ( $dry_run ) {
				WP_CLI::success( sprintf( '%d scraped events would be updated, %d claimed events skipped.', $updated, $skipped ) );
			} else {
				WP_CLI::success( sprintf( '%d scraped events updated, %d claimed events skipped.', $updated, $skipped ) );
			}
		}
	);
}

/**
 * Register the `wp vandrekalender backfill-organiser` command.
 *
 * Sets the event_organiser term on scraped, unclaimed events created before
 * the taxonomy existed (#32), as upsert_event() now does on every run, and
 * lists manual and Facebook events without one, to set by hand. On platform
 * events scraped before #88 it clears the organiser name and URL when they
 * name the platform ("Sportstiming"); past ones are never scraped again.
 * A platform event without an organiser then reads it from its own page, one
 * fetch per page, also with --dry-run (#355).
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender backfill-organiser',
		function ( $args, $assoc_args ) {
			$dry_run = isset( $assoc_args['dry-run'] );

			$post_ids = get_posts(
				[
					'post_type'      => \Vandrekalender\Event::CUSTOMPOSTTYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				]
			);

			$counts    = [];
			$skipped   = 0;
			$by_hand   = 0;
			$cleared   = 0;
			$from_page = 0;
			$failed    = 0;
			$pages     = [];

			// Platform source name → scraper that reads an organiser from a page.
			$platform_scrapers = [
				Vandrekalender_Scraper_Sportstiming::SOURCE_NAME => new Vandrekalender_Scraper_Sportstiming(),
			];

			foreach ( $post_ids as $post_id ) {
				$source = (string) get_post_meta( $post_id, \Vandrekalender\Event::META_SOURCE, true );
				$terms  = wp_get_post_terms( $post_id, \Vandrekalender\Event::TAX_ORGANISER, [ 'fields' => 'names' ] );

				if ( 'scraped' !== $source || get_post_meta( $post_id, \Vandrekalender\Event::META_CLAIMED, true ) ) {
					if ( empty( $terms ) ) {
						WP_CLI::log( sprintf( 'Set by hand %d (%s): %s, organiser "%s"', $post_id, $source ? $source : 'manual', get_the_title( $post_id ), get_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_NAME, true ) ) );
						++$by_hand;
					}
					continue;
				}

				$source_name    = (string) get_post_meta( $post_id, \Vandrekalender\Event::META_SOURCE_NAME, true );
				$organiser_name = (string) get_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_NAME, true );

				// Events scraped before #88 name the platform as organiser, and
				// past ones are never scraped again: clear name and URL (the
				// platform's event page), so the page shows no organiser.
				if ( \Vandrekalender\Event::is_platform_as_organiser( $source_name, $organiser_name ) ) {
					WP_CLI::log( sprintf( 'Clear platform organiser %d: %s', $post_id, get_the_title( $post_id ) ) );
					if ( ! $dry_run ) {
						update_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_NAME, '' );
						update_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_URL, '' );
					}
					++$cleared;
				}

				// Past walks are never scraped again, so a platform walk without
				// an organiser reads it from its own page once (#355).
				if ( isset( $platform_scrapers[ $source_name ] ) && ( '' === trim( $organiser_name ) || \Vandrekalender\Event::is_platform_as_organiser( $source_name, $organiser_name ) ) ) {
					$page_url = strtok( (string) get_post_meta( $post_id, \Vandrekalender\Event::META_SOURCE_URL, true ), '#' );
					if ( $page_url ) {
						if ( ! isset( $pages[ $page_url ] ) ) {
							$pages[ $page_url ] = $platform_scrapers[ $source_name ]->organiser_from_page( $page_url );
						}
						$found = $pages[ $page_url ];
						if ( null === $found ) {
							WP_CLI::warning( sprintf( 'Could not load the page of %d (%s): %s', $post_id, get_the_title( $post_id ), $page_url ) );
							++$failed;
						} elseif ( '' !== $found['name'] ) {
							WP_CLI::log( sprintf( 'Organiser from page %d: %s → %s', $post_id, get_the_title( $post_id ), $found['name'] ) );
							if ( ! $dry_run ) {
								update_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_NAME, $found['name'] );
								update_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_URL, $found['url'] );
							}
							$organiser_name = $found['name'];
							++$from_page;
						}
					}
				}

				$organiser = \Vandrekalender\Event::organiser_term_for_source( $source_name, $organiser_name );
				if ( '' === $organiser ) {
					++$skipped;
					continue;
				}

				if ( ! $dry_run ) {
					wp_set_object_terms( $post_id, [ $organiser ], \Vandrekalender\Event::TAX_ORGANISER );
				}
				$counts[ $organiser ] = ( $counts[ $organiser ] ?? 0 ) + 1;
			}

			foreach ( $counts as $organiser => $count ) {
				WP_CLI::log( sprintf( '%s: %d events', $organiser, $count ) );
			}

			WP_CLI::success(
				sprintf(
					'%d scraped events %s, %d from sources without an organiser term, %d to set by hand, %d platform organisers %s, %d organisers %s from their page, %d pages failed to load.',
					array_sum( $counts ),
					$dry_run ? 'would get a term' : 'got a term',
					$skipped,
					$by_hand,
					$cleared,
					$dry_run ? 'to clear' : 'cleared',
					$from_page,
					$dry_run ? 'to read' : 'read',
					$failed
				)
			);
		}
	);
}

/**
 * Register the `wp vandrekalender restore-past-drafts` command.
 *
 * Republishes scraped, unclaimed past events that cleanup_past_events()
 * drafted before it was removed (see docs/history/past-events-brief.md) — that
 * method drafted every unclaimed scraped event more than a week past its
 * date, turning already-indexed URLs into 404s. A draft whose event_date
 * is on or after its own post_modified date was drafted for a different
 * reason (cancelled at the source, via unpublish_stale_events()) and is
 * left alone.
 *
 * With `--same-day` it instead takes the drafts that sweep made on the walk's
 * own day (post_modified date equals event_date): the sweep used to draft a
 * walk the day it happened, because sources drop it from the listing that
 * day (#350). Those are republished; every other draft is left alone.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'vandrekalender restore-past-drafts',
		function ( $args, $assoc_args ) {
			$dry_run  = isset( $assoc_args['dry-run'] );
			$same_day = isset( $assoc_args['same-day'] );
			$today    = current_time( 'Y-m-d' );

			$candidates = get_posts(
				[
					'post_type'      => \Vandrekalender\Event::CUSTOMPOSTTYPE,
					'post_status'    => 'draft',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one-off migration command, not a request-time query.
						[
							'key'   => \Vandrekalender\Event::META_SOURCE,
							'value' => 'scraped',
						],
						[
							'key'     => \Vandrekalender\Event::META_DATE,
							'value'   => $today,
							'compare' => '<',
							'type'    => 'DATE',
						],
					],
				]
			);

			$restored          = 0;
			$skipped_claimed   = 0;
			$skipped_cancelled = 0;
			$slug_changes      = [];
			$sample            = [];

			foreach ( $candidates as $post_id ) {
				if ( get_post_meta( $post_id, \Vandrekalender\Event::META_CLAIMED, true ) ) {
					WP_CLI::log( sprintf( 'Skipped %d: claimed', $post_id ) );
					++$skipped_claimed;
					continue;
				}

				$post          = get_post( $post_id );
				$event_date    = (string) get_post_meta( $post_id, \Vandrekalender\Event::META_DATE, true );
				$modified_date = substr( $post->post_modified, 0, 10 );
				$days_after    = ( strtotime( $modified_date ) - strtotime( $event_date ) ) / DAY_IN_SECONDS;

				if ( $same_day ) {
					// Drafted by the removal sweep on the walk's own day (#350).
					if ( 0.0 !== (float) $days_after ) {
						WP_CLI::log( sprintf( 'Skipped %d: not drafted on its own day (event_date %s, modified %s)', $post_id, $event_date, $modified_date ) );
						++$skipped_cancelled;
						continue;
					}
					WP_CLI::log( sprintf( 'Same day %d: event_date %s', $post_id, $event_date ) );
				} elseif ( $days_after < 6 ) {
					// Cleanup drafted 7+ days after the event. A draft whose event_date
					// is on or after its own last-modified date wasn't touched by
					// cleanup — it was drafted as cancelled — so leave it alone.
					WP_CLI::log( sprintf( 'Skipped %d: cancelled, not cleanup (event_date %s, modified %s)', $post_id, $event_date, $modified_date ) );
					++$skipped_cancelled;
					continue;
				}

				if ( $dry_run ) {
					$sample[] = $post_id;
					++$restored;
					continue;
				}

				$original_slug = $post->post_name;

				wp_update_post(
					[
						'ID'          => $post_id,
						'post_status' => 'publish',
					]
				);

				$new_slug = get_post_field( 'post_name', $post_id );

				if ( $new_slug !== $original_slug ) {
					$slug_changes[] = [ $post_id, $original_slug, $new_slug ];
				}

				++$restored;
			}

			if ( $dry_run && $sample ) {
				WP_CLI::log( 'Sample: ' . implode( ', ', array_slice( $sample, 0, 10 ) ) );
			}

			foreach ( $slug_changes as $change ) {
				WP_CLI::warning( sprintf( 'Post %d slug changed on restore: "%s" -> "%s"', $change[0], $change[1], $change[2] ) );
			}

			WP_CLI::success(
				sprintf(
					'%d events %s, %d skipped (not matching), %d skipped (claimed).',
					$restored,
					$dry_run ? 'would be restored' : 'restored',
					$skipped_cancelled,
					$skipped_claimed
				)
			);
		}
	);
}

/**
 * Fall back to the admin address when WordPress's default From is invalid.
 *
 * The default From is `wordpress@` + the site host (minus a leading `www.`). On
 * a real domain that is already a valid address and this filter is a no-op —
 * production keeps sending as `wordpress@allevandreture.dk`, unchanged. Locally
 * the host is `localhost`, so the default becomes `wordpress@localhost`: no TLD,
 * which PHPMailer rejects outright, and every core email (password reset,
 * new-user notification) fails before it can reach Mailpit. Swapping in the
 * admin address — which always carries a real domain — makes those mails
 * deliverable in local dev without altering production behaviour.
 *
 * Runs at priority 1 so a mail-transport plugin (FluentSMTP) setting its own
 * From at the default priority still wins. The join emails set their own From
 * (see class-event-join-mailer.php) and never depend on this.
 *
 * @param string $from The From address WordPress computed.
 * @return string A valid From address.
 */
add_filter(
	'wp_mail_from',
	function ( $from ) {
		return is_email( $from ) ? $from : get_option( 'admin_email' );
	},
	1
);

register_activation_hook( __FILE__, [ 'Vandrekalender_Scraper_Scheduler', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'Vandrekalender_Scraper_Scheduler', 'deactivate' ] );
register_deactivation_hook( __FILE__, [ 'Vandrekalender_Archive_Job', 'deactivate' ] );

/**
 * Flush rewrite rules automatically when any custom rewrite slug changes.
 *
 * WordPress only regenerates permalink rewrite rules when flush_rewrite_rules()
 * runs — normally a manual "Save" on Settings → Permalinks. A file-sync deploy
 * flushes nothing, so a changed CPT or taxonomy slug 404s until someone flushes
 * by hand. This builds a signature from every non-core post type and taxonomy's
 * rewrite config (plus the plugin version) and flushes once whenever it changes.
 * It costs nothing on normal requests, self-heals after any deploy that alters a
 * slug, and needs no edits when new post types or taxonomies are added.
 *
 * Runs on init at priority 99, after all post types and taxonomies register.
 *
 * @return void
 */
function vandrekalender_events_maybe_flush_rewrite_rules() {
	$signature = [ 'version' => VANDREKALENDER_EVENTS_VERSION ];

	foreach ( get_post_types( [ '_builtin' => false ], 'objects' ) as $post_type ) {
		$signature['cpt'][ $post_type->name ] = [ $post_type->rewrite, $post_type->has_archive ];
	}

	foreach ( get_taxonomies( [ '_builtin' => false ], 'objects' ) as $taxonomy ) {
		$signature['tax'][ $taxonomy->name ] = $taxonomy->rewrite;
	}

	if ( isset( $signature['cpt'] ) ) {
		ksort( $signature['cpt'] );
	}
	if ( isset( $signature['tax'] ) ) {
		ksort( $signature['tax'] );
	}

	$encoded = wp_json_encode( $signature );
	$option  = 'vandrekalender_events_rewrite_signature';

	if ( get_option( $option ) !== $encoded ) {
		flush_rewrite_rules();
		update_option( $option, $encoded );
	}
}
add_action( 'init', 'vandrekalender_events_maybe_flush_rewrite_rules', 99 );
