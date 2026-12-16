<?php
/**
 * Title: Search without results
 * Slug: vandrekalender-theme/search-no-results
 * Inserter: no
 * Description: The message and link to the calendar when a search finds nothing (search.html).
 *
 * @package vandrekalender-theme
 */

?>
<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size">Vi fandt ikke noget, der passer til din søgning. Men der er masser af vandreture i kalenderen.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button {"backgroundColor":"forest","textColor":"white"} -->
<div class="wp-block-button"><a class="wp-block-button__link has-white-color has-forest-background-color has-text-color has-background wp-element-button" href="<?php echo esc_url( home_url( '/#kalender' ) ); ?>">Find en vandretur</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->
