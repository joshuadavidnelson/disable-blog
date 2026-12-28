<?php
/**
 * @package DisableBlog
 */

require_once __DIR__ . '/Support/fixtures/class-public-functions-double.php';

/**
 * @covers Disable_Blog_Public::redirect_public_pages
 * @covers Disable_Blog_Public::is_category_archive_request
 * @covers Disable_Blog_Public::ignore_author_parameter
 * @covers Disable_Blog_Public::ignore_post_as_front_page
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

	private function stub_guards_pass( $page_on_front_id = 5, $homepage_url = 'https://example.test/' ) {
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap', false )->andReturn( false );
		WP_Mock::userFunction( 'get_query_var' )->with( 'sitemap-stylesheet', false )->andReturn( false );
		WP_Mock::userFunction( 'is_admin' )->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( $page_on_front_id );
		WP_Mock::userFunction( 'get_permalink' )->with( $page_on_front_id )->andReturn( $homepage_url );
	}

	/**
	 * The plugin evaluates every condition before it acts on a match, so each
	 * needs a stub. is_singular() is only called when there is a global post.
	 */
	private function stub_redirect_conditions( array $overrides = array() ) {
		$c = array_merge(
			array(
				'is_singular_post' => false,
				'is_tag'           => false,
				'is_category'      => false,
				'is_search'        => false,
				'queried_object'   => null,
				'category_name'    => '',
				'is_home'          => false,
				'is_date'          => false,
				'is_author'        => false,
			),
			$overrides
		);

		WP_Mock::userFunction( 'is_singular' )->with( 'post' )->andReturn( $c['is_singular_post'] );
		WP_Mock::userFunction( 'is_tag' )->andReturn( $c['is_tag'] );
		WP_Mock::userFunction( 'is_category' )->andReturn( $c['is_category'] );
		WP_Mock::userFunction( 'is_search' )->andReturn( $c['is_search'] );
		WP_Mock::userFunction( 'get_queried_object' )->andReturn( $c['queried_object'] );
		WP_Mock::userFunction( 'get_query_var' )->with( 'category_name' )->andReturn( $c['category_name'] );
		WP_Mock::userFunction( 'is_home' )->andReturn( $c['is_home'] );
		WP_Mock::userFunction( 'is_date' )->andReturn( $c['is_date'] );
		WP_Mock::userFunction( 'is_author' )->andReturn( $c['is_author'] );
	}

	private function stub_front_end_redirect_passthrough( $redirect_url ) {
		WP_Mock::onFilter( 'dwpb_redirect_front_end' )->with( true )->reply( true );
		WP_Mock::onFilter( 'dwpb_front_end_redirect_url' )->with( $redirect_url )->reply( $redirect_url );
	}

	private function redirected_to( $disable_author_archives = false ) {
		$functions                                 = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = $disable_author_archives;

		$this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.6' ), $functions )->redirect_public_pages();

		return $functions->redirect_calls;
	}

	/**
	 * Each row fails one guard only. Nothing past the guards is stubbed, so going
	 * further fails the test.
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
	 * Each row: the condition that matches the page, the filter for its url, and
	 * the taxonomy that no other post type may use.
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
	 * When only posts use categories, a category's address is also the posts page.
	 */
	public function data_category_requests() {
		return array(
			'category name on the posts page'   => array(
				array(
					'is_home'       => true,
					'category_name' => 'news',
				),
				'https://example.test/category/',
			),
			'the posts page itself'             => array( array( 'is_home' => true ), 'https://example.test/blog/' ),
			'category name on a page for posts' => array(
				array(
					'is_home'        => true,
					'category_name'  => 'news',
					'queried_object' => new stdClass(),
				),
				'https://example.test/blog/',
			),
			'category name anywhere else'       => array( array( 'category_name' => 'news' ), null ),
			'search in a category'              => array(
				array(
					'is_category' => true,
					'is_search'   => true,
				),
				null,
			),
			'search in a tag'                   => array(
				array(
					'is_tag'    => true,
					'is_search' => true,
				),
				null,
			),
		);
	}

	/**
	 * @dataProvider data_category_requests
	 */
	public function test_redirect_public_pages_tells_term_archives_from_other_pages( array $conditions, $expected ) {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( $conditions );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		WP_Mock::onFilter( 'dwpb_redirect_category_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/category/' );
		WP_Mock::onFilter( 'dwpb_redirect_post_tag_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/tag/' );
		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/blog/' );
		foreach ( array( 'category', 'tag', 'blog' ) as $page ) {
			$this->stub_front_end_redirect_passthrough( "https://example.test/{$page}/" );
		}

		$this->assertSame( $expected ? array( $expected ) : array(), $this->redirected_to() );
	}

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
	 * Each row: the permalink structure, whether author archives are disabled, whether
	 * this is an admin request, and the expected query variables.
	 */
	public function data_author_parameter() {
		return array(
			'pretty permalinks'       => array( '/%postname%/', true, false, array() ),
			'plain permalinks'        => array( '', true, false, array() ),
			'author archives enabled' => array( '/%postname%/', false, false, array( 'author' => '1' ) ),
			'admin list table'        => array( '/%postname%/', true, true, array( 'author' => '1' ) ),
		);
	}

	/**
	 * @dataProvider data_author_parameter
	 */
	public function test_ignore_author_parameter( $permalinks, $disabled, $is_admin, $expected ) {
		WP_Mock::userFunction( 'is_admin' )->andReturn( $is_admin );
		WP_Mock::userFunction( 'get_option' )->with( 'permalink_structure' )->andReturn( $permalinks );
		$functions                                 = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = $disabled;
		$public                                    = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.7' ), $functions );

		$this->assertSame( $expected, $public->ignore_author_parameter( array( 'author' => '1' ) ) );
		$this->assertSame( array( 'p' => '1' ), $public->ignore_author_parameter( array( 'p' => '1' ) ) );
	}

	/**
	 * Each row: the permalink structure, whether the main query is the homepage, whether
	 * it is a single page, and whether the request redirects.
	 */
	public function data_author_parameter_redirects() {
		return array(
			'plain permalinks, homepage'  => array( '', true, true, true ),
			'plain permalinks, archive'   => array( '', false, false, true ),
			'plain permalinks, page'      => array( '', false, true, false ),
			'pretty permalinks, homepage' => array( '/%postname%/', true, true, false ),
		);
	}

	/**
	 * @dataProvider data_author_parameter_redirects
	 */
	public function test_author_parameter_redirects_on_plain_permalinks( $permalinks, $is_front_page, $is_singular, $redirects ) {
		WP_Mock::userFunction( 'get_option' )->with( 'permalink_structure' )->andReturn( $permalinks );
		WP_Mock::userFunction( 'is_front_page' )->andReturn( $is_front_page );
		WP_Mock::userFunction( 'is_singular' )->withNoArgs()->andReturn( $is_singular );
		$this->stub_guards_pass();
		$this->stub_redirect_conditions();
		WP_Mock::onFilter( 'dwpb_redirect_author_archive' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		$this->stub_front_end_redirect_passthrough( 'https://example.test/' );

		$functions                                 = new Disable_Blog_Public_Functions_Double();
		$functions->disable_author_archives_return = true;
		$public                                    = $this->with_functions( new Disable_Blog_Public( 'disable-blog', '0.5.7' ), $functions );
		$public->ignore_author_parameter( array( 'author' => '1' ) );
		$public->redirect_public_pages();

		$this->assertSame( $redirects ? array( 'https://example.test/' ) : array(), $functions->redirect_calls );
	}

	public function data_front_page_setting() {
		return array(
			'page'         => array( '5', 'page', '5' ),
			'custom type'  => array( '5', 'book', '5' ),
			'post'         => array( '5', 'post', 0 ),
			'nothing left' => array( '5', false, 0 ),
			'not set'      => array( '0', false, '0' ),
		);
	}

	/**
	 * @dataProvider data_front_page_setting
	 */
	public function test_ignore_post_as_front_page( $page_id, $post_type, $expected ) {
		WP_Mock::userFunction( 'get_post_type' )->with( 5 )->andReturn( $post_type );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.7' );

		$this->assertSame( $expected, $public->ignore_post_as_front_page( $page_id ) );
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

	public function test_redirect_public_pages_dwpb_front_end_redirect_url_overrides_final_url() {
		$this->stub_guards_pass();
		$this->stub_redirect_conditions( array( 'is_home' => true ) );
		WP_Mock::onFilter( 'dwpb_redirect_blog_page' )->with( 'https://example.test/' )->reply( 'https://example.test/' );
		WP_Mock::onFilter( 'dwpb_redirect_front_end' )->with( true )->reply( true );
		WP_Mock::onFilter( 'dwpb_front_end_redirect_url' )->with( 'https://example.test/' )->reply( 'https://example.test/global-override/' );

		$this->assertSame( array( 'https://example.test/global-override/' ), $this->redirected_to() );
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

	/**
	 * Each row: the archive, the post types its lookup reports, the filter on them,
	 * what that filter returns, and the post types the query should get (null for
	 * no change).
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

	public function test_set_post_types_in_query_returns_false_when_filter_replies_with_non_array() {
		$query = Mockery::mock( 'Disable_Blog_Public_Query_Double' );
		$query->shouldNotReceive( 'set' );

		WP_Mock::onFilter( 'my_filter' )->with( array( 'book' ), $query )->reply( 'oops' );

		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$this->assertFalse( $public->set_post_types_in_query( $query, array( 'book' ), 'my_filter' ) );
	}
}
