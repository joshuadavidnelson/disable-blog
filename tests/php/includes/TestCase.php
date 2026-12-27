<?php
/**
 * Shared base test case wiring WP_Mock into PHPUnit's lifecycle.
 *
 * @package DisableBlog
 */

/**
 * Base test case for the plugin's WP_Mock-based unit suite.
 */
class TestCase extends \Yoast\PHPUnitPolyfills\TestCases\TestCase {

	/**
	 * Boots WP_Mock and registers the common translation passthroughs before each test.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();

		WP_Mock::setUp();

		// Translation functions used throughout the plugin: pass the first argument through.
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

	/**
	 * Tears down WP_Mock after each test.
	 *
	 * @return void
	 */
	protected function tear_down() {
		// Mock expectations are assertions too, so a test with only those isn't risky.
		$this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );

		WP_Mock::tearDown();

		parent::tear_down();
	}

	/**
	 * Stubs the WordPress functions dwpb_post_types_with_tax() calls on every invocation,
	 * regardless of taxonomy or cache state: get_post_types(), wp_cache_get()/wp_cache_set()
	 * and maybe_serialize(), all called with the ( array(), 'names' ) arguments this file's
	 * tests always use.
	 *
	 * @return void
	 */
	protected function stub_tax_lookup_plumbing() {
		WP_Mock::userFunction( 'get_post_types' )->with( array(), 'names' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_cache_get' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )->andReturn( null );
		WP_Mock::userFunction( 'maybe_serialize' )->with( array() )->andReturn( 'a:0:{}' );
	}

	/**
	 * Forces dwpb_post_types_with_tax( $taxonomy ) to return $return_value, via the
	 * dwpb_taxonomy_support short-circuit filter -- requires stub_tax_lookup_plumbing() to
	 * have been called first in the same test.
	 *
	 * @param string     $taxonomy     The taxonomy slug ('post_tag' or 'category').
	 * @param array|bool $return_value The value dwpb_post_types_with_tax() should return.
	 * @return void
	 */
	protected function stub_post_types_with_tax_result( $taxonomy, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $taxonomy )->andReturn( $taxonomy );
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, $taxonomy, array(), array(), 'names' )
			->reply( $return_value );
	}

	/**
	 * Forces dwpb_post_types_with_feature( $feature ) to return $return_value.
	 *
	 * wp_cache_get() returning ANY array (even an empty one) is a cache HIT as far as
	 * dwpb_post_types_with_feature() is concerned -- it skips get_post_types()/
	 * post_type_supports() entirely and passes the cached value straight to the
	 * dwpb_post_types_supporting_{$feature} filter, whose reply IS the function's return
	 * value regardless of what was "cached".
	 *
	 * @param string     $feature      The feature slug (e.g. 'comments').
	 * @param array|bool $return_value The value dwpb_post_types_with_feature() should return.
	 * @return void
	 */
	protected function stub_feature_cache_hit( $feature, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		WP_Mock::userFunction( 'wp_cache_get' )
			->with( "post-types-supporting-{$feature}", 'post-types-by-feature' )
			->andReturn( array() );
		WP_Mock::onFilter( "dwpb_post_types_supporting_{$feature}" )
			->with( array(), array() )
			->reply( $return_value );
	}

	/**
	 * Swaps the Disable_Blog_Functions instance a plugin class built for itself with a test
	 * double.
	 *
	 * @template T of object
	 * @param T      $instance  Disable_Blog_Admin or Disable_Blog_Public instance.
	 * @param object $functions Replacement for its private $functions property.
	 * @return T The same instance.
	 */
	protected function with_functions( $instance, $functions ) {
		$property = new ReflectionProperty(
			$instance instanceof Disable_Blog_Admin ? Disable_Blog_Admin::class : Disable_Blog_Public::class,
			'functions'
		);
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue( $instance, $functions );

		return $instance;
	}
}
