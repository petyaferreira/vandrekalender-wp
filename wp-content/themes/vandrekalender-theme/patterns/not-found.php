<?php
/**
 * Title: Not found
 * Slug: vandrekalender-theme/not-found
 * Inserter: no
 * Description: The drawing, message and link on the 404 page (404.html). Also shown for an archived walk (410).
 *
 * @package vandrekalender-theme
 */

?>
<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|medium","padding":{"top":"var:preset|spacing|extra-large","bottom":"var:preset|spacing|extra-large"}}},"layout":{"type":"constrained","contentSize":"600px"}} -->
<div class="wp-block-group" style="padding-top:var(--wp--preset--spacing--extra-large);padding-bottom:var(--wp--preset--spacing--extra-large)"><!-- wp:html -->
<div class="vk-not-found__drawing">
	<?php
	/* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme-owned SVG file. */
	echo vandrekalender_inline_svg( 'assets/img/not-found.svg' );
	?>
</div>
<!-- /wp:html -->

<!-- wp:heading {"level":1,"style":{"typography":{"textAlign":"center"}}} -->
<h1 class="wp-block-heading has-text-align-center">Ups, den sti findes ikke</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"style":{"typography":{"textAlign":"center"}},"fontSize":"large"} -->
<p class="has-text-align-center has-large-font-size">Måske er siden flyttet, eller turen er allerede gået. Men der er masser af andre vandreture, der venter på dig.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-buttons"><!-- wp:button {"backgroundColor":"forest","textColor":"white"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-white-color has-forest-background-color has-text-color has-background wp-element-button" href="<?php echo esc_url( home_url( '/#kalender' ) ); ?>">Find en vandretur</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->

<!-- wp:paragraph {"style":{"typography":{"textAlign":"center"}},"fontSize":"small"} -->
<p class="has-text-align-center has-small-font-size">Tror du, det er en fejl? <a href="<?php echo esc_url( home_url( '/kontakt/' ) ); ?>">Skriv til os</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
