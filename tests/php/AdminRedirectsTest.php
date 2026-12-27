<?php
/**
 * Tests for Disable_Blog_Admin::redirect_admin_pages(), its is_admin_page() gate, and each
 * individual redirect_admin_* delegate method.
 *
 * @package DisableBlog
 */

// Not required by tests/php/bootstrap.php on purpose (see ConstructorInjectionTest.php's note;
// LoaderTest's autoloader test needs Disable_Blog_Functions to remain undefined until its own
// isolated process). require_once is safe regardless of which test file happens to load first.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/Support/fixtures/class-admin-functions-double.php';

/**
 * @covers Disable_Blog_Admin::redirect_admin_pages
 * @covers Disable_Blog_Admin::is_admin_page
 * @covers Disable_Blog_Admin::redirect_admin_post
 * @covers Disable_Blog_Admin::redirect_admin_edit
 * @covers Disable_Blog_Admin::redirect_admin_post_new
 * @covers Disable_Blog_Admin::redirect_admin_edit_tags
 * @covers Disable_Blog_Admin::redirect_admin_edit_comments
 * @covers Disable_Blog_Admin::redirect_admin_options_discussion
 * @covers Disable_Blog_Admin::redirect_admin_options_writing
 */
class AdminRedirectsTest extends TestCase {

	/**
	 * The global $pagenow as it stood before the test, so it can be restored in tear_down().
	 *
	 * @var mixed
	 */
	private $original_pagenow;

	/**
	 * The superglobal $_GET as it stood before the test, so it can be restored in tear_down().
	 *
	 * @var array
	 */
	private $original_get;

	protected function set_up() {
		parent::set_up();

		global $pagenow;
		$this->original_pagenow = $pagenow ?? null;
		// A null $pagenow is indistinguishable from an unset one to isset(), which is all
		// redirect_admin_pages()'s first guard and is_admin_page() ever check it with.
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

	/**
	 * Stubs get_current_screen() (null, so the multisite guard's is_callable() check is
	 * false), is_multisite() (false, so the guard's first condition is false) and
	 * admin_url( 'index.php' ) (the unconditional $dashboard_url computed right after both
	 * guards) -- everything redirect_admin_pages() needs before it reaches the dispatch loop.
	 *
	 * @param string $dashboard_url The url admin_url( 'index.php' ) should return.
	 * @return void
	 */
	private function stub_dashboard_guards_pass( $dashboard_url ) {
		WP_Mock::userFunction( 'get_current_screen' )->andReturn( null );
		WP_Mock::userFunction( 'is_multisite' )->andReturn( false );
		WP_Mock::userFunction( 'admin_url' )->with( 'index.php' )->andReturn( $dashboard_url );
	}

	/**
	 * Stubs the two filters redirect_admin_pages() applies, in order, after the dispatch loop
	 * computes $redirect_url: dwpb_admin_redirect_url (passthrough) and dwpb_redirect_admin
	 * (unfiltered true, so the redirect isn't skipped) -- so $redirect_url reaches
	 * $functions->redirect() unmodified by either.
	 *
	 * @param string $redirect_url The url expected to reach redirect() unmodified.
	 * @return void
	 */
	private function stub_final_filters_passthrough( $redirect_url ) {
		WP_Mock::onFilter( 'dwpb_admin_redirect_url' )->with( $redirect_url )->reply( $redirect_url );
		WP_Mock::onFilter( 'dwpb_redirect_admin' )->with( true, $redirect_url )->reply( true );
	}

	/**
	 * redirect_admin_pages()
	 */

	/**
	 * The `! isset( $pagenow )` guard is the very first thing the method checks, so nothing
	 * else may be stubbed here -- an unexpected call to an un-mocked WP function fatals.
	 */
	public function test_redirect_admin_pages_returns_early_when_pagenow_not_set() {
		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	/**
	 * On multisite, a network-admin screen must bail before the dispatch loop even starts.
	 */
	public function test_redirect_admin_pages_returns_early_on_multisite_network_admin_screen() {
		global $pagenow;
		$pagenow = 'post.php'; // Passes guard 1; must never be reached beyond guard 2.

		$screen = Mockery::mock();
		$screen->shouldReceive( 'in_admin' )->once()->with( 'network' )->andReturn( true );

		WP_Mock::userFunction( 'get_current_screen' )->once()->andReturn( $screen );
		WP_Mock::userFunction( 'is_multisite' )->once()->andReturn( true );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array(), $functions->redirect_calls );
	}

	/**
	 * is_multisite() alone must not be enough to bail -- $screen->in_admin( 'network' )
	 * returning false must let execution continue into the dispatch loop.
	 */
	public function test_redirect_admin_pages_continues_past_guard_when_screen_not_on_network_admin() {
		global $pagenow;
		$pagenow = 'unrelated-page.php'; // Matches no admin_redirects slug.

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

	/**
	 * When $pagenow doesn't match any of the nine admin_redirects slugs, the loop never
	 * finds a match, $redirect_url stays false, and no redirect happens.
	 */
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
	 * Continue semantics: is_admin_page() is forced (as in the break test below) to report
	 * a match for every slug the loop checks, so 'post' (the first row) and then 'edit'
	 * (the second row) are both reached. redirect_admin_post() is driven to return false --
	 * neither boolean true nor a non-empty string -- so the 'post' row's `else` arm hits
	 * `continue` rather than `break`, and the loop moves on to check 'edit' instead of
	 * stopping. dwpb_redirect_admin_edit firing, and its url reaching redirect(), is what
	 * proves the loop actually continued: if `continue` were replaced with `break`, the
	 * loop would stop at 'post' and $functions->redirect_calls would stay empty.
	 */
	public function test_redirect_admin_pages_continues_past_slug_when_redirect_function_returns_false() {
		global $pagenow;
		// The value doesn't matter to is_admin_page() here (it's mocked to always match),
		// but it must be a real string to pass the `! isset( $pagenow )` guard.
		$pagenow = 'post.php';

		$dashboard_url = 'https://example.test/wp-admin/index.php';
		$edit_url      = 'https://example.test/wp-admin/edit.php?post_type=page';
		$this->stub_dashboard_guards_pass( $dashboard_url );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );

		// $_GET['post'] is deliberately left unset, so redirect_admin_post() short-
		// circuits to false without needing get_post_type() stubbed -- this is what
		// drives the 'post' row into the `continue` arm.
		// $_GET['post_type'] is also left unset, so redirect_admin_edit() takes its
		// url-returning branch on the very next iteration.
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

	/**
	 * dwpb_admin_redirect_url is a global override applied after the per-page filter and
	 * after the loop, so it must win over the per-page filtered value.
	 */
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

	/**
	 * dwpb_redirect_admin toggle: false disables the redirect entirely, even though a slug
	 * matched and a redirect url was computed.
	 */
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

	/**
	 * Screens that redirect to another admin screen, and where to.
	 *
	 * @return array<string, array>
	 */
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

	/**
	 * Screens whose redirect method returns true instead of a url.
	 *
	 * @return array[]
	 */
	public function data_screens_redirected_without_a_url() {
		return array(
			'post.php'               => array( 'post', array( 'post' => 5 ) ),
			'edit-tags.php'          => array( 'edit-tags', array( 'taxonomy' => 'post_tag' ) ),
			'edit-comments.php'      => array( 'edit-comments', array() ),
			'options-discussion.php' => array( 'options-discussion', array() ),
		);
	}

	/**
	 * In 0.5.6, esc_url_raw( true ) turns the method's `true` into 'http://1', so that is what
	 * the filters and redirect() receive rather than the dashboard url. wp_safe_redirect()
	 * rejects it and falls back to wp-admin.
	 *
	 * @dataProvider data_screens_redirected_without_a_url
	 *
	 * @param string $slug The admin page slug.
	 * @param array  $get  The $_GET values for the request.
	 */
	public function test_redirect_admin_pages_redirects_screens_whose_method_returns_true( $slug, array $get ) {
		global $pagenow;
		$pagenow = $slug . '.php';
		$_GET    = $get;

		$this->stub_dashboard_guards_pass( 'https://example.test/wp-admin/index.php' );
		WP_Mock::userFunction( 'is_admin' )->andReturn( true );
		WP_Mock::userFunction( 'get_post_type' )->with( 5 )->andReturn( 'post' );
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_feature_cache_hit( 'comments', false );
		WP_Mock::userFunction( 'esc_url_raw' )->with( true )->andReturn( 'http://1' );
		WP_Mock::onFilter( 'dwpb_redirect_admin_' . str_replace( '-', '_', $slug ) )->with( 'http://1' )->reply( 'http://1' );
		$this->stub_final_filters_passthrough( 'http://1' );

		$functions = new Disable_Blog_Admin_Functions_Double();
		$admin     = $this->with_functions( new Disable_Blog_Admin( 'disable-blog', '0.5.6' ), $functions );

		$admin->redirect_admin_pages();

		$this->assertSame( array( 'http://1' ), $functions->redirect_calls );
	}

	/**
	 * @return array<string, array>
	 */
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

	/**
	 * What each redirect method returns for a request: true, false or an admin path.
	 *
	 * @return array<string, array>
	 */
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
			'no taxonomy'                => array( 'redirect_admin_edit_tags', array(), false ),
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
		if ( is_string( $expected ) ) {
			WP_Mock::userFunction( 'admin_url' )->once()->with( $expected )->andReturn( 'https://example.test/wp-admin/' . $expected );
			$expected = 'https://example.test/wp-admin/' . $expected;
		}

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertSame( $expected, $admin->$method() );
	}

	/**
	 * The Comments and Discussion screens redirect only if no other post type supports comments.
	 */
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

	/**
	 * redirect_admin_options_writing()
	 */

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
