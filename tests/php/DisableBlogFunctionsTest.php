<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';

/**
 * @covers Disable_Blog_Functions
 */
class DisableBlogFunctionsTest extends TestCase {

	/**
	 * @var array
	 */
	private $original_server;

	/**
	 * @var mixed
	 */
	private $original_wp;

	protected function set_up() {
		parent::set_up();

		$this->original_server = $_SERVER;

		global $wp;
		$this->original_wp = $wp ?? null;
	}

	protected function tear_down() {
		$_SERVER = $this->original_server;

		global $wp;
		$wp = $this->original_wp;

		parent::tear_down();
	}

	private function invoke_private( Disable_Blog_Functions $functions, $method, array $args = array() ) {
		$reflection = new ReflectionMethod( $functions, $method );
		$this->make_accessible( $reflection );

		return $reflection->invokeArgs( $functions, $args );
	}

	private function stub_real_absint() {
		WP_Mock::userFunction( 'absint' )->andReturnUsing(
			static function ( $value ) {
				return abs( intval( $value ) );
			}
		);
	}

	/**
	 * WP_Mock compares filter arguments as strings, so the real arguments are
	 * checked too.
	 */
	private function stub_redirect_status_code_filter( $current_url, $redirect_url, $reply ) {
		WP_Mock::onFilter( 'dwpb_redirect_status_code' )
			->with( 301, $current_url, $redirect_url )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $default, $actual_current_url, $actual_redirect_url ) use ( $current_url, $redirect_url, $reply ) {
						$this->assertSame( 301, $default );
						$this->assertSame( $current_url, $actual_current_url );
						$this->assertSame( $redirect_url, $actual_redirect_url );

						return $reply;
					}
				)
			);
	}

	/**
	 * WP_Mock compares filter arguments as strings, so the real arguments are
	 * checked too.
	 */
	private function stub_disable_feed_filter( $post, $is_comment_feed, $reply ) {
		WP_Mock::onFilter( 'dwpb_disable_feed' )
			->with( true, $post, $is_comment_feed )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $default, $actual_post, $actual_is_comment_feed ) use ( $post, $is_comment_feed, $reply ) {
						$this->assertTrue( $default );
						$this->assertSame( $post, $actual_post );
						$this->assertSame( $is_comment_feed, $actual_is_comment_feed );

						return $reply;
					}
				)
			);
	}

	/**
	 * No arguments, because REQUEST_URI already holds the path of a subdirectory
	 * install.
	 */
	private function stub_home_url( $home_url = 'https://example.test' ) {
		WP_Mock::userFunction( 'home_url' )->once()->withNoArgs()->andReturn( $home_url );
		WP_Mock::userFunction( 'wp_parse_url' )->andReturnUsing(
			static function ( $url ) {
				return parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stands in for wp_parse_url().
			}
		);
	}

	/**
	 * Runs redirect() on a front-end request.
	 *
	 * @param string      $home_url     The home url.
	 * @param string      $request_uri  The current request, from the domain on.
	 * @param string      $redirect_url The url passed to redirect().
	 * @param string|null $with_query   The redirect url with the query string added, or
	 *                                  null when query strings aren't passed on.
	 */
	private function run_front_end_redirect( $home_url, $request_uri, $redirect_url, $with_query = null ) {
		$_SERVER['REQUEST_URI']  = $request_uri;
		$_SERVER['QUERY_STRING'] = 'foo=bar';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'esc_url_raw' )->andReturnArg( 0 );
		$this->stub_home_url( $home_url );
		WP_Mock::expectFilterAdded( 'wp_safe_redirect_fallback', array( $functions, 'wp_safe_redirect_fallback' ), 9, 1 );

		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, null !== $with_query );
		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array( 'foo' ) );
		WP_Mock::userFunction( 'add_query_arg' )->with( array( 'foo' => 'bar' ), $redirect_url )->andReturn( $with_query );

		$target = null === $with_query ? $redirect_url : $with_query;
		$this->stub_redirect_status_code_filter( preg_replace( '#(?<=[^/:])/.*$#', '', $home_url ) . $request_uri, $target, 301 );
		$this->stub_real_absint();
		WP_Mock::userFunction( 'wp_safe_redirect' )->andReturnUsing(
			static function ( $location ) {
				throw new Exception( 'redirected to ' . $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
		);

		$functions->redirect( $redirect_url );
	}

	public function data_redirect_to_the_current_url() {
		return array(
			'same url'                         => array( 'https://example.test', '/page/', 'https://example.test/page/' ),
			'slash only in the current url'    => array( 'https://example.test', '/page/', 'https://example.test/page' ),
			'slash only in the target'         => array( 'https://example.test', '/page', 'https://example.test/page/' ),
			'slash before the query string'    => array( 'https://example.test', '/page?foo=bar', 'https://example.test/page/?foo=bar' ),
			'homepage without a slash'         => array( 'https://example.test', '/', 'https://example.test' ),
			'encoding'                         => array( 'https://example.test', '/caf%C3%A9/', 'https://example.test/caf%c3%a9/' ),
			'port'                             => array( 'https://example.test:8443', '/page/', 'https://example.test:8443/page/' ),
			'subdirectory, with a slash'       => array( 'https://example.test/site', '/site/', 'https://example.test/site/' ),
			'subdirectory, without a slash'    => array( 'https://example.test/site', '/site/', 'https://example.test/site' ),
			'query string passed on'           => array( 'https://example.test', '/page/?foo=bar', 'https://example.test/page/', 'https://example.test/page/?foo=bar' ),
			'query string passed on, no slash' => array( 'https://example.test', '/page/?foo=bar', 'https://example.test/page', 'https://example.test/page?foo=bar' ),
			'query string, in a subdirectory'  => array( 'https://example.test/site', '/site/?foo=bar', 'https://example.test/site', 'https://example.test/site?foo=bar' ),
		);
	}

	/**
	 * A redirect would throw.
	 *
	 * @dataProvider data_redirect_to_the_current_url
	 */
	public function test_redirect_does_nothing_when_the_target_is_the_current_url( $home_url, $request_uri, $redirect_url, $with_query = null ) {
		$this->run_front_end_redirect( $home_url, $request_uri, $redirect_url, $with_query );

		WP_Mock::assertHooksAdded();
	}

	public function data_redirect_to_another_url() {
		return array(
			'only the query string differs' => array( 'https://example.test', '/?foo=bar', 'https://example.test/' ),
			'another query string'          => array( 'https://example.test', '/page/?p=1', 'https://example.test/page/', 'https://example.test/page/?foo=bar' ),
			'subdirectory'                  => array( 'https://example.test/site', '/site/page/', 'https://example.test/site/' ),
			'same path outside the site'    => array( 'https://example.test/site', '/page/', 'https://example.test/site/page/' ),
		);
	}

	/**
	 * @dataProvider data_redirect_to_another_url
	 */
	public function test_redirect_goes_to_a_target_that_differs_from_the_current_url( $home_url, $request_uri, $redirect_url, $with_query = null ) {
		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'redirected to ' . ( null === $with_query ? $redirect_url : $with_query ) );

		$this->run_front_end_redirect( $home_url, $request_uri, $redirect_url, $with_query );
	}

	/**
	 * wp_safe_redirect() is stubbed to throw, because the exit after it would end
	 * the test process.
	 */
	public function test_redirect_in_admin_derives_current_url_from_admin_url_and_redirects() {
		global $wp;
		$wp = (object) array( 'request' => 'wp-admin/edit.php' );

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'add_query_arg' )
			->once()
			->with(
				Mockery::on(
					function ( $args ) {
						return array() === $args;
					}
				),
				'wp-admin/edit.php'
			)
			->andReturn( 'wp-admin/edit.php' );
		WP_Mock::userFunction( 'admin_url' )
			->once()
			->with( 'wp-admin/edit.php' )
			->andReturn( 'https://example.test/wp-admin/edit.php' );

		WP_Mock::expectFilterNotAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$redirect_url = 'https://example.test/wp-admin/options-general.php';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url )->andReturn( $redirect_url );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );
		$this->stub_redirect_status_code_filter( 'https://example.test/wp-admin/edit.php', $redirect_url, 301 );
		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $redirect_url, 301 )
			->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$functions->redirect( $redirect_url );
	}

	/**
	 * $wp->request holds only the path, so the query string has to come from
	 * REQUEST_URI.
	 */
	public function test_redirect_not_admin_derives_current_url_from_home_url_and_request_uri_and_adds_fallback_filter() {
		$_SERVER['REQUEST_URI'] = '/current-page/?foo=bar';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/?foo=bar' )->andReturn( '/current-page/?foo=bar' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/?foo=bar' )->andReturn( '/current-page/?foo=bar' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$redirect_url = 'https://example.test/other-page/';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url )->andReturn( $redirect_url );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );
		$this->stub_redirect_status_code_filter( 'https://example.test/current-page/?foo=bar', $redirect_url, 301 );
		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $redirect_url, 301 )
			->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$functions->redirect( $redirect_url );
	}

	public function test_redirect_falls_back_to_empty_string_when_request_uri_is_absent() {
		unset( $_SERVER['REQUEST_URI'] );

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->never();
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		WP_Mock::userFunction( 'esc_url_raw' )->with( 'https://example.test/' )->andReturn( 'https://example.test/' );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );

		WP_Mock::userFunction( 'wp_safe_redirect' )->never();

		// The URL matches the current one, so redirect() stops there.
		$this->assertNull( $functions->redirect( 'https://example.test/' ) );
	}

	public function test_redirect_returns_without_redirecting_when_redirect_url_is_invalid() {
		$_SERVER['REQUEST_URI'] = '/current-page/';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/' )->andReturn( '/current-page/' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/' )->andReturn( '/current-page/' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		WP_Mock::userFunction( 'esc_url_raw' )->with( '' )->andReturn( '' );

		WP_Mock::userFunction( 'wp_safe_redirect' )->never();

		$this->assertNull( $functions->redirect( '' ) );
	}

	public function test_redirect_appends_allowed_query_vars_when_pass_query_string_filter_is_true() {
		$_SERVER['REQUEST_URI']  = '/current-page/';
		$_SERVER['QUERY_STRING'] = 'foo=bar';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/' )->andReturn( '/current-page/' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/' )->andReturn( '/current-page/' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$redirect_url         = 'https://example.test/target/';
		$redirect_url_with_qs = 'https://example.test/target/?foo=bar';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url )->andReturn( $redirect_url );
		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url_with_qs )->andReturn( $redirect_url_with_qs );

		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, true );
		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array( 'foo' ) );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'foo' )->andReturn( 'foo' );

		WP_Mock::userFunction( 'add_query_arg' )
			->once()
			->with( array( 'foo' => 'bar' ), $redirect_url )
			->andReturn( $redirect_url_with_qs );

		$this->stub_redirect_status_code_filter( 'https://example.test/current-page/', $redirect_url_with_qs, 301 );
		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $redirect_url_with_qs, 301 )
			->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$functions->redirect( $redirect_url );
	}

	public function test_redirect_does_not_append_query_string_when_pass_query_string_filter_is_false_by_default() {
		$_SERVER['REQUEST_URI']  = '/current-page/';
		$_SERVER['QUERY_STRING'] = 'foo=bar';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/' )->andReturn( '/current-page/' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/' )->andReturn( '/current-page/' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$redirect_url = 'https://example.test/target/';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url )->andReturn( $redirect_url );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );
		WP_Mock::userFunction( 'add_query_arg' )->never();

		$this->stub_redirect_status_code_filter( 'https://example.test/current-page/', $redirect_url, 301 );
		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $redirect_url, 301 )
			->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$functions->redirect( $redirect_url );
	}

	public function test_redirect_passes_filtered_status_code_through_to_wp_safe_redirect() {
		$_SERVER['REQUEST_URI'] = '/current-page/';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/' )->andReturn( '/current-page/' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/' )->andReturn( '/current-page/' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$redirect_url = 'https://example.test/target/';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url )->andReturn( $redirect_url );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );

		$this->stub_redirect_status_code_filter( 'https://example.test/current-page/', $redirect_url, 302 );

		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $redirect_url, 302 )
			->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$functions->redirect( $redirect_url );
	}

	public function test_redirect_passes_escaped_url_to_wp_safe_redirect() {
		$_SERVER['REQUEST_URI'] = '/current-page/';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/' )->andReturn( '/current-page/' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/' )->andReturn( '/current-page/' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$raw_redirect_url     = 'https://example.test/target/?x=1&y=2';
		$escaped_redirect_url = 'https://example.test/target/?x=1&#038;y=2';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $raw_redirect_url )->andReturn( $escaped_redirect_url );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );
		$this->stub_redirect_status_code_filter( 'https://example.test/current-page/', $raw_redirect_url, 301 );
		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $escaped_redirect_url, 301 )
			->andThrow( new Exception( 'halted' ) );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( 'halted' );

		$functions->redirect( $raw_redirect_url );
	}

	public function test_redirect_calls_terminate_exactly_once_after_wp_safe_redirect() {
		$_SERVER['REQUEST_URI'] = '/current-page/';

		$functions = new class() extends Disable_Blog_Functions {
			/**
			 * @var string[]
			 */
			public $call_log = array();

			protected function terminate() {
				$this->call_log[] = 'terminate';
			}
		};

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_unslash' )->with( '/current-page/' )->andReturn( '/current-page/' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( '/current-page/' )->andReturn( '/current-page/' );
		$this->stub_home_url();

		WP_Mock::expectFilterAdded(
			'wp_safe_redirect_fallback',
			array( $functions, 'wp_safe_redirect_fallback' ),
			9,
			1
		);

		$redirect_url = 'https://example.test/target/';

		WP_Mock::userFunction( 'esc_url_raw' )->with( $redirect_url )->andReturn( $redirect_url );
		$this->stub_filter_strict( 'dwpb_pass_query_string_on_redirect', false, false );
		$this->stub_redirect_status_code_filter( 'https://example.test/current-page/', $redirect_url, 301 );
		$this->stub_real_absint();

		WP_Mock::userFunction( 'wp_safe_redirect' )
			->once()
			->with( $redirect_url, 301 )
			->andReturnUsing(
				function () use ( $functions ) {
					$functions->call_log[] = 'wp_safe_redirect';
				}
			);

		$this->assertNull( $functions->redirect( $redirect_url ) );

		$this->assertSame( array( 'wp_safe_redirect', 'terminate' ), $functions->call_log );
	}

	public function test_parse_query_string_returns_url_unchanged_when_query_string_not_set() {
		unset( $_SERVER['QUERY_STRING'] );

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'add_query_arg' )->never();

		$this->assertSame(
			'https://example.test/target/',
			$this->invoke_private( $functions, 'parse_query_string', array( 'https://example.test/target/' ) )
		);
	}

	public function test_parse_query_string_returns_url_unchanged_when_query_string_empty() {
		$_SERVER['QUERY_STRING'] = '';

		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'add_query_arg' )->never();

		$this->assertSame(
			'https://example.test/target/',
			$this->invoke_private( $functions, 'parse_query_string', array( 'https://example.test/target/' ) )
		);
	}

	public function test_parse_query_string_returns_url_unchanged_when_no_allowed_query_vars() {
		$_SERVER['QUERY_STRING'] = 'foo=bar';

		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array() );
		WP_Mock::userFunction( 'add_query_arg' )->never();

		$this->assertSame(
			'https://example.test/target/',
			$this->invoke_private( $functions, 'parse_query_string', array( 'https://example.test/target/' ) )
		);
	}

	public function test_parse_query_string_filters_to_allowed_vars_and_appends_to_url() {
		$_SERVER['QUERY_STRING'] = 'foo=bar&baz=qux&empty=';

		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array( 'foo', 'empty' ) );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'foo' )->andReturn( 'foo' );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'empty' )->andReturn( 'empty' );

		WP_Mock::userFunction( 'add_query_arg' )
			->once()
			->with( array( 'foo' => 'bar' ), 'https://example.test/target/' )
			->andReturn( 'https://example.test/target/?foo=bar' );

		$result = $this->invoke_private( $functions, 'parse_query_string', array( 'https://example.test/target/' ) );

		$this->assertSame( 'https://example.test/target/?foo=bar', $result );
	}

	public function test_parse_query_string_returns_url_unchanged_when_none_of_the_query_string_vars_are_allowed() {
		$_SERVER['QUERY_STRING'] = 'foo=bar';

		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array( 'zzz' ) );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'zzz' )->andReturn( 'zzz' );

		WP_Mock::userFunction( 'add_query_arg' )->never();

		$result = $this->invoke_private( $functions, 'parse_query_string', array( 'https://example.test/target/' ) );

		$this->assertSame( 'https://example.test/target/', $result );
	}

	public function test_get_allowed_query_vars_returns_empty_array_by_default() {
		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array() );
		WP_Mock::userFunction( 'sanitize_key' )->never();

		$this->assertSame( array(), $this->invoke_private( $functions, 'get_allowed_query_vars' ) );
	}

	/**
	 * array_filter() preserves keys, so the dropped entry leaves a gap.
	 */
	public function test_get_allowed_query_vars_sanitizes_keys_and_drops_empty_values() {
		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_allowed_query_vars', array(), array( 'Foo', '', 'Bar_Baz' ) );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'Foo' )->andReturn( 'foo' );
		WP_Mock::userFunction( 'sanitize_key' )->with( '' )->andReturn( '' );
		WP_Mock::userFunction( 'sanitize_key' )->with( 'Bar_Baz' )->andReturn( 'bar_baz' );

		$result = $this->invoke_private( $functions, 'get_allowed_query_vars' );

		$this->assertSame( array( 0 => 'foo', 2 => 'bar_baz' ), $result );
	}

	private function assert_redirect_status_code( $filtered_value, $expected ) {
		$functions    = new Disable_Blog_Functions();
		$current_url  = 'https://example.test/current/';
		$redirect_url = 'https://example.test/redirect/';

		$this->stub_redirect_status_code_filter( $current_url, $redirect_url, $filtered_value );

		$this->stub_real_absint();

		$result = $this->invoke_private( $functions, 'get_redirect_status_code', array( $current_url, $redirect_url ) );

		$this->assertSame( $expected, $result );
	}

	public function test_get_redirect_status_code_clamps_299_to_301() {
		$this->assert_redirect_status_code( 299, 301 );
	}

	public function test_get_redirect_status_code_allows_300_boundary() {
		$this->assert_redirect_status_code( 300, 300 );
	}

	public function test_get_redirect_status_code_allows_399_boundary() {
		$this->assert_redirect_status_code( 399, 399 );
	}

	public function test_get_redirect_status_code_clamps_400_to_301() {
		$this->assert_redirect_status_code( 400, 301 );
	}

	public function test_get_redirect_status_code_clamps_zero_to_301() {
		$this->assert_redirect_status_code( 0, 301 );
	}

	public function test_get_redirect_status_code_clamps_non_numeric_value_to_301() {
		$this->assert_redirect_status_code( 'not-a-number', 301 );
	}

	/**
	 * A numeric string passes the range checks too, so only the type shows the
	 * cast.
	 */
	public function test_get_redirect_status_code_returns_absint_not_raw_filtered_value() {
		$this->assert_redirect_status_code( '350', 350 );
	}

	public function test_wp_safe_redirect_fallback_returns_original_url_when_in_admin() {
		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'home_url' )->never();

		$this->assertSame(
			'https://example.test/wp-login.php',
			$functions->wp_safe_redirect_fallback( 'https://example.test/wp-login.php' )
		);
	}

	public function test_wp_safe_redirect_fallback_returns_home_url_when_not_admin() {
		$functions = new Disable_Blog_Functions();

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );

		$this->assertSame(
			'https://example.test/',
			$functions->wp_safe_redirect_fallback( 'https://example.test/wp-login.php' )
		);
	}

	public function test_author_archive_post_types_returns_filtered_post_types_when_non_empty() {
		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_author_archive_post_types', array(), array( 'book' ) );

		$this->assertSame( array( 'book' ), $functions->author_archive_post_types() );
	}

	public function test_author_archive_post_types_returns_false_when_empty_by_default() {
		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_author_archive_post_types', array(), array() );

		$this->assertFalse( $functions->author_archive_post_types() );
	}

	public function test_disable_author_archives_defaults_to_false() {
		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_disable_author_archives', false, false );

		$this->assertFalse( $functions->disable_author_archives() );
	}

	public function test_disable_author_archives_true_when_filtered() {
		$functions = new Disable_Blog_Functions();

		$this->stub_filter_strict( 'dwpb_disable_author_archives', false, true );

		$this->assertTrue( $functions->disable_author_archives() );
	}

	public function test_disable_feeds_defaults_is_comment_feed_to_false_when_omitted() {
		$functions = new Disable_Blog_Functions();
		$post      = (object) array( 'ID' => 1 );

		$this->stub_disable_feed_filter( $post, false, false );

		$this->assertFalse( $functions->disable_feeds( $post ) );
	}

	public function test_disable_feeds_defaults_to_true_and_passes_post_and_comment_feed_flag_to_filter() {
		$functions = new Disable_Blog_Functions();
		$post      = (object) array( 'ID' => 1 );

		$this->stub_disable_feed_filter( $post, true, true );

		$this->assertTrue( $functions->disable_feeds( $post, true ) );
	}

	public function test_disable_feeds_false_when_filtered() {
		$functions = new Disable_Blog_Functions();
		$post      = (object) array( 'ID' => 1 );

		$this->stub_disable_feed_filter( $post, false, false );

		$this->assertFalse( $functions->disable_feeds( $post, false ) );
	}
}
