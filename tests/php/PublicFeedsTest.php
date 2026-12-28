<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/Support/fixtures/class-public-functions-double.php';

/**
 * @covers Disable_Blog_Public::disable_feed
 * @covers Disable_Blog_Public::is_post_feed_request
 * @covers Disable_Blog_Public::feed_links_show_posts_feed
 * @covers Disable_Blog_Public::feed_links_show_comments_feed
 * @covers Disable_Blog_Public::header_feeds
 */
class PublicFeedsTest extends TestCase {

	/**
	 * @var mixed
	 */
	private $original_post;

	/**
	 * @var mixed
	 */
	private $original_wp;

	protected function set_up() {
		parent::set_up();

		global $post, $wp;
		$this->original_post = $post ?? null;
		$this->original_wp   = $wp ?? null;
		$post                = null;
	}

	protected function tear_down() {
		global $post, $wp;
		$post = $this->original_post;
		$wp   = $this->original_wp;

		parent::tear_down();
	}

	private function invoke_is_post_feed_request( Disable_Blog_Public $public ) {
		$reflection = new ReflectionMethod( $public, 'is_post_feed_request' );
		$this->make_accessible( $reflection );

		return $reflection->invoke( $public );
	}

	/**
	 * WP_Mock can't tell false, '' and an empty array apart, so the real arguments
	 * are checked too.
	 */
	private function stub_post_types_with_feature_result( $feature, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		WP_Mock::userFunction( 'wp_cache_get' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_types' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_cache_set' )->andReturn( null );
		WP_Mock::onFilter( "dwpb_post_types_supporting_{$feature}" )->with( false, array() )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $post_types_with_feature, $args ) use ( $return_value ) {
					$this->assertFalse( $post_types_with_feature );
					$this->assertSame( array(), $args );

					return $return_value;
				}
			)
		);
	}

	/**
	 * WP_Mock compares filter arguments as strings, so the real arguments are
	 * checked too.
	 */
	private function stub_redirect_feeds_filter( $url, $post, $is_comment_feed, $reply ) {
		WP_Mock::onFilter( 'dwpb_redirect_feeds' )->with( $url, $post, $is_comment_feed )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $actual_url, $actual_post, $actual_is_comment_feed ) use ( $url, $post, $is_comment_feed, $reply ) {
					$this->assertSame( $url, $actual_url );
					$this->assertSame( $post, $actual_post );
					$this->assertSame( $is_comment_feed, $actual_is_comment_feed );

					return $reply;
				}
			)
		);
	}

	/**
	 * WP_Mock compares filter arguments as strings, so the real arguments are
	 * checked too.
	 */
	private function stub_feed_message_filter( $post, $is_comment_feed, $reply ) {
		WP_Mock::onFilter( 'dwpb_feed_message' )->with( false, $post, $is_comment_feed )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $default, $actual_post, $actual_is_comment_feed ) use ( $post, $is_comment_feed, $reply ) {
					$this->assertFalse( $default );
					$this->assertSame( $post, $actual_post );
					$this->assertSame( $is_comment_feed, $actual_is_comment_feed );

					return $reply;
				}
			)
		);
	}

	private function allowed_feed_html() {
		return array(
			'a' => array(
				'href' => array(),
				'name' => array(),
				'id'   => array(),
			),
		);
	}

	public function test_disable_feed_returns_early_for_comment_feed_when_other_post_types_support_comments() {
		$this->stub_post_types_with_feature_result( 'comments', array( 'book' ) );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( true );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_post_feed_never_checks_post_types_with_feature() {
		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = false;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( false );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_does_nothing_when_functions_disable_feeds_returns_false() {
		$this->stub_post_types_with_feature_result( 'comments', false );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = false;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( true );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_does_nothing_when_not_a_post_feed_request() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'p' => 5 ) );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( false );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_redirects_to_home_url_by_default() {
		global $wp;
		// Without a post type, a feed counts as the post feed.
		$wp = (object) array( 'query_vars' => array( 'feed' => 'feed' ) );

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		$this->stub_redirect_feeds_filter( 'https://example.test/', null, false, 'https://example.test/' );
		$this->stub_feed_message_filter( null, false, false );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( false );

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_disable_feed_dwpb_redirect_feeds_filter_overrides_url() {
		$this->stub_post_types_with_feature_result( 'comments', false );

		global $post, $wp;
		$post = new WP_Post();
		$wp   = (object) array( 'query_vars' => array( 'feed' => 'feed' ) );

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		$this->stub_redirect_feeds_filter( 'https://example.test/', $post, true, 'https://example.test/custom-feed-redirect/' );
		$this->stub_feed_message_filter( $post, true, false );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( true );

		$this->assertSame( array( 'https://example.test/custom-feed-redirect/' ), $functions->redirect_calls );
	}

	public function test_disable_feed_dwpb_feed_message_true_reaches_wp_die_with_default_message() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'feed' => 'feed' ) );

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		$this->stub_redirect_feeds_filter( 'https://example.test/', null, false, 'https://example.test/' );
		$this->stub_feed_message_filter( null, false, true );
		WP_Mock::userFunction( 'esc_url_raw' )->with( 'https://example.test/' )->andReturn( 'https://example.test/' );

		$expected_message = 'No feed available, please visit our homepage:: <a href="https://example.test/">https://example.test/</a>';

		WP_Mock::onFilter( 'dwpb_feed_die_message' )->with( $expected_message )->reply( $expected_message );

		WP_Mock::userFunction( 'wp_kses' )
			->once()
			->with( $expected_message, $this->allowed_feed_html() )
			->andReturn( $expected_message );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( $expected_message );

		$public->disable_feed( false );
	}

	public function test_disable_feed_dwpb_feed_die_message_filter_overrides_message() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'feed' => 'feed' ) );

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		$this->stub_redirect_feeds_filter( 'https://example.test/', null, false, 'https://example.test/' );
		$this->stub_feed_message_filter( null, false, true );
		WP_Mock::userFunction( 'esc_url_raw' )->with( 'https://example.test/' )->andReturn( 'https://example.test/' );

		$default_message  = 'No feed available, please visit our homepage:: <a href="https://example.test/">https://example.test/</a>';
		$expected_message = 'Custom feed removal notice.';

		WP_Mock::onFilter( 'dwpb_feed_die_message' )->with( $default_message )->reply( $expected_message );

		WP_Mock::userFunction( 'wp_kses' )
			->once()
			->with( $expected_message, $this->allowed_feed_html() )
			->andReturn( $expected_message );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( $expected_message );

		$public->disable_feed( false );
	}

	public function test_is_post_feed_request_false_when_query_vars_empty() {
		global $wp;
		$wp = (object) array( 'query_vars' => array() );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_is_post_feed_request_false_when_query_vars_not_an_array() {
		global $wp;
		$wp = (object) array( 'query_vars' => 'not-an-array' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_is_post_feed_request_false_when_any_singular_query_var_present() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		global $wp;
		foreach ( array( 'p', 'name', 'pagename', 'page_id', 'attachment', 'attachment_id' ) as $var ) {
			$wp = (object) array( 'query_vars' => array( $var => 'some-value' ) );

			$this->assertFalse(
				$this->invoke_is_post_feed_request( $public ),
				"Expected false when the '{$var}' query var is present."
			);
		}
	}

	public function test_is_post_feed_request_true_when_post_type_query_var_absent() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'paged' => 2 ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_is_post_feed_request_true_when_post_type_array_contains_post() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'post_type' => array( 'post', 'page' ) ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_is_post_feed_request( $public ) );
	}

	/**
	 * A loose comparison would let `true` match 'post'.
	 */
	public function test_is_post_feed_request_false_when_post_type_array_contains_only_loosely_equal_value() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'post_type' => array( true ) ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_is_post_feed_request_false_when_post_type_array_does_not_contain_post() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'post_type' => array( 'page', 'book' ) ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_is_post_feed_request_true_when_post_type_string_is_post() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'post_type' => 'post' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_is_post_feed_request_false_when_post_type_string_is_not_post() {
		global $wp;
		$wp = (object) array( 'query_vars' => array( 'post_type' => 'page' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_is_post_feed_request( $public ) );
	}

	public function test_feed_links_show_posts_feed_always_returns_false() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->feed_links_show_posts_feed( true ) );
		$this->assertFalse( $public->feed_links_show_posts_feed( false ) );
	}

	public function test_feed_links_show_comments_feed_disables_link_when_no_other_post_types_support_comments() {
		$this->stub_post_types_with_feature_result( 'comments', false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->feed_links_show_comments_feed( true ) );
	}

	public function test_feed_links_show_comments_feed_leaves_link_unchanged_when_other_post_types_support_comments() {
		$this->stub_post_types_with_feature_result( 'comments', array( 'book' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $public->feed_links_show_comments_feed( true ) );
		$this->assertFalse( $public->feed_links_show_comments_feed( false ) );
	}

	public function test_header_feeds_removes_all_four_feed_actions_from_wp_head() {
		WP_Mock::userFunction( 'remove_action' )->once()->with( 'wp_head', 'feed_links', 2 );
		WP_Mock::userFunction( 'remove_action' )->once()->with( 'wp_head', 'feed_links_extra', 3 );
		WP_Mock::userFunction( 'remove_action' )->once()->with( 'wp_head', 'rsd_link', 10 );
		WP_Mock::userFunction( 'remove_action' )->once()->with( 'wp_head', 'wlwmanifest_link', 10 );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->header_feeds() );
	}
}
