<?php
/**
 * @package DisableBlog
 */

class TestCase extends \Yoast\PHPUnitPolyfills\TestCases\TestCase {

	/**
	 * Set to false for the part of a request before all post types are registered.
	 *
	 * @var bool
	 */
	protected $wp_loaded = true;

	protected function set_up() {
		parent::set_up();

		WP_Mock::setUp();

		WP_Mock::userFunction( 'did_action' )->with( 'wp_loaded' )->andReturnUsing(
			function () {
				return (int) $this->wp_loaded;
			}
		);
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
		// Mock expectations are assertions too, so a test with only those isn't risky.
		$this->addToAssertionCount( Mockery::getContainer()->mockery_getExpectationCount() );

		WP_Mock::tearDown();

		parent::tear_down();
	}

	protected function stub_tax_lookup_plumbing() {
		WP_Mock::userFunction( 'get_post_types' )->with( array(), 'names' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_cache_get' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )->andReturn( null );
		WP_Mock::userFunction( 'maybe_serialize' )->with( array() )->andReturn( 'a:0:{}' );
	}

	/**
	 * Needs stub_tax_lookup_plumbing() first.
	 */
	protected function stub_post_types_with_tax_result( $taxonomy, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $taxonomy )->andReturn( $taxonomy );
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, $taxonomy, array(), array(), 'names' )
			->reply( $return_value );
	}

	/**
	 * A cached array of any kind counts as a hit, so the filter's reply becomes the
	 * result.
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
	 * Core's cached comment queries and counts, and WooCommerce's counts.
	 */
	protected function expect_comment_caches_flushed() {
		WP_Mock::userFunction( 'wp_cache_set_comments_last_changed' )->once();
		WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 'comments-0', 'counts' );

		foreach ( array( 'approved', 'unapproved', 'spam', 'trash', 'post-trashed' ) as $status ) {
			WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 'wc_count_comments_' . $status, 'wc_comment_counts' );
		}
	}

	/**
	 * Whether the comment rule applies, by way of Disable Comments and the filter.
	 */
	protected function stub_comment_rule( $applies = true, $disable_comments_active = false ) {
		WP_Mock::userFunction( 'is_plugin_active' )
			->with( 'disable-comments/disable-comments.php' )
			->andReturn( $disable_comments_active );
		WP_Mock::onFilter( 'dwpb_filter_comment_queries' )->with( true )->reply( $applies );
	}

	protected function with_functions( $instance, $functions ) {
		$class    = $instance instanceof Disable_Blog_Admin ? Disable_Blog_Admin::class : Disable_Blog_Public::class;
		$property = $this->accessible( new ReflectionProperty( $class, 'functions' ) );
		$property->setValue( $instance, $functions );

		return $instance;
	}

	/**
	 * setAccessible() is required before PHP 8.1 and deprecated since 8.5.
	 *
	 * @param ReflectionMethod|ReflectionProperty $member
	 * @return ReflectionMethod|ReflectionProperty
	 */
	protected function accessible( $member ) {
		if ( PHP_VERSION_ID < 80100 ) {
			$member->setAccessible( true );
		}

		return $member;
	}
}
