<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The excerpt in the organiser hero (#329).
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;
use Vandrekalender\Organiser;

/**
 * Organiser::excerpt_attrs().
 */
class OrganiserExcerptTest extends TestCase {

	/**
	 * A hand-written excerpt is not cut, and the "read more" text is dropped.
	 */
	public function test_hand_written_excerpt_is_shown_whole_without_read_more(): void {
		$this->assertSame(
			[
				'textAlign'     => 'left',
				'excerptLength' => Organiser::EXCERPT_WORDS,
			],
			Organiser::excerpt_attrs(
				[
					'textAlign' => 'left',
					'moreText'  => 'Læs mere',
				],
				true
			)
		);
	}

	/**
	 * Without a hand-written excerpt, the word limit stays; the link still goes.
	 */
	public function test_generated_excerpt_keeps_its_limit(): void {
		$this->assertSame(
			[ 'excerptLength' => 30 ],
			Organiser::excerpt_attrs(
				[
					'excerptLength' => 30,
					'moreText'      => 'Læs mere',
				],
				false
			)
		);
		$this->assertSame( [], Organiser::excerpt_attrs( [], false ) );
	}
}
