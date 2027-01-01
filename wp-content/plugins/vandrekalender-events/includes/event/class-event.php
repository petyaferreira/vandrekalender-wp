<?php
/**
 * Event Class
 *
 * Handles registration of the Event custom post type,
 * its taxonomies, and event meta fields.
 *
 * @package Vandrekalender
 */

namespace Vandrekalender;

/**
 * Event class to manage Event functionalities.
 */
class Event {
	/**
	 * Singleton instance.
	 *
	 * @var Event|null
	 */
	private static $instance = null;

	public const CUSTOMPOSTTYPE = 'event';

	// Taxonomies.
	public const TAX_REGION    = 'event_region';
	public const TAX_LENGTH    = 'event_length';
	public const TAX_ORGANISER = 'event_organiser';

	// Scraper sources whose events get an event_organiser term of the same
	// name. A source missing here gets none.
	public const ORGANISER_SOURCES = [ 'Dansk Vandrelaug', 'Mammutmarch', 'Opdag Verden' ];

	// Sign-up platforms: many organisers, so the term comes from the event's
	// own organiser name, never from the platform's name (#88).
	public const PLATFORM_SOURCES = [ 'Sportstiming' ];

	// Organisations whose branches name themselves on a platform ("DGI
	// Midtjylland", "Eventyrsport Events"). Every branch gets the
	// organisation's term, as every DVL chapter gets Dansk Vandrelaug
	// (decision 0024). Matched as the whole name or the name followed by a
	// space, case-insensitively.
	public const ORGANISATION_BRANCHES = [ 'DGI', 'Eventyrsport' ];

	// Meta keys.
	public const META_DATE                 = 'event_date';
	public const META_ROUTES               = 'event_routes';
	public const META_PLACE_NAME           = 'event_place_name';
	public const META_ADDRESS              = 'event_address';
	public const META_LAT                  = 'event_lat';
	public const META_LNG                  = 'event_lng';
	public const META_MUNICIPALITY         = 'event_municipality';
	public const META_LOCATION_APPROXIMATE = 'event_location_approximate';
	public const META_ORGANISER_NAME       = 'event_organiser_name';
	public const META_ORGANISER_URL        = 'event_organiser_url';
	public const META_ORGANISER_EMAIL      = 'event_organiser_email';
	public const META_KEEP                 = 'event_keep';

	// Query param of the "Due for removal" filter in the events list.
	public const DUE_FOR_REMOVAL_PARAM = 'due_for_removal';

	// Source / scraping meta.
	public const META_SOURCE      = 'event_source';
	public const META_SOURCE_URL  = 'event_source_url';
	public const META_SOURCE_NAME = 'event_source_name';
	public const META_SCRAPED_AT  = 'event_scraped_at';
	public const META_CLAIMED     = 'event_claimed';
	public const META_SERIES_KEY  = 'event_series_key';

	/**
	 * Get the singleton instance.
	 *
	 * @return Vandrekalender_Event_Post_Type
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor — registers all hooks.
	 */
	public function __construct() {
		add_action( 'init', [ $this, 'register_post_type' ] );
		add_action( 'init', [ $this, 'register_taxonomies' ] );
		add_action( 'init', [ $this, 'register_meta' ] );
		add_action( 'init', [ $this, 'register_blocks' ] );
		add_filter( 'block_categories_all', [ $this, 'register_block_category' ] );
		add_action( 'restrict_manage_posts', [ $this, 'render_organiser_filter' ] );
		add_action( 'restrict_manage_posts', [ $this, 'render_due_for_removal_filter' ] );
		add_action( 'pre_get_posts', [ $this, 'filter_due_for_removal' ] );
		add_filter( 'rest_prepare_' . self::CUSTOMPOSTTYPE, [ $this, 'hide_organiser_email_in_rest' ], 10, 2 );
		add_filter( 'rest_prepare_' . self::CUSTOMPOSTTYPE, [ $this, 'hide_gpx_source_url_in_rest' ], 10, 3 );
		// Hook directly into meta saves — fires at the exact moment each value is
		// written to the database, regardless of whether the save comes from the
		// block editor REST API, a scraper, or wp-cli.
		add_action( 'added_post_meta', [ $this, 'on_event_meta_saved' ], 10, 4 );
		add_action( 'updated_post_meta', [ $this, 'on_event_meta_saved' ], 10, 4 );
		add_action( 'enqueue_block_editor_assets', [ $this, 'enqueue_editor_assets' ] );
	}

	/**
	 * Register the event post type.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type( self::CUSTOMPOSTTYPE, self::post_type_args() );
	}

	/**
	 * The event post type's registration arguments.
	 *
	 * @return array<string,mixed>
	 */
	public static function post_type_args(): array {
		return [
			'labels'          => [
				'name'               => __( 'Events', 'vandrekalender-events' ),
				'singular_name'      => __( 'Event', 'vandrekalender-events' ),
				'menu_name'          => __( 'Events', 'vandrekalender-events' ),
				'add_new_item'       => __( 'Add New Event', 'vandrekalender-events' ),
				'edit_item'          => __( 'Edit Event', 'vandrekalender-events' ),
				'view_item'          => __( 'View Event', 'vandrekalender-events' ),
				'view_items'         => __( 'View Events', 'vandrekalender-events' ),
				'update_item'        => __( 'Update Event', 'vandrekalender-events' ),
				'all_items'          => __( 'All Events', 'vandrekalender-events' ),
				'search_items'       => __( 'Search Events', 'vandrekalender-events' ),
				'not_found'          => __( 'No events found.', 'vandrekalender-events' ),
				'not_found_in_trash' => __( 'No events found in trash.', 'vandrekalender-events' ),
			],
			// 'custom-fields' enables the meta box panel in the editor.
			'supports'        => [ 'title', 'editor', 'excerpt', 'thumbnail', 'author', 'custom-fields' ],
			// Own capability set (edit_events, publish_events, …) so the
			// event_author role can work with events without gaining
			// access to regular posts. Granted in Vandrekalender_Roles.
			'capability_type' => [ 'event', 'events' ],
			'map_meta_cap'    => true,
			'public'          => true,
			'show_in_rest'    => true,
			// No archive: the calendar on the front page lists the events, and
			// /begivenhed/ would render an empty page (#176). Event URLs keep
			// the /begivenhed/ base through the rewrite slug.
			'has_archive'     => false,
			'rewrite'         => [
				'slug'       => 'begivenhed',
				'with_front' => false,
			],
			'menu_icon'       => 'dashicons-location-alt',
			'menu_position'   => 5,
		];
	}

	/**
	 * Register Event taxonomies.
	 *
	 * @return void
	 */
	public function register_taxonomies(): void {
		$this->register_region_taxonomy();
		$this->register_length_taxonomy();
		$this->register_organiser_taxonomy();
	}

	/**
	 * Register Event meta fields.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_DATE,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_ROUTES,
			[
				'type'         => 'array',
				'single'       => true,
				'show_in_rest' => [
					'schema' => [
						'type'  => 'array',
						'items' => [
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => [
								'id'             => [ 'type' => 'string' ],
								'distance_km'    => [ 'type' => 'string' ],
								'start_time'     => [ 'type' => 'string' ],
								'cutoff_time'    => [ 'type' => 'string' ],
								'lap_m'          => [ 'type' => 'string' ],
								'price'          => [ 'type' => 'string' ],
								'gpx_id'         => [ 'type' => 'string' ],
								'gpx_source_url' => [ 'type' => 'string' ],
								'gpx_name'       => [ 'type' => 'string' ],
							],
						],
					],
				],
				'default'      => [],
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_PLACE_NAME,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_ADDRESS,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_LAT,
			[
				'type'         => 'number',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => 0,
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_LNG,
			[
				'type'         => 'number',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => 0,
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_MUNICIPALITY,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		// True when event_lat/event_lng only place the walk roughly (a
		// scraper had no exact meeting point), so the pin must not be used
		// for directions or sent to search engines. The editor clears it
		// whenever someone sets the location by hand.
		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_LOCATION_APPROXIMATE,
			[
				'type'         => 'boolean',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => false,
			]
		);

		// "Behold": the walk is never archived automatically (#37).
		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_KEEP,
			[
				'type'         => 'boolean',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => false,
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_ORGANISER_NAME,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_ORGANISER_URL,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_ORGANISER_EMAIL,
			[
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true, // Exposed to block editor but stripped for non-admins via rest_prepare filter.
				'auth_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'default'       => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_SOURCE,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => 'manual',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_SOURCE_URL,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_SOURCE_NAME,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_SCRAPED_AT,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);

		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_CLAIMED,
			[
				'type'         => 'boolean',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => false,
			]
		);

		// Groups recurring occurrences of the same walk (e.g. DVL's weekly
		// walks) so a past one can redirect to the next. Set only by the
		// scraper pipeline; manually created and claimed events have none.
		register_post_meta(
			self::CUSTOMPOSTTYPE,
			self::META_SERIES_KEY,
			[
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'default'      => '',
			]
		);
	}

	/**
	 * React to individual meta saves for event posts.
	 * Fires on both added_post_meta and updated_post_meta.
	 * $meta_value is the raw (unserialized) value passed to update_post_meta.
	 *
	 * @param int    $meta_id    Meta row ID (unused).
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key that was saved.
	 * @param mixed  $meta_value The value that was just written.
	 * @return void
	 */
	public function on_event_meta_saved( int $meta_id, int $object_id, string $meta_key, mixed $meta_value ): void {
		if ( get_post_type( $object_id ) !== self::CUSTOMPOSTTYPE ) {
			return;
		}

		if ( self::META_MUNICIPALITY === $meta_key ) {
			$this->assign_region_from_municipality( $object_id, (string) $meta_value );
		}

		if ( self::META_ROUTES === $meta_key ) {
			$this->assign_length_from_routes( $object_id, is_array( $meta_value ) ? $meta_value : [] );
		}
	}

	/**
	 * Assign event_region from a municipality name.
	 *
	 * @param int    $post_id      Post ID.
	 * @param string $municipality Municipality name, as listed in data/municipalities.json.
	 * @return void
	 */
	private function assign_region_from_municipality( int $post_id, string $municipality ): void {
		if ( empty( $municipality ) ) {
			wp_set_object_terms( $post_id, [], self::TAX_REGION );
			return;
		}

		$map = self::municipality_region_map();
		$key = mb_strtolower( trim( $municipality ) );

		if ( isset( $map[ $key ] ) ) {
			wp_set_object_terms( $post_id, [ $map[ $key ] ], self::TAX_REGION );
		}
	}

	/**
	 * Assign event_length terms from a routes array.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $routes  Raw routes array from meta.
	 * @return void
	 */
	private function assign_length_from_routes( int $post_id, array $routes ): void {
		if ( empty( $routes ) ) {
			wp_set_object_terms( $post_id, [], self::TAX_LENGTH );
			return;
		}

		$terms = [];

		foreach ( $routes as $route ) {
			$km = isset( $route['distance_km'] ) ? (float) $route['distance_km'] : 0;

			if ( $km > 0 && $km <= 10 ) {
				$terms[] = 'kort';
			} elseif ( $km > 10 && $km <= 25 ) {
				$terms[] = 'mellem';
			} elseif ( $km > 25 ) {
				$terms[] = 'lang';
			}
		}

		wp_set_object_terms( $post_id, array_unique( $terms ), self::TAX_LENGTH );
	}

	/**
	 * Map of Danish municipality names (lowercase) to region slugs.
	 *
	 * @return array<string, string>
	 */
	private static function municipality_region_map(): array {
		return \Vandrekalender_Municipalities::region_map();
	}

	/**
	 * Strip event_organiser_email from REST responses for non-admin users.
	 * Admins can read and write it via the block editor; everyone else sees nothing.
	 *
	 * @param \WP_REST_Response $response The REST response.
	 * @param \WP_Post          $_post    The post object (unused — required by filter signature).
	 * @return \WP_REST_Response
	 */
	public function hide_organiser_email_in_rest( \WP_REST_Response $response, \WP_Post $_post ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- required by filter signature.
		if ( current_user_can( 'manage_options' ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( isset( $data['meta'][ self::META_ORGANISER_EMAIL ] ) ) {
			unset( $data['meta'][ self::META_ORGANISER_EMAIL ] );
			$response->set_data( $data );
		}

		return $response;
	}

	/**
	 * Strip gpx_source_url from public REST responses.
	 *
	 * Scrapers set it to avoid re-downloading a GPX file already sideloaded
	 * for the same route (see docs/history/route-gpx-plan.md); it points at a
	 * third-party URL, so it has no reason to reach a public REST client.
	 *
	 * Only the default `view` context is stripped. The block editor requests
	 * `context=edit` (which core already restricts to users who can edit the
	 * post) to load post data, including meta, before a save — routes are
	 * stored as a single meta array, so if `edit` context did not carry
	 * gpx_source_url through, the next editor save would send the routes
	 * back without it and silently erase it. `context=edit` is never public,
	 * so this still meets the "not public" requirement.
	 *
	 * @param \WP_REST_Response $response The REST response.
	 * @param \WP_Post          $_post    The post object (unused — required by filter signature).
	 * @param \WP_REST_Request  $request  The REST request.
	 * @return \WP_REST_Response
	 */
	public function hide_gpx_source_url_in_rest( \WP_REST_Response $response, \WP_Post $_post, \WP_REST_Request $request ): \WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- required by filter signature.
		if ( 'edit' === $request->get_param( 'context' ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( empty( $data['meta'][ self::META_ROUTES ] ) || ! is_array( $data['meta'][ self::META_ROUTES ] ) ) {
			return $response;
		}

		$data['meta'][ self::META_ROUTES ] = self::strip_gpx_source_url( $data['meta'][ self::META_ROUTES ] );

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Remove gpx_source_url from every route in a routes array.
	 *
	 * Used by the core `rest_prepare_event` filter above, which puts the raw
	 * `event_routes` meta into its public response. The "never public" rule is
	 * from docs/history/route-gpx-plan.md.
	 *
	 * @param array $routes A route array, as stored in event_routes meta.
	 * @return array The same routes with gpx_source_url removed from each.
	 */
	public static function strip_gpx_source_url( array $routes ): array {
		foreach ( $routes as &$route ) {
			if ( is_array( $route ) ) {
				unset( $route['gpx_source_url'] );
			}
		}
		unset( $route );

		return $routes;
	}

	/**
	 * Add a derived gpx_url to every route in a routes array.
	 *
	 * Resolves each route's gpx_id (an attachment ID) to a public URL, so
	 * consumers never need their own wp_get_attachment_url() call. Empty
	 * string when the route has no gpx_id or the attachment no longer
	 * exists. Used by the event-info-card and event-route-map block renders (see
	 * docs/history/route-gpx-plan.md, PR 3).
	 *
	 * @param array $routes A route array, as stored in event_routes meta.
	 * @return array The same routes with gpx_url added to each.
	 */
	public static function add_gpx_urls( array $routes ): array {
		foreach ( $routes as &$route ) {
			if ( ! is_array( $route ) ) {
				continue;
			}

			$gpx_id           = ! empty( $route['gpx_id'] ) ? (int) $route['gpx_id'] : 0;
			$gpx_url          = $gpx_id ? wp_get_attachment_url( $gpx_id ) : false;
			$route['gpx_url'] = $gpx_url ? $gpx_url : '';
		}
		unset( $route );

		return $routes;
	}

	/**
	 * An event's stored coordinates, or null when it has none.
	 *
	 * The editor stores 0 when an address is cleared, so 0 counts as missing.
	 * An approximate pin (META_LOCATION_APPROXIMATE) counts as missing too:
	 * these coordinates are shown as a GPS position and used for directions,
	 * so they must be the real meeting point. The map's pins read the meta
	 * directly and do include approximate ones.
	 *
	 * @param int $post_id Event post ID.
	 * @return array{lat: float, lng: float}|null
	 */
	public static function coordinates( int $post_id ): ?array {
		$lat = (float) get_post_meta( $post_id, self::META_LAT, true );
		$lng = (float) get_post_meta( $post_id, self::META_LNG, true );

		if ( 0.0 === $lat || 0.0 === $lng || get_post_meta( $post_id, self::META_LOCATION_APPROXIMATE, true ) ) {
			return null;
		}

		return [
			'lat' => $lat,
			'lng' => $lng,
		];
	}

	/**
	 * Place text for events that have coordinates but no place name or
	 * municipality, e.g. "GPS 55.67286° N, 12.56103° E".
	 *
	 * Events placed only by pasted coordinates normally get the nearest
	 * address and municipality from the reverse lookup, but when that fails
	 * or finds nothing they have neither, and without this they would show
	 * no place at all. Five decimals is about one metre.
	 *
	 * @param int $post_id Event post ID.
	 * @return string Empty string when the event has no coordinates.
	 */
	public static function coordinates_label( int $post_id ): string {
		$coords = self::coordinates( $post_id );

		if ( null === $coords ) {
			return '';
		}

		$lat = sprintf(
			/* translators: %s: latitude in degrees, e.g. 55.67286 */
			$coords['lat'] >= 0 ? __( '%s° N', 'vandrekalender-events' ) : __( '%s° S', 'vandrekalender-events' ),
			number_format( abs( $coords['lat'] ), 5, '.', '' )
		);
		$lng = sprintf(
			/* translators: %s: longitude in degrees, e.g. 12.56103 */
			$coords['lng'] >= 0 ? __( '%s° E', 'vandrekalender-events' ) : __( '%s° W', 'vandrekalender-events' ),
			number_format( abs( $coords['lng'] ), 5, '.', '' )
		);

		/* translators: 1: latitude, e.g. 55.67286° N, 2: longitude, e.g. 12.56103° E */
		return sprintf( __( 'GPS %1$s, %2$s', 'vandrekalender-events' ), $lat, $lng );
	}

	/**
	 * Google Maps directions link for an event: to its address, or to its
	 * coordinates when it has no address. When its pin is only approximate,
	 * to its place name instead ("Rungsted station, Danmark"), which Google
	 * Maps finds by name.
	 *
	 * @param int $post_id Event post ID.
	 * @return string Empty string when the event has none of these.
	 */
	public static function directions_url( int $post_id ): string {
		$address = trim( (string) get_post_meta( $post_id, self::META_ADDRESS, true ) );
		$coords  = self::coordinates( $post_id );
		// Without notes such as "(afhænger af busplan 2026, …)".
		$place = trim( (string) preg_replace( '/\s*\([^)]*\)?/u', '', (string) get_post_meta( $post_id, self::META_PLACE_NAME, true ) ) );

		if ( '' !== $address ) {
			$destination = $address;
		} elseif ( null !== $coords ) {
			$destination = $coords['lat'] . ',' . $coords['lng'];
		} elseif ( '' !== $place && get_post_meta( $post_id, self::META_LOCATION_APPROXIMATE, true ) ) {
			$destination = $place . ', Danmark';
		} else {
			return '';
		}

		return 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode( $destination );
	}

	/**
	 * Sort a routes array by distance_km ascending.
	 *
	 * Routes with no distance (left incomplete in the editor) sort last —
	 * there is nothing meaningful to compare them against, so they should
	 * not jump to the front. Used everywhere routes are shown as an ordered
	 * list — the Event Info Card's tabs and the Event Route Map's default
	 * selection and download list — so both blocks agree on the same order
	 * instead of each falling back to event_routes' stored (creation) order.
	 *
	 * @param array $routes A route array, as stored in event_routes meta.
	 * @return array The same routes, sorted by distance_km ascending.
	 */
	public static function sort_routes_by_distance( array $routes ): array {
		usort(
			$routes,
			static function ( $a, $b ) {
				$a_has_distance = is_array( $a ) && isset( $a['distance_km'] ) && '' !== $a['distance_km'];
				$b_has_distance = is_array( $b ) && isset( $b['distance_km'] ) && '' !== $b['distance_km'];

				if ( $a_has_distance !== $b_has_distance ) {
					return $a_has_distance ? -1 : 1;
				}

				if ( ! $a_has_distance ) {
					return 0;
				}

				return (float) $a['distance_km'] <=> (float) $b['distance_km'];
			}
		);

		return $routes;
	}

	/**
	 * Register the region taxonomy (5 Danish regions).
	 * Terms are auto-assigned on save — not manually editable.
	 *
	 * @return void
	 */
	private function register_region_taxonomy(): void {
		register_taxonomy(
			self::TAX_REGION,
			self::CUSTOMPOSTTYPE,
			[
				'labels'            => [
					'name'          => __( 'Regions', 'vandrekalender-events' ),
					'singular_name' => __( 'Region', 'vandrekalender-events' ),
					'search_items'  => __( 'Search Regions', 'vandrekalender-events' ),
					'all_items'     => __( 'All Regions', 'vandrekalender-events' ),
					'edit_item'     => __( 'Edit Region', 'vandrekalender-events' ),
					'update_item'   => __( 'Update Region', 'vandrekalender-events' ),
					'add_new_item'  => __( 'Add New Region', 'vandrekalender-events' ),
					'new_item_name' => __( 'New Region Name', 'vandrekalender-events' ),
					'menu_name'     => __( 'Regions', 'vandrekalender-events' ),
				],
				'hierarchical'      => false,
				'public'            => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'meta_box_cb'       => false,
				'rewrite'           => [
					'slug'       => 'region',
					'with_front' => false,
				],
			]
		);
	}

	/**
	 * Register the length taxonomy (kort / mellem / lang).
	 * Terms are auto-assigned on save — not manually editable.
	 *
	 * @return void
	 */
	private function register_length_taxonomy(): void {
		register_taxonomy(
			self::TAX_LENGTH,
			self::CUSTOMPOSTTYPE,
			[
				'labels'            => [
					'name'          => __( 'Lengths', 'vandrekalender-events' ),
					'singular_name' => __( 'Length', 'vandrekalender-events' ),
					'search_items'  => __( 'Search Lengths', 'vandrekalender-events' ),
					'all_items'     => __( 'All Lengths', 'vandrekalender-events' ),
					'edit_item'     => __( 'Edit Length', 'vandrekalender-events' ),
					'update_item'   => __( 'Update Length', 'vandrekalender-events' ),
					'add_new_item'  => __( 'Add New Length', 'vandrekalender-events' ),
					'new_item_name' => __( 'New Length Name', 'vandrekalender-events' ),
					'menu_name'     => __( 'Lengths', 'vandrekalender-events' ),
				],
				'hierarchical'      => false,
				'public'            => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'meta_box_cb'       => false,
				'rewrite'           => [
					'slug'       => 'laengde',
					'with_front' => false,
				],
			]
		);
	}

	/**
	 * Register the organiser taxonomy (one term per organisation, e.g. all
	 * DVL chapters share "Dansk Vandrelaug"). Scrapers assign it; on other
	 * events only admins can, until organisations have members (#86).
	 *
	 * @return void
	 */
	private function register_organiser_taxonomy(): void {
		register_taxonomy(
			self::TAX_ORGANISER,
			self::CUSTOMPOSTTYPE,
			[
				'labels'             => [
					'name'          => __( 'Organisers', 'vandrekalender-events' ),
					'singular_name' => __( 'Organiser', 'vandrekalender-events' ),
					'search_items'  => __( 'Search Organisers', 'vandrekalender-events' ),
					'all_items'     => __( 'All Organisers', 'vandrekalender-events' ),
					'edit_item'     => __( 'Edit Organiser', 'vandrekalender-events' ),
					'update_item'   => __( 'Update Organiser', 'vandrekalender-events' ),
					'add_new_item'  => __( 'Add New Organiser', 'vandrekalender-events' ),
					'new_item_name' => __( 'New Organiser Name', 'vandrekalender-events' ),
					'menu_name'     => __( 'Organisers', 'vandrekalender-events' ),
				],
				'hierarchical'       => false,
				'public'             => true,
				'show_in_rest'       => true,
				'show_admin_column'  => true,
				'capabilities'       => [
					'manage_terms' => 'manage_categories',
					'edit_terms'   => 'manage_categories',
					'delete_terms' => 'manage_categories',
					'assign_terms' => 'manage_categories',
				],
				// No archive of its own: a term links to its organiser page,
				// or to the calendar filtered by it (Organiser::filter_term_link()).
				'publicly_queryable' => false,
				'rewrite'            => false,
			]
		);
	}

	/**
	 * Organiser dropdown above the admin Events list. The taxonomy's query
	 * var (event_organiser=<slug>) does the filtering, so this only renders
	 * the select. No counts: term counts are published events only, while the
	 * list also shows drafts. Event authors only list their own events, so
	 * they get none.
	 *
	 * @param string $post_type Post type of the list screen.
	 * @return void
	 */
	public function render_organiser_filter( string $post_type ): void {
		if ( self::CUSTOMPOSTTYPE !== $post_type || ! current_user_can( 'edit_others_events' ) ) {
			return;
		}

		wp_dropdown_categories(
			[
				'taxonomy'        => self::TAX_ORGANISER,
				'name'            => self::TAX_ORGANISER,
				'value_field'     => 'slug',
				'selected'        => sanitize_title( wp_unslash( $_GET[ self::TAX_ORGANISER ] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
				'show_option_all' => __( 'All Organisers', 'vandrekalender-events' ),
				'hide_empty'      => false,
				'orderby'         => 'name',
			]
		);
	}

	/**
	 * The "Due for removal" checkbox next to the list filters.
	 *
	 * @param string $post_type Post type of the list.
	 * @return void
	 */
	public function render_due_for_removal_filter( string $post_type ): void {
		if ( self::CUSTOMPOSTTYPE !== $post_type ) {
			return;
		}

		$checked = ! empty( $_GET[ self::DUE_FOR_REMOVAL_PARAM ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		printf(
			'<label><input type="checkbox" name="%1$s" value="1" %2$s> %3$s</label>',
			esc_attr( self::DUE_FOR_REMOVAL_PARAM ),
			checked( $checked, true, false ),
			esc_html__( 'Due for removal', 'vandrekalender-events' )
		);
	}

	/**
	 * Limits the events list to walks due for removal when the filter is on.
	 *
	 * @param \WP_Query $query The query.
	 * @return void
	 */
	public function filter_due_for_removal( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || self::CUSTOMPOSTTYPE !== $query->get( 'post_type' ) || empty( $_GET[ self::DUE_FOR_REMOVAL_PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
			return;
		}

		$meta_query   = (array) $query->get( 'meta_query' );
		$meta_query[] = self::due_for_removal_meta_query( \Vandrekalender_Past_Walks::retention_cutoff( current_time( 'Y-m-d' ) ) );
		$query->set( 'meta_query', $meta_query );
		$query->set( 'post_status', 'publish' );
	}

	/**
	 * The meta query for walks due for removal: dated before $cutoff and not
	 * kept. A walk with an empty event_date is never due: MySQL reads ''
	 * as before any date, so it is ruled out explicitly.
	 *
	 * @param string $cutoff Vandrekalender_Past_Walks::retention_cutoff().
	 * @return array<int|string,mixed>
	 */
	public static function due_for_removal_meta_query( string $cutoff ): array {
		return [
			'relation' => 'AND',
			[
				'key'     => self::META_DATE,
				'value'   => $cutoff,
				'compare' => '<',
				'type'    => 'DATE',
			],
			[
				'relation' => 'OR',
				[
					'key'     => self::META_KEEP,
					'compare' => 'NOT EXISTS',
				],
				[
					'key'     => self::META_KEEP,
					'value'   => [ '', '0' ],
					'compare' => 'IN',
				],
			],
			[
				'key'     => self::META_DATE,
				'value'   => '',
				'compare' => '!=',
			],
		];
	}

	/**
	 * Whether an event date (Y-m-d) is before today in the site timezone, so an
	 * event stays open for booking all of its own day. An event without a date
	 * is never past.
	 *
	 * @param string      $date  Event date, Y-m-d, or ''.
	 * @param string|null $today Today as Y-m-d; defaults to the site's today.
	 * @return bool
	 */
	public static function is_past_date( string $date, ?string $today = null ): bool {
		if ( '' === $date ) {
			return false;
		}

		return $date < ( $today ?? current_time( 'Y-m-d' ) );
	}

	/**
	 * Up to three initials for an organiser's badge, until it has a logo:
	 * "Over Stok og Sten" → "OSS". Short joining words are skipped.
	 *
	 * @param string $name Organiser name.
	 * @return string
	 */
	public static function organiser_initials( string $name ): string {
		$skip     = [ 'og', 'en', 'et', 'i', 'på', 'af', 'the', 'and', 'of' ];
		$initials = '';

		foreach ( preg_split( '/\s+/u', trim( $name ) ) as $word ) {
			if ( '' === $word || in_array( mb_strtolower( $word ), $skip, true ) ) {
				continue;
			}
			$initials .= mb_strtoupper( mb_substr( $word, 0, 1 ) );
		}

		return mb_substr( $initials, 0, 3 );
	}

	/**
	 * The event_organiser term name for a scraped event, '' when it gets none.
	 *
	 * An organisation's source (ORGANISER_SOURCES) gives a term named after
	 * the source. A platform source (PLATFORM_SOURCES) gives a term named
	 * after the event's own organiser name, and none when that is empty or the
	 * platform's own name (old data).
	 *
	 * @param string $source_name    event_source_name of a scraped event.
	 * @param string $organiser_name event_organiser_name of the event.
	 * @return string
	 */
	public static function organiser_term_for_source( string $source_name, string $organiser_name = '' ): string {
		if ( in_array( $source_name, self::ORGANISER_SOURCES, true ) ) {
			return $source_name;
		}
		if ( in_array( $source_name, self::PLATFORM_SOURCES, true ) ) {
			if ( self::is_platform_as_organiser( $source_name, $organiser_name ) ) {
				return '';
			}
			return self::organisation_of_branch( trim( $organiser_name ) );
		}
		return '';
	}

	/**
	 * The organisation a branch belongs to (ORGANISATION_BRANCHES), else the
	 * name itself: "DGI Midtjylland" gives "DGI", "Over stok og sten" itself.
	 *
	 * @param string $name Trimmed organiser name.
	 * @return string
	 */
	public static function organisation_of_branch( string $name ): string {
		foreach ( self::ORGANISATION_BRANCHES as $organisation ) {
			if ( 0 === strcasecmp( $name, $organisation ) || 0 === stripos( $name, $organisation . ' ' ) ) {
				return $organisation;
			}
		}
		return $name;
	}

	/**
	 * Whether a scrape keeps the organiser already stored on a platform event.
	 *
	 * A platform page that names no organiser would clear one set by hand in
	 * wp-admin on every nightly run (#360). The stored one stays, unless it is
	 * the platform's own name (old data). A page that names one still wins.
	 *
	 * @param string $source_name  event_source_name of the scraped event.
	 * @param string $scraped_name Organiser name read from the page this run.
	 * @param string $stored_name  event_organiser_name stored on the post.
	 * @return bool
	 */
	public static function keeps_stored_organiser( string $source_name, string $scraped_name, string $stored_name ): bool {
		return in_array( $source_name, self::PLATFORM_SOURCES, true )
			&& '' === trim( $scraped_name )
			&& '' !== trim( $stored_name )
			&& ! self::is_platform_as_organiser( $source_name, $stored_name );
	}

	/**
	 * Whether a scraped event names its platform as its organiser.
	 *
	 * Events scraped before #88 still carry the platform's name ("Sportstiming")
	 * as their organiser; that is not an organiser. backfill-organiser clears it.
	 *
	 * @param string $source_name    event_source_name of a scraped event.
	 * @param string $organiser_name event_organiser_name of the event.
	 * @return bool
	 */
	public static function is_platform_as_organiser( string $source_name, string $organiser_name ): bool {
		return in_array( $source_name, self::PLATFORM_SOURCES, true )
			&& 0 === strcasecmp( trim( $organiser_name ), $source_name );
	}

	/**
	 * Add the project's block category to the inserter.
	 *
	 * Prepended, not appended, so it sits at the top of the inserter above
	 * Text, Media and Design. A block lands here by setting
	 * "category": "allevandreture" in its block.json (the existing blocks
	 * are moved in #200).
	 *
	 * @param array $categories Registered block categories.
	 * @return array Categories with the project's category first.
	 */
	public function register_block_category( array $categories ): array {
		return array_merge(
			[
				[
					'slug'  => 'allevandreture',
					'title' => __( 'Alle Vandreture', 'vandrekalender-events' ),
					'icon'  => null,
				],
			],
			$categories
		);
	}

	/**
	 * Register Gutenberg blocks from the build directory.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		foreach ( glob( VANDREKALENDER_EVENTS_DIR . 'build/blocks/*/block.json' ) as $block_json ) {
			register_block_type( dirname( $block_json ) );
		}
	}

	/**
	 * Enqueue the event meta fields sidebar script in the block editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets(): void {
		$asset_file = VANDREKALENDER_EVENTS_DIR . 'build/resources/event-meta-fields/index.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return;
		}

		$asset = require $asset_file;

		wp_enqueue_script(
			'vandrekalender-event-meta-fields',
			VANDREKALENDER_EVENTS_URL . 'build/resources/event-meta-fields/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		// The Adressevælger token reaches the editor script only through this
		// constant (set per environment, see docs/deployment.md). Without it
		// the Location panel shows "Address search is not configured".
		$address_token = defined( 'VANDREKALENDER_ADRESSEVAELGER_TOKEN' )
			? (string) VANDREKALENDER_ADRESSEVAELGER_TOKEN
			: '';

		wp_add_inline_script(
			'vandrekalender-event-meta-fields',
			'window.vandrekalenderAddressSearch = ' . wp_json_encode( [ 'token' => $address_token ] ) . ';',
			'before'
		);

		wp_set_script_translations(
			'vandrekalender-event-meta-fields',
			'vandrekalender-events'
		);
	}
}
