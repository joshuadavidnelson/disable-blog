<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog.php';

/**
 * Static, because upgrade_check() is static and has no instance to record on.
 */
class DisableBlogBootRecorder extends Disable_Blog {

	/**
	 * @var string[]
	 */
	public static $calls = array();

	protected static function upgrade_check() {
		self::$calls[] = 'upgrade_check';
	}

	protected function load_dependencies() {
		self::$calls[] = 'load_dependencies';
	}

	protected function set_locale() {
		self::$calls[] = 'set_locale';
	}

	public function plugin_integrations() {
		self::$calls[] = 'plugin_integrations';
	}

	protected function define_admin_hooks() {
		self::$calls[] = 'define_admin_hooks';
	}

	protected function define_public_hooks() {
		self::$calls[] = 'define_public_hooks';
	}
}

/**
 * @covers Disable_Blog
 */
class DisableBlogTest extends TestCase {

	/**
	 * Skips the constructor, because it includes class files that bootstrap.php has
	 * already loaded, and declaring those classes twice is a fatal error.
	 */
	private function make_disable_blog( $plugin_name = 'disable-blog', $version = '0.5.6', $loader = null ) {
		$reflection = new ReflectionClass( Disable_Blog::class );
		$instance   = $reflection->newInstanceWithoutConstructor();

		$this->set_property( $instance, 'plugin_name', $plugin_name );
		$this->set_property( $instance, 'version', $version );
		$this->set_property( $instance, 'loader', $loader ? $loader : new Disable_Blog_Loader() );

		return $instance;
	}

	private function set_property( $object, $name, $value ) {
		$property = $this->accessible( new ReflectionProperty( Disable_Blog::class, $name ) );
		$property->setValue( $object, $value );
	}

	private function get_property( $object, $name ) {
		$property = $this->accessible( new ReflectionProperty( Disable_Blog::class, $name ) );

		return $property->getValue( $object );
	}

	private function invoke_private( $object, $method, array $args = array() ) {
		$reflection = $this->accessible( new ReflectionMethod( $object, $method ) );

		return $reflection->invokeArgs( $object, $args );
	}

	private function invoke_private_static( $method, array $args = array() ) {
		$reflection = $this->accessible( new ReflectionMethod( Disable_Blog::class, $method ) );

		return $reflection->invokeArgs( null, $args );
	}

	private function get_loader_hooks( Disable_Blog_Loader $loader, $name ) {
		$property = $this->accessible( new ReflectionProperty( Disable_Blog_Loader::class, $name ) );

		return $property->getValue( $loader );
	}

	/**
	 * Object ids differ between runs, so the component is reduced to its class for
	 * assertSame().
	 */
	private function reduce_hooks( array $hooks ) {
		return array_map(
			static function ( $hook ) {
				return array(
					$hook['hook'],
					get_class( $hook['component'] ),
					$hook['callback'],
					$hook['priority'],
					$hook['accepted_args'],
				);
			},
			$hooks
		);
	}

	public function test_constructor_sets_the_name_and_version_without_booting() {
		DisableBlogBootRecorder::$calls = array();

		$disable_blog = new DisableBlogBootRecorder( 'disable-blog', '9.9.9', false );

		$this->assertSame( 'disable-blog', $disable_blog->get_plugin_name() );
		$this->assertSame( '9.9.9', $disable_blog->get_version() );
		$this->assertSame( array(), DisableBlogBootRecorder::$calls );
	}

	/**
	 * Code that hooks dwpb_init relies on it running before everything else, and
	 * the upgrade check needs a function from the files load_dependencies() loads.
	 */
	public function test_constructor_boots_in_order_by_default() {
		DisableBlogBootRecorder::$calls = array();

		// `null` matches a call without arguments.
		WP_Mock::onAction( 'dwpb_init' )->with( null )->perform(
			static function () {
				DisableBlogBootRecorder::$calls[] = 'dwpb_init';
			}
		);

		new DisableBlogBootRecorder( 'disable-blog', '9.9.9' );

		$this->assertSame(
			array(
				'dwpb_init',
				'load_dependencies',
				'upgrade_check',
				'set_locale',
				'plugin_integrations',
				'define_admin_hooks',
				'define_public_hooks',
			),
			DisableBlogBootRecorder::$calls
		);
	}

	/**
	 * A wrong path would be fatal in require_once.
	 */
	public function test_load_dependencies_loads_the_classes_with_the_loader_already_set() {
		$repo_root = dirname( __DIR__, 2 );

		WP_Mock::userFunction( 'plugin_dir_path' )->once()->with( $repo_root . '/includes' )->andReturn( $repo_root . '/' );

		$loader = new class() extends Disable_Blog_Loader {
			/**
			 * @var string[]
			 */
			public $autoloaded = array();

			public function autoloader( $requested_class ) {
				$this->autoloaded[] = $requested_class;
			}
		};

		$this->invoke_private( $this->make_disable_blog( 'disable-blog', '9.9.9', $loader ), 'load_dependencies' );

		$this->assertSame(
			array(
				'Disable_Blog_I18n',
				'Disable_Blog_Functions',
				'Disable_Blog_Admin',
				'Disable_Blog_Public',
				'Disable_Blog_Integrations',
			),
			$loader->autoloaded
		);
	}

	/**
	 * Two of these hooks are added with add_filter() directly and never reach the
	 * loader.
	 */
	public function test_define_admin_and_public_hooks_register_expected_wiring_when_comments_supported() {
		WP_Mock::userFunction( 'esc_attr' )->with( 'comments' )->andReturn( 'comments' );
		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( 'post-types-supporting-comments', 'post-types-by-feature' )
			->andReturn( array( 'page' ) );
		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )
			->with( array( 'page' ), array() )
			->reply( array( 'page' ) );

		WP_Mock::expectFilterAdded( 'enable_update_services_configuration', '__return_false' );
		WP_Mock::expectFilterAdded( 'enable_post_by_email_configuration', '__return_false' );

		$disable_blog = $this->make_disable_blog();

		$this->invoke_private( $disable_blog, 'define_admin_hooks' );
		$this->invoke_private( $disable_blog, 'define_public_hooks' );

		WP_Mock::assertHooksAdded();

		$loader  = $this->get_property( $disable_blog, 'loader' );
		$actions = $this->reduce_hooks( $this->get_loader_hooks( $loader, 'actions' ) );
		$filters = $this->reduce_hooks( $this->get_loader_hooks( $loader, 'filters' ) );

		$admin  = Disable_Blog_Admin::class;
		$public = Disable_Blog_Public::class;

		$expected_actions = array(
			array( 'admin_enqueue_scripts', $admin, 'enqueue_styles', 10, 1 ),
			array( 'admin_enqueue_scripts', $admin, 'enqueue_scripts', 100, 1 ),
			array( 'admin_menu', $admin, 'remove_menu_pages', 10, 1 ),
			array( 'init', $admin, 'modify_post_type_arguments', 25, 1 ),
			array( 'init', $admin, 'modify_taxonomies_arguments', 25, 1 ),
			array( 'current_screen', $admin, 'redirect_admin_pages', 10, 1 ),
			array( 'pings_open', $admin, 'filter_comment_status', 20, 2 ),
			array( 'wp_before_admin_bar_render', $admin, 'remove_admin_bar_links', 10, 1 ),
			array( 'admin_init', $admin, 'remove_dashboard_widgets', 10, 1 ),
			array( 'admin_notices', $admin, 'admin_notices', 10, 1 ),
			array( 'load-press-this.php', $admin, 'disable_press_this', 10, 1 ),
			array( 'widgets_init', $admin, 'remove_widgets', 10, 1 ),
			array( 'init', $admin, 'remove_shared_widgets', 25, 1 ),
			array( 'init', $admin, 'unregister_blocks', 99, 1 ),
			array( 'enqueue_block_editor_assets', $admin, 'hide_blocks_from_inserter', 10, 1 ),
			array( 'manage_users_columns', $admin, 'manage_users_columns', 10, 1 ),
			array( 'customize_controls_print_styles', $admin, 'customizer_styles', 999, 1 ),
			array( 'customize_controls_enqueue_scripts', $admin, 'customizer_scripts', 999, 1 ),
			array( 'post_edit_form_tag', $admin, 'update_posts_page_notice', 10, 1 ),
			array( 'pre_get_comments', $admin, 'separate_comment_query_cache', 10, 1 ),
			array( 'load-comment.php', $admin, 'hide_post_comment_from_comment_screen', 10, 1 ),
			array( 'upgrader_process_complete', $admin, 'flush_comment_caches_on_update', 10, 2 ),
			array( 'comments_open', $admin, 'filter_comment_status', 20, 2 ),
			array( 'template_redirect', $public, 'redirect_public_pages', 10, 1 ),
			array( 'pre_get_posts', $public, 'modify_query', 9, 1 ),
			array( 'do_feed', $public, 'disable_feed', 1, 2 ),
			array( 'do_feed_rdf', $public, 'disable_feed', 1, 2 ),
			array( 'do_feed_rss', $public, 'disable_feed', 1, 2 ),
			array( 'do_feed_rss2', $public, 'disable_feed', 1, 2 ),
			array( 'do_feed_atom', $public, 'disable_feed', 1, 2 ),
			array( 'wp_loaded', $public, 'header_feeds', 1, 1 ),
			array( 'wp', $public, 'remove_pingback_header_fallback', 10, 1 ),
			array( 'template_redirect', $public, 'disable_removed_sitemaps', 9, 1 ),
		);

		$expected_filters = array(
			array( 'plugin_row_meta', $admin, 'plugin_links', 10, 2 ),
			array( 'admin_body_class', $admin, 'admin_body_class', 10, 1 ),
			array( 'dwpb_unregister_widgets', $admin, 'filter_widget_removal', 10, 2 ),
			array( 'display_post_states', $admin, 'page_post_states', 10, 2 ),
			array( 'site_status_tests', $admin, 'site_status_tests', 10, 1 ),
			array( 'manage_users_custom_column', $admin, 'manage_users_custom_column', 10, 3 ),
			array( 'user_row_actions', $admin, 'user_row_actions', 10, 2 ),
			array( 'post_tag_row_actions', $admin, 'filter_taxonomy_count', 10, 2 ),
			array( 'category_row_actions', $admin, 'filter_taxonomy_count', 10, 2 ),
			array( 'available_permalink_structure_tags', $admin, 'available_permalink_structure_tags', 10, 1 ),
			array( 'wp_enable_random_content_redirect', $admin, 'random_content_redirect', 10, 1 ),
			array( 'block_type_metadata', $admin, 'filter_block_type_metadata', 10, 1 ),
			array( 'comments_clauses', $admin, 'filter_comment_clauses', 10, 2 ),
			array( 'rest_request_before_callbacks', $admin, 'rest_block_post_comment', 10, 3 ),
			array( 'wp_privacy_personal_data_exporters', $admin, 'include_post_comments_in_privacy_requests', 20, 1 ),
			array( 'wp_privacy_personal_data_erasers', $admin, 'include_post_comments_in_privacy_requests', 20, 1 ),
			array( 'wp_count_comments', $admin, 'filter_wp_count_comments', 10, 2 ),
			array( 'dashboard_recent_posts_query_args', $admin, 'filter_dashboard_activity_query_args', 10, 1 ),
			array( 'wp_dashboard_on_this_day_query_args', $admin, 'filter_dashboard_activity_query_args', 10, 1 ),
			array( 'comments_array', $admin, 'filter_existing_comments', 20, 2 ),
			array( 'request', $public, 'ignore_author_parameter', 10, 1 ),
			array( 'option_page_on_front', $public, 'ignore_post_as_front_page', 10, 1 ),
			array( 'wp_headers', $public, 'filter_wp_headers', 10, 1 ),
			array( 'feed_links_show_posts_feed', $public, 'feed_links_show_posts_feed', 10, 1 ),
			array( 'feed_links_show_comments_feed', $public, 'feed_links_show_comments_feed', 10, 1 ),
			array( 'xmlrpc_methods', $public, 'xmlrpc_methods', 10, 1 ),
			array( 'xmlrpc_methods', $public, 'wrap_xmlrpc_comment_methods', 11, 1 ),
			array( 'comment_feed_where', $public, 'filter_comment_feed_where', 10, 2 ),
			array( 'wp_sitemaps_post_types', $public, 'wp_sitemaps_post_types', 10, 1 ),
			array( 'wp_sitemaps_taxonomies', $public, 'wp_sitemaps_taxonomies', 10, 1 ),
			array( 'wp_sitemaps_add_provider', $public, 'wp_author_sitemaps', 100, 2 ),
		);

		$this->assertSame( $expected_actions, $actions );
		$this->assertSame( $expected_filters, $filters );
		$this->assertCount( 64, array_merge( $actions, $filters ) );
	}

	public function test_define_admin_hooks_skips_comment_related_hooks_when_no_post_type_supports_comments() {
		WP_Mock::userFunction( 'esc_attr' )->with( 'comments' )->andReturn( 'comments' );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_post_types' )->once()->with( array(), 'names' )->andReturn( array( 'post' ) );
		WP_Mock::userFunction( 'post_type_supports' )->with( 'post', 'comments' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_set' )->once();
		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )->with( false, array() )->reply( false );

		WP_Mock::expectFilterAdded( 'enable_update_services_configuration', '__return_false' );
		WP_Mock::expectFilterAdded( 'enable_post_by_email_configuration', '__return_false' );

		$disable_blog = $this->make_disable_blog();

		$this->invoke_private( $disable_blog, 'define_admin_hooks' );

		$loader  = $this->get_property( $disable_blog, 'loader' );
		$actions = $this->reduce_hooks( $this->get_loader_hooks( $loader, 'actions' ) );
		$filters = $this->reduce_hooks( $this->get_loader_hooks( $loader, 'filters' ) );

		$this->assertCount( 22, $actions );
		$this->assertCount( 19, $filters );

		$this->assertNotContains( 'comments_open', array_column( $actions, 0 ) );
		$this->assertNotContains( 'comments_array', array_column( $filters, 0 ) );

		// Comments on posts are hidden even when no other post type supports comments.
		$this->assertContains( 'pre_get_comments', array_column( $actions, 0 ) );
		$this->assertContains( 'comments_clauses', array_column( $filters, 0 ) );
		$this->assertContains( 'wp_count_comments', array_column( $filters, 0 ) );
	}

	public function test_plugin_integrations_disables_comments_filter_when_disable_comments_plugin_active() {
		WP_Mock::userFunction( 'is_plugin_active' )->with( 'disable-comments/disable-comments.php' )->andReturn( true );
		WP_Mock::userFunction( 'is_plugin_active' )->with( 'woocommerce/woocommerce.php' )->andReturn( false );

		WP_Mock::expectFilterAdded( 'dwpb_post_types_supporting_comments', '__return_false' );

		$disable_blog = $this->make_disable_blog();

		$disable_blog->plugin_integrations();

		WP_Mock::assertHooksAdded();

		$loader = $this->get_property( $disable_blog, 'loader' );
		$this->assertSame( array(), $this->get_loader_hooks( $loader, 'filters' ) );
	}

	public function test_plugin_integrations_registers_woocommerce_comment_count_filter_when_active_and_comments_supported() {
		WP_Mock::userFunction( 'is_plugin_active' )->with( 'disable-comments/disable-comments.php' )->andReturn( false );
		WP_Mock::userFunction( 'is_plugin_active' )->with( 'woocommerce/woocommerce.php' )->andReturn( true );

		WP_Mock::userFunction( 'esc_attr' )->with( 'comments' )->andReturn( 'comments' );
		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( 'post-types-supporting-comments', 'post-types-by-feature' )
			->andReturn( array( 'page' ) );
		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )
			->with( array( 'page' ), array() )
			->reply( array( 'page' ) );

		$disable_blog = $this->make_disable_blog();

		$disable_blog->plugin_integrations();

		$loader  = $this->get_property( $disable_blog, 'loader' );
		$filters = $this->reduce_hooks( $this->get_loader_hooks( $loader, 'filters' ) );

		$this->assertSame(
			array(
				array( 'wp_count_comments', Disable_Blog_Integrations::class, 'filter_woocommerce_comment_count', 15, 2 ),
			),
			$filters
		);
	}

	public function test_plugin_integrations_does_nothing_when_neither_integration_active() {
		WP_Mock::userFunction( 'is_plugin_active' )->with( 'disable-comments/disable-comments.php' )->andReturn( false );
		WP_Mock::userFunction( 'is_plugin_active' )->with( 'woocommerce/woocommerce.php' )->andReturn( false );

		$disable_blog = $this->make_disable_blog();

		$disable_blog->plugin_integrations();

		$loader = $this->get_property( $disable_blog, 'loader' );
		$this->assertSame( array(), $this->get_loader_hooks( $loader, 'filters' ) );
	}

	/**
	 * No isolation needed: this path returns before it reads DWPB_VERSION.
	 */
	public function test_upgrade_check_bails_when_not_admin() {
		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_option' )->never();
		WP_Mock::userFunction( 'update_option' )->never();

		$this->assertNull( $this->invoke_private_static( 'upgrade_check' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_upgrade_check_sets_version_option_on_fresh_install() {
		define( 'DWPB_VERSION', '0.5.6' );

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'get_option' )->once()->with( 'dwpb_version', false )->andReturn( false );
		WP_Mock::userFunction( 'delete_option' )->once()->with( 'rewrite_rules' );
		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'update_option' )->once()->with( 'dwpb_version', '0.5.6', false );

		$this->assertNull( $this->invoke_private_static( 'upgrade_check' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_upgrade_check_does_nothing_when_version_matches() {
		define( 'DWPB_VERSION', '0.5.6' );

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'get_option' )->once()->with( 'dwpb_version', false )->andReturn( '0.5.6' );
		WP_Mock::userFunction( 'delete_option' )->never();
		WP_Mock::userFunction( 'wp_cache_delete' )->never();
		WP_Mock::userFunction( 'update_option' )->never();

		$this->assertNull( $this->invoke_private_static( 'upgrade_check' ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_upgrade_check_records_previous_version_and_updates_when_upgrading() {
		define( 'DWPB_VERSION', '0.5.6' );

		WP_Mock::userFunction( 'is_admin' )->once()->andReturn( true );
		WP_Mock::userFunction( 'get_option' )->once()->with( 'dwpb_version', false )->andReturn( '0.5.4' );

		WP_Mock::userFunction( 'update_option' )->once()->with( 'dwpb_previous_version', '0.5.4', false );
		WP_Mock::userFunction( 'delete_option' )->once()->with( 'rewrite_rules' );
		$this->expect_comment_caches_flushed();
		WP_Mock::userFunction( 'update_option' )->once()->with( 'dwpb_version', '0.5.6', false );

		$this->assertNull( $this->invoke_private_static( 'upgrade_check' ) );
	}

	public function test_getters_return_constructor_assigned_properties() {
		$loader       = new Disable_Blog_Loader();
		$disable_blog = $this->make_disable_blog( 'disable-blog', '9.9.9', $loader );

		$this->assertSame( 'disable-blog', $disable_blog->get_plugin_name() );
		$this->assertSame( '9.9.9', $disable_blog->get_version() );
		$this->assertSame( $loader, $disable_blog->get_loader() );
	}

	public function test_set_locale_registers_i18n_load_plugin_textdomain_on_plugins_loaded() {
		$disable_blog = $this->make_disable_blog();

		$this->invoke_private( $disable_blog, 'set_locale' );

		$loader  = $this->get_property( $disable_blog, 'loader' );
		$actions = $this->reduce_hooks( $this->get_loader_hooks( $loader, 'actions' ) );

		$this->assertSame(
			array(
				array( 'plugins_loaded', Disable_Blog_I18n::class, 'load_plugin_textdomain', 10, 1 ),
			),
			$actions
		);
	}

	public function test_run_delegates_to_the_loader() {
		$disable_blog = $this->make_disable_blog();
		$loader       = $this->get_property( $disable_blog, 'loader' );

		// A real object, because WP_Mock::expectActionAdded() needs a genuine callable.
		$component = new class() {
			public function noop() {}
		};
		$loader->add_action( 'init', $component, 'noop' );

		WP_Mock::expectActionAdded( 'init', array( $component, 'noop' ), 10, 1 );

		$disable_blog->run();

		WP_Mock::assertHooksAdded();
	}
}
