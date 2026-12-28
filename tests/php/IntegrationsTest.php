<?php
/**
 * @package DisableBlog
 */

/**
 * @covers Disable_Blog_Integrations
 */
class IntegrationsTest extends TestCase {

	private function invoke_woocommerce_version_check( Disable_Blog_Integrations $integrations, array $args ) {
		$method = new ReflectionMethod( $integrations, 'woocommerce_version_check' );
		$this->make_accessible( $method );

		return $method->invokeArgs( $integrations, $args );
	}

	public function test_is_plugin_active_returns_true_when_wp_reports_active() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( true );

		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $integrations->is_plugin_active( 'woocommerce/woocommerce.php' ) );
	}

	public function test_is_plugin_active_returns_false_when_wp_reports_inactive() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$this->assertFalse( $integrations->is_plugin_active( 'woocommerce/woocommerce.php' ) );
	}

	/**
	 * Isolated, because the include only runs while is_plugin_active() is
	 * undefined, and a function that another test has mocked stays defined. ABSPATH
	 * points at the fixtures, which hold a plugin.php to include.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_is_plugin_active_includes_core_file_when_function_not_yet_defined() {
		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $integrations->is_plugin_active( 'fixture-plugin/fixture-plugin.php' ) );
		$this->assertFalse( $integrations->is_plugin_active( 'something-else/something-else.php' ) );
	}

	public function test_is_disable_comments_active_true_when_plugin_reports_active() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'disable-comments/disable-comments.php' )
			->andReturn( true );

		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $integrations->is_disable_comments_active() );
	}

	public function test_is_disable_comments_active_false_when_plugin_inactive_and_class_missing() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'disable-comments/disable-comments.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$this->assertFalse( $integrations->is_disable_comments_active() );
	}

	/**
	 * Isolated, because a declared class stays for the rest of the process and
	 * would make class_exists() true in later tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_is_disable_comments_active_true_when_class_exists_even_if_plugin_inactive() {
		require __DIR__ . '/Support/fixtures/class-disable-comments-stub.php';

		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'disable-comments/disable-comments.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $integrations->is_disable_comments_active() );
	}

	public function test_is_woocommerce_active_true_when_plugin_reports_active() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( true );

		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $integrations->is_woocommerce_active() );
	}

	public function test_is_woocommerce_active_false_when_plugin_inactive_and_function_missing() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$this->assertFalse( $integrations->is_woocommerce_active() );
	}

	/**
	 * Isolated, because a declared WC() stays for the rest of the process and would
	 * make function_exists() true in later tests.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_is_woocommerce_active_true_when_wc_function_exists_even_if_plugin_inactive() {
		function WC() {}

		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $integrations->is_woocommerce_active() );
	}

	public function test_filter_woocommerce_comment_count_skips_when_post_id_is_not_zero() {
		$comments = (object) array( 'foo' => 'bar' );

		$integrations = new Disable_Blog_Integrations();

		WP_Mock::userFunction( 'is_plugin_active' )->never();

		$result = $integrations->filter_woocommerce_comment_count( $comments, 5 );

		$this->assertSame( $comments, $result );
	}

	public function test_filter_woocommerce_comment_count_unchanged_when_woocommerce_inactive() {
		$comments = (object) array( 'foo' => 'bar' );

		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$result = $integrations->filter_woocommerce_comment_count( $comments, 0 );

		$this->assertSame( $comments, $result );
	}

	/**
	 * Isolated, because WC_VERSION can't be undefined afterwards.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_filter_woocommerce_comment_count_casts_to_array_when_old_woocommerce_active() {
		define( 'WC_VERSION', '2.6.0' );

		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( true );

		$comments = (object) array( 'foo' => 'bar' );

		$integrations = new Disable_Blog_Integrations();

		$result = $integrations->filter_woocommerce_comment_count( $comments, 0 );

		$this->assertSame( array( 'foo' => 'bar' ), $result );
	}

	/**
	 * A loose comparison would take null for the front page's 0. Called through
	 * reflection, so PHPStan accepts the wrong type.
	 */
	public function test_filter_woocommerce_comment_count_skips_when_post_id_is_loosely_but_not_strictly_zero() {
		$comments = (object) array( 'foo' => 'bar' );

		$integrations = new Disable_Blog_Integrations();

		WP_Mock::userFunction( 'is_plugin_active' )->never();

		$method = new ReflectionMethod( $integrations, 'filter_woocommerce_comment_count' );
		$result = $method->invokeArgs( $integrations, array( $comments, null ) );

		$this->assertSame( $comments, $result );
	}

	public function test_woocommerce_version_check_false_when_woocommerce_inactive() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( false );

		$integrations = new Disable_Blog_Integrations();

		$this->assertFalse( $this->invoke_woocommerce_version_check( $integrations, array( '2.6.2' ) ) );
	}

	/**
	 * Only the isolated tests define WC_VERSION or WOOCOMMERCE_VERSION, so neither
	 * exists here.
	 */
	public function test_woocommerce_version_check_false_when_active_but_no_version_constant_defined() {
		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( true );

		$integrations = new Disable_Blog_Integrations();

		$this->assertFalse( $this->invoke_woocommerce_version_check( $integrations, array( '2.6.2' ) ) );
	}

	/**
	 * Isolated, because WC_VERSION can't be undefined afterwards.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_version_check_uses_wc_version_constant_when_defined() {
		define( 'WC_VERSION', '2.6.0' );

		WP_Mock::userFunction( 'is_plugin_active' )
			->twice()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( true );

		$integrations = new Disable_Blog_Integrations();

		$this->assertTrue( $this->invoke_woocommerce_version_check( $integrations, array( '2.6.2' ) ) );

		$this->assertFalse( $this->invoke_woocommerce_version_check( $integrations, array( '2.6.2', '>' ) ) );
	}

	/**
	 * Isolated, because WOOCOMMERCE_VERSION can't be undefined afterwards.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_woocommerce_version_check_falls_back_to_woocommerce_version_constant() {
		define( 'WOOCOMMERCE_VERSION', '2.0.0' );

		WP_Mock::userFunction( 'is_plugin_active' )
			->once()
			->with( 'woocommerce/woocommerce.php' )
			->andReturn( true );

		$integrations = new Disable_Blog_Integrations();

		// A version that compares true, because a skipped branch would return false as
		// well.
		$this->assertTrue( $this->invoke_woocommerce_version_check( $integrations, array( '2.6.2' ) ) );
	}
}
