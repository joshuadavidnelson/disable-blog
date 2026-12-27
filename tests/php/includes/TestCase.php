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
}
