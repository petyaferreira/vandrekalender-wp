<?php
/**
 * Loads plugin classes without WordPress.
 *
 * The tests run in about a second with no database, Docker or network, so
 * ./validate.sh can run them on every change. WordPress functions the tested
 * code calls are replaced by the small stand-ins in wp-stubs.php; anything the
 * stand-ins do not cover fails with "Call to undefined function", which is the
 * signal to add one (or to test that code another way).
 *
 * @package Vandrekalender
 */

require __DIR__ . '/../vendor/autoload.php';

define( 'ABSPATH', __DIR__ . '/' );

require __DIR__ . '/wp-stubs.php';
require __DIR__ . '/class-wp-error.php';
require __DIR__ . '/fakes/class-vandrekalender-geocoder.php';
require __DIR__ . '/fakes/rank-math.php';

define( 'VANDREKALENDER_EVENTS_DIR', __DIR__ . '/../wp-content/plugins/vandrekalender-events/' );
define( 'VANDREKALENDER_TEST_INCLUDES', VANDREKALENDER_EVENTS_DIR . 'includes' );

require VANDREKALENDER_TEST_INCLUDES . '/event/class-event.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-wkt.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-dar.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-breadcrumbs.php';
require VANDREKALENDER_TEST_INCLUDES . '/organiser/class-organiser.php';
require VANDREKALENDER_TEST_INCLUDES . '/organiser/class-organiser-walks.php';
require VANDREKALENDER_TEST_INCLUDES . '/organiser/class-organiser-schema.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-municipalities.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-scraper-base.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-scraper-alerts.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-scraper-admin.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-event-rest-api.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-past-walks.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-event-seo-meta.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-month-quick-filter.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-archived-walks.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-archive-job.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-purge-job.php';
require VANDREKALENDER_TEST_INCLUDES . '/trait-polylang-language.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-event-past-events.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-event-join.php';
require VANDREKALENDER_TEST_INCLUDES . '/class-rank-math-analytics.php';
require VANDREKALENDER_TEST_INCLUDES . '/scrapers/class-scraper-dvl.php';
require VANDREKALENDER_TEST_INCLUDES . '/scrapers/class-scraper-mammut.php';
require VANDREKALENDER_TEST_INCLUDES . '/scrapers/class-scraper-opdagverden.php';
require VANDREKALENDER_TEST_INCLUDES . '/scrapers/class-scraper-sportstiming.php';

require __DIR__ . '/fakes/class-test-scraper-dvl.php';
require __DIR__ . '/fakes/class-test-scraper-mammut.php';
require __DIR__ . '/fakes/class-test-scraper-opdagverden.php';
require __DIR__ . '/fakes/class-test-scraper-sportstiming.php';
