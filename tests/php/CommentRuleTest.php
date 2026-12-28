<?php
/**
 * @package DisableBlog
 */

require_once __DIR__ . '/Support/fixtures/class-admin-wpdb-double.php';

/**
 * Hiding comments on posts from comment queries, counts and requests.
 *
 * @covers Disable_Blog_Functions
 * @covers Disable_Blog_Admin
 * @covers Disable_Blog_Public
 * @covers Disable_Blog_Integrations::flush_comment_caches_on_toggle
 * @covers ::dwpb_flush_comment_caches
 */
class CommentRuleTest extends TestCase {

	private const RULE = "wp_comments.comment_post_ID NOT IN ( SELECT ID FROM wp_posts WHERE post_type = 'post' )";

	private const POST_COMMENT = 5;

	private const PAGE_COMMENT = 6;

	/**
	 * @var array
	 */
	private $original_globals = array();

	protected function set_up() {
		parent::set_up();

		foreach ( array( 'wpdb', 'wp_xmlrpc_server' ) as $name ) {
			$this->original_globals[ $name ] = isset( $GLOBALS[ $name ] ) ? $GLOBALS[ $name ] : null;
		}
		$GLOBALS['wpdb'] = new Disable_Blog_Admin_Wpdb_Double( array() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	protected function tear_down() {
		foreach ( $this->original_globals as $name => $value ) {
			$GLOBALS[ $name ] = $value;
		}
		$_REQUEST = array();
		$_POST    = array();
		$_GET     = array();

		parent::tear_down();
	}

	private function admin() {
		return new Disable_Blog_Admin( 'disable-blog', '0.5.7' );
	}

	private function frontend() {
		return new Disable_Blog_Public( 'disable-blog', '0.5.7' );
	}

	/**
	 * One comment on a post, one on a page, one without a parent.
	 */
	private function stub_comments() {
		WP_Mock::userFunction( 'get_comment' )->andReturnUsing(
			static function ( $id ) {
				$parents = array(
					self::POST_COMMENT => 1,
					self::PAGE_COMMENT => 2,
					7                  => 0,
				);

				return isset( $parents[ $id ] ) ? new WP_Comment( $id, $parents[ $id ] ) : null;
			}
		);
		WP_Mock::userFunction( 'get_post_type' )->with( 1 )->andReturn( 'post' );
		WP_Mock::userFunction( 'get_post_type' )->with( 2 )->andReturn( 'page' );
	}

	public function test_should_filter_comments_follows_disable_comments_and_the_filter() {
		$functions = new Disable_Blog_Functions();

		$this->stub_comment_rule();
		$this->assertTrue( $functions->should_filter_comments() );

		$this->stub_comment_rule( false );
		$this->assertFalse( $functions->should_filter_comments() );
	}

	public function test_should_filter_comments_is_false_while_disable_comments_is_active() {
		$this->stub_comment_rule( true, true );

		$this->assertFalse( ( new Disable_Blog_Functions() )->should_filter_comments() );
	}

	public function test_run_unfiltered_switches_the_rule_off_until_the_outer_call_ends() {
		$this->stub_comment_rule();
		$functions = new Disable_Blog_Functions();

		$seen = Disable_Blog_Functions::run_unfiltered(
			static function ( $value ) use ( $functions ) {
				try {
					Disable_Blog_Functions::run_unfiltered(
						static function () {
							throw new Exception( 'inner' );
						}
					);
				} catch ( Exception $e ) {
					return array( $value, $functions->should_filter_comments() );
				}
			},
			array( 'an argument' )
		);

		$this->assertSame( array( 'an argument', false ), $seen );
		$this->assertTrue( $functions->should_filter_comments() );
	}

	public function test_is_post_comment() {
		$this->stub_comments();
		$functions = new Disable_Blog_Functions();

		$this->assertTrue( $functions->is_post_comment( self::POST_COMMENT ) );
		$this->assertFalse( $functions->is_post_comment( self::PAGE_COMMENT ) );
		$this->assertFalse( $functions->is_post_comment( 7 ), 'no parent' );
		$this->assertFalse( $functions->is_post_comment( 8 ), 'no comment' );
	}

	public function test_is_post_comment_does_not_look_up_an_empty_id() {
		WP_Mock::userFunction( 'get_comment' )->never();

		$this->assertFalse( ( new Disable_Blog_Functions() )->is_post_comment( 0 ) );
	}

	public function data_comment_clauses() {
		return array(
			'no condition'        => array( array(), array(), self::RULE ),
			'other conditions'    => array( array(), array( 'where' => "a = 1 OR b = 2" ), '( a = 1 OR b = 2 ) AND ' . self::RULE ),
			'replies to a note'   => array( array( 'parent' => 3, 'type' => 'note' ), array( 'where' => 'a = 1' ), 'a = 1' ),
			'reactions to a note' => array( array( 'parent' => '3', 'type' => 'reaction' ), array( 'where' => 'a = 1' ), 'a = 1' ),
			'every note'          => array( array( 'parent' => 0, 'type' => 'note' ), array( 'where' => 'a = 1' ), '( a = 1 ) AND ' . self::RULE ),
			'comment replies'     => array( array( 'parent' => 3, 'type' => 'comment' ), array( 'where' => 'a = 1' ), '( a = 1 ) AND ' . self::RULE ),
		);
	}

	/**
	 * @dataProvider data_comment_clauses
	 */
	public function test_filter_comment_clauses( $query_vars, $clauses, $expected ) {
		$this->stub_comment_rule();

		$result = $this->admin()->filter_comment_clauses( $clauses, new WP_Comment_Query( $query_vars ) );

		$this->assertSame( $expected, $result['where'] );
	}

	public function test_comment_queries_are_unchanged_when_the_rule_is_off() {
		$this->stub_comment_rule( false );
		$query   = new WP_Comment_Query();
		$clauses = array( 'where' => 'a = 1' );

		$this->assertSame( $clauses, $this->admin()->filter_comment_clauses( $clauses, $query ) );
		$this->assertSame( 'WHERE a = 1', $this->frontend()->filter_comment_feed_where( 'WHERE a = 1', null ) );

		$this->admin()->separate_comment_query_cache( $query );
		$this->assertSame( array(), $query->query_vars );
	}

	public function test_filter_comment_feed_where() {
		$this->stub_comment_rule();

		$this->assertSame( 'WHERE ( a = 1 OR b = 2 ) AND ' . self::RULE, $this->frontend()->filter_comment_feed_where( 'WHERE a = 1 OR b = 2', null ) );
		$this->assertSame( 'WHERE ' . self::RULE, $this->frontend()->filter_comment_feed_where( '', null ) );
	}

	public function test_separate_comment_query_cache_keeps_a_custom_domain() {
		$this->stub_comment_rule();

		$default = new WP_Comment_Query();
		$custom  = new WP_Comment_Query( array( 'cache_domain' => 'mine' ) );
		$this->admin()->separate_comment_query_cache( $default );
		$this->admin()->separate_comment_query_cache( $custom );

		$this->assertSame( 'core-dwpb', $default->query_vars['cache_domain'] );
		$this->assertSame( 'mine-dwpb', $custom->query_vars['cache_domain'] );
	}

	public function test_privacy_callback_runs_with_the_rule_off() {
		$this->stub_comment_rule();
		$functions = new Disable_Blog_Functions();

		$entries = array(
			'wordpress-comments' => array(
				'callback' => static function ( $email_address, $page ) use ( $functions ) {
					return array( $email_address, $page, $functions->should_filter_comments() );
				},
			),
		);
		$result = $this->admin()->include_post_comments_in_privacy_requests( $entries );

		$this->assertSame( array( 'someone@example.test', 2, false ), $result['wordpress-comments']['callback']( 'someone@example.test', 2 ) );
		$this->assertSame( array(), $this->admin()->include_post_comments_in_privacy_requests( array() ) );
	}

	public function data_upgrades() {
		$ours = 'disable-blog/disable-blog.php';

		return array(
			'bulk update'     => array( array( 'type' => 'plugin', 'action' => 'update', 'plugins' => array( 'other/other.php', $ours ) ), true ),
			'single update'   => array( array( 'type' => 'plugin', 'action' => 'update', 'plugin' => $ours ), true ),
			'another plugin'  => array( array( 'type' => 'plugin', 'action' => 'update', 'plugin' => 'other/other.php' ), false ),
			'plugin install'  => array( array( 'type' => 'plugin', 'action' => 'install', 'plugin' => $ours ), false ),
			'theme update'    => array( array( 'type' => 'theme', 'action' => 'update', 'plugin' => $ours ), false ),
			'nothing to read' => array( null, false ),
		);
	}

	/**
	 * Isolated, because DWPB_BASENAME stays defined for the rest of the process.
	 *
	 * @dataProvider data_upgrades
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_flush_comment_caches_on_update( $hook_extra, $flushes ) {
		define( 'DWPB_BASENAME', 'disable-blog/disable-blog.php' );
		$this->expect_flush( $flushes );

		$this->admin()->flush_comment_caches_on_update( null, $hook_extra );
	}

	/**
	 * @testWith ["disable-comments/disable-comments.php", true]
	 *           ["other/other.php", false]
	 */
	public function test_flush_comment_caches_on_toggle( $plugin, $flushes ) {
		$this->expect_flush( $flushes );

		( new Disable_Blog_Integrations() )->flush_comment_caches_on_toggle( $plugin );
	}

	private function expect_flush( $flushes ) {
		if ( $flushes ) {
			$this->expect_comment_caches_flushed();
			return;
		}

		WP_Mock::userFunction( 'wp_cache_set_comments_last_changed' )->never();
	}

	public function data_comment_screens() {
		return array(
			'comment on a post'            => array( array( 'c' => '5' ), array(), array(), true ),
			'comment on a page'            => array( array( 'c' => '6' ), array(), array(), false ),
			'no comment'                   => array( array(), array(), array(), false ),
			'saving an edit'               => array( array( 'c' => '5', 'action' => 'editedcomment' ), array(), array(), false ),
			'deleting from the edit form'  => array( array( 'c' => '5', 'action' => 'editedcomment' ), array( 'deletecomment' => '1' ), array(), true ),
			'trashing, with a dt argument' => array( array( 'c' => '5', 'action' => 'editedcomment' ), array(), array( 'dt' => 'trash' ), true ),
			'an unknown dt argument'       => array( array( 'c' => '5', 'action' => 'editedcomment' ), array(), array( 'dt' => 'other' ), false ),
		);
	}

	/**
	 * Without an expectation for it, adding the filter fails the test.
	 *
	 * @dataProvider data_comment_screens
	 */
	public function test_hide_post_comment_from_comment_screen( $request, $post, $get, $hides ) {
		$_REQUEST = $request;
		$_POST    = $post;
		$_GET     = $get;

		$this->stub_comment_rule();
		$this->stub_comments();
		WP_Mock::userFunction( 'absint' )->andReturnUsing( 'intval' );
		WP_Mock::userFunction( 'wp_unslash' )->andReturnArg( 0 );
		WP_Mock::userFunction( 'sanitize_text_field' )->andReturnArg( 0 );

		if ( $hides ) {
			WP_Mock::expectFilterAdded( 'get_comment', WP_Mock\Functions::type( 'callable' ) );
		}

		$this->admin()->hide_post_comment_from_comment_screen();

		if ( $hides ) {
			WP_Mock::assertHooksAdded();
		} else {
			$this->addToAssertionCount( 1 );
		}
	}

	public function test_rest_block_post_comment() {
		$this->stub_comment_rule();
		$this->stub_comments();
		$admin   = $this->admin();
		$request = static function ( $id, $route = '/wp/v2/comments/' ) {
			return new WP_REST_Request( $route . $id, array( 'id' => (string) $id ) );
		};

		foreach ( array( '/wp/v2/comments/', '/WP/v2/Comments/' ) as $route ) {
			$error = $admin->rest_block_post_comment( null, array(), $request( self::POST_COMMENT, $route ) );
			$this->assertInstanceOf( WP_Error::class, $error );
			$this->assertSame( array( 'rest_comment_invalid_id', 'Invalid comment ID.', array( 'status' => 404 ) ), $error->args );
		}

		$this->assertNull( $admin->rest_block_post_comment( null, array(), $request( self::PAGE_COMMENT ) ) );
		$this->assertNull( $admin->rest_block_post_comment( null, array(), $request( self::POST_COMMENT, '/wp/v2/pages/' ) ) );
		$this->assertSame( 'answered', $admin->rest_block_post_comment( 'answered', array(), $request( self::POST_COMMENT ) ) );
	}

	public function test_rest_block_post_comment_leaves_requests_alone_when_the_rule_is_off() {
		$this->stub_comment_rule( false );
		$this->stub_comments();

		$this->assertNull( $this->admin()->rest_block_post_comment( null, array(), new WP_REST_Request( '/wp/v2/comments/5', array( 'id' => '5' ) ) ) );
	}

	public function test_wrap_xmlrpc_comment_methods_leaves_replaced_methods_alone() {
		$public  = $this->frontend();
		$methods = $public->wrap_xmlrpc_comment_methods(
			array(
				'wp.getComment'  => 'this:wp_getComment',
				'wp.editComment' => 'another_plugin_callback',
				'wp.getPages'    => 'this:wp_getPages',
			)
		);

		$this->assertSame(
			array(
				'wp.getComment'  => array( $public, 'xmlrpc_get_comment' ),
				'wp.editComment' => 'another_plugin_callback',
				'wp.getPages'    => 'this:wp_getPages',
			),
			$methods
		);
	}

	public function test_xmlrpc_reports_a_comment_on_a_post_as_missing() {
		global $wp_xmlrpc_server;
		$wp_xmlrpc_server = new wp_xmlrpc_server();
		$this->stub_comment_rule();
		$this->stub_comments();

		$args = array( 1, 'user', 'pass', self::POST_COMMENT );
		WP_Mock::expectAction( 'xmlrpc_call', 'wp.getComment', $args, $wp_xmlrpc_server );

		$error = $this->frontend()->xmlrpc_get_comment( $args );

		$this->assertInstanceOf( IXR_Error::class, $error );
		$this->assertSame( array( 404, 'Invalid comment ID.' ), $error->args );
		$this->assertSame( array( array( 'login', 'user', 'pass' ) ), $wp_xmlrpc_server->calls );
	}

	public function test_xmlrpc_checks_the_credentials_first() {
		global $wp_xmlrpc_server;
		$wp_xmlrpc_server               = new wp_xmlrpc_server();
		$wp_xmlrpc_server->login_result = false;
		$this->stub_comment_rule();
		$this->stub_comments();

		$this->assertSame( 'login error', $this->frontend()->xmlrpc_delete_comment( array( 1, 'user', 'wrong', self::POST_COMMENT ) ) );
	}

	public function test_xmlrpc_passes_other_comments_to_core() {
		global $wp_xmlrpc_server;
		$wp_xmlrpc_server = new wp_xmlrpc_server();
		$this->stub_comment_rule();
		$this->stub_comments();

		$args = array( 1, 'user', 'pass', self::PAGE_COMMENT );

		$this->assertSame( 'core reply', $this->frontend()->xmlrpc_get_comment( $args ) );
		$this->assertSame( array( array( 'wp_getComment', $args ) ), $wp_xmlrpc_server->calls );
	}

	public function data_core_versions() {
		return array(
			'counts through get_comments()' => array( '6.0', true ),
			'counts with its own SQL'       => array( '5.9', false ),
		);
	}

	/**
	 * @dataProvider data_core_versions
	 */
	public function test_filter_wp_count_comments_counts_and_caches( $wp_version, $uses_core ) {
		$counts = array(
			'approved'            => 2,
			'awaiting_moderation' => 3,
			'moderated'           => 0,
		);

		$this->stub_comment_rule();
		WP_Mock::userFunction( 'get_bloginfo' )->with( 'version' )->andReturn( $wp_version );
		WP_Mock::userFunction( 'wp_cache_get_last_changed' )->with( 'comment' )->andReturn( 'changed' );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->with( 'dwpb-comments-0-changed', 'counts' )->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )->once()->with( 'dwpb-comments-0-changed', Mockery::type( stdClass::class ), 'counts' );
		WP_Mock::userFunction( 'get_comment_count' )->times( $uses_core ? 1 : 0 )->with( 0 )->andReturn( $counts );

		$admin = $this->getMockBuilder( Disable_Blog_Admin::class )
			->setConstructorArgs( array( 'disable-blog', '0.5.7' ) )
			->onlyMethods( array( 'get_comment_counts' ) )
			->getMock();
		$admin->expects( $uses_core ? $this->never() : $this->once() )->method( 'get_comment_counts' )->with( 0 )->willReturn( $counts );

		// Callers of wp_count_comments() read properties, so this has to be an object.
		$this->assertEquals( (object) array( 'approved' => 2, 'moderated' => 3 ), $admin->filter_wp_count_comments( array(), 0 ) );
	}

	public function test_filter_wp_count_comments_returns_a_cached_count() {
		$cached = (object) array( 'all' => 5 );

		$this->stub_comment_rule();
		WP_Mock::userFunction( 'get_bloginfo' )->andReturn( '7.2' );
		WP_Mock::userFunction( 'wp_cache_get_last_changed' )->andReturn( 'changed' );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( $cached );

		$this->assertSame( $cached, $this->admin()->filter_wp_count_comments( array(), 0 ) );
	}

	public function test_filter_wp_count_comments_keeps_another_plugins_count() {
		$counted = (object) array( 'all' => 9 );

		$this->stub_comment_rule();
		WP_Mock::userFunction( 'get_bloginfo' )->andReturn( '7.2' );

		$this->assertSame( $counted, $this->admin()->filter_wp_count_comments( $counted, 0 ) );
	}

	public function test_filter_wp_count_comments_is_zero_for_a_post() {
		$this->stub_comment_rule();
		WP_Mock::userFunction( 'get_post_type' )->with( 1 )->andReturn( 'post' );

		$counts = (array) $this->admin()->filter_wp_count_comments( array(), 1 );

		$this->assertArrayHasKey( 'moderated', $counts );
		$this->assertSame( array( 0 ), array_values( array_unique( $counts ) ) );
	}

	public function test_filter_wp_count_comments_leaves_counts_to_core_when_the_rule_is_off() {
		$this->stub_comment_rule( false );

		$this->assertSame( array(), $this->admin()->filter_wp_count_comments( array(), 0 ) );
	}
}
