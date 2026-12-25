<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- PHPUnit needs the file named like the class.
/**
 * The image in the FAQ pattern.
 *
 * @package Vandrekalender
 */

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/wp-content/themes/vandrekalender-theme/inc/faq-image.php';

/**
 * The Om image on organiser pages loads lazily (#362).
 */
class FaqImageTest extends TestCase {

	/**
	 * The markup an Image block prints, as WordPress core would hand it over.
	 */
	private const IMAGE = '<figure class="wp-block-image size-large vk-faq__image"><img fetchpriority="high" decoding="async" width="1024" height="341" src="a.jpg" alt=""/></figure>';

	/**
	 * The Om image gets loading="lazy" and loses fetchpriority="high".
	 */
	public function test_om_image_is_lazy_without_high_priority(): void {
		$html = vandrekalender_faq_image_lazy( self::IMAGE, [ 'attrs' => [ 'className' => 'vk-faq__image' ] ] );

		$this->assertStringContainsString( 'loading="lazy"', $html );
		$this->assertStringNotContainsString( 'fetchpriority', $html );
		$this->assertStringContainsString( 'src="a.jpg"', $html );
	}

	/**
	 * An existing loading attribute is replaced, not doubled.
	 */
	public function test_existing_loading_attribute_is_replaced(): void {
		$html = vandrekalender_faq_image_lazy(
			'<figure><img loading="eager" src="a.jpg"/></figure>',
			[ 'attrs' => [ 'className' => 'is-style-x vk-faq__image' ] ]
		);

		$this->assertSame( 1, substr_count( $html, 'loading=' ) );
		$this->assertStringContainsString( 'loading="lazy"', $html );
	}

	/**
	 * Other images keep what WordPress gave them.
	 */
	public function test_other_images_are_untouched(): void {
		$this->assertSame( self::IMAGE, vandrekalender_faq_image_lazy( self::IMAGE, [ 'attrs' => [ 'className' => 'hero' ] ] ) );
		$this->assertSame( self::IMAGE, vandrekalender_faq_image_lazy( self::IMAGE, [ 'attrs' => [] ] ) );
	}
}
