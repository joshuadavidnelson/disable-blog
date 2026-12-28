<?php
/**
 * @package DisableBlog
 */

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

	private function invoke_get_disabled_xmlrpc_methods( Disable_Blog_Public $public ) {
		$reflection = $this->accessible( new ReflectionMethod( $public, 'get_disabled_xmlrpc_methods' ) );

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
		$public    = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );
		$provider  = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'posts' ) );
	}

	public function test_wp_author_sitemaps_returns_false_when_disable_author_archives_true() {
		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( true )->reply( true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_returns_false_when_no_post_types_support_author_archives() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = false;
		$public                                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( true )->reply( true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_returns_provider_when_post_types_support_author_archives() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( false )->reply( false );

		$provider = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function test_wp_author_sitemaps_dwpb_disable_user_sitemap_filter_can_force_disable() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( false )->reply( true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_dwpb_disable_user_sitemap_filter_can_force_enable() {
		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions );

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( true )->reply( false );

		$provider = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function data_user_sitemap_requests() {
		return array(
			'removed users sitemap'    => array( 'users', array( 'posts' ), true, true ),
			'registered users sitemap' => array( 'users', array( 'posts', 'users' ), true, false ),
			'another plugin\'s sitemap' => array( 'news', array( 'posts' ), true, false ),
			'sitemap index'            => array( 'index', array( 'posts' ), true, false ),
			'no sitemap'               => array( '', array( 'posts' ), true, false ),
			'filter returns false'     => array( 'users', array( 'posts' ), false, false ),
			'no sitemaps server'       => array( 'users', null, true, false ),
		);
	}

	/**
	 * @dataProvider data_user_sitemap_requests
	 *
	 * @param string     $sitemap   The requested sitemap.
	 * @param array|null $providers The names of the registered sitemaps.
	 * @param bool       $filter    The reply of 'dwpb_disable_removed_sitemaps'.
	 * @param bool       $not_found Whether the request gets a 404.
	 */
	public function test_disable_removed_sitemaps( $sitemap, $providers, $filter, $not_found ) {
		$server = null;
		if ( null !== $providers ) {
			$server           = Mockery::mock( 'WP_Sitemaps' );
			$server->registry = Mockery::mock( 'WP_Sitemaps_Registry' );
			$server->registry->shouldReceive( 'get_providers' )->andReturn( array_fill_keys( $providers, new stdClass() ) );
		}
		WP_Mock::userFunction( 'wp_sitemaps_get_server' )->andReturn( $server );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( $sitemap );
		WP_Mock::onFilter( 'dwpb_disable_removed_sitemaps' )->with( true )->reply( $filter );

		global $wp_query;
		$original_wp_query = $wp_query ?? null;
		$wp_query          = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$times             = $not_found ? 1 : 0;
		$wp_query->shouldReceive( 'set_404' )->times( $times );
		WP_Mock::userFunction( 'status_header' )->times( $times )->with( 404 );
		WP_Mock::userFunction( 'nocache_headers' )->times( $times );

		( new Disable_Blog_Public( 'disable-blog', '0.5.6' ) )->disable_removed_sitemaps();

		$wp_query = $original_wp_query;
	}

	public function data_remove_pingback_header() {
		return array(
			'removed by default' => array( true, 1 ),
			'kept by the filter' => array( false, 0 ),
		);
	}

	/**
	 * Counts the calls, because header_remove() has no effect in the tests.
	 *
	 * @dataProvider data_remove_pingback_header
	 */
	public function test_remove_pingback_header_fallback( $remove, $calls ) {
		WP_Mock::onFilter( 'dwpb_remove_pingback_header' )->with( true )->reply( $remove );

		$public = new class( 'disable-blog', '0.5.7' ) extends Disable_Blog_Public {
			/**
			 * @var int
			 */
			public $calls = 0;

			protected function do_remove_pingback_header() {
				++$this->calls;
			}
		};

		$public->remove_pingback_header_fallback();

		$this->assertSame( $calls, $public->calls );
	}
}
