<?php

defined( 'ABSPATH' ) || exit;

/**
 * The <title> and meta description of a single walk, built from our own data
 * (date, town, organiser, distance, start time) instead of Rank Math's
 * template (#97). Rank Math reuses both for og:title / og:description.
 *
 * Only on single event pages, and only where the editor has not written a
 * rank_math_title / rank_math_description for that walk. The text building is
 * pure static functions (no WordPress), so it is unit tested.
 *
 * @package Vandrekalender
 */
class Vandrekalender_Event_Seo_Meta {

	const DESCRIPTION_MAX = 155;

	const META_TITLE       = 'rank_math_title';
	const META_DESCRIPTION = 'rank_math_description';

	/**
	 * Constructor — hooks Rank Math's title and description.
	 */
	public function __construct() {
		add_filter( 'rank_math/frontend/title', [ $this, 'filter_title' ] );
		add_filter( 'rank_math/frontend/description', [ $this, 'filter_description' ] );
	}

	/**
	 * Rank Math title filter.
	 *
	 * @param mixed $title Rank Math's title.
	 * @return mixed
	 */
	public function filter_title( $title ) {
		$post_id = $this->event_id( self::META_TITLE );
		if ( ! $post_id ) {
			return $title;
		}

		$built = self::title(
			get_the_title( $post_id ),
			(string) get_post_meta( $post_id, \Vandrekalender\Event::META_DATE, true ),
			(string) get_post_meta( $post_id, \Vandrekalender\Event::META_MUNICIPALITY, true ),
			(string) get_bloginfo( 'name' )
		);

		return '' === $built ? $title : $built;
	}

	/**
	 * Rank Math description filter.
	 *
	 * @param mixed $description Rank Math's description.
	 * @return mixed
	 */
	public function filter_description( $description ) {
		$post_id = $this->event_id( self::META_DESCRIPTION );
		if ( ! $post_id ) {
			return $description;
		}

		$routes = get_post_meta( $post_id, \Vandrekalender\Event::META_ROUTES, true );
		$routes = is_array( $routes ) ? $routes : [];

		$text = html_entity_decode( wp_strip_all_tags( get_the_excerpt( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		$built = self::description(
			[
				'date'      => (string) get_post_meta( $post_id, \Vandrekalender\Event::META_DATE, true ),
				'today'     => current_time( 'Y-m-d' ),
				'town'      => (string) get_post_meta( $post_id, \Vandrekalender\Event::META_MUNICIPALITY, true ),
				'organiser' => (string) get_post_meta( $post_id, \Vandrekalender\Event::META_ORGANISER_NAME, true ),
				'routes'    => $routes,
				'free'      => 0.0 === Vandrekalender_Event_Rest_Api::cheapest_price( $routes ),
				'text'      => $text,
			]
		);

		return '' === $built ? $description : $built;
	}

	/**
	 * The event being shown, or 0 when this is not a single walk or the editor
	 * wrote a value of their own in the Rank Math box.
	 *
	 * @param string $override_meta The Rank Math meta key an editor may have filled.
	 * @return int
	 */
	private function event_id( string $override_meta ): int {
		if ( ! is_singular( \Vandrekalender\Event::CUSTOMPOSTTYPE ) ) {
			return 0;
		}

		$post_id = (int) get_queried_object_id();
		if ( ! $post_id || '' !== trim( (string) get_post_meta( $post_id, $override_meta, true ) ) ) {
			return 0;
		}

		return $post_id;
	}

	/**
	 * `{walk title} · {date} · {town} - {site name}`. The date is left out when
	 * the title already ends with it (disambiguate_title()), the town when empty.
	 * '' when the date is not a valid Y-m-d, so the caller keeps Rank Math's title.
	 *
	 * @param string $title     The walk title.
	 * @param string $date      Walk date, Y-m-d.
	 * @param string $town      Municipality.
	 * @param string $site_name Site name.
	 * @return string
	 */
	public static function title( string $title, string $date, string $town, string $site_name = 'Alle Vandreture' ): string {
		$parts = self::parse_date( $date );
		$title = trim( $title );
		if ( null === $parts || '' === $title ) {
			return '';
		}

		list( $year, $month, $day ) = $parts;

		// disambiguate_title() ends a recurring walk's title with "19. juni 2027",
		// in the site's language: any month word counts, so /en/ pages match too.
		$out = [ $title ];
		if ( ! preg_match( '/\b' . $day . '\.?\s+\p{L}+\.?\s+' . $year . '$/u', $title ) ) {
			$out[] = self::date_label( $year, $month, $day, true );
		}
		if ( '' !== trim( $town ) ) {
			$out[] = trim( $town );
		}

		return implode( ' · ', $out ) . ' - ' . $site_name;
	}

	/**
	 * The meta description, at most DESCRIPTION_MAX characters, cut on a word.
	 *
	 * Keys of $data: date (Y-m-d), today (Y-m-d), town, organiser, routes
	 * (event_routes), free (bool, price known to be 0), text (plain walk text).
	 * '' when the date is invalid, so the caller keeps Rank Math's description.
	 *
	 * @param array<string,mixed> $data The walk's data.
	 * @return string
	 */
	public static function description( array $data ): string {
		$date  = (string) ( $data['date'] ?? '' );
		$parts = self::parse_date( $date );
		if ( null === $parts ) {
			return '';
		}

		list( $year, $month, $day ) = $parts;

		$routes  = is_array( $data['routes'] ?? null ) ? $data['routes'] : [];
		$past    = $date < (string) ( $data['today'] ?? '' );
		$town    = trim( (string) ( $data['town'] ?? '' ) );
		$org     = trim( (string) ( $data['organiser'] ?? '' ) );
		$time    = self::start_time( $routes );
		$weekday = self::weekday( (int) gmdate( 'w', (int) strtotime( $date . ' 12:00:00 UTC' ) ) );

		if ( $past ) {
			$noun = __( 'Past walk', 'vandrekalender-events' );
		} else {
			$noun = ! empty( $data['free'] ) ? __( 'Free walk', 'vandrekalender-events' ) : __( 'Walk', 'vandrekalender-events' );
		}

		$head = array_filter(
			[
				$noun,
				self::distance( $routes ),
				/* translators: %s: town, in "Walk 8 km near Aarhus" */
				'' !== $town ? sprintf( __( 'near %s', 'vandrekalender-events' ), $town ) : '',
				$weekday,
				self::date_label( $year, $month, $day, false ),
				/* translators: %s: start time, e.g. 10.00 */
				'' !== $time ? sprintf( __( 'at %s', 'vandrekalender-events' ), $time ) : '',
				/* translators: %s: organiser name */
				'' !== $org ? sprintf( __( 'by %s', 'vandrekalender-events' ), $org ) : '',
			],
			'strlen'
		);

		$out      = implode( ' ', $head ) . '.';
		$sentence = self::first_sentence( (string) ( $data['text'] ?? '' ) );
		if ( '' !== $sentence ) {
			$out .= ' ' . $sentence;
		}

		return self::cut( $out, self::DESCRIPTION_MAX );
	}

	/**
	 * `8 km`, or `8–25 km` for several routes; '' when no route has a distance.
	 *
	 * @param array<int,mixed> $routes event_routes.
	 * @return string
	 */
	public static function distance( array $routes ): string {
		$km = [];
		foreach ( $routes as $route ) {
			if ( is_array( $route ) && isset( $route['distance_km'] ) && is_numeric( $route['distance_km'] ) && (float) $route['distance_km'] > 0 ) {
				$km[] = (float) $route['distance_km'];
			}
		}
		if ( ! $km ) {
			return '';
		}

		$min = min( $km );
		$max = max( $km );

		if ( $min === $max ) {
			/* translators: %s: distance in kilometres, e.g. 8 */
			return sprintf( __( '%s km', 'vandrekalender-events' ), self::number( $min ) );
		}

		/* translators: 1: shortest distance, 2: longest distance, in kilometres, e.g. 8–25 km */
		return sprintf( __( '%1$s–%2$s km', 'vandrekalender-events' ), self::number( $min ), self::number( $max ) );
	}

	/**
	 * The earliest route start time as `10.00`; '' when none is valid.
	 *
	 * @param array<int,mixed> $routes event_routes.
	 * @return string
	 */
	public static function start_time( array $routes ): string {
		$best = null;
		foreach ( $routes as $route ) {
			$time = is_array( $route ) ? trim( (string) ( $route['start_time'] ?? '' ) ) : '';
			if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $m ) ) {
				$minutes = ( (int) $m[1] * 60 ) + (int) $m[2];
				if ( null === $best || $minutes < $best ) {
					$best = $minutes;
				}
			}
		}

		return null === $best ? '' : sprintf( '%02d.%02d', intdiv( $best, 60 ), $best % 60 );
	}

	/**
	 * The first sentence of a text, with its full stop.
	 *
	 * @param string $text Plain text.
	 * @return string
	 */
	public static function first_sentence( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		if ( preg_match( '/^.*?[.!?](?=\s|$)/us', $text, $m ) ) {
			return $m[0];
		}

		return $text;
	}

	/**
	 * Cut at $max characters on a word; "…" marks a cut.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum length including the "…".
	 * @return string
	 */
	public static function cut( string $text, int $max ): string {
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}

		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > 0 ) {
			$cut = mb_substr( $cut, 0, $space );
		}

		return rtrim( $cut, ' ,.;:–—-' ) . '…';
	}

	/**
	 * A date as text: "14. december 2026" (long) or "14. dec. 2026" (short).
	 *
	 * @param int  $year  Year.
	 * @param int  $month Month, 1-12.
	 * @param int  $day   Day.
	 * @param bool $short Short month name.
	 * @return string
	 */
	private static function date_label( int $year, int $month, int $day, bool $short ): string {
		/* translators: 1: day, 2: month name, 3: year, e.g. 14. december 2026 */
		return sprintf( __( '%1$d %2$s %3$d', 'vandrekalender-events' ), $day, self::month( $month, $short ), $year );
	}

	/**
	 * Translated month name.
	 *
	 * @param int  $month Month, 1-12.
	 * @param bool $short Short name.
	 * @return string
	 */
	private static function month( int $month, bool $short ): string {
		$long        = [
			1  => __( 'January', 'vandrekalender-events' ),
			2  => __( 'February', 'vandrekalender-events' ),
			3  => __( 'March', 'vandrekalender-events' ),
			4  => __( 'April', 'vandrekalender-events' ),
			5  => __( 'May', 'vandrekalender-events' ),
			6  => __( 'June', 'vandrekalender-events' ),
			7  => __( 'July', 'vandrekalender-events' ),
			8  => __( 'August', 'vandrekalender-events' ),
			9  => __( 'September', 'vandrekalender-events' ),
			10 => __( 'October', 'vandrekalender-events' ),
			11 => __( 'November', 'vandrekalender-events' ),
			12 => __( 'December', 'vandrekalender-events' ),
		];
		$short_names = [
			1  => __( 'Jan.', 'vandrekalender-events' ),
			2  => __( 'Feb.', 'vandrekalender-events' ),
			3  => __( 'Mar.', 'vandrekalender-events' ),
			4  => __( 'Apr.', 'vandrekalender-events' ),
			5  => __( 'May', 'vandrekalender-events' ),
			6  => __( 'Jun.', 'vandrekalender-events' ),
			7  => __( 'Jul.', 'vandrekalender-events' ),
			8  => __( 'Aug.', 'vandrekalender-events' ),
			9  => __( 'Sep.', 'vandrekalender-events' ),
			10 => __( 'Oct.', 'vandrekalender-events' ),
			11 => __( 'Nov.', 'vandrekalender-events' ),
			12 => __( 'Dec.', 'vandrekalender-events' ),
		];

		return $short ? $short_names[ $month ] : $long[ $month ];
	}

	/**
	 * Translated weekday name.
	 *
	 * @param int $index 0 (Sunday) to 6.
	 * @return string
	 */
	private static function weekday( int $index ): string {
		$names = [
			__( 'Sunday', 'vandrekalender-events' ),
			__( 'Monday', 'vandrekalender-events' ),
			__( 'Tuesday', 'vandrekalender-events' ),
			__( 'Wednesday', 'vandrekalender-events' ),
			__( 'Thursday', 'vandrekalender-events' ),
			__( 'Friday', 'vandrekalender-events' ),
			__( 'Saturday', 'vandrekalender-events' ),
		];

		return $names[ $index ];
	}

	/**
	 * A number with a decimal comma and no trailing zeros: 7.5 → "7,5", 8.0 → "8".
	 * The comma is the Danish form; English text reads "7,5" too, which is
	 * accepted for the small English audience.
	 *
	 * @param float $value Number.
	 * @return string
	 */
	private static function number( float $value ): string {
		return str_replace( '.', ',', rtrim( rtrim( number_format( $value, 1, '.', '' ), '0' ), '.' ) );
	}

	/**
	 * Year, month and day of a valid Y-m-d, else null.
	 *
	 * @param string $date Date.
	 * @return int[]|null
	 */
	private static function parse_date( string $date ): ?array {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}

		return [ (int) $m[1], (int) $m[2], (int) $m[3] ];
	}
}
