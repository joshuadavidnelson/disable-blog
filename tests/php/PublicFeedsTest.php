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
	private $original_wp_query;

	protected function set_up() {
		parent::set_up();

		global $post, $wp_query;
		$this->original_post     = $post ?? null;
		$this->original_wp_query = $wp_query ?? null;
		$post                    = null;
		$wp_query                = null;
	}

	protected function tear_down() {
		global $post, $wp_query;
		$post     = $this->original_post;
		$wp_query = $this->original_wp_query;

		parent::tear_down();
	}

	private function invoke_is_post_feed_request( Disable_Blog_Public $public ) {
		$reflection = new ReflectionMethod( $public, 'is_post_feed_request' );
		$this->make_accessible( $reflection );

		return $reflection->invoke( $public );
	}

	/**
	 * A mock, because the class can't be declared for the whole suite: the term
	 * count tests replace WP_Query. Without arguments this is the main feed.
	 *
	 * @param array $query The conditions that are true and the query's values.
	 */
	private function set_main_query( array $query = array() ) {
		global $wp_query;

		$query = array_merge(
			array(
				'is_404'      => false,
				'is_search'   => false,
				'is_singular' => false,
				'is_tax'      => false,
				'post_type'   => '',
				'post'        => null,
				'taxonomies'  => array(),
			),
			$query
		);

		/**
		 * @var WP_Tax_Query&Mockery\MockInterface $tax_query
		 */
		$tax_query                = Mockery::mock( 'WP_Tax_Query' );
		$tax_query->queried_terms = array_fill_keys( $query['taxonomies'], array() );

		/**
		 * @var WP_Query&Mockery\MockInterface $main_query
		 */
		$main_query            = Mockery::mock( 'WP_Query' );
		$main_query->post      = $query['post'];
		$main_query->tax_query = $tax_query;
		foreach ( array( 'is_404', 'is_search', 'is_singular', 'is_tax' ) as $condition ) {
			$main_query->shouldReceive( $condition )->andReturn( $query[ $condition ] );
		}
		$main_query->shouldReceive( 'get' )->with( 'post_type' )->andReturn( $query['post_type'] );

		$wp_query = $main_query;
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
		$this->set_main_query(
			array(
				'is_singular' => true,
				'post'        => new WP_Post( array( 'post_type' => 'page' ) ),
			)
		);

		$functions                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_feeds_return = true;
		$public                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->disable_feed( false );

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_disable_feed_redirects_to_home_url_by_default() {
		$this->set_main_query();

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

		global $post;
		$post = new WP_Post();
		$this->set_main_query();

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
		$this->set_main_query();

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
		$this->set_main_query();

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
	public function test_is_post_feed_request_false_without_a_main_query() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_is_post_feed_request( $public ) );
	}

	public function data_post_feed_requests() {
		return array(
			'main feed'                   => array( true, array() ),
			'not found'                   => array( false, array( 'is_404' => true ) ),
			'search'                      => array( false, array( 'is_search' => true ) ),
			'single post'                 => array(
				true,
				array(
					'is_singular' => true,
					'post'        => new WP_Post(),
				),
			),
			'page'                        => array(
				false,
				array(
					'is_singular' => true,
					'post'        => new WP_Post( array( 'post_type' => 'page' ) ),
				),
			),
			'singular without a post'     => array( false, array( 'is_singular' => true ) ),
			'post type'                   => array( true, array( 'post_type' => 'post' ) ),
			'post type in an array'       => array( true, array( 'post_type' => array( 'post' ) ) ),
			'repeated post type'          => array( true, array( 'post_type' => array( 'post', 'post' ) ) ),
			'empty post type'             => array( true, array( 'post_type' => array( '' ) ) ),
			'another post type'           => array( false, array( 'post_type' => 'book' ) ),
			'posts and another type'      => array( false, array( 'post_type' => array( 'post', 'book' ) ) ),
			'other post types'            => array( false, array( 'post_type' => array( 'page', 'book' ) ) ),
			'value loosely equal to post' => array( false, array( 'post_type' => array( true ) ) ),
		);
	}

	/**
	 * @dataProvider data_post_feed_requests
	 */
	public function test_is_post_feed_request( $expected, array $query ) {
		$this->set_main_query( $query );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $this->invoke_is_post_feed_request( $public ) );
	}

	public function data_custom_taxonomy_feed_requests() {
		return array(
			'used only by posts'         => array( true, array( 'topic' => false ) ),
			'used by another post type'  => array( false, array( 'genre' => array( 'book' ) ) ),
			'one of two used by another' => array(
				false,
				array(
					'topic' => false,
					'genre' => array( 'book' ),
				),
			),
		);
	}

	/**
	 * @dataProvider data_custom_taxonomy_feed_requests
	 *
	 * @param bool  $expected
	 * @param array $taxonomies The post types other than 'post', by taxonomy.
	 */
	public function test_is_post_feed_request_for_a_custom_taxonomy( $expected, array $taxonomies ) {
		$this->set_main_query(
			array(
				'is_tax'     => true,
				'taxonomies' => array_keys( $taxonomies ),
			)
		);
		WP_Mock::userFunction( 'get_post_types' )->with( array(), 'names' )->andReturn( array() );
		foreach ( $taxonomies as $taxonomy => $post_types ) {
			WP_Mock::onFilter( 'dwpb_taxonomy_support' )->with( null, $taxonomy, array(), array(), 'names' )->reply( $post_types );
		}

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $this->invoke_is_post_feed_request( $public ) );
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
