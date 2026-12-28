<?php
/**
 * The activator and the deactivator are the same apart from the verb in their
 * nonce actions and request values, so they share these tests.
 *
 * @package DisableBlog
 */

abstract class PluginLifecycleTestCase extends TestCase {

	/**
	 * @var array
	 */
	private $original_request;

	abstract protected function target_class(): string;

	/**
	 * A child of target_class() that records terminate() in $terminated.
	 */
	abstract protected function terminate_spy_class(): string;

	abstract protected function lifecycle_method(): string;

	abstract protected function single_nonce_action_prefix(): string;

	abstract protected function single_action_value(): string;

	abstract protected function bulk_action_value(): string;

	protected function set_up() {
		parent::set_up();

		$this->original_request = $_REQUEST;

		$this->reset_target_static_state();

		WP_Mock::userFunction( 'sanitize_text_field', array( 'return_arg' => 0 ) );
		WP_Mock::userFunction( 'wp_unslash', array( 'return_arg' => 0 ) );
	}

	protected function tear_down() {
		$_REQUEST = $this->original_request;

		parent::tear_down();
	}

	/**
	 * Static properties keep their values from one test to the next.
	 */
	private function reset_target_static_state() {
		$class = new ReflectionClass( $this->target_class() );

		$request_property = $this->accessible( $class->getProperty( 'request' ) );
		$request_property->setValue( null, array() );

		$plugin_property = $this->accessible( $class->getProperty( 'plugin' ) );
		$plugin_property->setValue( null, 'disable-blog' );
	}

	private function set_target_static_request( array $value ) {
		$class    = new ReflectionClass( $this->target_class() );
		$property = $this->accessible( $class->getProperty( 'request' ) );
		$property->setValue( null, $value );
	}

	private function invoke_private_static( $method, array $args = array() ) {
		$class      = new ReflectionClass( $this->target_class() );
		$reflection = $this->accessible( $class->getMethod( $method ) );

		return $reflection->invokeArgs( null, $args );
	}

	private function invoke_lifecycle_method() {
		$target = $this->target_class();
		$method = $this->lifecycle_method();

		return $target::$method();
	}

	/**
	 * Doesn't isolate the empty( $_REQUEST ) check, because the isset() checks
	 * after it already fail for an empty request.
	 */
	public function test_get_request_returns_false_when_request_has_no_keys_at_all() {
		$_REQUEST = array();

		$this->assertFalse( $this->invoke_private_static( 'get_request' ) );
	}

	public function test_get_request_returns_false_when_required_keys_missing() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'plugin'   => 'disable-blog',
		);

		$this->assertFalse( $this->invoke_private_static( 'get_request' ) );
	}

	public function test_get_request_returns_populated_array_when_single_plugin_nonce_valid() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $this->single_action_value(),
			'plugin'   => 'disable-blog',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'nonce-value', $this->single_nonce_action_prefix() . 'disable-blog' )
			->andReturn( 1 );

		$this->assertSame(
			array(
				'plugin' => 'disable-blog',
				'action' => $this->single_action_value(),
			),
			$this->invoke_private_static( 'get_request' )
		);
	}

	public function test_get_request_returns_false_when_single_plugin_nonce_invalid() {
		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => $this->single_action_value(),
			'plugin'   => 'disable-blog',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', $this->single_nonce_action_prefix() . 'disable-blog' )
			->andReturn( false );

		$this->assertFalse( $this->invoke_private_static( 'get_request' ) );
	}

	public function test_get_request_returns_populated_array_when_bulk_nonce_valid() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $this->bulk_action_value(),
			'checked'  => array( 'disable-blog', 'other-plugin' ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'nonce-value', 'bulk-plugins' )
			->andReturn( 1 );

		$this->assertSame(
			array(
				'action'  => $this->bulk_action_value(),
				'plugins' => array( 'disable-blog', 'other-plugin' ),
			),
			$this->invoke_private_static( 'get_request' )
		);
	}

	public function test_get_request_returns_false_when_bulk_nonce_invalid() {
		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => $this->bulk_action_value(),
			'checked'  => array( 'disable-blog' ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'bulk-plugins' )
			->andReturn( false );

		$this->assertFalse( $this->invoke_private_static( 'get_request' ) );
	}

	public function test_validate_request_true_for_matching_single_plugin() {
		$this->set_target_static_request(
			array(
				'plugin' => 'disable-blog',
				'action' => $this->single_action_value(),
			)
		);

		$this->assertTrue( $this->invoke_private_static( 'validate_request', array( 'disable-blog' ) ) );
	}

	public function test_validate_request_false_for_mismatched_plugin() {
		$this->set_target_static_request(
			array(
				'plugin' => 'some-other-plugin',
				'action' => $this->single_action_value(),
			)
		);

		$this->assertFalse( $this->invoke_private_static( 'validate_request', array( 'disable-blog' ) ) );
	}

	public function test_validate_request_false_for_wrong_action() {
		$this->set_target_static_request(
			array(
				'plugin' => 'disable-blog',
				'action' => 'some-unrelated-action',
			)
		);

		$this->assertFalse( $this->invoke_private_static( 'validate_request', array( 'disable-blog' ) ) );
	}

	public function test_validate_request_true_for_matching_bulk_selection() {
		$this->set_target_static_request(
			array(
				'plugins' => array( 'other-plugin', 'disable-blog' ),
				'action'  => $this->bulk_action_value(),
			)
		);

		$this->assertTrue( $this->invoke_private_static( 'validate_request', array( 'disable-blog' ) ) );
	}

	public function test_validate_request_false_when_plugin_not_in_bulk_selection() {
		$this->set_target_static_request(
			array(
				'plugins' => array( 'other-plugin' ),
				'action'  => $this->bulk_action_value(),
			)
		);

		$this->assertFalse( $this->invoke_private_static( 'validate_request', array( 'disable-blog' ) ) );
	}

	public function test_validate_request_false_when_neither_plugin_nor_plugins_set() {
		$this->set_target_static_request( array() );

		$this->assertFalse( $this->invoke_private_static( 'validate_request', array( 'disable-blog' ) ) );
	}

	public function test_check_caps_true_when_user_can_activate_plugins() {
		WP_Mock::userFunction( 'current_user_can' )
			->once()
			->with( 'activate_plugins' )
			->andReturn( true );

		$this->assertTrue( $this->invoke_private_static( 'check_caps' ) );
	}

	public function test_check_caps_false_when_user_cannot_activate_plugins() {
		WP_Mock::userFunction( 'current_user_can' )
			->once()
			->with( 'activate_plugins' )
			->andReturn( false );

		$this->assertFalse( $this->invoke_private_static( 'check_caps' ) );
	}

	/**
	 * check_admin_referer() throws, as it does in WordPress when wp_die() ends the
	 * request.
	 */
	public function test_public_static_method_calls_check_admin_referer_with_correct_action_and_propagates_exception_when_single_plugin_validation_fails() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $this->single_action_value(),
			'plugin'   => 'some-other-plugin',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'nonce-value', $this->single_nonce_action_prefix() . 'some-other-plugin' )
			->andReturn( 1 );

		// The nonce is valid here, so validate_request() fails on the plugin name.
		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( $this->single_nonce_action_prefix() . 'some-other-plugin' )
			->andThrow( new Exception( 'halted' ) );

		WP_Mock::userFunction( 'wp_cache_delete' )->never();
		WP_Mock::userFunction( 'delete_transient' )->never();
		WP_Mock::userFunction( 'delete_option' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$this->invoke_lifecycle_method();
	}

	public function test_public_static_method_calls_check_admin_referer_with_bulk_action_and_propagates_exception_when_bulk_nonce_invalid() {
		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => $this->bulk_action_value(),
			'checked'  => array( 'some-other-plugin' ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'bad-nonce', 'bulk-plugins' )
			->andReturn( false );

		WP_Mock::userFunction( 'check_admin_referer' )
			->once()
			->with( 'bulk-plugins' )
			->andThrow( new Exception( 'halted' ) );

		WP_Mock::userFunction( 'wp_cache_delete' )->never();
		WP_Mock::userFunction( 'delete_transient' )->never();
		WP_Mock::userFunction( 'delete_option' )->never();

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$this->invoke_lifecycle_method();
	}

	/**
	 * With neither 'plugin' nor 'checked' in the request, no nonce is checked and
	 * the cleanup still runs.
	 */
	public function test_public_static_method_proceeds_without_referer_check_when_neither_plugin_nor_checked_present() {
		$_REQUEST = array();

		WP_Mock::userFunction( 'check_admin_referer' )->never();

		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );

		WP_Mock::userFunction( 'delete_option' )->once()->with( 'rewrite_rules' );

		$this->invoke_lifecycle_method();
	}

	/**
	 * The request WordPress really sends. 'plugin' is the plugin file, which never
	 * equals the 'disable-blog' slug that validate_request() compares it with, so
	 * every activation from the Plugins screen goes through check_admin_referer().
	 */
	public function test_public_static_method_runs_cleanup_after_referer_check_passes_for_a_plugins_screen_request() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $this->single_action_value(),
			'plugin'   => 'disable-blog/disable-blog.php',
		);

		$nonce_action = $this->single_nonce_action_prefix() . 'disable-blog/disable-blog.php';
		WP_Mock::userFunction( 'wp_verify_nonce' )->once()->with( 'nonce-value', $nonce_action )->andReturn( 1 );
		WP_Mock::userFunction( 'check_admin_referer' )->once()->with( $nonce_action )->andReturn( 1 );

		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );
		WP_Mock::userFunction( 'delete_option' )->once()->with( 'rewrite_rules' );

		$this->invoke_lifecycle_method();
	}

	public function test_public_static_method_runs_cleanup_after_referer_check_passes_for_a_bulk_request() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $this->bulk_action_value(),
			'checked'  => array( 'disable-blog/disable-blog.php' ),
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )->once()->with( 'nonce-value', 'bulk-plugins' )->andReturn( 1 );
		WP_Mock::userFunction( 'check_admin_referer' )->once()->with( 'bulk-plugins' )->andReturn( 1 );

		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );
		WP_Mock::userFunction( 'delete_option' )->once()->with( 'rewrite_rules' );

		$this->invoke_lifecycle_method();
	}

	public function test_public_static_method_skips_referer_check_and_runs_cleanup_when_fully_validated() {
		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $this->single_action_value(),
			'plugin'   => 'disable-blog',
		);

		WP_Mock::userFunction( 'wp_verify_nonce' )
			->once()
			->with( 'nonce-value', $this->single_nonce_action_prefix() . 'disable-blog' )
			->andReturn( 1 );

		WP_Mock::userFunction( 'current_user_can' )
			->once()
			->with( 'activate_plugins' )
			->andReturn( true );

		WP_Mock::userFunction( 'check_admin_referer' )->never();

		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'delete_transient' )->once()->with( 'wc_count_comments' );

		WP_Mock::userFunction( 'delete_option' )->once()->with( 'rewrite_rules' );

		$this->invoke_lifecycle_method();
	}

	public function data_referer_checks() {
		return array(
			'single plugin, check fails'  => array( false, false, true ),
			'single plugin, check passes' => array( false, 1, false ),
			'bulk request, check fails'   => array( true, false, true ),
			'bulk request, check passes'  => array( true, 1, false ),
		);
	}

	/**
	 * @dataProvider data_referer_checks
	 */
	public function test_public_static_method_terminates_only_when_the_referer_check_fails( $bulk, $referer_check, $terminated ) {
		$spy              = $this->terminate_spy_class();
		$spy::$terminated = false;
		$nonce_action     = $bulk ? 'bulk-plugins' : $this->single_nonce_action_prefix() . 'other-plugin';

		$_REQUEST = array(
			'_wpnonce' => 'nonce-value',
			'action'   => $bulk ? $this->bulk_action_value() : $this->single_action_value(),
		) + ( $bulk ? array( 'checked' => array( 'other-plugin' ) ) : array( 'plugin' => 'other-plugin' ) );

		WP_Mock::userFunction( 'wp_verify_nonce' )->once()->with( 'nonce-value', $nonce_action )->andReturn( 1 );
		WP_Mock::userFunction( 'check_admin_referer' )->once()->with( $nonce_action )->andReturn( $referer_check );

		// The spy doesn't stop the method, so the cleanup runs either way.
		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'delete_transient' );
		WP_Mock::userFunction( 'delete_option' );

		$method = $this->lifecycle_method();
		$spy::$method();

		$this->assertSame( $terminated, $spy::$terminated );
	}

	/**
	 * The request is kept in a static property, so an earlier valid one must not
	 * stand in for a request that fails its nonce check.
	 */
	public function test_public_static_method_checks_the_referer_when_only_an_earlier_request_was_valid() {
		$this->set_target_static_request(
			array(
				'plugin' => 'disable-blog',
				'action' => $this->single_action_value(),
			)
		);

		$_REQUEST = array(
			'_wpnonce' => 'bad-nonce',
			'action'   => $this->single_action_value(),
			'plugin'   => 'disable-blog',
		);

		$nonce_action = $this->single_nonce_action_prefix() . 'disable-blog';
		WP_Mock::userFunction( 'wp_verify_nonce' )->once()->with( 'bad-nonce', $nonce_action )->andReturn( false );
		WP_Mock::userFunction( 'current_user_can' )->andReturn( true );
		WP_Mock::userFunction( 'check_admin_referer' )->once()->with( $nonce_action )->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$this->invoke_lifecycle_method();
	}
}
