<?php
/**
 * @package DisableBlog
 */

class TestCase extends \Yoast\PHPUnitPolyfills\TestCases\TestCase {

	protected function set_up() {
		parent::set_up();

		WP_Mock::setUp();

		WP_Mock::userFunction(
			'__',
			array(
				'return_arg' => 0,
			)
		);
		WP_Mock::userFunction(
			'_e',
			array(
				'return_arg' => 0,
			)
		);
		WP_Mock::userFunction(
			'esc_html__',
			array(
				'return_arg' => 0,
			)
		);
		WP_Mock::userFunction(
			'esc_html_e',
			array(
				'return_arg' => 0,
			)
		);
		WP_Mock::userFunction(
			'esc_attr__',
			array(
				'return_arg' => 0,
			)
		);
	}

	protected function tear_down() {
		WP_Mock::tearDown();

		parent::tear_down();
	}

	/**
	 * WP_Mock compares filter arguments as strings, so it takes true for 1, false
	 * for '' and a one-item array for its item. This checks the real argument.
	 */
	protected function stub_filter_strict( $filter, $expected, $reply ) {
		WP_Mock::onFilter( $filter )->with( $expected )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $value ) use ( $filter, $expected, $reply ) {
					$this->assertSame( $expected, $value, "{$filter} must receive the exact value it documents." );

					return $reply;
				}
			)
		);
	}

	/**
	 * PHP 8.1 made setAccessible() unnecessary and PHP 8.5 deprecates it.
	 *
	 * @param ReflectionMethod|ReflectionProperty $reflection
	 */
	protected function make_accessible( $reflection ) {
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}
	}
}
