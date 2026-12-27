<?php
/**
 * Tests for Disable_Blog_Public::redirect_public_pages() and the pre_get_posts
 * query-modification methods.
 *
 * @package DisableBlog
 */

// Not required by tests/php/bootstrap.php on purpose (see ConstructorInjectionTest.php's note;
// LoaderTest's autoloader test needs Disable_Blog_Functions to remain undefined until its own
// isolated process). require_once is safe regardless of which test file happens to load first.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/Support/fixtures/class-public-functions-double.php';

/**
 * @covers Disable_Blog_Public::redirect_public_pages
 * @covers Disable_Blog_Public::modify_query
 * @covers Disable_Blog_Public::set_post_types_in_query
 */
class PublicRedirectsTest extends TestCase {

	/**
	 * The global $post as it stood before the test, so it can be restored in tear_down().
	 *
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

	/**
	 * redirect_public_pages()
	 */

	/**
	 * Stubs get_query_var( 'sitemap'/'sitemap-stylesheet' ), is_admin() and
	 * get_option( 'page_on_front' )/get_permalink() so the function's four early-return
	 * guards all pass and execution reaches the $public_redirects map.
	 *
	 * @param int    $page_on_front_id The page_on_front option value.
	 * @param string $homepage_url     The url get_permalink() should return for it.
	 * @return void
	 */
	private function stub_guards_pass( $page_on_front_id = 5, $homepage_url = 'https://example.test/' ) {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( $page_on_front_id );
		WP_Mock::userFunction( 'get_permalink' )->with( $page_on_front_id )->andReturn( $homepage_url );
	}

	/**
	 * Stubs every WordPress function the six $public_redirects array entries call while being
	 * built -- all six are evaluated unconditionally as part of constructing the array literal,
	 * regardless of which one (if any) the foreach later breaks on. Defaults make every entry
	 * false; pass $overrides to make specific ones true.
	 *
	 * @param array $overrides Values to override in the default (all-false) condition set.
	 * @return void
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

		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( $c['is_singular_post'] );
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

	/**
	 * Stubs the two filters redirect_public_pages() applies, in order, after the
	 * $public_redirects loop computes $redirect_url: dwpb_redirect_front_end (unfiltered
	 * true, so the redirect isn't skipped) and dwpb_front_end_redirect_url (passthrough),
	 * so $redirect_url reaches $functions->redirect() unmodified by either.
	 *
	 * @param string $redirect_url The url expected to reach redirect() unmodified.
	 * @return void
	 */
	private function stub_front_end_redirect_passthrough( $redirect_url ) {
		WP_Mock::onFilter( 'dwpb_redirect_front_end' )->with( true )->reply( true );
		WP_Mock::onFilter( 'dwpb_front_end_redirect_url' )->with( $redirect_url )->reply( $redirect_url );
	}

	/**
	 * Runs redirect_public_pages() and returns every url it redirected to.
	 *
	 * @param bool $disable_author_archives What disable_author_archives() answers.
	 * @return string[]
	 */
	private function redirected_to( $disable_author_archives = false ) {
		$functions                                 = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = $disable_author_archives;

		$this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions )->redirect_public_pages();

		return $functions->redirect_calls;
	}

	/**
	 * Requests that must bail before any redirect is considered. Each row fails one guard only;
	 * nothing past the guards is stubbed, so going further fails the test.
	 *
	 * @return array<string, array>
	 */
	public function data_guards() {
		return array(
			'admin request'      => array( true, 5, false, false ),
			'no static homepage' => array( false, 0, false, false ),
			'sitemap'            => array( false, 5, 'posts', false ),
			'sitemap stylesheet' => array( false, 5, false, 'xsl' ),
		);
	}

	/**
	 * @dataProvider data_guards
	 */
	public function test_redirect_public_pages_returns_early( $is_admin, $page_on_front, $sitemap, $stylesheet ) {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( $is_admin );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( $page_on_front );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( $sitemap );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( $stylesheet );

		$this->assertSame( array(), $this->redirected_to() );
	}

	/**
	 * Each disabled page: the condition that matches it, the filter for its url, and the
	 * taxonomy that no other post type may use.
	 *
	 * @return array<string, array>
	 */
	public function data_pages() {
		return array(
			'single post'      => array( 'is_singular_post', 'dwpb_redirect_post', null ),
			'tag archive'      => array( 'is_tag', 'dwpb_redirect_post_tag_archive', 'post_tag' ),
			'category archive' => array( 'is_category', 'dwpb_redirect_category_archive', 'category' ),
			'blog page'        => array( 'is_home', 'dwpb_redirect_blog_page', null ),
			'date archive'     => array( 'is_date', 'dwpb_redirect_date_archive', null ),
			'author archive'   => array( 'is_author', 'dwpb_redirect_author_archive', null ),
		);
	}

	/**
	 * @dataProvider data_pages
	 */
	public function test_redirect_public_pages_redirects_to_the_homepage_or_filtered_url( $condition, $filter, $taxonomy ) {
		global $post;

		foreach ( array( 'https://example.test/', 'https://example.test/custom/' ) as $url ) {
			$post = new WP_Post();
			$this->stub_guards_pass();
			$this->stub_redirect_conditions( array( $condition => true ) );
			if ( $taxonomy ) {
				$this->stub_tax_lookup_plumbing();
				$this->stub_post_types_with_tax_result( $taxonomy, false );
			}
			WP_Mock::onFilter( $filter )->with( 'https://example.test/' )->reply( $url );
			$this->stub_front_end_redirect_passthrough( $url );

			$this->assertSame( array( $url ), $this->redirected_to( 'is_author' === $condition ) );
		}
	}

	/**
	 * Pages that match a condition but must be left alone.
	 *
	 * @return array<string, array>
	 */
	public function data_pages_left_alone() {
		return array(
			'no global post'               => array( 'is_singular_post', null ),
			'tag used by another type'      => array( 'is_tag', 'post_tag' ),
			'category used by another type' => array( 'is_category', 'category' ),
			'author archives enabled'       => array( 'is_author', null ),
		);
	}

	/**
	 * @dataProvider data_pages_left_alone
	 */
	public function test_redirect_public_pages_leaves_page_alone( $condition, $taxonomy ) {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( $condition => true ) );
		if ( $taxonomy ) {
			$this->stub_tax_lookup_plumbing();
			$this->stub_post_types_with_tax_result( $taxonomy, array( 'book' ) );
		}

		$this->assertSame( array(), $this->redirected_to() );
	}

	/**
	 * When two rows match, only the first one declared is used.
	 */
	public function test_redirect_public_pages_only_first_matching_row_wins() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions(
			array(
				'is_home' => true,
				'is_date' => true,
			)
		);
		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/blog-page-wins/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/blog-page-wins/' );

		$this->assertSame( array( 'https://example.test/blog-page-wins/' ), $this->redirected_to() );
	}

	public function test_redirect_public_pages_dwpb_redirect_front_end_false_skips_redirect_entirely() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );
		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_front_end' )->with( true )->reply( false );

		$this->assertSame( array(), $this->redirected_to() );
	}

	/**
	 * The global url filter runs last, so it wins over the per-page one.
	 */
	public function test_redirect_public_pages_dwpb_front_end_redirect_url_overrides_final_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );
		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_front_end' )->with( true )->reply( true );
		WP_Mock::onFilter( 'dwpb_front_end_redirect_url' )->with( 'https://example.test/' )->reply( 'https://example.test/global-override/' );

		$this->assertSame( array( 'https://example.test/global-override/' ), $this->redirected_to() );
	}

	/**
	 * modify_query()
	 */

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

	/**
	 * The archive being viewed, the post types its lookup reports, the filter on them, what
	 * that filter returns, and the post types the query should get (null for no change).
	 *
	 * @return array<string, array>
	 */
	public function data_archives() {
		return array(
			'tag archive'                 => array( 'is_tag', array( 'book' ), 'dwpb_tag_post_types', array( 'book' ), array( 'book' ) ),
			'tag archive, filtered'       => array( 'is_tag', array( 'book' ), 'dwpb_tag_post_types', array( 'custom_cpt' ), array( 'custom_cpt' ) ),
			'tag archive, only posts'     => array( 'is_tag', false, null, null, null ),
			'category archive'            => array( 'is_category', array( 'book' ), 'dwpb_category_post_types', array( 'book' ), array( 'book' ) ),
			'category archive, filtered'  => array( 'is_category', array( 'book' ), 'dwpb_category_post_types', array( 'custom_cpt' ), array( 'custom_cpt' ) ),
			'category archive, only posts' => array( 'is_category', false, null, null, null ),
			'author archive'              => array( 'is_author', array( 'book' ), null, null, array( 'book' ) ),
			'author archive, only posts'  => array( 'is_author', false, null, null, null ),
			'any other page'              => array( null, false, null, null, null ),
		);
	}

	/**
	 * @dataProvider data_archives
	 */
	public function test_modify_query_sets_the_post_types_of_an_archive( $archive, $post_types, $filter, $filtered, $expected ) {
		// The other lookups report a type of their own, so using the wrong one shows.
		$lookups = array_merge(
			array_fill_keys( array( 'is_tag', 'is_category', 'is_author' ), array( 'unrelated' ) ),
			$archive ? array( $archive => $post_types ) : array()
		);

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', $lookups['is_tag'] );
		$this->stub_post_types_with_tax_result( 'category', $lookups['is_category'] );

		$functions                                   = new Disable_Blog_Public_Functions_Double();
		$functions->author_archive_post_types_return = $lookups['is_author'];

		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'is_main_query' )->once()->andReturn( true );
		foreach ( array_keys( $lookups ) as $condition ) {
			$query->shouldReceive( $condition )->andReturn( $condition === $archive );
		}
		if ( null === $expected ) {
			$query->shouldNotReceive( 'set' );
		} else {
			$query->shouldReceive( 'set' )->once()->with( 'post_type', $expected );
		}
		if ( $filter ) {
			WP_Mock::onFilter( $filter )->with( $post_types, $query )->reply( $filtered );
		}

		$this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions )->modify_query( $query );
	}

	/**
	 * set_post_types_in_query()
	 */

	public function test_set_post_types_in_query_without_filter_sets_query_and_returns_true() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'book' ) );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertTrue( $public->set_post_types_in_query( $query, array( 'book' ) ) );
	}

	public function test_set_post_types_in_query_with_filter_applies_and_can_override_post_types() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldReceive( 'set' )->once()->with( 'post_type', array( 'overridden' ) );

		WP_Mock::onFilter( 'my_filter' )->with( array( 'book' ), $query )->reply( array( 'overridden' ) );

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

	/**
	 * A filter is free to reply with a non-array value; the is_array() guard must stop that
	 * from ever reaching $query->set(), which requires an array for its 'post_type' value.
	 */
	public function test_set_post_types_in_query_returns_false_when_filter_replies_with_non_array() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldNotReceive( 'set' );

		WP_Mock::onFilter( 'my_filter' )->with( array( 'book' ), $query )->reply( 'oops' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->set_post_types_in_query( $query, array( 'book' ), 'my_filter' ) );
	}
}
