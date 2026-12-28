<?php
/**
 * A real class rather than a bare mock, because the plugin calls method_exists(
 * $query, 'set' ), which doesn't see methods that Mockery answers through
 * __call().
 *
 * @package DisableBlog
 */

class Disable_Blog_Public_Query_Double {

	public function is_main_query() {
		return true;
	}

	public function is_tag() {
		return false;
	}

	public function is_category() {
		return false;
	}

	public function is_author() {
		return false;
	}

	public function set( $key, $value ) {}

	public function set_404() {}
}
