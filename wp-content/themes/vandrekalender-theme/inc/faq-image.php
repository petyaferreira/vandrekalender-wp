<?php
/**
 * The image in the FAQ pattern's "Om …" column.
 *
 * @package Vandrekalender
 */

defined( 'ABSPATH' ) || exit;

/**
 * Load the FAQ pattern's image lazily, never with high priority.
 *
 * The image sits below the fold on organiser pages (hero, stats and walk list
 * come first). WordPress gives fetchpriority="high" to the first large image in
 * the content, and the dynamic blocks above it print no <img> in the content,
 * so without this the browser fetches the Om image before the images the
 * visitor sees first. An image that already has loading="lazy" is left out of
 * the high priority treatment.
 *
 * @param string               $block_content The rendered Image block.
 * @param array<string, mixed> $block         The parsed block.
 * @return string The block with loading="lazy" and without fetchpriority.
 */
function vandrekalender_faq_image_lazy( string $block_content, array $block ): string {
	$class_name = $block['attrs']['className'] ?? '';

	if ( ! is_string( $class_name ) || ! in_array( 'vk-faq__image', explode( ' ', $class_name ), true ) ) {
		return $block_content;
	}

	return (string) preg_replace_callback(
		'/<img\b[^>]*>/i',
		static function ( array $matches ): string {
			$tag = (string) preg_replace( '/\s+(?:fetchpriority|loading)=(?:"[^"]*"|\'[^\']*\')/i', '', $matches[0] );

			return (string) preg_replace( '/^<img\b/i', '<img loading="lazy"', $tag, 1 );
		},
		$block_content,
		1
	);
}
