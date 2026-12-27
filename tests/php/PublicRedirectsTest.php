<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/Support/fixtures/class-public-functions-double.php';

/**
 * @covers Disable_Blog_Public::redirect_public_pages
 * @covers Disable_Blog_Public::is_category_archive_request
 * @covers Disable_Blog_Public::is_tag_archive_request
 * @covers Disable_Blog_Public::modify_query
 * @covers Disable_Blog_Public::set_post_types_in_query
 */
class PublicRedirectsTest extends TestCase {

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

	private function invoke_private( Disable_Blog_Public $public, $method, array $args = array() ) {
		$reflection = new ReflectionMethod( $public, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $public, $args );
	}

	private function stub_guards_pass( $page_on_front_id = 5, $homepage_url = 'https://example.test/' ) {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( $page_on_front_id );
		WP_Mock::userFunction( 'get_permalink' )->with( $page_on_front_id )->andReturn( $homepage_url );
	}

	/**
	 * All six conditions are evaluated on every request, whichever one matches, so
	 * each needs a stub.
	 */
	private function stub_redirect_conditions( array $overrides = array() ) {
		$c = array_merge(
			array(
				'is_singular_post'        => false,
				'is_tag'                  => false,
				'is_category'             => false,
				'is_feed'                 => false,
				'queried_object'          => null,
				'query_var_tag'           => '',
				'query_var_tag_id'        => '',
				'query_var_category_name' => '',
				'query_var_cat'           => '',
				'is_home'                 => false,
				'is_date'                 => false,
				'is_author'               => false,
			),
			$overrides
		);

		WP_Mock::userFunction( 'is_singular' )
			->with(
				Mockery::on(
					function ( $type ) {
						return 'post' === $type;
					}
				)
			)
			->andReturn( $c['is_singular_post'] );
		WP_Mock::userFunction( 'is_tag' )->andReturn( $c['is_tag'] );
		WP_Mock::userFunction( 'is_category' )->andReturn( $c['is_category'] );
		WP_Mock::userFunction( 'is_feed' )->andReturn( $c['is_feed'] );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $c['queried_object'] );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag' )->andReturn( $c['query_var_tag'] );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag_id' )->andReturn( $c['query_var_tag_id'] );
		WP_Mock::userFunction( 'get_query_var' )->with( 'category_name' )->andReturn( $c['query_var_category_name'] );
		WP_Mock::userFunction( 'get_query_var' )->with( 'cat' )->andReturn( $c['query_var_cat'] );
		WP_Mock::userFunction( 'is_home' )->andReturn( $c['is_home'] );
		WP_Mock::userFunction( 'is_date' )->andReturn( $c['is_date'] );
		WP_Mock::userFunction( 'is_author' )->andReturn( $c['is_author'] );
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
		WP_Mock::userFunction( 'wp_cache_get' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )->andReturn( null );
		WP_Mock::userFunction( 'maybe_serialize' )
			->with(
				Mockery::on(
					function ( $args ) {
						return array() === $args;
					}
				)
			)
			->andReturn( 'a:0:{}' );
	}

	/**
	 * Needs stub_tax_lookup_plumbing() first.
	 */
	private function stub_post_types_with_tax_result( $taxonomy, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $taxonomy )->andReturn( $taxonomy );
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

	private function stub_front_end_redirect_passthrough( $redirect_url ) {
		$this->stub_filter_strict( 'dwpb_redirect_front_end', true, true );
		WP_Mock::onFilter( 'dwpb_front_end_redirect_url' )->with( $redirect_url )->reply( $redirect_url );
	}

	/**
	 * Nothing else is stubbed, so any later check would fail.
	 */
	public function test_redirect_public_pages_returns_early_when_is_admin() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_returns_early_when_no_page_on_front() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 0 );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	/**
	 * These checks run first, so they must pass for the sitemap check to be
	 * reached.
	 */
	public function test_redirect_public_pages_returns_early_when_sitemap_query_var_present() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( 'posts' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 5 );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	/**
	 * These checks run first, so they must pass for the sitemap check to be
	 * reached.
	 */
	public function test_redirect_public_pages_returns_early_when_sitemap_stylesheet_query_var_present() {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( 'xsl' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 5 );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_redirects_singular_post_with_default_url() {
		global $post;
		$post = new WP_Post();

		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_singular_post' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_post' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_post_filter_overrides_url() {
		global $post;
		$post = new WP_Post();

		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_singular_post' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_post' )->with( 'https://example.test/' )->reply( 'https://example.test/custom-post/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/custom-post/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/custom-post/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_no_post_redirect_when_post_global_is_not_a_wp_post_instance() {
		global $post;
		$post = null;

		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_singular_post' => true ) );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_redirects_tag_archive_when_no_other_post_types_use_post_tag() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_tag' => true ) );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		WP_Mock::onFilter( 'dwpb_redirect_post_tag_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_post_tag_archive_filter_overrides_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_tag' => true ) );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		WP_Mock::onFilter( 'dwpb_redirect_post_tag_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/custom-tag/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/custom-tag/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/custom-tag/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_no_tag_redirect_when_other_post_types_use_post_tag() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_tag' => true ) );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', array( 'book' ) );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_redirects_category_archive_when_no_other_post_types_use_category() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_category' => true ) );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );

		WP_Mock::onFilter( 'dwpb_redirect_category_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_category_archive_filter_overrides_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_category' => true ) );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );

		WP_Mock::onFilter( 'dwpb_redirect_category_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/custom-category/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/custom-category/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/custom-category/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_no_category_redirect_when_other_post_types_use_category() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_category' => true ) );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', array( 'page' ) );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_redirects_blog_home_with_default_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_blog_page_filter_overrides_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/custom-blog/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/custom-blog/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/custom-blog/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_redirects_date_archive_with_default_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_date' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_date_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_date_archive_filter_overrides_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_date' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_date_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/custom-date/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/custom-date/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/custom-date/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_redirects_author_archive_when_disable_author_archives_true() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_author' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_author_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_author_archive_filter_overrides_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_author' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_author_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/custom-author/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/custom-author/' );

		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                       = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/custom-author/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_no_author_redirect_when_disable_author_archives_false() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_author' => true ) );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_only_first_matching_row_wins() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions(
			array(
				'is_home' => true,
				'is_date' => true,
			)
		);

		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/blog-page-wins/' );
		// Not stubbed, so the test fails if the loop goes on after the first match.
		$this->stub_front_end_redirect_passthrough( 'https://example.test/blog-page-wins/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/blog-page-wins/' ), $functions->redirect_calls );
	}

	public function test_redirect_public_pages_dwpb_redirect_front_end_false_skips_redirect_entirely() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_filter_strict( 'dwpb_redirect_front_end', true, false );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	/**
	 * This filter runs last, so it wins over the filter for the page.
	 */
	public function test_redirect_public_pages_dwpb_front_end_redirect_url_overrides_final_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );

		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_filter_strict( 'dwpb_redirect_front_end', true, true );
		WP_Mock::onFilter( 'dwpb_front_end_redirect_url' )->with( 'https://example.test/' )->reply( 'https://example.test/global-override/' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$public->redirect_public_pages();

		$this->assertSame( array( 'https://example.test/global-override/' ), $functions->redirect_calls );
	}

	public function test_is_category_archive_request_true_when_is_category() {
		WP_Mock::userFunction( 'is_category' )->once()->andReturn( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_private( $public, 'is_category_archive_request' ) );
	}

	public function test_is_category_archive_request_false_on_feed_request() {
		WP_Mock::userFunction( 'is_category' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_private( $public, 'is_category_archive_request' ) );
	}

	public function test_is_category_archive_request_false_when_queried_object_already_resolved() {
		WP_Mock::userFunction( 'is_category' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( new stdClass() );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_private( $public, 'is_category_archive_request' ) );
	}

	public function test_is_category_archive_request_true_from_raw_category_name_query_var() {
		WP_Mock::userFunction( 'is_category' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( null );
		WP_Mock::userFunction( 'get_query_var' )->with( 'category_name' )->once()->andReturn( 'news' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_private( $public, 'is_category_archive_request' ) );
	}

	public function test_is_category_archive_request_true_from_raw_cat_query_var() {
		WP_Mock::userFunction( 'is_category' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( null );
		WP_Mock::userFunction( 'get_query_var' )->with( 'category_name' )->once()->andReturn( '' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'cat' )->once()->andReturn( '4' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_private( $public, 'is_category_archive_request' ) );
	}

	public function test_is_category_archive_request_false_when_no_category_query_vars_present() {
		WP_Mock::userFunction( 'is_category' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( null );
		WP_Mock::userFunction( 'get_query_var' )->with( 'category_name' )->once()->andReturn( '' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'cat' )->once()->andReturn( '' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_private( $public, 'is_category_archive_request' ) );
	}

	public function test_is_tag_archive_request_true_when_is_tag() {
		WP_Mock::userFunction( 'is_tag' )->once()->andReturn( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_private( $public, 'is_tag_archive_request' ) );
	}

	public function test_is_tag_archive_request_false_on_feed_request() {
		WP_Mock::userFunction( 'is_tag' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( true );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_private( $public, 'is_tag_archive_request' ) );
	}

	public function test_is_tag_archive_request_false_when_queried_object_already_resolved() {
		WP_Mock::userFunction( 'is_tag' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( new stdClass() );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_private( $public, 'is_tag_archive_request' ) );
	}

	public function test_is_tag_archive_request_true_from_raw_tag_query_var() {
		WP_Mock::userFunction( 'is_tag' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( null );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag' )->once()->andReturn( 'news' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_private( $public, 'is_tag_archive_request' ) );
	}

	public function test_is_tag_archive_request_true_from_raw_tag_id_query_var() {
		WP_Mock::userFunction( 'is_tag' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( null );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag' )->once()->andReturn( '' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag_id' )->once()->andReturn( '7' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $this->invoke_private( $public, 'is_tag_archive_request' ) );
	}

	public function test_is_tag_archive_request_false_when_no_tag_query_vars_present() {
		WP_Mock::userFunction( 'is_tag' )->once()->andReturn( false );
		WP_Mock::userFunction( 'is_feed' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_queried_object' )->once()->andReturn( null );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag' )->once()->andReturn( '' );
		WP_Mock::userFunction( 'get_query_var' )->with( 'tag_id' )->once()->andReturn( '' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $this->invoke_private( $public, 'is_tag_archive_request' ) );
	}

	public function test_modify_query_returns_early_when_is_admin() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );

		$query  = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_returns_early_when_not_main_query() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( false );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_sets_tag_post_types_when_tag_archive_and_other_post_types_use_post_tag() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', array( 'book' ) );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( true );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'book' ) );

		// WP_Mock also matches a one-item array with its bare item, so the real
		// argument is checked.
		WP_Mock::onFilter( 'dwpb_tag_post_types' )->with( array( 'book' ), $query )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $tag_post_types ) {
					$this->assertSame( array( 'book' ), $tag_post_types );

					return array( 'book' );
				}
			)
		);

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_tag_branch_dwpb_tag_post_types_filter_overrides_post_types() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', array( 'book' ) );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( true );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'custom_cpt' ) );

		WP_Mock::onFilter( 'dwpb_tag_post_types' )->with( array( 'book' ), $query )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $tag_post_types ) {
					$this->assertSame( array( 'book' ), $tag_post_types );

					return array( 'custom_cpt' );
				}
			)
		);

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	/**
	 * Without other post types, 'post' must stay in the query.
	 */
	public function test_modify_query_tag_branch_skipped_when_tag_post_types_empty() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( true );
		$query->shouldReceive( 'is_category' )->once()->andReturn( false );
		$query->shouldReceive( 'is_author' )->once()->andReturn( false );
		$query->shouldNotReceive( 'set' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_sets_category_post_types_when_category_archive_and_other_post_types_use_category() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', array( 'page' ) );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( false );
		$query->shouldReceive( 'is_category' )->once()->andReturn( true );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'page' ) );

		// WP_Mock also matches a one-item array with its bare item, so the real
		// argument is checked.
		WP_Mock::onFilter( 'dwpb_category_post_types' )->with( array( 'page' ), $query )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $category_post_types ) {
					$this->assertSame( array( 'page' ), $category_post_types );

					return array( 'page' );
				}
			)
		);

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_category_branch_dwpb_category_post_types_filter_overrides_post_types() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', array( 'page' ) );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( false );
		$query->shouldReceive( 'is_category' )->once()->andReturn( true );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'custom_cpt' ) );

		WP_Mock::onFilter( 'dwpb_category_post_types' )->with( array( 'page' ), $query )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $category_post_types ) {
					$this->assertSame( array( 'page' ), $category_post_types );

					return array( 'custom_cpt' );
				}
			)
		);

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	/**
	 * Without other post types, 'post' must stay in the query.
	 */
	public function test_modify_query_category_branch_skipped_when_category_post_types_empty() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( false );
		$query->shouldReceive( 'is_category' )->once()->andReturn( true );
		$query->shouldReceive( 'is_author' )->once()->andReturn( false );
		$query->shouldNotReceive( 'set' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_sets_author_post_types_when_author_archive_and_functions_reports_post_types() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( false );
		$query->shouldReceive( 'is_category' )->once()->andReturn( false );
		$query->shouldReceive( 'is_author' )->once()->andReturn( true );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'book' ) );

		$functions                                     = new Disable_Blog_Public_Functions_Double();
		$functions->author_archive_post_types_return = array( 'book' );
		$public                                         = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_does_nothing_when_no_condition_matches() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( false );
		$query->shouldReceive( 'is_category' )->once()->andReturn( false );
		$query->shouldReceive( 'is_author' )->once()->andReturn( false );
		$query->shouldNotReceive( 'set' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_modify_query_author_branch_skipped_when_author_post_types_empty() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', false );

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		$query->shouldReceive( 'is_tag' )->once()->andReturn( false );
		$query->shouldReceive( 'is_category' )->once()->andReturn( false );
		$query->shouldReceive( 'is_author' )->once()->andReturn( true );
		$query->shouldNotReceive( 'set' );

		$functions = new Disable_Blog_Public_Functions_Double();
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.6', $functions );

		$this->assertNull( $public->modify_query( $query ) );
	}

	public function test_set_post_types_in_query_without_filter_sets_query_and_returns_true() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'book' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $public->set_post_types_in_query( $query, array( 'book' ) ) );
	}

	public function test_set_post_types_in_query_with_filter_applies_and_can_override_post_types() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'overridden' ) );

		// WP_Mock also matches a one-item array with its bare item, so the real
		// argument is checked.
		WP_Mock::onFilter( 'my_filter' )->with( array( 'book' ), $query )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $post_types ) {
					$this->assertSame( array( 'book' ), $post_types );

					return array( 'overridden' );
				}
			)
		);

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $public->set_post_types_in_query( $query, array( 'book' ), 'my_filter' ) );
	}

	public function test_set_post_types_in_query_returns_false_when_resulting_post_types_empty() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldNotReceive( 'set' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->set_post_types_in_query( $query, array() ) );
	}

	public function test_set_post_types_in_query_returns_false_when_query_object_lacks_set_method() {
		$query = new stdClass();

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->set_post_types_in_query( $query, array( 'book' ) ) );
	}

	public function test_set_post_types_in_query_returns_false_when_filter_replies_with_non_array() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldNotReceive( 'set' );

		WP_Mock::onFilter( 'my_filter' )->with( array( 'book' ), $query )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $post_types ) {
					$this->assertSame( array( 'book' ), $post_types );

					return 'oops';
				}
			)
		);

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->set_post_types_in_query( $query, array( 'book' ), 'my_filter' ) );
	}
}
