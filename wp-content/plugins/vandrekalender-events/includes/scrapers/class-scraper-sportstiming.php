<?php

defined( 'ABSPATH' ) || exit;

/**
 * Scraper for walking events from sportstiming.dk.
 *
 * The events page is JavaScript-rendered, but the listing is backed by a JSON
 * endpoint (General/EventList/SearchEvents) that returns upcoming events for a
 * given activity. We request the "Walk" activity (which also covers "Hike"),
 * keep only events typed exactly Walk or Hike (excluding multi-sport entries
 * like "Run, Walk"), then read each event's detail page for its og: metadata and banner image.
 *
 * v1 scope: title, date, image, description, organiser and source link. Each
 * distance's length, start time and adult price come from the detail page's
 * distance accordion when present. The location is still unstructured, so these
 * events publish without a map pin.
 *
 * @package Vandrekalender
 */
class Vandrekalender_Scraper_Sportstiming extends Vandrekalender_Scraper_Base {

	const BASE_URL    = 'https://www.sportstiming.dk';
	const API_URL     = 'https://www.sportstiming.dk/General/EventList/SearchEvents?type=Coming&eventTypes=Walk&maxResults=200&page=1&federation=&keyword=';
	const SOURCE_NAME = 'Sportstiming';

	/**
	 * Fetch the walking-events listing as JSON from the search endpoint.
	 *
	 * @return string JSON body, or empty string on failure.
	 */
	protected function fetch(): string {
		$response = wp_remote_get(
			self::API_URL,
			[
				'timeout'    => 20,
				'user-agent' => 'Vandrekalender/1.0 (+https://allevandreture.dk)',
				'headers'    => [
					'Accept'           => 'application/json',
					'X-Requested-With' => 'XMLHttpRequest',
					'Referer'          => self::BASE_URL . '/events',
				],
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * Parse the listing JSON, keep Walk/Hike events, and build event arrays.
	 *
	 * @param string $json JSON body from fetch().
	 * @return array
	 */
	protected function parse( string $json ): array {
		$data = json_decode( $json, true );

		if ( empty( $data['Events'] ) || ! is_array( $data['Events'] ) ) {
			return [];
		}

		$events = [];
		$seen   = [];

		foreach ( $data['Events'] as $item ) {
			$type = trim( (string) ( $item['EventTypeName'] ?? '' ) );

			// Walk + Hike only. Multi-sport entries ("Run, Walk", etc.) contain a
			// comma and are excluded.
			if ( 'Walk' !== $type && 'Hike' !== $type ) {
				continue;
			}

			$link = (string) ( $item['LinkEvent'] ?? '' );
			$date = (string) ( $item['Date'] ?? '' );
			if ( '' === $link || '' === $date ) {
				continue;
			}

			$page_url = self::BASE_URL . $link;
			// Some events run on several dates under the same link; make the dedup
			// key unique per occurrence so the dates are not collapsed into one.
			$source_url = $page_url . '#' . $date;
			if ( isset( $seen[ $source_url ] ) ) {
				continue;
			}
			$seen[ $source_url ] = true;

			$html = $this->remote_get( $page_url );

			// Denmark only. A foreign event is not marked as seen, so an
			// earlier import of it is unpublished like any event the source
			// no longer lists.
			if ( $this->is_outside_denmark( $html ) ) {
				continue;
			}
			$this->mark_source_url_seen( $source_url );

			$event = $this->build_event( $html, $page_url, $source_url, (string) ( $item['Name'] ?? '' ), $date );
			if ( null !== $event ) {
				$events[] = $event;
			}
		}

		return $events;
	}

	/**
	 * Build a canonical event array from the detail page's og: metadata.
	 *
	 * @param string $html       The event detail page HTML, or '' when it could not be loaded.
	 * @param string $page_url   The event detail page URL.
	 * @param string $source_url Unique dedup key (page URL + date).
	 * @param string $name       Event name from the listing (fallback title).
	 * @param string $date       Event date (YYYY-MM-DD).
	 * @return array|null
	 */
	private function build_event( string $html, string $page_url, string $source_url, string $name, string $date ): ?array {
		$title       = trim( $name );
		$description = '';
		$image       = '';
		$routes      = [];
		$place       = '';
		$address     = '';
		$organiser   = [
			'name' => '',
			'url'  => '',
		];

		if ( '' !== $html ) {
			$organiser = $this->extract_organiser( $html );

			$og_title = $this->og( $html, 'title' );
			if ( '' !== $og_title ) {
				$title = $og_title;
			}

			$description = $this->og( $html, 'description' );

			$image = $this->extract_image( $html );

			$routes = $this->extract_distances( $html );

			$location = $this->extract_location( $html );
			if ( null !== $location ) {
				$place   = $location['place'];
				$address = $location['address'];
			}
		}

		if ( '' === $title ) {
			return null;
		}

		$event = [
			'post_title'                               => $title,
			'post_content'                             => '' !== $description ? '<p>' . esc_html( $description ) . '</p>' : '',
			'post_excerpt'                             => $description,
			'featured_image_url'                       => $image,
			\Vandrekalender\Event::META_DATE           => $date,
			\Vandrekalender\Event::META_ROUTES         => $routes,
			\Vandrekalender\Event::META_PLACE_NAME     => $place,
			\Vandrekalender\Event::META_ADDRESS        => $address,
			\Vandrekalender\Event::META_ORGANISER_NAME => $organiser['name'],
			\Vandrekalender\Event::META_ORGANISER_URL  => $organiser['url'],
			\Vandrekalender\Event::META_SOURCE_URL     => $source_url,
			\Vandrekalender\Event::META_SOURCE_NAME    => self::SOURCE_NAME,
		];

		// Geocode the meeting point server-side via Adressevælger so the event gets a map
		// pin and (through the municipality) a region. Danish addresses only:
		// foreign venues return no match, and a bare town name gets an
		// approximate point in that town at best (see docs/scrapers.md).
		if ( '' !== $address ) {
			$geo = ( new Vandrekalender_Geocoder() )->geocode( $address );
			if ( null !== $geo ) {
				$event[ \Vandrekalender\Event::META_LAT ]          = $geo['lat'];
				$event[ \Vandrekalender\Event::META_LNG ]          = $geo['lng'];
				$event[ \Vandrekalender\Event::META_MUNICIPALITY ] = $geo['municipality'];
				// Set either way, so an exact result clears an earlier
				// postcode-area pin.
				$event[ \Vandrekalender\Event::META_LOCATION_APPROXIMATE ] = $geo['approximate'];
			}
		}

		return $event;
	}

	/**
	 * Read the real organiser from the detail page.
	 *
	 * Sportstiming is the sign-up platform, not the organiser. The "Arrangør"
	 * panel comes first, the schema.org Event JSON-LD `organizer` second. A
	 * page with neither gets no organiser: the organiser is never guessed from
	 * the description or contact emails, and never set to the platform (#88).
	 *
	 * @param string $html Page HTML.
	 * @return array{name: string, url: string} Empty strings when not found.
	 */
	private function extract_organiser( string $html ): array {
		$name = '';
		$url  = '';

		if ( preg_match( '#Arrang&\#248;r\s*</div>\s*<div class="panel-body">(.*?)</div>#is', $html, $panel ) ) {
			$body = $panel[1];
			if ( preg_match( '#<b>(.*?)</b>#is', $body, $bold ) ) {
				$name = $this->clean_text( $bold[1] );
			}
			if ( '' !== $name && preg_match( '#fa fa-globe.*?<a[^>]+href=["\']([^"\']+)["\']#is', $body, $link ) ) {
				$url = $this->clean_url( $link[1] );
			}
		}

		if ( '' === $name ) {
			$node = $this->organizer_from_jsonld( $html );
			$name = $node['name'];
			$url  = $node['url'];
		}

		return [
			'name' => $name,
			'url'  => $url,
		];
	}

	/**
	 * The organiser named on an event page, for walks the scraper no longer
	 * visits: past walks are not in the listing (#355). Same rules as a
	 * scrape: the panel, then JSON-LD, empty strings when the page names
	 * neither. Null when the page could not be loaded, so the caller can say
	 * so instead of treating it as a page without an organiser.
	 *
	 * @param string $page_url Event page URL (event_source_url without its #date).
	 * @return array{name: string, url: string}|null
	 */
	public function organiser_from_page( string $page_url ): ?array {
		$html = $this->remote_get( $page_url );

		return '' === $html ? null : $this->extract_organiser( $html );
	}

	/**
	 * Read the `organizer` of the page's schema.org Event JSON-LD.
	 *
	 * @param string $html Page HTML.
	 * @return array{name: string, url: string}
	 */
	private function organizer_from_jsonld( string $html ): array {
		$none = [
			'name' => '',
			'url'  => '',
		];

		if ( ! preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $blocks ) ) {
			return $none;
		}

		foreach ( $blocks[1] as $raw ) {
			$data = json_decode( trim( $raw ), true );
			if ( ! is_array( $data ) || ! isset( $data['organizer'] ) ) {
				continue;
			}

			$node = $data['organizer'];
			// schema.org allows a list of organisers; take the first.
			if ( is_array( $node ) && isset( $node[0] ) ) {
				$node = $node[0];
			}
			if ( ! is_array( $node ) ) {
				continue;
			}

			$name = $this->clean_text( (string) ( $node['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}

			return [
				'name' => $name,
				'url'  => $this->clean_url( (string) ( $node['url'] ?? '' ) ),
			];
		}

		return $none;
	}

	/**
	 * Strip tags, decode HTML entities and trim.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private function clean_text( string $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * A web address from the page, '' unless it is http(s).
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private function clean_url( string $url ): string {
		$url = trim( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		return 1 === preg_match( '#^https?://#i', $url ) ? $url : '';
	}

	/**
	 * Whether the detail page names a country other than Denmark.
	 *
	 * The "Event information" panel ends the address with the country
	 * ("Danmark", "Tyskland"). A page that could not be loaded, or that has no
	 * country line, counts as Danish: the event is kept.
	 *
	 * @param string $html Page HTML.
	 * @return bool
	 */
	private function is_outside_denmark( string $html ): bool {
		if ( ! preg_match( '#fa fa-map-marker.*?<td[^>]*>(.*?)</td>#is', $html, $cell ) ) {
			return false;
		}

		$cell  = (string) preg_replace( '#<small>.*?</small>#is', '', $cell[1] );
		$lines = preg_split( '#<br\s*/?>#i', $cell );
		$lines = array_values(
			array_filter(
				array_map(
					static fn( string $line ): string => trim( html_entity_decode( wp_strip_all_tags( $line ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
					is_array( $lines ) ? $lines : []
				),
				static fn( string $line ): bool => '' !== $line
			)
		);

		$country = end( $lines );
		// With no country line the last line is the postcode and town.
		if ( false === $country || count( $lines ) < 2 || preg_match( '/\d/', $country ) ) {
			return false;
		}

		return ! in_array( mb_strtolower( $country ), [ 'danmark', 'denmark' ], true );
	}

	/**
	 * Read an Open Graph meta value, tolerant of attribute order and quoting.
	 *
	 * @param string $html Page HTML.
	 * @param string $name og property name without the "og:" prefix.
	 * @return string Decoded value, or empty string.
	 */
	private function og( string $html, string $name ): string {
		if ( preg_match( '#<meta[^>]+(?:property|name)=["\']og:' . preg_quote( $name, '#' ) . '["\'][^>]*>#i', $html, $tag )
			&& preg_match( '#content=["\']([^"\']*)["\']#i', $tag[0], $content ) ) {
			return trim( html_entity_decode( $content[1], ENT_QUOTES, 'UTF-8' ) );
		}
		return '';
	}

	/**
	 * The event's own picture from the detail page.
	 *
	 * The banner in the page's first slide comes first: it is the organiser's
	 * picture of this event. The og:image is only a fallback, because on most
	 * pages it is Sportstiming's logo or a Facebook page link rather than an
	 * image (#354).
	 *
	 * @param string $html Page HTML.
	 * @return string Absolute image URL, or '' when the page has none.
	 */
	private function extract_image( string $html ): string {
		if ( preg_match( '#id=["\']slide-1["\'][^>]*>\s*<img[^>]+src=["\']([^"\']+)["\']#i', $html, $m ) ) {
			$banner = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
			if ( str_starts_with( $banner, '/' ) && ! str_starts_with( $banner, '//' ) ) {
				$banner = self::BASE_URL . $banner;
			}
			if ( $this->is_event_image( $banner ) ) {
				return $banner;
			}
		}

		$og = $this->og( $html, 'image' );
		return $this->is_event_image( $og ) ? $og : '';
	}

	/**
	 * Whether a URL is an image file other than the platform's own logo.
	 *
	 * @param string $url Image URL.
	 * @return bool
	 */
	private function is_event_image( string $url ): bool {
		if ( ! str_starts_with( $url, 'https://' ) && ! str_starts_with( $url, 'http://' ) ) {
			return false;
		}
		if ( false !== stripos( $url, '/images/sportstiming' ) || false !== stripos( $url, 'logo' ) ) {
			return false;
		}
		// The file name before any query string ("?2") or fragment.
		return (bool) preg_match( '#\.(?:jpe?g|png|gif|webp|avif)(?:[?\#]|$)#i', $url );
	}

	/**
	 * Extract the event's meeting point from the detail page.
	 *
	 * Prefers the page's schema.org Event JSON-LD (a structured Place with an
	 * address); falls back to the plain-text "Sted:" line. Returns a place name
	 * and a geocodable address, or null when neither is present.
	 *
	 * @param string $html Page HTML.
	 * @return array{place: string, address: string}|null
	 */
	private function extract_location( string $html ): ?array {
		$location = $this->location_from_jsonld( $html );
		if ( null !== $location ) {
			return $location;
		}

		return $this->location_from_text( $html );
	}

	/**
	 * Read the meeting point from the page's schema.org Event JSON-LD.
	 *
	 * @param string $html Page HTML.
	 * @return array{place: string, address: string}|null
	 */
	private function location_from_jsonld( string $html ): ?array {
		if ( ! preg_match_all( '#<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $blocks ) ) {
			return null;
		}

		foreach ( $blocks[1] as $raw ) {
			$data = json_decode( trim( $raw ), true );
			if ( ! is_array( $data ) || ! isset( $data['location'] ) || ! is_array( $data['location'] ) ) {
				continue;
			}

			$place_node = $data['location'];
			$address    = is_array( $place_node['address'] ?? null ) ? $place_node['address'] : [];
			$street     = trim( (string) ( $address['streetAddress'] ?? '' ) );
			$city       = trim( (string) ( $address['addressLocality'] ?? '' ) );
			$name       = trim( (string) ( $place_node['name'] ?? '' ) );

			$full = trim( implode( ', ', array_filter( [ $street, $city ] ) ), ', ' );
			if ( '' === $full && '' === $name ) {
				continue;
			}

			return [
				'place'   => '' !== $name ? $name : ( '' !== $city ? $city : $street ),
				'address' => '' !== $full ? $full : $name,
			];
		}

		return null;
	}

	/**
	 * Read the meeting point from a plain-text "Sted: <address>" line.
	 *
	 * @param string $html Page HTML.
	 * @return array{place: string, address: string}|null
	 */
	private function location_from_text( string $html ): ?array {
		$text = html_entity_decode( wp_strip_all_tags( $html, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );

		if ( ! preg_match( '/Sted:\s*(.+?)\s*(?:Tidsplan|Tilmelding|Praktisk|Ruterne)/u', $text, $match ) ) {
			return null;
		}

		$address = trim( $match[1] );
		if ( '' === $address ) {
			return null;
		}

		// Place name = the street part before the postal code and city.
		$parts = array_map( 'trim', explode( ',', $address ) );

		return [
			'place'   => '' !== $parts[0] ? $parts[0] : $address,
			'address' => $address,
		];
	}

	/**
	 * Extract each distance's length, start time and price from the detail page.
	 *
	 * Prefers the structured distance accordion (which carries per-distance
	 * prices); falls back to a plain comma-separated "N km" list when the page
	 * has no accordion.
	 *
	 * @param string $html Page HTML.
	 * @return array event_routes entries, or empty array.
	 */
	private function extract_distances( string $html ): array {
		$routes = $this->extract_from_accordion( $html );
		if ( ! empty( $routes ) ) {
			return $routes;
		}

		return $this->extract_distance_list( $html );
	}

	/**
	 * Parse the detail page's distance accordion into routes with prices.
	 *
	 * Each distance is a panel: the length lives in the panel body's "road" row,
	 * the start time in the "clock" row, and the adult price in the first price
	 * table. Distance headings can be labels ("Halvmaraton"), so the length is
	 * read from the body rather than the heading.
	 *
	 * @param string $html Page HTML.
	 * @return array event_routes entries, or empty array when no accordion.
	 */
	private function extract_from_accordion( string $html ): array {
		$pos = stripos( $html, 'distanceAccordion' );
		if ( false === $pos ) {
			return [];
		}

		// Each distance panel body starts at its own distanceCollapse id, so
		// splitting on those ids yields one segment per distance (the first
		// segment is the markup before the first panel and is dropped).
		$accordion = substr( $html, $pos );
		$segments  = preg_split( '#id=["\']distanceCollapse(\d+)["\']#i', $accordion, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $segments ) || count( $segments ) < 3 ) {
			return [];
		}
		array_shift( $segments );

		// Headings ("24 timer") sit above their panel, so they are read by panel number.
		$headings = $this->panel_headings( $accordion );

		$routes        = [];
		$seen          = [];
		$segment_count = count( $segments );
		for ( $i = 0; $i + 1 < $segment_count; $i += 2 ) {
			$segment = $segments[ $i + 1 ];
			$km      = $this->panel_distance( $segment );
			if ( '' === $km ) {
				$hours = $this->panel_timed_hours( $segment, $headings[ $segments[ $i ] ] ?? '' );
				if ( '' !== $hours && ! isset( $seen[ 'h' . $hours ] ) ) {
					$seen[ 'h' . $hours ] = true;
					$routes[]             = [
						'id'          => 'timed-' . $hours,
						'distance_km' => '',
						'start_time'  => $this->panel_start_time( $segment ),
						'cutoff_time' => $hours,
						'lap_m'       => $this->panel_lap_metres( $segment ),
						'price'       => $this->panel_price( $segment ),
					];
				}
				continue;
			}
			if ( isset( $seen[ $km ] ) ) {
				continue;
			}
			$seen[ $km ] = true;
			$routes[]    = [
				'id'          => 'dist-' . $km,
				'distance_km' => $km,
				'start_time'  => $this->panel_start_time( $segment ),
				'cutoff_time' => '',
				'price'       => $this->panel_price( $segment ),
			];
		}

		return $routes;
	}

	/**
	 * Read each panel's heading text, keyed by its distanceCollapse number.
	 *
	 * @param string $accordion Page HTML from the accordion on.
	 * @return array<string,string> Heading by panel number.
	 */
	private function panel_headings( string $accordion ): array {
		$headings = [];
		if ( preg_match_all( '#href=["\']\#distanceCollapse(\d+)["\'][^>]*>(.*?)</a>#is', $accordion, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				$headings[ $match[1] ] = trim( wp_strip_all_tags( $match[2] ) );
			}
		}

		return $headings;
	}

	/**
	 * Hours of a timed (lap) walk: the road row is in metres and the panel
	 * heading starts with "N timer" ("12 timer - Gå så langt du kan").
	 *
	 * @param string $segment Panel body markup.
	 * @param string $heading Panel heading text.
	 * @return string Hours, or empty string when this is not a timed panel.
	 */
	private function panel_timed_hours( string $segment, string $heading ): string {
		if ( ! preg_match( '#fa fa-road.*?<td[^>]*>\s*[\d.,]+\s*meter#is', $segment ) ) {
			return '';
		}
		if ( ! preg_match( '#^(\d+)\s*timer\b#i', $heading, $match ) || 0 === (int) $match[1] ) {
			return '';
		}

		return (string) (int) $match[1];
	}

	/**
	 * Lap length in metres of a timed walk, from the road row ("5666 meter").
	 *
	 * @param string $segment Panel body markup.
	 * @return string Metres as a whole number, or empty string.
	 */
	private function panel_lap_metres( string $segment ): string {
		if ( ! preg_match( '#fa fa-road.*?<td[^>]*>\s*([\d.,]+)\s*meter#is', $segment, $match ) ) {
			return '';
		}
		$metres = (int) round( (float) str_replace( ',', '.', str_replace( '.', '', $match[1] ) ) );

		return $metres > 0 ? (string) $metres : '';
	}

	/**
	 * Read a panel's distance in km from its "road" row.
	 *
	 * @param string $segment Panel body markup.
	 * @return string Normalised km, or empty string.
	 */
	private function panel_distance( string $segment ): string {
		if ( ! preg_match( '#fa fa-road.*?<td[^>]*>\s*([\d.,]+)\s*km#is', $segment, $match ) ) {
			return '';
		}
		$km = (string) (float) str_replace( ',', '.', $match[1] );

		return '0' === $km ? '' : $km;
	}

	/**
	 * Read a panel's start time from its "clock" row.
	 *
	 * @param string $segment Panel body markup.
	 * @return string Start time (HH:MM), or empty string.
	 */
	private function panel_start_time( string $segment ): string {
		if ( preg_match( '#fa fa-clock-o.*?<td[^>]*>\s*Starter\s*([\d:]+)#is', $segment, $match ) ) {
			return trim( $match[1] );
		}

		return '';
	}

	/**
	 * Read a panel's cheapest current adult price.
	 *
	 * Uses the first price table (the adult "Voksen" tier when split from a
	 * child price), ignoring struck-through past date tiers and the separate
	 * handling fee, then takes the lowest remaining amount.
	 *
	 * @param string $segment Panel body markup.
	 * @return string Normalised price, or empty string when none is listed.
	 */
	private function panel_price( string $segment ): string {
		if ( ! preg_match( '#<table[^>]*class="[^"]*table-condensed[^"]*"[^>]*>.*?</table>#is', $segment, $table ) ) {
			return '';
		}

		// Drop expired tiers (rendered struck-through) before reading amounts.
		$markup = preg_replace( '#<strike>.*?</strike>#is', '', $table[0] );

		if ( ! preg_match_all( '#([\d.]+(?:,\d+)?)\s*DKK#i', $markup, $amounts ) ) {
			return '';
		}

		$prices = [];
		foreach ( $amounts[1] as $raw ) {
			// Danish formatting: dots group thousands, comma is the decimal.
			$prices[] = (float) str_replace( ',', '.', str_replace( '.', '', $raw ) );
		}

		return empty( $prices ) ? '' : (string) min( $prices );
	}

	/**
	 * Fallback distances: a comma-separated "N km" list on the detail page.
	 *
	 * @param string $html Page HTML.
	 * @return array event_routes entries (distance only), or empty array.
	 */
	private function extract_distance_list( string $html ): array {
		$text = html_entity_decode( wp_strip_all_tags( $html, true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// Two or more "N km" values separated by commas (the distance list).
		if ( ! preg_match( '/(\d{1,3}(?:[.,]\d+)?\s*km(?:\s*,\s*\d{1,3}(?:[.,]\d+)?\s*km)+)/iu', $text, $list ) ) {
			return [];
		}

		preg_match_all( '/(\d{1,3}(?:[.,]\d+)?)\s*km/iu', $list[1], $nums );

		$routes = [];
		$seen   = [];
		foreach ( $nums[1] as $raw ) {
			$km = (string) (float) str_replace( ',', '.', $raw );
			if ( '0' === $km || isset( $seen[ $km ] ) ) {
				continue;
			}
			$seen[ $km ] = true;
			$routes[]    = [
				'id'          => 'dist-' . $km,
				'distance_km' => $km,
				'start_time'  => '',
				'cutoff_time' => '',
				'price'       => '',
			];
		}

		return $routes;
	}
}
