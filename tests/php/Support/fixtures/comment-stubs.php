<?php
/**
 * The WordPress classes that the comment rule checks with `instanceof`.
 *
 * @package DisableBlog
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- each one is only a few lines.

class WP_Comment {

	/**
	 * @var string
	 */
	public $comment_ID;

	/**
	 * @var string
	 */
	public $comment_post_ID;

	public function __construct( $id, $post_id ) {
		$this->comment_ID      = (string) $id;
		$this->comment_post_ID = (string) $post_id;
	}
}

class WP_Comment_Query {

	/**
	 * @var array
	 */
	public $query_vars;

	public function __construct( array $query_vars = array() ) {
		$this->query_vars = $query_vars;
	}
}

class WP_Error {

	/**
	 * @var array
	 */
	public $args;

	public function __construct( ...$args ) {
		$this->args = $args;
	}
}

class WP_REST_Request {

	/**
	 * @var string
	 */
	private $route;

	/**
	 * @var array
	 */
	private $url_params;

	public function __construct( $route, array $url_params = array() ) {
		$this->route      = $route;
		$this->url_params = $url_params;
	}

	public function get_route() {
		return $this->route;
	}

	public function get_url_params() {
		return $this->url_params;
	}
}

class IXR_Error {

	/**
	 * @var array
	 */
	public $args;

	public function __construct( ...$args ) {
		$this->args = $args;
	}
}

class wp_xmlrpc_server { // phpcs:ignore PEAR.NamingConventions.ValidClassName -- core's name.

	/**
	 * @var bool
	 */
	public $login_result = true;

	/**
	 * @var string
	 */
	public $error = 'login error';

	/**
	 * @var array
	 */
	public $calls = array();

	public function escape( &$data ) {}

	public function login( $username, $password ) {
		$this->calls[] = array( 'login', $username, $password );

		return $this->login_result;
	}

	public function wp_getComment( $args ) {
		$this->calls[] = array( 'wp_getComment', $args );

		return 'core reply';
	}
}
