<?php
/**
 * @package DisableBlog
 */

/**
 * Records the call to terminate(), which would otherwise end the test run.
 */
class ActivatorTerminateSpy extends Disable_Blog_Activator {

	/**
	 * @var bool
	 */
	public static $terminate_called = false;

	protected static function terminate() {
		self::$terminate_called = true;
	}
}

/**
 * @covers Disable_Blog_Activator
 */
class ActivatorTest extends PluginLifecycleTestCase {

	protected function target_class(): string {
		return Disable_Blog_Activator::class;
	}

	protected function lifecycle_method(): string {
		return 'activate';
	}

	protected function single_nonce_action_prefix(): string {
		return 'activate-plugin_';
	}

	protected function single_action_value(): string {
		return 'activate';
	}

	protected function bulk_action_value(): string {
		return 'activate-selected';
	}

	private function set_static_request( array $value ) {
		$class    = new ReflectionClass( Disable_Blog_Activator::class );
		$property = $class->getProperty( 'request' );
		$this->make_accessible( $property );
		$property->setValue( null, $value );
	}

	/**
	 * Once a request has been stored, a request that can't be read must still fail.
	 */
	public function test_activate_enters_referer_check_when_get_request_fails_even_if_stale_state_would_validate() {
		$this->set_static_request(
			array(
				'plugin' => 'disable-blog',
				'action' => 'activate',
			)
		);

		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => 'activate',
			'plugin'   => 'disable-blog',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'activate-plugin_disable-blog' )
			->andReturn( false );

		// Only reached if the guard fails, so that the test fails on its assertion.
		WP_Mock::userFunction( 'current_user_can' )
			->with( 'activate_plugins' )
			->andReturn( true );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'activate-plugin_disable-blog' )
			->andThrow( new Exception( 'halted' ) );

		WP_Mock::userFunction( 'wp_cache_delete' )->never();
		WP_Mock::userFunction( 'delete_transient' )->never();
		WP_Mock::userFunction( 'flush_rewrite_rules' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		Disable_Blog_Activator::activate();
	}

	/**
	 * A loose comparison would accept `true` as the plugin's name.
	 */
	public function test_activate_runs_referer_check_when_bulk_selection_only_loosely_matches_plugin() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => 'activate-selected',
			'checked'  => array( true ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'nonce-value', 'bulk-plugins' )
			->andReturn( 1 );

		// Only reached if the bulk selection wrongly validates.
		WP_Mock::userFunction( 'current_user_can' )
			->with( 'activate_plugins' )
			->andReturn( true );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'bulk-plugins' )
			->andThrow( new Exception( 'halted' ) );

		WP_Mock::userFunction( 'wp_cache_delete' )->never();
		WP_Mock::userFunction( 'delete_transient' )->never();
		WP_Mock::userFunction( 'flush_rewrite_rules' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		Disable_Blog_Activator::activate();
	}

	public function test_activate_terminates_when_single_plugin_referer_check_fails() {
		ActivatorTerminateSpy::$terminate_called = false;

		$this->set_static_request( array( 'plugin' => 'disable-blog' ) );

		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => 'activate',
			'plugin'   => 'disable-blog',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'activate-plugin_disable-blog' )
			->andReturn( false );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'activate-plugin_disable-blog' )
			->andReturn( false );

		WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 'comments-0', 'counts' );
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );
		WP_Mock::userFunction( 'flush_rewrite_rules' )->once();

		ActivatorTerminateSpy::activate();

		$this->assertTrue( ActivatorTerminateSpy::$terminate_called );
	}

	public function test_activate_does_not_terminate_when_single_plugin_referer_check_passes() {
		ActivatorTerminateSpy::$terminate_called = false;

		$this->set_static_request( array( 'plugin' => 'disable-blog' ) );

		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => 'activate',
			'plugin'   => 'disable-blog',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'activate-plugin_disable-blog' )
			->andReturn( false );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'activate-plugin_disable-blog' )
			->andReturn( true );

		WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 'comments-0', 'counts' );
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );
		WP_Mock::userFunction( 'flush_rewrite_rules' )->once();

		ActivatorTerminateSpy::activate();

		$this->assertFalse( ActivatorTerminateSpy::$terminate_called );
	}

	public function test_activate_terminates_when_bulk_referer_check_fails() {
		ActivatorTerminateSpy::$terminate_called = false;

		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => 'activate-selected',
			'checked'  => array( 'some-other-plugin' ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'bulk-plugins' )
			->andReturn( false );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'bulk-plugins' )
			->andReturn( false );

		WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 'comments-0', 'counts' );
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );
		WP_Mock::userFunction( 'flush_rewrite_rules' )->once();

		ActivatorTerminateSpy::activate();

		$this->assertTrue( ActivatorTerminateSpy::$terminate_called );
	}

	public function test_activate_does_not_terminate_when_bulk_referer_check_passes() {
		ActivatorTerminateSpy::$terminate_called = false;

		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => 'activate-selected',
			'checked'  => array( 'some-other-plugin' ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'bulk-plugins' )
			->andReturn( false );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'bulk-plugins' )
			->andReturn( true );

		WP_Mock::userFunction( 'wp_cache_delete' )->once()->with( 'comments-0', 'counts' );
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );
		WP_Mock::userFunction( 'flush_rewrite_rules' )->once();

		ActivatorTerminateSpy::activate();

		$this->assertFalse( ActivatorTerminateSpy::$terminate_called );
	}
}
