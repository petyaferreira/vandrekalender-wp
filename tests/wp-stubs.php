<?php
/**
 * Stand-ins for the WordPress functions and classes the tested code calls.
 *
 * Each one does what WordPress does for the inputs the tests use, nothing
 * more. Keep them small: a stand-in that grows its own logic is a second
 * implementation to keep in step with WordPress. WP_Error is in
 * class-wp-error.php, the fake geocoder in fakes/class-vandrekalender-geocoder.php.
 *
 * @package Vandrekalender
 */

/**
 * The site timezone (Settings → General on production).
 *
 * @return DateTimeZone
 */
function wp_timezone(): DateTimeZone {
	return new DateTimeZone( 'Europe/Copenhagen' );
}

/**
 * Translation: returns the text untranslated.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string
 */
function __( string $text, string $domain = 'default' ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature as WordPress.
	// A test may set $GLOBALS['vk_test_translations'] (source => translation) to see a translated text.
	return $GLOBALS['vk_test_translations'][ $text ] ?? $text;
}

/**
 * Remove trailing slashes and backslashes (as WordPress).
 *
 * @param string $value Value.
 * @return string
 */
function untrailingslashit( string $value ): string {
	return rtrim( $value, '/\\' );
}

/**
 * Escape for HTML, without double-encoding existing entities (as WordPress).
 *
 * @param string $text Text.
 * @return string
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8', false );
}

/**
 * Translated and HTML-escaped text.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string
 */
function esc_html__( string $text, string $domain = 'default' ): string {
	return esc_html( __( $text, $domain ) ); // phpcs:ignore WordPress.WP.I18n -- stand-in passes its arguments through.
}

/**
 * URL escaping, for the plain http(s) URLs the tests use: HTML-escapes it.
 *
 * @param string $url URL.
 * @return string
 */
function esc_url( string $url ): string {
	return htmlspecialchars( $url, ENT_QUOTES, 'UTF-8', false );
}

/**
 * Same steps as WordPress: drop script/style with their content, strip tags,
 * optionally collapse line breaks, trim.
 *
 * @param string $text          Markup.
 * @param bool   $remove_breaks Collapse whitespace runs to one space.
 * @return string
 */
function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
	$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
	$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- this is the wp_strip_all_tags() stand-in.
	if ( $remove_breaks ) {
		$text = (string) preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}
	return trim( $text );
}

/**
 * Trim to a number of words, appending $more when cut (Danish counts words,
 * like the default "words" mode in WordPress).
 *
 * @param string $text      Text.
 * @param int    $num_words Word limit.
 * @param string $more      Appended when cut.
 * @return string
 */
function wp_trim_words( string $text, int $num_words = 55, string $more = '…' ): string {
	$words = preg_split( '/[\n\r\t ]+/', wp_strip_all_tags( $text ), -1, PREG_SPLIT_NO_EMPTY );
	if ( count( $words ) <= $num_words ) {
		return implode( ' ', $words );
	}
	return implode( ' ', array_slice( $words, 0, $num_words ) ) . $more;
}

/**
 * Current time in the site timezone, for the date formats the code passes.
 *
 * @param string $type PHP date format, e.g. 'Y-m-d'.
 * @return string
 */
function current_time( string $type ): string {
	return ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( $type );
}

/**
 * Sanitize a plain-text value: strip tags, collapse whitespace, trim.
 *
 * @param string $text Text.
 * @return string
 */
function sanitize_text_field( string $text ): string {
	return wp_strip_all_tags( $text, true );
}

/**
 * Turn text into a slug: lowercase, spaces to hyphens, drop anything else
 * (enough for the ASCII slugs the tests use; WordPress also removes accents).
 *
 * @param string $title Text.
 * @return string
 */
function sanitize_title( string $title ): string {
	$slug = strtolower( wp_strip_all_tags( $title ) );
	$slug = (string) preg_replace( '/[\s_]+/', '-', $slug );
	return trim( (string) preg_replace( '/[^a-z0-9-]/', '', $slug ), '-' );
}

$GLOBALS['vandrekalender_test_get_posts_args'] = [];

/**
 * Post query on an empty database: no posts match. The arguments are recorded
 * in $GLOBALS['vandrekalender_test_get_posts_args'] for tests that check the query.
 *
 * @param array $args Query arguments.
 * @return array
 */
function get_posts( array $args = [] ): array {
	$GLOBALS['vandrekalender_test_get_posts_args'][] = $args;
	return [];
}

define( 'MONTH_IN_SECONDS', 30 * 24 * 60 * 60 );

/**
 * Transient on an empty cache: never set.
 *
 * @param string $transient Name.
 * @return false
 */
function get_transient( string $transient ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- same signature as WordPress.
	return false;
}

/**
 * Store a transient: accepted and forgotten, so every test starts uncached.
 *
 * @param string $transient  Name.
 * @param mixed  $value      Value.
 * @param int    $expiration Seconds.
 * @return bool
 */
function set_transient( string $transient, $value, int $expiration = 0 ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature as WordPress.
	return true;
}

/**
 * JSON encode (WordPress adds a sanity check on top of json_encode()).
 *
 * @param mixed $value Value.
 * @param int   $flags json_encode() flags.
 * @return string|false
 */
function wp_json_encode( $value, int $flags = 0 ) {
	return json_encode( $value, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- this is the stand-in.
}

/**
 * Whether a value is an error result.
 *
 * @param mixed $thing Value.
 * @return bool
 */
function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

/**
 * Response headers per URL for wp_remote_head(), set by the test fakes from
 * saved headers. A URL not listed fails, as without a network.
 *
 * @var array<string, array<string, string>>
 */
$GLOBALS['vandrekalender_test_head_responses'] = [];

/**
 * HEAD request: the saved headers for the URL, or an error.
 *
 * @param string $url  URL.
 * @param array  $args Request arguments.
 * @return array|WP_Error
 */
function wp_remote_head( string $url, array $args = [] ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature as WordPress.
	if ( ! isset( $GLOBALS['vandrekalender_test_head_responses'][ $url ] ) ) {
		return new WP_Error();
	}
	return [ 'headers' => $GLOBALS['vandrekalender_test_head_responses'][ $url ] ];
}

/**
 * One header of a response, by lowercase name ('' when missing).
 *
 * @param array|WP_Error $response Response.
 * @param string         $header   Header name.
 * @return string
 */
function wp_remote_retrieve_header( $response, string $header ): string {
	return is_array( $response ) ? (string) ( $response['headers'][ strtolower( $header ) ] ?? '' ) : '';
}

/**
 * Permalink of a post: a fixed event URL for the ids the tests use.
 *
 * @param int $post_id Post ID.
 * @return string|false
 */
function get_permalink( int $post_id ) {
	return $post_id > 0 ? 'https://example.test/begivenhed/test-event/' : false;
}

/**
 * Home URL (as WordPress, for a path).
 *
 * @param string $path Path.
 * @return string
 */
function home_url( string $path = '' ): string {
	return 'https://example.test' . $path;
}

/**
 * Add one query argument to a URL without a query string yet.
 *
 * @param string $key   Argument name.
 * @param string $value Argument value.
 * @param string $url   URL.
 * @return string
 */
function add_query_arg( string $key, string $value, string $url ): string {
	return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
}

/**
 * Login URL with a redirect_to argument.
 *
 * @param string $redirect Where to go after login.
 * @return string
 */
function wp_login_url( string $redirect = '' ): string {
	return 'https://example.test/wp-login.php' . ( '' !== $redirect ? '?redirect_to=' . rawurlencode( $redirect ) : '' );
}

/*
 * Users, posts and updates for tests of admin actions. A test sets
 * $GLOBALS['vandrekalender_test_caps'] (capability => bool) and
 * $GLOBALS['vandrekalender_test_posts'] (ID => object), and reads the
 * updates made from $GLOBALS['vandrekalender_test_updates'].
 */
$GLOBALS['vandrekalender_test_caps']    = [];
$GLOBALS['vandrekalender_test_posts']   = [];
$GLOBALS['vandrekalender_test_updates'] = [];

/**
 * Whether the test user has a capability (the object ID is ignored).
 *
 * @param string $capability Capability.
 * @param mixed  ...$args    Object ID and more.
 * @return bool
 */
function current_user_can( string $capability, ...$args ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature as WordPress.
	return ! empty( $GLOBALS['vandrekalender_test_caps'][ $capability ] );
}

/**
 * A test post by ID, or null.
 *
 * @param int $post_id Post ID.
 * @return object|null
 */
function get_post( int $post_id ) {
	return $GLOBALS['vandrekalender_test_posts'][ $post_id ] ?? null;
}

/**
 * Records the update and applies the status to the test post.
 *
 * @param array $postarr  Post fields.
 * @param bool  $wp_error Whether to return a WP_Error on failure.
 * @return int Post ID.
 */
function wp_update_post( array $postarr, bool $wp_error = false ): int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- same signature as WordPress.
	$GLOBALS['vandrekalender_test_updates'][] = $postarr;
	if ( isset( $postarr['post_status'], $GLOBALS['vandrekalender_test_posts'][ $postarr['ID'] ] ) ) {
		$GLOBALS['vandrekalender_test_posts'][ $postarr['ID'] ]->post_status = $postarr['post_status'];
	}
	return (int) $postarr['ID'];
}

/**
 * Unserializes a serialized value, like WordPress.
 *
 * @param mixed $data Possibly serialized value.
 * @return mixed
 */
function maybe_unserialize( $data ) {
	if ( is_string( $data ) && preg_match( '/^(?:[aOsibd]:|N;)/', $data ) ) {
		$value = @unserialize( trim( $data ), [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- test stand-in for maybe_unserialize().
		return false === $value && 'b:0;' !== $data ? $data : $value;
	}
	return $data;
}

/**
 * Singular or plural text, as WordPress for English.
 *
 * @param string $single Singular.
 * @param string $plural Plural.
 * @param int    $number Number.
 * @param string $domain Text domain.
 * @return string
 */
function _n( string $single, string $plural, int $number, string $domain = 'default' ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return 1 === $number ? $single : $plural;
}

/**
 * Hooks are not run in the tests: accepted and forgotten.
 *
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @return true
 */
function add_filter( string $hook, $callback ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return true;
}

/**
 * Hooks are not run in the tests: accepted and forgotten.
 *
 * @param string   $hook     Hook name.
 * @param callable $callback Callback.
 * @return bool
 */
function remove_filter( string $hook, $callback ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return true;
}

/**
 * Filters are not run in the tests: the value comes back as it is.
 *
 * @param string $hook  Hook name.
 * @param mixed  $value Value.
 * @return mixed
 */
function apply_filters( string $hook, $value ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return $value;
}

/**
 * Stand-in for the media functions that WordPress loads from wp-admin; the
 * scraper base class only checks that this one exists.
 *
 * @return int
 */
function media_handle_sideload(): int {
	return 0;
}

/**
 * Download an image into the media library. A test sets
 * $GLOBALS['vandrekalender_test_sideload_result'] to the result it wants.
 *
 * @param string $url     Image URL.
 * @param int    $post_id Post ID.
 * @return int|WP_Error
 */
function media_sideload_image( string $url, int $post_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return $GLOBALS['vandrekalender_test_sideload_result'] ?? new WP_Error( 'http_request_failed', 'no result set' );
}

/**
 * Title of a test post.
 *
 * @param int $post_id Post ID.
 * @return string
 */
function get_the_title( int $post_id ): string {
	return $GLOBALS['vandrekalender_test_posts'][ $post_id ]->post_title ?? '';
}

/**
 * Options live in a global array, so a test can seed and read them.
 *
 * @param string $option  Name.
 * @param mixed  $default_value Value when not set.
 * @return mixed
 */
function get_option( string $option, $default_value = false ) {
	return $GLOBALS['vandrekalender_test_options'][ $option ] ?? $default_value;
}

/**
 * Stores an option in the global array.
 *
 * @param string $option   Name.
 * @param mixed  $value    Value.
 * @param bool   $autoload Ignored.
 * @return true
 */
function update_option( string $option, $value, bool $autoload = true ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	$GLOBALS['vandrekalender_test_options'][ $option ] = $value;
	return true;
}

/**
 * Site name and nothing else.
 *
 * @param string $show What to show.
 * @return string
 */
function get_bloginfo( string $show = '' ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return 'Alle Vandreture';
}

/**
 * Text as it is (the tests use no entities).
 *
 * @param string $text  Text.
 * @param int    $quote Quote style.
 * @return string
 */
function wp_specialchars_decode( string $text, int $quote = ENT_NOQUOTES ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	return $text;
}

/**
 * Admin URL.
 *
 * @param string $path Path.
 * @return string
 */
function admin_url( string $path = '' ): string {
	return 'https://example.test/wp-admin/' . $path;
}

/**
 * Records the email. $GLOBALS['vandrekalender_test_mail_ok'] = false makes it fail.
 *
 * @param string $to      Recipient.
 * @param string $subject Subject.
 * @param string $message Body.
 * @param array  $headers Headers.
 * @return bool
 */
function wp_mail( string $to, string $subject, string $message, array $headers = [] ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- same signature as WordPress.
	$GLOBALS['vandrekalender_test_mails'][] = compact( 'to', 'subject', 'message', 'headers' );
	return $GLOBALS['vandrekalender_test_mail_ok'] ?? true;
}
