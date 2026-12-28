<?php
/**
 * A real class rather than a mock, because the SQL string reads ->comments and
 * ->posts as properties and PHPStan needs to see them.
 *
 * @package DisableBlog
 */

class Disable_Blog_Admin_Wpdb_Double {

	/**
	 * @var string
	 */
	public $comments = 'wp_comments';

	/**
	 * @var string
	 */
	public $posts = 'wp_posts';

	/**
	 * @var string
	 */
	public $last_query = '';

	/**
	 * @var array
	 */
	private $rows;

	public function __construct( array $rows ) {
		$this->rows = $rows;
	}

	public function get_results( $query, $output = null ) {
		$this->last_query = $query;

		return $this->rows;
	}
}
