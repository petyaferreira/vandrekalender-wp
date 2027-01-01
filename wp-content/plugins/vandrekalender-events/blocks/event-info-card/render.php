<?php
/**
 * Server render for the Event Info Card block.
 *
 * Renders the booking summary for the current event: price, date, place, and
 * a tab per route so price, start time and cutoff time switch with the
 * selected distance. All values come from this event's post meta — nothing is
 * fetched client-side.
 *
 * @package Vandrekalender
 */

defined( 'ABSPATH' ) || exit;

$vk_post_id = get_the_ID();

if ( ! $vk_post_id || \Vandrekalender\Event::CUSTOMPOSTTYPE !== get_post_type( $vk_post_id ) ) {
	return;
}

$vk_routes = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_ROUTES, true );
$vk_routes = is_array( $vk_routes ) ? array_values( array_filter( $vk_routes ) ) : [];
$vk_routes = \Vandrekalender\Event::sort_routes_by_distance( $vk_routes );
$vk_routes = \Vandrekalender\Event::add_gpx_urls( $vk_routes );

// Events created on our own site sign people up here instead of linking
// out to an organiser's booking page.
$vk_joinable = Vandrekalender_Event_Attendees::is_joinable( $vk_post_id );

// A card with no routes has no price, start time or cutoff to show — but if
// people can sign up on it, the card still has to exist to hold the button.
if ( empty( $vk_routes ) && ! $vk_joinable ) {
	return;
}

$vk_date          = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_DATE, true );
$vk_place_name    = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_PLACE_NAME, true );
$vk_municipality  = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_MUNICIPALITY, true );
$vk_address       = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_ADDRESS, true );
$vk_source_url    = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_SOURCE_URL, true );
$vk_organiser_url = get_post_meta( $vk_post_id, \Vandrekalender\Event::META_ORGANISER_URL, true );

$vk_is_past  = \Vandrekalender\Event::is_past_date( (string) $vk_date );
$vk_book_url = $vk_source_url ? $vk_source_url : $vk_organiser_url;
$vk_place    = $vk_place_name ? $vk_place_name : $vk_municipality;
$vk_place    = $vk_place ? $vk_place : \Vandrekalender\Event::coordinates_label( $vk_post_id );

// Organiser: with an event_organiser term, the organisation ("Dansk
// Vandrelaug", not the chapter) with its badge, linked to its page; without
// one, the event's own organiser name as plain text.
$vk_organiser_terms = get_the_terms( $vk_post_id, \Vandrekalender\Event::TAX_ORGANISER );
$vk_organiser_term  = is_array( $vk_organiser_terms ) ? $vk_organiser_terms[0] : null;
$vk_organiser_link  = $vk_organiser_term ? get_term_link( $vk_organiser_term ) : '';
$vk_organiser_link  = is_wp_error( $vk_organiser_link ) ? '' : $vk_organiser_link;
$vk_organiser_name  = $vk_organiser_term
	? $vk_organiser_term->name
	: (string) get_post_meta( $vk_post_id, \Vandrekalender\Event::META_ORGANISER_NAME, true );

$vk_date_label     = $vk_date ? date_i18n( get_option( 'date_format' ), strtotime( $vk_date ) ) : '';
$vk_directions_url = \Vandrekalender\Event::directions_url( $vk_post_id );

/**
 * Format a route's price as "Pris ikke oplyst", "Gratis" or "{n} kr".
 * A route without a recorded price is not free: only an explicit 0 is.
 *
 * @param array $vk_route Route data.
 * @return string
 */
$vk_format_price = function ( array $vk_route ) {
	$vk_price = Vandrekalender_Event_Rest_Api::cheapest_price( [ $vk_route ] );

	if ( null === $vk_price ) {
		return __( 'Price not listed', 'vandrekalender-events' );
	}

	if ( $vk_price <= 0.0 ) {
		return __( 'Free', 'vandrekalender-events' );
	}

	/* translators: %s: price in Danish kroner */
	return sprintf( __( '%s kr', 'vandrekalender-events' ), number_format_i18n( $vk_price ) );
};

/**
 * Format a route's start time as "kl. HH:MM".
 *
 * @param array $vk_route Route data.
 * @return string
 */
$vk_format_start_time = function ( array $vk_route ) {
	if ( empty( $vk_route['start_time'] ) ) {
		return '—';
	}

	/* translators: %s: start time, e.g. 09:00 */
	return sprintf( __( 'at %s', 'vandrekalender-events' ), $vk_route['start_time'] );
};

/**
 * Format a timed walk's lap length ("5666 m"); empty when none is stored.
 */
$vk_format_lap = function ( array $vk_route ) {
	if ( empty( $vk_route['lap_m'] ) ) {
		return '';
	}

	/* translators: %s: lap length in metres */
	return sprintf( __( '%s m', 'vandrekalender-events' ), $vk_route['lap_m'] );
};

/**
 * Format a route's cutoff time as "N timer".
 *
 * @param array $vk_route Route data.
 * @return string
 */
$vk_format_cutoff = function ( array $vk_route ) {
	if ( empty( $vk_route['cutoff_time'] ) ) {
		return '—';
	}

	/* translators: %s: number of hours */
	return sprintf( _n( '%s hour', '%s hours', (int) $vk_route['cutoff_time'], 'vandrekalender-events' ), $vk_route['cutoff_time'] );
};

/**
 * Format a route's chip label: "N km" (trailing zeroes trimmed), else the
 * duration "N hours" of a timed walk, else "Route".
 *
 * @param array $vk_route Route data.
 * @return string
 */
$vk_format_distance = function ( array $vk_route ) use ( $vk_format_cutoff ) {
	if ( empty( $vk_route['distance_km'] ) ) {
		// A timed walk has no distance, only its duration ("24 timer").
		if ( ! empty( $vk_route['cutoff_time'] ) ) {
			return $vk_format_cutoff( $vk_route );
		}

		return __( 'Route', 'vandrekalender-events' );
	}

	$vk_km = rtrim( rtrim( sprintf( '%.1f', (float) $vk_route['distance_km'] ), '0' ), '.' );

	/* translators: %s: distance in kilometres */
	return sprintf( __( '%s km', 'vandrekalender-events' ), $vk_km );
};

$vk_first_route = $vk_routes ? $vk_routes[0] : [];

// A single route with neither distance nor duration would only say "Route",
// which tells the reader nothing. With several routes the chips switch between them.
$vk_show_chips = count( $vk_routes ) > 1
	|| ! empty( $vk_first_route['distance_km'] )
	|| ! empty( $vk_first_route['cutoff_time'] );

$vk_wrapper_attributes = [ 'class' => 'vk-info-card' ];

$vk_logged_in    = is_user_logged_in();
$vk_is_organiser = $vk_joinable && $vk_logged_in
	&& Vandrekalender_Event_Join::is_event_organiser( $vk_post_id, get_current_user_id() );

// The organiser runs the walk, so they never see the sign-up button — the CTA
// slot shows an informational line instead, and none of the interactive join
// state is set up for them.
if ( $vk_joinable && ! $vk_is_organiser ) {
	$vk_attending = $vk_logged_in && Vandrekalender_Event_Attendees::is_attending( $vk_post_id, get_current_user_id() );

	$vk_join_label      = __( "I'm going", 'vandrekalender-events' );
	$vk_attending_label = __( 'Attending', 'vandrekalender-events' );
	$vk_joined_note     = __( 'You are signed up — we have emailed you a confirmation.', 'vandrekalender-events' );

	wp_interactivity_state(
		'vandrekalender/event-info-card',
		[
			'joinLabel'      => $vk_join_label,
			'attendingLabel' => $vk_attending_label,
			'joinedNote'     => $vk_joined_note,
			'joinError'      => __( 'Sign-up failed. Please try again.', 'vandrekalender-events' ),
			'cancelError'    => __( 'Cancellation failed. Please try again.', 'vandrekalender-events' ),
			'restUrl'        => rest_url( Vandrekalender_Event_Rest_Api::NAMESPACE . '/events/' ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
		]
	);

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by our own redirect.
	$vk_just_joined = isset( $_GET[ Vandrekalender_Event_Join::JOINED_ARG ] );

	if ( $vk_attending ) {
		$vk_note = $vk_just_joined ? $vk_joined_note : __( 'You are signed up for this walk.', 'vandrekalender-events' );
	} elseif ( ! $vk_logged_in ) {
		$vk_note = __( 'You need an account to sign up. We will bring you straight back here.', 'vandrekalender-events' );
	} else {
		$vk_note = '';
	}

	$vk_wrapper_attributes['data-wp-interactive'] = 'vandrekalender/event-info-card';
	$vk_wrapper_attributes['data-wp-context']     = wp_json_encode(
		[
			'eventId'    => $vk_post_id,
			'attending'  => $vk_attending,
			'busy'       => false,
			'confirming' => false,
			'error'      => '',
			'note'       => $vk_note,
		]
	);
}
?>
<div <?php echo get_block_wrapper_attributes( $vk_wrapper_attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-vk-info-card>
	<?php if ( $vk_routes ) : ?>
		<div class="vk-info-card__price">
			<span data-vk-info-field="price"><?php echo esc_html( $vk_format_price( $vk_first_route ) ); ?></span>
			<?php // "per participant" only follows an amount, never "Free" or "Price not listed". ?>
			<span class="vk-info-card__price-unit" data-vk-info-field="price-unit"<?php echo Vandrekalender_Event_Rest_Api::has_price_amount( [ $vk_first_route ] ) ? '' : ' hidden'; ?>><?php esc_html_e( 'per participant', 'vandrekalender-events' ); ?></span>
		</div>
	<?php endif; ?>

	<?php if ( $vk_show_chips ) : ?>
		<div class="vk-info-card__tabs" role="tablist">
			<?php foreach ( $vk_routes as $vk_key => $vk_route ) : ?>
				<button
					type="button"
					role="tab"
					class="vk-info-card__tab<?php echo 0 === $vk_key ? ' vk-info-card__tab--active' : ''; ?>"
					aria-selected="<?php echo 0 === $vk_key ? 'true' : 'false'; ?>"
					data-vk-price="<?php echo esc_attr( $vk_format_price( $vk_route ) ); ?>"
					data-vk-price-unit="<?php echo Vandrekalender_Event_Rest_Api::has_price_amount( [ $vk_route ] ) ? 'true' : 'false'; ?>"
					data-vk-start-time="<?php echo esc_attr( $vk_format_start_time( $vk_route ) ); ?>"
					data-vk-cutoff="<?php echo esc_attr( $vk_format_cutoff( $vk_route ) ); ?>"
					data-vk-lap="<?php echo esc_attr( $vk_format_lap( $vk_route ) ); ?>"
					data-vk-route-id="<?php echo esc_attr( $vk_route['id'] ?? '' ); ?>"
					data-vk-gpx-url="<?php echo esc_attr( $vk_route['gpx_url'] ?? '' ); ?>"
				>
					<?php echo esc_html( $vk_format_distance( $vk_route ) ); ?>
				</button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<dl class="vk-info-card__rows">
		<?php if ( $vk_date_label ) : ?>
			<div class="vk-info-card__row">
				<dt><?php esc_html_e( 'Date', 'vandrekalender-events' ); ?></dt>
				<dd><?php echo esc_html( $vk_date_label ); ?></dd>
			</div>
		<?php endif; ?>

		<?php if ( $vk_routes ) : ?>
			<div class="vk-info-card__row">
				<dt><?php esc_html_e( 'Start time', 'vandrekalender-events' ); ?></dt>
				<dd data-vk-info-field="start-time"><?php echo esc_html( $vk_format_start_time( $vk_first_route ) ); ?></dd>
			</div>

			<div class="vk-info-card__row">
				<dt><?php esc_html_e( 'Cutoff time', 'vandrekalender-events' ); ?></dt>
				<dd data-vk-info-field="cutoff"><?php echo esc_html( $vk_format_cutoff( $vk_first_route ) ); ?></dd>
			</div>

			<div class="vk-info-card__row" data-vk-lap-row <?php echo '' === $vk_format_lap( $vk_first_route ) ? 'hidden' : ''; ?>>
				<dt><?php esc_html_e( 'Lap', 'vandrekalender-events' ); ?></dt>
				<dd data-vk-info-field="lap"><?php echo esc_html( $vk_format_lap( $vk_first_route ) ); ?></dd>
			</div>

			<div class="vk-info-card__row" data-vk-gpx-row <?php echo empty( $vk_first_route['gpx_url'] ) ? 'hidden' : ''; ?>>
				<dt><?php esc_html_e( 'Route', 'vandrekalender-events' ); ?></dt>
				<dd>
					<a
						class="vk-info-card__gpx"
						data-vk-info-field="gpx"
						href="<?php echo esc_url( $vk_first_route['gpx_url'] ?? '' ); ?>"
						download
					>
						<?php esc_html_e( 'Download GPX', 'vandrekalender-events' ); ?>
					</a>
				</dd>
			</div>
		<?php endif; ?>

		<?php if ( $vk_place ) : ?>
			<div class="vk-info-card__row">
				<dt><?php esc_html_e( 'Place', 'vandrekalender-events' ); ?></dt>
				<dd>
					<?php echo esc_html( $vk_place ); ?>
					<?php if ( $vk_address && 0 !== strcasecmp( trim( $vk_address ), trim( $vk_place ) ) ) : ?>
						<span class="vk-info-card__address"><?php echo esc_html( $vk_address ); ?></span>
					<?php endif; ?>
					<?php if ( $vk_directions_url ) : ?>
						<br />
						<a class="vk-info-card__directions" href="<?php echo esc_url( $vk_directions_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Show directions', 'vandrekalender-events' ); ?> ›
						</a>
					<?php endif; ?>
				</dd>
			</div>
		<?php endif; ?>

		<?php if ( $vk_organiser_name ) : ?>
			<div class="vk-info-card__row">
				<dt><?php esc_html_e( 'Organiser', 'vandrekalender-events' ); ?></dt>
				<dd>
					<?php if ( $vk_organiser_link ) : ?>
						<a class="vk-info-card__organiser-link" href="<?php echo esc_url( $vk_organiser_link ); ?>">
							<span class="vk-info-card__organiser-badge" aria-hidden="true"><?php echo esc_html( \Vandrekalender\Event::organiser_initials( $vk_organiser_name ) ); ?></span>
							<?php echo esc_html( $vk_organiser_name ); ?> ›
						</a>
					<?php else : ?>
						<?php echo esc_html( $vk_organiser_name ); ?>
					<?php endif; ?>
				</dd>
			</div>
		<?php endif; ?>
	</dl>

	<?php if ( $vk_is_organiser ) : ?>
		<p class="vk-info-card__organiser">
			<?php esc_html_e( 'You are the organiser of this walk', 'vandrekalender-events' ); ?>
		</p>
	<?php elseif ( $vk_is_past ) : ?>
		<p class="vk-info-card__note"><?php esc_html_e( 'This walk has taken place.', 'vandrekalender-events' ); ?></p>
	<?php elseif ( $vk_joinable ) : ?>
		<form
			class="vk-info-card__join"
			method="post"
			action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			<?php if ( $vk_logged_in ) : ?>
				data-wp-on--submit="actions.submit"
			<?php endif; ?>
		>
			<input type="hidden" name="action" value="vk_join_event" />
			<input type="hidden" name="event_id" value="<?php echo esc_attr( $vk_post_id ); ?>" />
			<?php wp_nonce_field( Vandrekalender_Event_Join::nonce_action( $vk_post_id ) ); ?>

			<button
				type="submit"
				class="vk-info-card__cta vk-info-card__cta--join<?php echo $vk_attending ? ' is-attending' : ''; ?>"
				data-wp-class--is-attending="context.attending"
				data-wp-class--is-busy="context.busy"
				data-wp-bind--aria-busy="context.busy"
			>
				<span data-wp-text="state.ctaLabel"><?php echo esc_html( $vk_attending ? $vk_attending_label : $vk_join_label ); ?></span>
			</button>
		</form>

		<p
			class="vk-info-card__note"
			role="status"
			data-wp-text="context.note"
			data-wp-bind--hidden="!context.note"
			<?php echo $vk_note ? '' : 'hidden'; ?>
		><?php echo esc_html( $vk_note ); ?></p>

		<p class="vk-info-card__error" role="alert" data-wp-text="context.error" data-wp-bind--hidden="!context.error" hidden></p>

		<?php if ( $vk_logged_in ) : ?>
			<dialog
				class="vk-cancel-dialog"
				data-wp-watch="callbacks.toggleDialog"
				data-wp-on--close="actions.dismissCancel"
			>
				<h2 class="vk-cancel-dialog__title"><?php esc_html_e( 'Cancel your sign-up?', 'vandrekalender-events' ); ?></h2>
				<p class="vk-cancel-dialog__text"><?php esc_html_e( 'You will be taken off the list for this walk. You can sign up again later if you change your mind.', 'vandrekalender-events' ); ?></p>

				<div class="vk-cancel-dialog__actions">
					<button type="button" class="vk-cancel-dialog__keep" data-wp-on--click="actions.dismissCancel">
						<?php esc_html_e( 'No, keep my place', 'vandrekalender-events' ); ?>
					</button>
					<button
						type="button"
						class="vk-cancel-dialog__confirm"
						data-wp-on--click="actions.confirmCancel"
						data-wp-bind--disabled="context.busy"
					>
						<?php esc_html_e( 'Yes, cancel', 'vandrekalender-events' ); ?>
					</button>
				</div>
			</dialog>
		<?php endif; ?>
	<?php elseif ( $vk_book_url ) : ?>
		<a class="vk-info-card__cta" href="<?php echo esc_url( $vk_book_url ); ?>" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Book your place', 'vandrekalender-events' ); ?> →
		</a>
		<p class="vk-info-card__note"><?php esc_html_e( 'Registration is handled by the organiser', 'vandrekalender-events' ); ?></p>
	<?php endif; ?>
</div>
