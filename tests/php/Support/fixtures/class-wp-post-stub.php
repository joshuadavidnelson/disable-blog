<?php
/**
 * The plugin checks `$post instanceof WP_Post`, and this suite never loads
 * WordPress.
 *
 * @package DisableBlog
 */

class WP_Post {

	/**
	 * @var int
	 */
	public $ID = 1;

	/**
	 * @var string
	 */
	public $post_type = 'post';

	public function __construct( array $data = array() ) {
		foreach ( $data as $key => $value ) {
			$this->$key = $value;
		}
	}
}
