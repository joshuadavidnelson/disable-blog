<?php
/**
 * @package DisableBlog
 */

require_once __DIR__ . '/Support/fixtures/class-public-functions-double.php';

/**
 * @covers Disable_Blog_Public::disable_feed
 * @covers Disable_Blog_Public::feed_links_show_posts_feed
 * @covers Disable_Blog_Public::feed_links_show_comments_feed
 * @covers Disable_Blog_Public::header_feeds
 */
class PublicFeedsTest extends TestCase {

	/**
	 * @var mixed
	 */
	private $original_post;

	protected function set_up() {
		parent::set_up();

		global $post;
		$this->original_post = $post ?? null;
		$post                = null;
	}

	protected function tear_down() {
		global $post;
		$post = $this->original_post;

		parent::tear_down();
	}

	private function stub_post_types_with_feature_result( $feature, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		WP_Mock::userFunction( 'wp_cache_get' )->andReturn( false );
		WP_Mock::userFunction( 'get_post_types' )->andReturn( array() );
		WP_Mock::userFunction( 'wp_cache_set' )->andReturn( null );
		WP_Mock::onFilter( "dwpb_post_types_supporting_{$feature}" )->with( false, array() )->reply( $return_value );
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
		global $post;
		$post = new WP_Post();
		$this->stub_post_types_with_feature_result( 'comments', array( 'book' ) );

		$functions                       = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                          = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$public->disable_feed( true );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_post_feed_never_checks_post_types_with_feature() {
		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = false;
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$public->disable_feed( false );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_does_nothing_when_functions_disable_feeds_returns_false() {
		global $post;
		$post = new WP_Post();
		$this->stub_post_types_with_feature_result( 'comments', false );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = false;
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$public->disable_feed( true );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_does_nothing_when_global_post_is_not_a_post() {
		global $post;
		$post            = new WP_Post();
		$post->post_type = 'page';

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$public->disable_feed( false );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_redirects_to_home_url_by_default() {
		global $post;
		$post            = new WP_Post();
		$post->post_type = 'post';

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_feeds' )->with( 'https://example.test/', $post, false )->reply( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_feed_message' )->with( false, $post, false )->reply( false );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$public->disable_feed( false );

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_disable_feed_dwpb_redirect_feeds_filter_overrides_url() {
		$this->stub_post_types_with_feature_result( 'comments', false );

		global $post;
		$post            = new WP_Post();
		$post->post_type = 'post';

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_feeds' )
			->with( 'https://example.test/', $post, true )
			->reply( 'https://example.test/custom-feed-redirect/' );
		WP_Mock::onFilter( 'dwpb_feed_message' )->with( false, $post, true )->reply( false );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$public->disable_feed( true );

		$this->assertSame( array( 'https://example.test/custom-feed-redirect/' ), $functions->redirect_calls );
	}

	public function test_disable_feed_dwpb_feed_message_true_reaches_wp_die_with_default_message() {
		global $post;
		$post            = new WP_Post();
		$post->post_type = 'post';

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_feeds' )->with( 'https://example.test/', $post, false )->reply( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_feed_message' )->with( false, $post, false )->reply( true );
		WP_Mock::userFunction( 'esc_url_raw' )->with( 'https://example.test/' )->andReturn( 'https://example.test/' );

		$expected_message = 'No feed available, please visit our homepage:: <a href="https://example.test/">https://example.test/</a>';

		WP_Mock::onFilter( 'dwpb_feed_die_message' )->with( $expected_message )->reply( $expected_message );

		WP_Mock::userFunction( 'wp_kses' )
			->once()
			->with( $expected_message, $this->allowed_feed_html() )
			->andReturn( $expected_message );

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( $expected_message );

		$public->disable_feed( false );
	}

	public function test_disable_feed_dwpb_feed_die_message_filter_overrides_message() {
		global $post;
		$post            = new WP_Post();
		$post->post_type = 'post';

		WP_Mock::userFunction( 'home_url' )->once()->andReturn( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_feeds' )->with( 'https://example.test/', $post, false )->reply( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_feed_message' )->with( false, $post, false )->reply( true );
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
		$public                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( $expected_message );

		$public->disable_feed( false );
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
