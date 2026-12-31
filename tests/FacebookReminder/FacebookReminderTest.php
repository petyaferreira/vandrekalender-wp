<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The Facebook reminder email (#164): when it is due, which group links are
 * accepted, and what the email says.
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

/**
 * Vandrekalender_Facebook_Reminder.
 */
class FacebookReminderTest extends TestCase {

	/**
	 * A Monday.
	 */
	private const MONDAY = '2026-12-28';

	/**
	 * Never sent and never imported: due on a Monday.
	 */
	public function test_due_when_never_sent(): void {
		$this->assertTrue( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 1, '', '' ) );
	}

	/**
	 * Only on a Monday.
	 */
	public function test_not_due_on_other_days(): void {
		$this->assertFalse( Vandrekalender_Facebook_Reminder::is_time( '2026-12-29', 1, '', '' ) );
	}

	/**
	 * 13 days since the last reminder is too soon, 14 is enough.
	 */
	public function test_13_and_14_days_since_the_last_reminder(): void {
		$this->assertFalse( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 1, '2026-12-15', '' ), '13 days.' );
		$this->assertTrue( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 1, '2026-12-14', '' ), '14 days.' );
	}

	/**
	 * A recent import postpones the reminder.
	 */
	public function test_recent_import_postpones_it(): void {
		$this->assertFalse( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 1, '2026-11-01', '2026-12-21' ), '7 days.' );
		$this->assertFalse( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 1, '2026-11-01', '2026-12-15' ), '13 days.' );
		$this->assertTrue( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 1, '2026-11-01', '2026-12-14' ), '14 days.' );
	}

	/**
	 * No groups, no email.
	 */
	public function test_no_groups_no_email(): void {
		$this->assertFalse( Vandrekalender_Facebook_Reminder::is_time( self::MONDAY, 0, '', '' ) );
	}

	/**
	 * After a failed email it is tried again the next day, not only on a Monday.
	 */
	public function test_failed_email_is_retried_the_next_day(): void {
		$this->assertTrue( Vandrekalender_Facebook_Reminder::is_time( '2026-12-29', 1, '2026-12-01', '', true ) );
		$this->assertFalse( Vandrekalender_Facebook_Reminder::is_time( '2026-12-29', 0, '', '', true ), 'Still no groups.' );
	}

	/**
	 * Only https://www.facebook.com/groups/ links are accepted.
	 */
	public function test_group_links(): void {
		$text = implode(
			"\n",
			[
				'Vandreture i Danmark https://www.facebook.com/groups/123456/?ref=x',
				'  https://m.facebook.com/groups/dvl.group  ',
				'Event https://www.facebook.com/events/123',
				'Evil http://www.facebook.com/groups/1',
				'Evil https://facebook.com.evil.com/groups/1',
				'Evil https://example.com/?u=https://www.facebook.com/groups/1',
				'No link at all',
				'',
				'Same group https://www.facebook.com/groups/123456',
			]
		);

		$parsed = Vandrekalender_Facebook_Reminder::parse_groups( $text );

		$this->assertSame(
			[
				[
					'name' => 'Vandreture i Danmark',
					'url'  => 'https://www.facebook.com/groups/123456/',
				],
				[
					'name' => 'dvl.group',
					'url'  => 'https://www.facebook.com/groups/dvl.group/',
				],
			],
			$parsed['groups']
		);
		$this->assertSame( 5, $parsed['invalid'] );
	}

	/**
	 * The email: subject, group links, steps, import link and the numbers.
	 */
	public function test_email_text(): void {
		$email = Vandrekalender_Facebook_Reminder::build_email(
			[
				'groups'          => [
					[
						'name' => 'Vandreture i Danmark',
						'url'  => 'https://www.facebook.com/groups/123456/',
					],
				],
				'import_url'      => 'https://example.test/wp-admin/edit.php?page=import',
				'last_import'     => '2026-11-30',
				'drafts'          => 3,
				'published_14'    => 1,
				'published_since' => 7,
				'since'           => '2026-12-14',
			]
		);

		$this->assertStringStartsWith( 'Facebook scraper', $email['subject'] );
		$body = $email['body'];
		$this->assertStringContainsString( '- Vandreture i Danmark: https://www.facebook.com/groups/123456/events', $body );
		$this->assertStringContainsString( '1. Open the group', $body );
		$this->assertStringContainsString( '5. Complete the drafts and publish them.', $body );
		$this->assertStringContainsString( 'Add from Facebook: https://example.test/wp-admin/edit.php?page=import', $body );
		$this->assertStringContainsString( 'Last import: 2026-11-30', $body );
		$this->assertStringContainsString( 'Facebook drafts waiting: 3', $body );
		$this->assertStringContainsString( 'in the last 14 days: 1', $body );
		$this->assertStringContainsString( 'since the reminders started (2026-12-14): 7', $body );
	}

	/**
	 * No import yet is said so.
	 */
	public function test_email_without_a_last_import(): void {
		$email = Vandrekalender_Facebook_Reminder::build_email(
			[
				'groups'          => [],
				'import_url'      => 'https://example.test/',
				'last_import'     => '',
				'drafts'          => 0,
				'published_14'    => 0,
				'published_since' => 0,
				'since'           => '2026-12-28',
			]
		);

		$this->assertStringContainsString( 'Last import: none yet', $email['body'] );
	}
}
