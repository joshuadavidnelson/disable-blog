<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/Support/fixtures/class-public-functions-double.php';

/**
 * @covers Disable_Blog_Public::xmlrpc_methods
 * @covers Disable_Blog_Public::get_disabled_xmlrpc_methods
 * @covers Disable_Blog_Public::filter_wp_headers
 * @covers Disable_Blog_Public::remove_pingback_header_fallback
 * @covers Disable_Blog_Public::wp_sitemaps_post_types
 * @covers Disable_Blog_Public::wp_sitemaps_taxonomies
 * @covers Disable_Blog_Public::wp_author_sitemaps
 * @covers Disable_Blog_Public::disable_removed_sitemaps
 */
class PublicMiscTest extends TestCase {

	/**
	 * @var mixed
	 */
	private $original_wp_query;

	protected function set_up() {
		parent::set_up();

		global $wp_query;
		$this->original_wp_query = $wp_query ?? null;
	}

	protected function tear_down() {
		global $wp_query;
		$wp_query = $this->original_wp_query;

		parent::tear_down();
	}

	private function invoke_get_disabled_xmlrpc_methods( Disable_Blog_Public $public ) {
		$reflection = new ReflectionMethod( $public, 'get_disabled_xmlrpc_methods' );
		$this->make_accessible( $reflection );

		return $reflection->invoke( $public );
	}

	private function base_xmlrpc_methods() {
		return array(
			'wp.getUsersBlogs',
			'wp.newPost',
			'wp.editPost',
			'wp.deletePost',
			'wp.getPost',
			'wp.getPosts',
			'blogger.getPost',
			'blogger.getRecentPosts',
			'blogger.newPost',
			'blogger.editPost',
			'blogger.deletePost',
			'metaWeblog.newPost',
			'metaWeblog.editPost',
			'metaWeblog.getPost',
			'metaWeblog.getRecentPosts',
			'metaWeblog.deletePost',
			'mt.getRecentPostTitles',
			'mt.getTrackbackPings',
			'mt.publishPost',
			'pingback.ping',
			'pingback.extensions.getPingbacks',
			'demo.sayHello',
			'demo.addTwoNumbers',
		);
	}

	private function category_xmlrpc_methods() {
		return array(
			'wp.newCategory',
			'wp.deleteCategory',
			'mt.getCategoryList',
			'wp.suggestCategories',
			'mt.getPostCategories',
			'mt.setPostCategories',
			'metaWeblog.getCategories',
		);
	}

	private function all_xmlrpc_methods() {
		return array_merge( $this->base_xmlrpc_methods(), $this->category_xmlrpc_methods(), array( 'wp.getTags' ) );
	}

	private function stub_tax_lookup_plumbing() {
		WP_Mock::userFunction( 'get_post_types' )->with( array(), 'names' )->andReturn( array() );
	}

	/**
	 * Needs stub_tax_lookup_plumbing() first.
	 */
	private function stub_post_types_with_tax_result( $taxonomy, $return_value ) {
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, $taxonomy, array(), array(), 'names' )
			->reply( $return_value );
	}

	private function assert_no_404_side_effects() {
		global $wp_query;
		$wp_query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$wp_query->shouldNotReceive( 'set_404' );

		WP_Mock::userFunction( 'status_header' )->never();
		WP_Mock::userFunction( 'nocache_headers' )->never();
	}

	public function test_get_disabled_xmlrpc_methods_includes_taxonomy_methods_when_neither_taxonomy_used_elsewhere() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		$expected = array_merge( $this->base_xmlrpc_methods(), $this->category_xmlrpc_methods(), array( 'wp.getTags' ) );
		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $expected )->reply( $expected );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $this->invoke_get_disabled_xmlrpc_methods( $public ) );
	}

	public function test_get_disabled_xmlrpc_methods_omits_category_methods_when_other_post_types_use_category() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', array( 'book' ) );
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		$expected = array_merge( $this->base_xmlrpc_methods(), array( 'wp.getTags' ) );
		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $expected )->reply( $expected );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $this->invoke_get_disabled_xmlrpc_methods( $public ) );
	}

	public function test_get_disabled_xmlrpc_methods_omits_get_tags_when_other_post_types_use_post_tag() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', array( 'book' ) );

		$expected = array_merge( $this->base_xmlrpc_methods(), $this->category_xmlrpc_methods() );
		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $expected )->reply( $expected );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $this->invoke_get_disabled_xmlrpc_methods( $public ) );
	}

	public function test_get_disabled_xmlrpc_methods_omits_all_taxonomy_methods_when_both_taxonomies_used_elsewhere() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', array( 'book' ) );
		$this->stub_post_types_with_tax_result( 'post_tag', array( 'book' ) );

		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $this->base_xmlrpc_methods() )->reply( $this->base_xmlrpc_methods() );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame( $this->base_xmlrpc_methods(), $this->invoke_get_disabled_xmlrpc_methods( $public ) );
	}

	public function test_get_disabled_xmlrpc_methods_filter_returning_false_disables_functionality() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $this->all_xmlrpc_methods() )->reply( false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_get_disabled_xmlrpc_methods( $public ) );
	}

	/**
	 * array_filter() preserves keys, so the dropped entry leaves a gap.
	 */
	public function test_get_disabled_xmlrpc_methods_filters_out_non_string_entries() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $this->all_xmlrpc_methods() )->reply( array( 'wp.newPost', 123, 'wp.editPost' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertSame(
			array( 0 => 'wp.newPost', 2 => 'wp.editPost' ),
			$this->invoke_get_disabled_xmlrpc_methods( $public )
		);
	}

	public function test_xmlrpc_methods_removes_configured_methods_and_keeps_others() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $this->all_xmlrpc_methods() )->reply( array( 'wp.newPost', 'wp.getTags' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$methods = array(
			'wp.newPost'  => 'callback_a',
			'wp.getTags'  => 'callback_b',
			'wp.getUsers' => 'callback_c',
		);

		$this->assertSame(
			array( 'wp.getUsers' => 'callback_c' ),
			$public->xmlrpc_methods( $methods )
		);
	}

	public function test_xmlrpc_methods_returns_methods_unchanged_when_none_to_remove_are_present() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		WP_Mock::onFilter( 'dwpb_disabled_xmlrpc_methods' )->with( $this->all_xmlrpc_methods() )->reply( array( 'wp.newPost' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$methods = array( 'wp.getUsers' => 'callback_c' );

		$this->assertSame( $methods, $public->xmlrpc_methods( $methods ) );
	}

	public function test_filter_wp_headers_removes_pingback_header_by_default() {
		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$headers = array(
			'X-Pingback' => 'https://example.test/xmlrpc.php',
			'Other'      => 'value',
		);

		$this->assertSame( array( 'Other' => 'value' ), $public->filter_wp_headers( $headers ) );
	}

	public function test_filter_wp_headers_dwpb_remove_pingback_header_filter_false_keeps_header() {
		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$headers = array( 'X-Pingback' => 'https://example.test/xmlrpc.php' );

		$this->assertSame( $headers, $public->filter_wp_headers( $headers ) );
	}

	public function test_filter_wp_headers_noop_when_pingback_header_absent() {
		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$headers = array( 'Other' => 'value' );

		$this->assertSame( $headers, $public->filter_wp_headers( $headers ) );
	}

	public function test_remove_pingback_header_fallback_returns_early_when_filter_disables_it() {
		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		// The header functions can't be mocked, so this can't be checked directly.
		$this->assertNull( $public->remove_pingback_header_fallback() );
	}

	/**
	 * The header functions can't be mocked, and PHPUnit has already printed output,
	 * so only the path for sent headers runs here.
	 */
	public function test_remove_pingback_header_fallback_skips_header_remove_once_headers_have_actually_been_sent() {
		$this->assertTrue( headers_sent(), "Expected PHPUnit's own CLI output to have already marked headers as sent." );

		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->remove_pingback_header_fallback() );
	}

	/**
	 * In its own process, because only there no output has been sent yet and
	 * header_remove() is reached.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_remove_pingback_header_fallback_calls_header_remove_when_headers_not_yet_sent() {
		$this->assertFalse( headers_sent(), 'Expected a fresh process to not have sent headers yet.' );

		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->remove_pingback_header_fallback() );
	}

	public function test_wp_sitemaps_post_types_removes_post_key() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$result = $public->wp_sitemaps_post_types(
			array(
				'post' => 'PostType',
				'page' => 'PageType',
			)
		);

		$this->assertSame( array( 'page' => 'PageType' ), $result );
	}

	public function test_wp_sitemaps_post_types_unchanged_when_post_key_absent() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$input = array( 'page' => 'PageType' );

		$this->assertSame( $input, $public->wp_sitemaps_post_types( $input ) );
	}

	public function test_wp_sitemaps_taxonomies_removes_both_when_neither_used_by_other_post_types() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$result = $public->wp_sitemaps_taxonomies(
			array(
				'post_tag'    => 'a',
				'category'    => 'b',
				'post_format' => 'c',
			)
		);

		$this->assertSame( array( 'post_format' => 'c' ), $result );
	}

	public function test_wp_sitemaps_taxonomies_keeps_category_when_other_post_types_use_it() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', array( 'book' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$result = $public->wp_sitemaps_taxonomies(
			array(
				'post_tag' => 'a',
				'category' => 'b',
			)
		);

		$this->assertSame( array( 'category' => 'b' ), $result );
	}

	/**
	 * The other lookup isn't stubbed, so calling it would fail in strict mode.
	 */
	public function test_wp_sitemaps_taxonomies_skips_lookup_for_taxonomy_key_not_present() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$result = $public->wp_sitemaps_taxonomies( array( 'post_tag' => 'a' ) );

		$this->assertSame( array(), $result );
	}

	public function test_wp_author_sitemaps_returns_provider_unchanged_when_name_is_not_users() {
		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );
		$provider  = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'posts' ) );
	}

	public function test_wp_author_sitemaps_returns_false_when_disable_author_archives_true() {
		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( true )->reply( true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_returns_false_when_no_post_types_support_author_archives() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = false;
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( true )->reply( true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_returns_provider_when_post_types_support_author_archives() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( false )->reply( false );

		$provider = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function test_wp_author_sitemaps_dwpb_disable_user_sitemap_filter_can_force_disable() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( false )->reply( true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_dwpb_disable_user_sitemap_filter_can_force_enable() {
		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( true )->reply( false );

		$provider = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function test_disable_removed_sitemaps_returns_early_when_sitemap_query_var_empty() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( '' );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * With a registry in place, because 'index' is never a provider and would
	 * otherwise get a 404.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_removed_sitemaps_returns_early_when_sitemap_is_index() {
		require_once __DIR__ . '/Support/fixtures/class-wp-sitemaps-stub.php';

		function wp_sitemaps_get_server() {
			return new WP_Sitemaps( new WP_Sitemaps_Registry( array( 'posts' => new stdClass() ) ) );
		}

		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'index' );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * Another plugin can use a name that isn't registered.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_removed_sitemaps_leaves_other_sitemaps_alone() {
		require_once __DIR__ . '/Support/fixtures/class-wp-sitemaps-stub.php';

		function wp_sitemaps_get_server() {
			return new WP_Sitemaps( new WP_Sitemaps_Registry( array( 'posts' => new stdClass() ) ) );
		}

		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'news' );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( true );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * The function doesn't exist in this suite.
	 */
	public function test_disable_removed_sitemaps_returns_early_when_wp_sitemaps_get_server_undefined() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'users' );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( true );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * In its own process, because a declared function can't be removed again.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_removed_sitemaps_returns_early_when_server_is_not_a_wp_sitemaps_instance() {
		function wp_sitemaps_get_server() {
			return new stdClass();
		}

		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'users' );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( true );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * In its own process, because a declared function can't be removed again.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_removed_sitemaps_returns_early_when_provider_still_registered() {
		require_once __DIR__ . '/Support/fixtures/class-wp-sitemaps-stub.php';

		function wp_sitemaps_get_server() {
			return new WP_Sitemaps(
				new WP_Sitemaps_Registry(
					array(
						'posts' => new stdClass(),
						'users' => new stdClass(),
					)
				)
			);
		}

		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'users' );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( true );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_removed_sitemaps_404s_when_provider_was_removed() {
		require_once __DIR__ . '/Support/fixtures/class-wp-sitemaps-stub.php';

		function wp_sitemaps_get_server() {
			return new WP_Sitemaps( new WP_Sitemaps_Registry( array( 'posts' => new stdClass() ) ) );
		}

		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'users' );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( true );

		global $wp_query;
		$wp_query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$wp_query->shouldReceive( 'set_404' )->once();

		WP_Mock::userFunction( 'status_header' )->once()->with( 404 );
		WP_Mock::userFunction( 'nocache_headers' )->once();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_disable_removed_sitemaps_dwpb_disable_removed_sitemaps_filter_false_prevents_404() {
		require_once __DIR__ . '/Support/fixtures/class-wp-sitemaps-stub.php';

		function wp_sitemaps_get_server() {
			return new WP_Sitemaps( new WP_Sitemaps_Registry( array( 'posts' => new stdClass() ) ) );
		}

		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'users' );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( false );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}
}
