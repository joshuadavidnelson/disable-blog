<?php
/**
 * In its own file, because a class can't be declared inside a test method.
 *
 * @package DisableBlog
 */

class WP_Sitemaps_Registry {

	/**
	 * @var array
	 */
	private $providers;

	public function __construct( array $providers = array() ) {
		$this->providers = $providers;
	}

	public function get_providers() {
		return $this->providers;
	}
}

class WP_Sitemaps {

	/**
	 * @var WP_Sitemaps_Registry
	 */
	public $registry;

	public function __construct( WP_Sitemaps_Registry $registry ) {
		$this->registry = $registry;
	}
}
