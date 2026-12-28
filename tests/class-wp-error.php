<?php
/**
 * Stand-in for WordPress's WP_Error (see wp-stubs.php).
 *
 * @package Vandrekalender
 */

/**
 * An error result, as WordPress returns from a failed HTTP request.
 */
class WP_Error {

	/**
	 * Error message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Constructor.
	 *
	 * @param string $code    Error code (kept out of the stand-in).
	 * @param string $message Error message.
	 */
	public function __construct( string $code = '', string $message = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- same signature as WordPress.
		$this->message = $message;
	}

	/**
	 * The error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}
}
