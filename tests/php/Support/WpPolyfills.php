<?php
/**
 * Only for functions that need real behavior. Stub everything else per test
 * with WP_Mock::userFunction().
 *
 * @package DisableBlog
 */

/**
 * Throws where WordPress would exit, because an exit would end the test
 * process.
 */
function wp_die( $message = '', $title = '', $args = array() ) {
	throw new Exception( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
}

// wp_cache_get() and wp_cache_set() don't belong here: a global version would
// fix the cache as always hit or always missed for the whole suite.

/**
 * Writes to its second argument by reference, which a WP_Mock stub can't do.
 */
function wp_parse_str( $string, &$array ) {
	parse_str( (string) $string, $array );
}

/**
 * Passed to array_map() by name, which PHP 8 rejects while the function is
 * undeclared. A stub per test would make that depend on the order of the tests.
 * WP_Mock::userFunction() can't override this one.
 */
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
