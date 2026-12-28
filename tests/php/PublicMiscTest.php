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
		WP_Mock::userFunction( 'get_post_types' )
			->with(
				Mockery::on(
					function ( $args ) {
						return array() === $args;
					}
				),
				'names'
			)
			->andReturn( array() );
	}

	/**
	 * Needs stub_tax_lookup_plumbing() first.
	 */
	private function stub_post_types_with_tax_result( $taxonomy, $return_value ) {
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, $taxonomy, array(), array(), 'names' )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $null, $tax, $post_types, $args, $output ) use ( $return_value ) {
						$this->assertSame( array(), $post_types, 'dwpb_taxonomy_support must receive the exact $post_types array it documents.' );
						$this->assertSame( array(), $args, 'dwpb_taxonomy_support must receive the exact $args array it documents.' );

						return $return_value;
					}
				)
			);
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
		$this->stub_filter_strict( 'dwpb_remove_pingback_header', true, true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$headers = array(
			'X-Pingback' => 'https://example.test/xmlrpc.php',
			'Other'      => 'value',
		);

		$this->assertSame( array( 'Other' => 'value' ), $public->filter_wp_headers( $headers ) );
	}

	public function test_filter_wp_headers_dwpb_remove_pingback_header_filter_false_keeps_header() {
		$this->stub_filter_strict( 'dwpb_remove_pingback_header', true, false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$headers = array( 'X-Pingback' => 'https://example.test/xmlrpc.php' );

		$this->assertSame( $headers, $public->filter_wp_headers( $headers ) );
	}

	public function test_filter_wp_headers_noop_when_pingback_header_absent() {
		$this->stub_filter_strict( 'dwpb_remove_pingback_header', true, true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$headers = array( 'Other' => 'value' );

		$this->assertSame( $headers, $public->filter_wp_headers( $headers ) );
	}

	/**
	 * Checked through do_remove_pingback_header(), because headers_sent() and
	 * header_remove() can't be mocked.
	 */
	public function test_remove_pingback_header_fallback_returns_early_when_filter_disables_it() {
		$this->stub_filter_strict( 'dwpb_remove_pingback_header', true, false );

		$public = new class( 'disable-blog', '0.5.6' ) extends Disable_Blog_Public {
			/**
			 * @var int
			 */
			public $do_remove_pingback_header_calls = 0;

			protected function do_remove_pingback_header() {
				++$this->do_remove_pingback_header_calls;
			}
		};

		$this->assertNull( $public->remove_pingback_header_fallback() );
		$this->assertSame( 0, $public->do_remove_pingback_header_calls );
	}

	/**
	 * The header functions can't be mocked, and PHPUnit has already printed output,
	 * so only the path for sent headers runs here.
	 */
	public function test_remove_pingback_header_fallback_skips_header_remove_once_headers_have_actually_been_sent() {
		$this->assertTrue( headers_sent(), "Expected PHPUnit's own CLI output to have already marked headers as sent." );

		$this->stub_filter_strict( 'dwpb_remove_pingback_header', true, true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->remove_pingback_header_fallback() );
	}

	/**
	 * The method returns nothing either way, so the call itself is checked.
	 */
	public function test_remove_pingback_header_fallback_reaches_do_remove_pingback_header_when_filter_allows_it() {
		$this->stub_filter_strict( 'dwpb_remove_pingback_header', true, true );

		$public = new class( 'disable-blog', '0.5.6' ) extends Disable_Blog_Public {
			/**
			 * @var int
			 */
			public $do_remove_pingback_header_calls = 0;

			protected function do_remove_pingback_header() {
				++$this->do_remove_pingback_header_calls;
			}
		};

		$this->assertNull( $public->remove_pingback_header_fallback() );
		$this->assertSame( 1, $public->do_remove_pingback_header_calls );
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

		$this->stub_filter_strict( 'dwpb_disable_user_sitemap', true, true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_returns_false_when_no_post_types_support_author_archives() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = false;
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->stub_filter_strict( 'dwpb_disable_user_sitemap', true, true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_returns_provider_when_post_types_support_author_archives() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->stub_filter_strict( 'dwpb_disable_user_sitemap', false, false );

		$provider = new stdClass();

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function test_wp_author_sitemaps_dwpb_disable_user_sitemap_filter_can_force_disable() {
		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return   = false;
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->stub_filter_strict( 'dwpb_disable_user_sitemap', false, true );

		$this->assertFalse( $public->wp_author_sitemaps( new stdClass(), 'users' ) );
	}

	public function test_wp_author_sitemaps_dwpb_disable_user_sitemap_filter_can_force_enable() {
		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->stub_filter_strict( 'dwpb_disable_user_sitemap', true, false );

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
		$this->stub_filter_strict( 'dwpb_disable_removed_sitemaps', true, true );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}

	/**
	 * The function doesn't exist in this suite.
	 */
	public function test_disable_removed_sitemaps_returns_early_when_wp_sitemaps_get_server_undefined() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', '' )->andReturn( 'users' );
		$this->stub_filter_strict( 'dwpb_disable_removed_sitemaps', true, true );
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
		$this->stub_filter_strict( 'dwpb_disable_removed_sitemaps', true, true );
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
		$this->stub_filter_strict( 'dwpb_disable_removed_sitemaps', true, true );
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
		$this->stub_filter_strict( 'dwpb_disable_removed_sitemaps', true, true );

		global $wp_query;
		$wp_query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$wp_query->shouldReceive( 'set_404' )->once();

		WP_Mock::userFunction( 'status_header' )
			->once()
			->with(
				Mockery::on(
					function ( $code ) {
						return 404 === $code;
					}
				)
			);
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
		$this->stub_filter_strict( 'dwpb_disable_removed_sitemaps', true, false );
		$this->assert_no_404_side_effects();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->disable_removed_sitemaps() );
	}
}
