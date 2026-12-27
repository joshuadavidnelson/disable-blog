<?php
/**
 * Not named WP_Query, because PHPStan would then use this class in place of the
 * real one.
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
