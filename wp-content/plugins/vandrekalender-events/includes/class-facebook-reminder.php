<?php

defined( 'ABSPATH' ) || exit;

/**
 * Emails a reminder every two weeks to collect walks from Facebook groups.
 *
 * Group event lists only show for logged-in people and Meta closed the Groups
 * API, so the collecting stays manual (see Vandrekalender_Facebook_Importer).
 * This class only makes sure it is not forgotten: on a Monday, when at least
 * 14 days have passed since both the last reminder and the last import, it
 * emails the groups' links and the steps to the scraper alert address.
 *
 * The groups are a setting (Events → Add from Facebook), not code: the repo is
 * public. Like the scraper alerts, the reminder runs only where scraping is on
 * (production). Issue #164.
 *
 * @package Vandrekalender
 */
class Vandrekalender_Facebook_Reminder {

	const CRON_HOOK       = 'vandrekalender_facebook_reminder';
	const GROUPS_OPTION   = 'vandrekalender_facebook_groups';
	const LAST_IMPORT     = 'vandrekalender_facebook_last_import';
	const LAST_REMINDER   = 'vandrekalender_facebook_last_reminder';
	const STARTED_OPTION  = 'vandrekalender_facebook_reminders_started';
	const RETRY_OPTION    = 'vandrekalender_facebook_reminder_retry';
	const MIN_DAYS        = 14;
	const SEND_HOUR       = 8;
	const GROUPS_ACTION   = 'vk_facebook_groups';
	const MONDAY_ISO_DAY  = 1;
	const GROUP_URL_REGEX = '~^https://(?:www\.|m\.|web\.)?facebook\.com/groups/([^/?#\s]+)~i';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( self::CRON_HOOK, [ __CLASS__, 'run' ] );
		add_action( 'init', [ __CLASS__, 'reconcile_schedule' ] );
		add_action( 'admin_post_' . self::GROUPS_ACTION, [ $this, 'handle_save_groups' ] );
	}

	/**
	 * Schedule the daily check where scraping is on, and clear it elsewhere.
	 *
	 * @return void
	 */
	public static function reconcile_schedule(): void {
		if ( Vandrekalender_Scraper_Scheduler::scraping_enabled() ) {
			if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
				$next = ( new DateTimeImmutable( 'now', wp_timezone() ) )->setTime( self::SEND_HOUR, 0, 0 );
				if ( $next <= new DateTimeImmutable( 'now', wp_timezone() ) ) {
					$next = $next->modify( '+1 day' );
				}
				wp_schedule_event( $next->getTimestamp(), 'daily', self::CRON_HOOK );
			}
		} elseif ( wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}

	/**
	 * Parse the groups field: one group per line, a name and its link.
	 *
	 * Only https://www.facebook.com/groups/… links are accepted (also m. and
	 * web.). A line without a name uses the group's id or slug as the name.
	 * Duplicate groups are dropped.
	 *
	 * @param string $text The textarea value.
	 * @return array{groups: array<int, array{name: string, url: string}>, invalid: int} The valid groups (link normalised) and the number of lines that were not valid.
	 */
	public static function parse_groups( string $text ): array {
		$groups  = [];
		$invalid = 0;
		$seen    = [];

		foreach ( preg_split( '/\R/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}

			if ( ! preg_match( '~^(.*?)\s*(\S+)$~u', $line, $parts ) || ! preg_match( self::GROUP_URL_REGEX, $parts[2], $match ) ) {
				++$invalid;
				continue;
			}

			$slug = strtolower( $match[1] );
			if ( isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;

			$name = trim( sanitize_text_field( $parts[1] ), " \t-–—|:" );

			$groups[] = [
				'name' => '' !== $name ? $name : $match[1],
				'url'  => 'https://www.facebook.com/groups/' . $match[1] . '/',
			];
		}

		return [
			'groups'  => $groups,
			'invalid' => $invalid,
		];
	}

	/**
	 * The saved groups.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	public static function get_groups(): array {
		$groups = get_option( self::GROUPS_OPTION, [] );
		return is_array( $groups ) ? $groups : [];
	}

	/**
	 * The groups as the field's text, one "name link" per line.
	 *
	 * @return string
	 */
	public static function groups_as_text(): string {
		$lines = [];
		foreach ( self::get_groups() as $group ) {
			$lines[] = $group['name'] . ' ' . $group['url'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Whether the reminder is due.
	 *
	 * On a Monday, with at least one group, and at least 14 days since both
	 * the last reminder and the last import (or none ever). When the last
	 * email failed ($retry), any day counts, so it is tried again the next day.
	 *
	 * @param string $today         Today as Y-m-d.
	 * @param int    $group_count   Number of groups filled in.
	 * @param string $last_reminder Date of the last sent reminder (Y-m-d), or ''.
	 * @param string $last_import   Date of the last import that created a draft (Y-m-d), or ''.
	 * @param bool   $retry         Whether the last attempt failed.
	 * @return bool
	 */
	public static function is_time( string $today, int $group_count, string $last_reminder, string $last_import, bool $retry = false ): bool {
		if ( $group_count < 1 ) {
			return false;
		}

		$now = new DateTimeImmutable( $today );

		foreach ( [ $last_reminder, $last_import ] as $date ) {
			if ( '' !== $date && $now->diff( new DateTimeImmutable( $date ) )->days < self::MIN_DAYS ) {
				return false;
			}
		}

		return $retry || (int) $now->format( 'N' ) === self::MONDAY_ISO_DAY;
	}

	/**
	 * Remember that an import created drafts, which postpones the reminder.
	 *
	 * @return void
	 */
	public static function record_import(): void {
		update_option( self::LAST_IMPORT, current_time( 'Y-m-d' ), false );
	}

	/**
	 * Cron entry point: send the reminder when it is time.
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( ! Vandrekalender_Scraper_Scheduler::scraping_enabled() ) {
			return;
		}

		$groups = self::get_groups();
		$today  = current_time( 'Y-m-d' );

		if ( ! self::is_time(
			$today,
			count( $groups ),
			(string) get_option( self::LAST_REMINDER, '' ),
			(string) get_option( self::LAST_IMPORT, '' ),
			(bool) get_option( self::RETRY_OPTION, false )
		) ) {
			return;
		}

		$started = (string) get_option( self::STARTED_OPTION, '' );
		if ( '' === $started ) {
			$started = $today;
		}

		$email = self::build_email(
			[
				'groups'          => $groups,
				'import_url'      => admin_url( 'edit.php?post_type=' . \Vandrekalender\Event::CUSTOMPOSTTYPE . '&page=' . Vandrekalender_Facebook_Importer::PAGE_SLUG ),
				'last_import'     => (string) get_option( self::LAST_IMPORT, '' ),
				'drafts'          => self::count_events( 'draft' ),
				'published_14'    => self::count_events( 'publish', gmdate( 'Y-m-d', strtotime( $today . ' -' . self::MIN_DAYS . ' days' ) ) ),
				'published_since' => self::count_events( 'publish', $started ),
				'since'           => $started,
			]
		);

		$site    = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$to      = (string) apply_filters( 'vandrekalender_scraper_alert_email', Vandrekalender_Scraper_Alerts::EMAIL );
		$headers = [ sprintf( 'From: %s <%s>', $site, get_option( 'admin_email' ) ) ];

		if ( wp_mail( $to, $email['subject'], $email['body'], $headers ) ) {
			update_option( self::LAST_REMINDER, $today, false );
			update_option( self::STARTED_OPTION, $started, false );
			delete_option( self::RETRY_OPTION );
		} else {
			// Try again tomorrow.
			update_option( self::RETRY_OPTION, true, false );
		}
	}

	/**
	 * Count Facebook events with a status, optionally published since a date.
	 *
	 * @param string $status Post status.
	 * @param string $since  Y-m-d, or '' for all.
	 * @return int
	 */
	private static function count_events( string $status, string $since = '' ): int {
		$args = [
			'post_type'      => \Vandrekalender\Event::CUSTOMPOSTTYPE,
			'post_status'    => $status,
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- runs once every two weeks.
				[
					'key'   => \Vandrekalender\Event::META_SOURCE,
					'value' => 'facebook',
				],
			],
		];

		if ( '' !== $since ) {
			$args['date_query'] = [
				[
					'after'     => $since,
					'inclusive' => true,
				],
			];
		}

		return count( get_posts( $args ) );
	}

	/**
	 * Build the reminder email.
	 *
	 * @param array $data {
	 *     What the email shows.
	 *
	 *     @type array<int, array{name: string, url: string}> $groups          The groups.
	 *     @type string $import_url      Link to the Add from Facebook screen.
	 *     @type string $last_import     Date of the last import (Y-m-d), or ''.
	 *     @type int    $drafts          Facebook drafts waiting.
	 *     @type int    $published_14    Facebook walks published in the last 14 days.
	 *     @type int    $published_since Facebook walks published since the reminders started.
	 *     @type string $since           Date the reminders started (Y-m-d).
	 * }
	 * @return array{subject: string, body: string}
	 */
	public static function build_email( array $data ): array {
		$lines = [];

		$lines[] = __( 'Time to add walks from your Facebook groups. Open each group\'s events:', 'vandrekalender-events' );
		$lines[] = '';
		foreach ( $data['groups'] as $group ) {
			$lines[] = '- ' . $group['name'] . ': ' . rtrim( $group['url'], '/' ) . '/events';
		}
		$lines[] = '';

		$lines[] = __( 'Steps:', 'vandrekalender-events' );
		$lines[] = '1. ' . __( 'Open the group\'s events on Facebook.', 'vandrekalender-events' );
		$lines[] = '2. ' . __( 'Scroll so the events you want are loaded.', 'vandrekalender-events' );
		$lines[] = '3. ' . __( 'Click the bookmarklet "Collect Facebook event links".', 'vandrekalender-events' );
		$lines[] = '4. ' . __( 'Paste the links into Add from Facebook.', 'vandrekalender-events' );
		$lines[] = '5. ' . __( 'Complete the drafts and publish them.', 'vandrekalender-events' );
		$lines[] = '';

		/* translators: %s: URL of the Add from Facebook admin screen. */
		$lines[] = sprintf( __( 'Add from Facebook: %s', 'vandrekalender-events' ), $data['import_url'] );
		$lines[] = '';

		$lines[] = '' !== $data['last_import']
			/* translators: %s: date. */
			? sprintf( __( 'Last import: %s', 'vandrekalender-events' ), $data['last_import'] )
			: __( 'Last import: none yet', 'vandrekalender-events' );
		/* translators: %d: number of drafts. */
		$lines[] = sprintf( _n( 'Facebook drafts waiting: %d', 'Facebook drafts waiting: %d', (int) $data['drafts'], 'vandrekalender-events' ), (int) $data['drafts'] );
		/* translators: %d: number of walks. */
		$lines[] = sprintf( _n( 'Walks from Facebook published in the last 14 days: %d', 'Walks from Facebook published in the last 14 days: %d', (int) $data['published_14'], 'vandrekalender-events' ), (int) $data['published_14'] );
		/* translators: 1: number of walks, 2: date. */
		$lines[] = sprintf( __( 'Walks from Facebook published since the reminders started (%2$s): %1$d', 'vandrekalender-events' ), (int) $data['published_since'], $data['since'] );
		$lines[] = '';
		$lines[] = __( 'You get this email on a Monday when two weeks have passed since the last reminder and the last import. This is a trial: the email shows whether the routine is worth keeping.', 'vandrekalender-events' );

		return [
			'subject' => __( 'Facebook scraper: time to add walks from your groups', 'vandrekalender-events' ),
			'body'    => implode( "\n", $lines ),
		];
	}

	/**
	 * Save the groups field from the Add from Facebook screen.
	 *
	 * @return void
	 */
	public function handle_save_groups(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change the Facebook groups.', 'vandrekalender-events' ) );
		}

		check_admin_referer( self::GROUPS_ACTION );

		$raw    = isset( $_POST['vk_fb_groups'] ) ? sanitize_textarea_field( wp_unslash( $_POST['vk_fb_groups'] ) ) : '';
		$parsed = self::parse_groups( $raw );

		update_option( self::GROUPS_OPTION, $parsed['groups'], false );

		$args = [ 'vk_fb_groups_saved' => count( $parsed['groups'] ) ];
		if ( $parsed['invalid'] > 0 ) {
			$args['vk_fb_groups_invalid'] = $parsed['invalid'];
		}

		wp_safe_redirect(
			add_query_arg(
				$args,
				admin_url( 'edit.php?post_type=' . \Vandrekalender\Event::CUSTOMPOSTTYPE . '&page=' . Vandrekalender_Facebook_Importer::PAGE_SLUG )
			)
		);
		exit;
	}

	/**
	 * Render the groups form and its saved/invalid notice.
	 *
	 * @return void
	 */
	public function render_settings(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only counters from our own redirect.
		$saved   = isset( $_GET['vk_fb_groups_saved'] ) ? absint( wp_unslash( $_GET['vk_fb_groups_saved'] ) ) : null;
		$invalid = isset( $_GET['vk_fb_groups_invalid'] ) ? absint( wp_unslash( $_GET['vk_fb_groups_invalid'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( null !== $saved ) {
			/* translators: %d: number of groups. */
			$message = sprintf( _n( '%d group saved.', '%d groups saved.', $saved, 'vandrekalender-events' ), $saved );
			if ( $invalid > 0 ) {
				/* translators: %d: number of lines. */
				$message .= ' ' . sprintf( _n( '%d line was skipped: it was not a https://www.facebook.com/groups/… link.', '%d lines were skipped: they were not https://www.facebook.com/groups/… links.', $invalid, 'vandrekalender-events' ), $invalid );
			}
			echo '<div class="notice ' . esc_attr( $invalid > 0 ? 'notice-warning' : 'notice-success' ) . '"><p>' . esc_html( $message ) . '</p></div>';
		}

		echo '<hr />';
		echo '<h2>' . esc_html__( 'Facebook groups for the reminder', 'vandrekalender-events' ) . '</h2>';
		echo '<p>' . esc_html__( 'Every second Monday an email reminds you to collect walks from these groups, unless you imported walks in the last two weeks. One group per line: a name and its link (https://www.facebook.com/groups/…). No groups, no email.', 'vandrekalender-events' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::GROUPS_ACTION ) . '" />';
		wp_nonce_field( self::GROUPS_ACTION );
		echo '<p><label class="screen-reader-text" for="vk-fb-groups">' . esc_html__( 'Facebook groups, one per line', 'vandrekalender-events' ) . '</label>';
		echo '<textarea id="vk-fb-groups" name="vk_fb_groups" class="large-text code" rows="5" placeholder="Name https://www.facebook.com/groups/…">' . esc_textarea( self::groups_as_text() ) . '</textarea></p>';
		submit_button( __( 'Save groups', 'vandrekalender-events' ), 'secondary', 'submit', false );
		echo '</form>';
	}
}
