<?php
/**
 * @package DisableBlog
 */

require_once __DIR__ . '/Support/fixtures/class-admin-functions-double.php';

/**
 * @covers Disable_Blog_Admin::redirect_admin_pages
 * @covers Disable_Blog_Admin::is_admin_page
 * @covers Disable_Blog_Admin::redirect_admin_post
 * @covers Disable_Blog_Admin::redirect_admin_edit
 * @covers Disable_Blog_Admin::redirect_admin_post_new
 * @covers Disable_Blog_Admin::redirect_admin_edit_tags
 * @covers Disable_Blog_Admin::redirect_admin_term
 * @covers Disable_Blog_Admin::redirect_admin_tools
 * @covers Disable_Blog_Admin::redirect_admin_edit_comments
 * @covers Disable_Blog_Admin::redirect_admin_options_discussion
 * @covers Disable_Blog_Admin::redirect_admin_options_writing
 */
class AdminRedirectsTest extends TestCase {

	/**
	 * @var mixed
	 */
	private $original_pagenow;

	/**
	 * @var array
	 */
	private $original_get;

	protected function set_up() {
		parent::set_up();

		global $pagenow;
		$this->original_pagenow = $pagenow ?? null;
		// A null value counts as unset to the plugin's isset() check.
		$pagenow = null;

		$this->original_get = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$_GET                = array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	protected function tear_down() {
		global $pagenow;
		$pagenow = $this->original_pagenow;

		$_GET = $this->original_get; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		parent::tear_down();
	}

	private function stub_dashboard_guards_pass( $dashboard_url ) {
		WP_Mock::userFunction( 'get_current_screen' )->andReturn( null );
		WP_Mock::userFunction( 'is_multisite' )->andReturn( false );
		WP_Mock::userFunction( 'admin_url' )->with( 'index.php' )->andReturn( $dashboard_url );
	}

	private function stub_final_filters_passthrough( $redirect_url ) {
		WP_Mock::onFilter( 'dwpb_admin_redirect_url' )->with( $redirect_url )->reply( $redirect_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin' )->with( true, $redirect_url )->reply( true );
	}

	public function test_redirect_admin_pages_returns_early_when_pagenow_not_set() {
		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_admin_pages_returns_early_on_multisite_network_admin_screen() {
		global $pagenow;
		$pagenow = 'post.php';

		$screen = Mockery::mock();
		$screen->shouldReceive( 'in_admin' )->once()->with( 'network' )->andReturn( true );

		WP_Mock::userFunction( 'get_current_screen' )->once()->andReturn( $screen );
		WP_Mock::userFunction( 'is_multisite' )->once()->andReturn( true );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_admin_pages_continues_past_guard_when_screen_not_on_network_admin() {
		global $pagenow;
		$pagenow = 'unrelated-page.php';

		$screen = Mockery::mock();
		$screen->shouldReceive( 'in_admin' )->once()->with( 'network' )->andReturn( false );

		WP_Mock::userFunction( 'get_current_screen' )->once()->andReturn( $screen );
		WP_Mock::userFunction( 'is_multisite' )->once()->andReturn( true );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		WP_Mock::userFunction( 'admin_url' )->with( 'index.php' )->andReturn( $dashboard_url );
		WP_Mock::onFilter( 'dwpb_admin_redirect_url' )->with( false )->reply( false );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function test_redirect_admin_pages_does_nothing_when_pagenow_matches_no_slug() {
		global $pagenow;
		$pagenow = 'unrelated-page.php';

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		WP_Mock::onFilter( 'dwpb_admin_redirect_url' )->with( false )->reply( false );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	/**
	 * With every slug matching, redirect_admin_post() returns false and
	 * redirect_admin_edit() a url. That url reaching redirect() shows that the loop
	 * moved on.
	 */
	public function test_redirect_admin_pages_continues_past_slug_when_redirect_function_returns_false() {
		global $pagenow;
		// Any string will do, since is_admin_page() is mocked to match.
		$pagenow = 'post.php';

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		$edit_url      = 'https://example.test/wp-admin/edit.php?post_type=page';
		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );

		// With no post id or post type in the request, only the posts list has a url to
		// redirect to.
		WP_Mock::userFunction( 'admin_url' )->with( 'edit.php?post_type=page' )->andReturn( $edit_url );
		WP_Mock::userFunction( 'esc_url_raw' )->with( false )->andReturn( '' );
		WP_Mock::userFunction( 'esc_url_raw' )->with( $edit_url )->andReturn( $edit_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin_edit' )->with( $edit_url )->reply( $edit_url );
		$this->stub_final_filters_passthrough( $edit_url );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->getMockBuilder( Disable_Blog_Admin::class )
			->setConstructorArgs( array( 'disable-blog', '0.5.6' ) )
			->onlyMethods( array( 'is_admin_page' ) )
			->getMock();
		$this->with_functions( $admin, $functions );
		$admin->method( 'is_admin_page' )->willReturn( true );

		$admin->redirect_admin_pages();

		$this->assertSame( array( $edit_url ), $functions->redirect_calls );
	}

	public function test_redirect_admin_pages_dwpb_admin_redirect_url_filter_overrides_final_url() {
		global $pagenow;
		$pagenow = 'edit.php';

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );

		$edit_url = 'https://example.test/wp-admin/edit.php?post_type=page';
		WP_Mock::userFunction( 'admin_url' )->with( 'edit.php?post_type=page' )->andReturn( $edit_url );
		WP_Mock::userFunction( 'esc_url_raw' )->with( $edit_url )->andReturn( $edit_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin_edit' )->with( $edit_url )->reply( $edit_url );

		$global_override_url = 'https://example.test/wp-admin/global-override/';
		WP_Mock::onFilter( 'dwpb_admin_redirect_url' )->with( $edit_url )->reply( $global_override_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin' )->with( true, $global_override_url )->reply( true );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array( $global_override_url ), $functions->redirect_calls );
	}

	public function test_redirect_admin_pages_dwpb_redirect_admin_false_skips_redirect_entirely() {
		global $pagenow;
		$pagenow = 'edit.php';

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );

		$edit_url = 'https://example.test/wp-admin/edit.php?post_type=page';
		WP_Mock::userFunction( 'admin_url' )->with( 'edit.php?post_type=page' )->andReturn( $edit_url );
		WP_Mock::userFunction( 'esc_url_raw' )->with( $edit_url )->andReturn( $edit_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin_edit' )->with( $edit_url )->reply( $edit_url );

		WP_Mock::onFilter( 'dwpb_admin_redirect_url' )->with( $edit_url )->reply( $edit_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin' )->with( true, $edit_url )->reply( false );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	public function data_screens() {
		return array(
			'posts list'       => array( 'edit.php', 'dwpb_redirect_admin_edit', 'edit.php?post_type=page' ),
			'new post'         => array( 'post-new.php', 'dwpb_redirect_admin_post_new', 'post-new.php?post_type=page' ),
			'writing settings' => array( 'options-writing.php', 'dwpb_redirect_admin_options_writing', 'options-general.php' ),
		);
	}

	/**
	 * @dataProvider data_screens
	 */
	public function test_redirect_admin_pages_redirects_to_the_default_or_filtered_url( $screen, $filter, $target ) {
		global $pagenow;
		$pagenow = $screen;
		$default = 'https://example.test/wp-admin/' . $target;

		foreach ( array( $default, 'https://example.test/wp-admin/custom/' ) as $url ) {
			$this->stub_dashboard_guards_pass( 'https://example.test/wp-admin/index.php' );
			WP_Mock::userFunction( 'is_admin' )->andReturn( true );
			WP_Mock::onFilter( 'dwpb_remove_options_writing' )->with( false )->reply( true );
			WP_Mock::userFunction( 'admin_url' )->with( $target )->andReturn( $default );
			WP_Mock::userFunction( 'esc_url_raw' )->with( $default )->andReturn( $default );
			WP_Mock::onFilter( $filter )->with( $default )->reply( $url );
			$this->stub_final_filters_passthrough( $url );

			$functions = new Disable_Blog_Admin_Functions_Double();
			$this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions )->redirect_admin_pages();

			$this->assertSame( array( $url ), $functions->redirect_calls );
		}
	}

	public function data_screens_redirected_to_the_dashboard() {
		return array(
			'post.php'               => array( 'post', array( 'post' => 5 ) ),
			'edit-tags.php'          => array( 'edit-tags', array( 'taxonomy' => 'post_tag' ) ),
			'term.php'               => array( 'term', array( 'taxonomy' => 'post_tag' ) ),
			'edit-comments.php'      => array( 'edit-comments', array() ),
			'options-discussion.php' => array( 'options-discussion', array() ),
		);
	}

	/**
	 * @dataProvider data_screens_redirected_to_the_dashboard
	 */
	public function test_redirect_admin_pages_redirects_to_the_dashboard( $slug, array $get ) {
		global $pagenow;
		$pagenow = $slug . '.php';
		$_GET    = $get;

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_type' )->with( 5 )->andReturn( 'post' );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_feature_cache_hit( 'comments', false );
		WP_Mock::onFilter( 'dwpb_redirect_admin_' . str_replace( '-', '_', $slug ) )->with( $dashboard_url )->reply( $dashboard_url );
		$this->stub_final_filters_passthrough( $dashboard_url );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array( $dashboard_url ), $functions->redirect_calls );
	}

	public function data_tools_filters() {
		$dashboard = 'https://example.test/wp-admin/index.php';
		$custom    = 'https://example.test/wp-admin/custom/';

		return array(
			'no filter'       => array( $dashboard, $dashboard ),
			'filter'          => array( $custom, $custom ),
			'deprecated name' => array( $dashboard, $custom ),
		);
	}

	/**
	 * @dataProvider data_tools_filters
	 *
	 * @param string $reply    The reply of 'dwpb_redirect_admin_tools'.
	 * @param string $expected The reply of the deprecated name, which runs last.
	 */
	public function test_redirect_admin_pages_redirects_the_tools_screen( $reply, $expected ) {
		global $pagenow;
		$pagenow       = 'tools.php';
		$dashboard_url = 'https://example.test/wp-admin/index.php';

		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		WP_Mock::onFilter( 'dwpb_redirect_admin_tools' )->with( $dashboard_url )->reply( $reply );
		WP_Mock::userFunction( 'apply_filters_deprecated' )
			->once()
			->with( 'dwpb_redirect_admin_options_tools', array( $reply ), '0.5.7', 'dwpb_redirect_admin_tools' )
			->andReturn( $expected );
		$this->stub_final_filters_passthrough( $expected );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions )->redirect_admin_pages();

		$this->assertSame( array( $expected ), $functions->redirect_calls );
	}

	public function data_is_admin_page() {
		return array(
			'front end'            => array( false, 'post.php', false ),
			'pagenow not set'      => array( true, null, false ),
			'pagenow not a string' => array( true, array( 'post.php' ), false ),
			'another screen'       => array( true, 'edit.php', false ),
			'the same screen'      => array( true, 'post.php', true ),
		);
	}

	/**
	 * @dataProvider data_is_admin_page
	 */
	public function test_is_admin_page( $is_admin, $current_page, $expected ) {
		global $pagenow;
		$pagenow = $current_page;
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( $is_admin );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $admin->is_admin_page( 'post' ) );
	}

	public function data_redirect_methods() {
		return array(
			'editing a post'             => array( 'redirect_admin_post', array( 'post' => 5 ), true ),
			'editing a page'             => array( 'redirect_admin_post', array( 'post' => 6 ), false ),
			'editing nothing'            => array( 'redirect_admin_post', array(), false ),
			'list, no post type'         => array( 'redirect_admin_edit', array(), 'edit.php?post_type=page' ),
			'list of posts'              => array( 'redirect_admin_edit', array( 'post_type' => 'post' ), 'edit.php?post_type=page' ),
			'list of pages'              => array( 'redirect_admin_edit', array( 'post_type' => 'page' ), false ),
			'new, no post type'          => array( 'redirect_admin_post_new', array(), 'post-new.php?post_type=page' ),
			'new post'                   => array( 'redirect_admin_post_new', array( 'post_type' => 'post' ), 'post-new.php?post_type=page' ),
			'new page'                   => array( 'redirect_admin_post_new', array( 'post_type' => 'page' ), false ),
			'taxonomy only posts use'    => array( 'redirect_admin_edit_tags', array( 'taxonomy' => 'post_tag' ), true ),
			'taxonomy another type uses' => array( 'redirect_admin_edit_tags', array( 'taxonomy' => 'category' ), false ),
			'another taxonomy'           => array( 'redirect_admin_edit_tags', array( 'taxonomy' => 'link_category' ), false ),
			'no taxonomy'                => array( 'redirect_admin_edit_tags', array(), false ),
			'term only posts use'        => array( 'redirect_admin_term', array( 'taxonomy' => 'post_tag' ), true ),
			'term another type uses'     => array( 'redirect_admin_term', array( 'taxonomy' => 'category' ), false ),
			'term of another taxonomy'   => array( 'redirect_admin_term', array( 'taxonomy' => 'link_category' ), false ),
			'term without a taxonomy'    => array( 'redirect_admin_term', array(), false ),
			'tools'                      => array( 'redirect_admin_tools', array(), true ),
			'a plugin page under tools'  => array( 'redirect_admin_tools', array( 'page' => 'some-plugin' ), false ),
		);
	}

	/**
	 * @dataProvider data_redirect_methods
	 */
	public function test_redirect_method( $method, array $get, $expected ) {
		$_GET = $get;
		WP_Mock::userFunction( 'get_post_type' )->with( 5 )->andReturn( 'post' );
		WP_Mock::userFunction( 'get_post_type' )->with( 6 )->andReturn( 'page' );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_post_types_with_tax_result( 'category', array( 'book' ) );
		$this->stub_post_types_with_tax_result( 'link_category', false );
		if ( is_string( $expected ) ) {
			WP_Mock::userFunction( 'admin_url' )->once()->with( $expected )->andReturn( 'https://example.test/wp-admin/' . $expected );
			$expected = 'https://example.test/wp-admin/' . $expected;
		}

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $admin->$method() );
	}

	public function test_comment_screens_redirect_when_no_other_post_type_supports_comments() {
		$this->stub_feature_cache_hit( 'comments', false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->redirect_admin_edit_comments() );
		$this->assertTrue( $admin->redirect_admin_options_discussion() );
	}

	public function test_comment_screens_stay_when_another_post_type_supports_comments() {
		$this->stub_feature_cache_hit( 'comments', array( 'book' ) );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->redirect_admin_edit_comments() );
		$this->assertFalse( $admin->redirect_admin_options_discussion() );
	}

	public function test_redirect_admin_options_writing_redirects_when_writing_options_removed() {
		$url = 'https://example.test/wp-admin/options-general.php';
		WP_Mock::onFilter( 'dwpb_remove_options_writing' )->with( false )->reply( true );
		WP_Mock::userFunction( 'admin_url' )->once()->with( 'options-general.php' )->andReturn( $url );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertSame( $url, $admin->redirect_admin_options_writing() );
	}

	public function test_redirect_admin_options_writing_false_when_writing_options_kept() {
		WP_Mock::onFilter( 'dwpb_remove_options_writing' )->with( false )->reply( false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->redirect_admin_options_writing() );
	}
}
