<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';

// Only disable-blog.php defines this, and the suite never loads it.
if ( ! defined( 'DWPB_URL' ) ) {
	define( 'DWPB_URL', 'https://example.test/wp-content/plugins/disable-blog/' );
}

/**
 * @covers Disable_Blog_Admin::remove_menu_pages
 * @covers Disable_Blog_Admin::remove_dashboard_widgets
 * @covers Disable_Blog_Admin::remove_widgets
 * @covers Disable_Blog_Admin::filter_widget_removal
 * @covers Disable_Blog_Admin::remove_admin_bar_links
 * @covers Disable_Blog_Admin::remove_writing_options
 * @covers Disable_Blog_Admin::admin_body_class
 * @covers Disable_Blog_Admin::has_front_page
 * @covers Disable_Blog_Admin::disable_press_this
 * @covers Disable_Blog_Admin::enqueue_styles
 * @covers Disable_Blog_Admin::enqueue_scripts
 * @covers Disable_Blog_Admin::customizer_styles
 * @covers Disable_Blog_Admin::customizer_scripts
 * @covers Disable_Blog_Admin::plugin_links
 */
class AdminHooksTest extends TestCase {

	/**
	 * @var mixed
	 */
	private $original_wp_admin_bar;

	/**
	 * @var mixed
	 */
	private $original_pagenow;

	protected function set_up() {
		parent::set_up();

		global $wp_admin_bar, $pagenow;
		$this->original_wp_admin_bar = $wp_admin_bar ?? null;
		$this->original_pagenow      = $pagenow ?? null;
		$wp_admin_bar                = null;
		$pagenow                     = null;
	}

	protected function tear_down() {
		global $wp_admin_bar, $pagenow;
		$wp_admin_bar = $this->original_wp_admin_bar;
		$pagenow      = $this->original_pagenow;

		parent::tear_down();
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

	/**
	 * A cached array of any kind counts as a hit, so the filter's reply becomes the
	 * result.
	 */
	private function stub_feature_cache_hit( $feature, $return_value ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		WP_Mock::userFunction( 'wp_cache_get' )
			->with( "post-types-supporting-{$feature}", 'post-types-by-feature' )
			->andReturn( array() );
		WP_Mock::onFilter( "dwpb_post_types_supporting_{$feature}" )
			->with( array(), array() )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $post_types_with_feature, $args ) use ( $return_value ) {
						// WP_Mock also matches '' here.
						$this->assertFalse( $post_types_with_feature );
						$this->assertSame( array(), $args );
						return $return_value;
					}
				)
			);
	}

	private function stub_remove_writing_options( $return_value ) {
		WP_Mock::onFilter( 'dwpb_remove_options_writing' )->with( false )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $default ) use ( $return_value ) {
					// WP_Mock also matches '' here.
					$this->assertFalse( $default );
					return $return_value;
				}
			)
		);
	}

	/**
	 * WP_Mock also matches a one-item array with its bare item, so the real
	 * argument is checked.
	 */
	private function stub_menu_pages_to_remove( array $expected_pages, array $return_value ) {
		WP_Mock::onFilter( 'dwpb_menu_pages_to_remove' )->with( $expected_pages )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $pages ) use ( $expected_pages, $return_value ) {
					$this->assertSame( $expected_pages, $pages );
					return $return_value;
				}
			)
		);
	}

	/**
	 * WP_Mock compares filter arguments as strings, so the real argument is checked
	 * too.
	 */
	private function stub_strict_filter( $hook, $expected_arg, $return_value ) {
		WP_Mock::onFilter( $hook )->with( $expected_arg )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $actual_arg ) use ( $expected_arg, $return_value ) {
					$this->assertSame( $expected_arg, $actual_arg );
					return $return_value;
				}
			)
		);
	}

	/**
	 * WP_Mock compares filter arguments as strings, so the real argument is checked
	 * too.
	 */
	private function stub_unregister_widget_filter( $widget, $return_value ) {
		WP_Mock::onFilter( 'dwpb_unregister_widgets' )->with( true, $widget )->reply(
			new WP_Mock\InvokedFilterValue(
				function ( $default, $actual_widget ) use ( $widget, $return_value ) {
					$this->assertTrue( $default );
					$this->assertSame( $widget, $actual_widget );
					return $return_value;
				}
			)
		);
	}

	public function test_remove_menu_pages_removes_only_edit_and_tools_by_default() {
		$this->stub_feature_cache_hit( 'comments', array( 'page' ) );
		$this->stub_remove_writing_options( false );

		$this->stub_menu_pages_to_remove( array( 'edit.php' ), array( 'edit.php' ) );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'edit.php' );

		$expected_subpages = array(
			'tools.php'           => array( 'tools.php' ),
			'options-general.php' => array(),
		);
		WP_Mock::onFilter( 'dwpb_menu_subpages_to_remove' )->with( $expected_subpages )->reply( $expected_subpages );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'tools.php', 'tools.php' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_menu_pages();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_menu_pages_also_removes_comments_pages_when_unsupported() {
		$this->stub_feature_cache_hit( 'comments', false );
		$this->stub_remove_writing_options( false );

		$expected_pages = array( 'edit.php', 'edit-comments.php' );
		WP_Mock::onFilter( 'dwpb_menu_pages_to_remove' )->with( $expected_pages )->reply( $expected_pages );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'edit.php' );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'edit-comments.php' );

		$expected_subpages = array(
			'tools.php'           => array( 'tools.php' ),
			'options-general.php' => array( 'options-discussion.php' ),
		);
		WP_Mock::onFilter( 'dwpb_menu_subpages_to_remove' )->with( $expected_subpages )->reply( $expected_subpages );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'tools.php', 'tools.php' );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'options-general.php', 'options-discussion.php' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_menu_pages();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_menu_pages_removes_writing_page_when_remove_writing_options_true() {
		$this->stub_feature_cache_hit( 'comments', array( 'page' ) );
		$this->stub_remove_writing_options( true );

		$this->stub_menu_pages_to_remove( array( 'edit.php' ), array( 'edit.php' ) );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'edit.php' );

		$expected_subpages = array(
			'tools.php'           => array( 'tools.php' ),
			'options-general.php' => array( 'options-writing.php' ),
		);
		WP_Mock::onFilter( 'dwpb_menu_subpages_to_remove' )->with( $expected_subpages )->reply( $expected_subpages );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'tools.php', 'tools.php' );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'options-general.php', 'options-writing.php' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_menu_pages();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_menu_pages_dwpb_menu_pages_to_remove_filter_can_add_a_page() {
		$this->stub_feature_cache_hit( 'comments', array( 'page' ) );
		$this->stub_remove_writing_options( false );

		$this->stub_menu_pages_to_remove( array( 'edit.php' ), array( 'edit.php', 'extra-page.php' ) );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'edit.php' );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'extra-page.php' );

		$expected_subpages = array(
			'tools.php'           => array( 'tools.php' ),
			'options-general.php' => array(),
		);
		WP_Mock::onFilter( 'dwpb_menu_subpages_to_remove' )->with( $expected_subpages )->reply( $expected_subpages );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'tools.php', 'tools.php' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_menu_pages();

		$this->addToAssertionCount( 1 );
	}

	/**
	 * A plain string instead of an array is the older form and still has to work.
	 */
	public function test_remove_menu_pages_dwpb_menu_subpages_to_remove_filter_supports_string_value() {
		$this->stub_feature_cache_hit( 'comments', array( 'page' ) );
		$this->stub_remove_writing_options( false );

		$this->stub_menu_pages_to_remove( array( 'edit.php' ), array( 'edit.php' ) );
		WP_Mock::userFunction( 'remove_menu_page' )->once()->with( 'edit.php' );

		$default_subpages = array(
			'tools.php'           => array( 'tools.php' ),
			'options-general.php' => array(),
		);
		$overridden_subpages = array( 'custom-page.php' => 'custom-subpage.php' );
		WP_Mock::onFilter( 'dwpb_menu_subpages_to_remove' )->with( $default_subpages )->reply( $overridden_subpages );
		WP_Mock::userFunction( 'remove_submenu_page' )->once()->with( 'custom-page.php', 'custom-subpage.php' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_menu_pages();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_dashboard_widgets_removes_both_widgets_by_default() {
		$this->stub_strict_filter( 'dwpb_disable_dashboard_quick_press', true, true );
		$this->stub_strict_filter( 'dwpb_disable_dashboard_activity', true, true );
		WP_Mock::userFunction( 'remove_meta_box' )->once()->with( 'dashboard_quick_press', 'dashboard', 'side' );
		WP_Mock::userFunction( 'remove_meta_box' )->once()->with( 'dashboard_activity', 'dashboard', 'normal' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_dashboard_widgets();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_dashboard_widgets_keeps_quick_press_when_its_filter_returns_false() {
		$this->stub_strict_filter( 'dwpb_disable_dashboard_quick_press', true, false );
		$this->stub_strict_filter( 'dwpb_disable_dashboard_activity', true, true );
		WP_Mock::userFunction( 'remove_meta_box' )->never()->with( 'dashboard_quick_press', 'dashboard', 'side' );
		WP_Mock::userFunction( 'remove_meta_box' )->once()->with( 'dashboard_activity', 'dashboard', 'normal' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_dashboard_widgets();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_dashboard_widgets_keeps_activity_when_its_filter_returns_false() {
		$this->stub_strict_filter( 'dwpb_disable_dashboard_quick_press', true, true );
		$this->stub_strict_filter( 'dwpb_disable_dashboard_activity', true, false );
		WP_Mock::userFunction( 'remove_meta_box' )->once()->with( 'dashboard_quick_press', 'dashboard', 'side' );
		WP_Mock::userFunction( 'remove_meta_box' )->never()->with( 'dashboard_activity', 'dashboard', 'normal' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_dashboard_widgets();

		$this->addToAssertionCount( 1 );
	}

	private function widget_class_names() {
		return array(
			'WP_Widget_Recent_Comments',
			'WP_Widget_Tag_Cloud',
			'WP_Widget_Categories',
			'WP_Widget_Archives',
			'WP_Widget_Calendar',
			'WP_Widget_Links',
			'WP_Widget_Recent_Posts',
			'WP_Widget_RSS',
		);
	}

	public function test_remove_widgets_unregisters_every_supported_widget_by_default() {
		foreach ( $this->widget_class_names() as $widget ) {
			$this->stub_unregister_widget_filter( $widget, true );
			WP_Mock::userFunction( 'unregister_widget' )->once()->with( $widget );
		}

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_widgets();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_widgets_dwpb_unregister_widgets_filter_can_keep_one_widget() {
		foreach ( $this->widget_class_names() as $widget ) {
			$unregister = 'WP_Widget_Categories' !== $widget;
			$this->stub_unregister_widget_filter( $widget, $unregister );
			if ( $unregister ) {
				WP_Mock::userFunction( 'unregister_widget' )->once()->with( $widget );
			} else {
				WP_Mock::userFunction( 'unregister_widget' )->never()->with( $widget );
			}
		}

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_widgets();

		$this->addToAssertionCount( 1 );
	}

	public function test_filter_widget_removal_hides_categories_widget_when_category_used_elsewhere() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', array( 'book' ) );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->filter_widget_removal( true, 'WP_Widget_Categories' ) );
	}

	public function test_filter_widget_removal_keeps_categories_widget_when_category_not_used_elsewhere() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->filter_widget_removal( true, 'WP_Widget_Categories' ) );
	}

	public function test_filter_widget_removal_hides_recent_comments_widget_when_another_post_type_supports_comments() {
		$this->stub_feature_cache_hit( 'comments', array( 'book' ) );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->filter_widget_removal( true, 'WP_Widget_Recent_Comments' ) );
	}

	public function test_filter_widget_removal_keeps_recent_comments_widget_when_no_other_post_type_supports_comments() {
		$this->stub_feature_cache_hit( 'comments', false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->filter_widget_removal( true, 'WP_Widget_Recent_Comments' ) );
	}

	public function test_filter_widget_removal_hides_tag_cloud_widget_when_post_tag_used_elsewhere() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', array( 'book' ) );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->filter_widget_removal( true, 'WP_Widget_Tag_Cloud' ) );
	}

	public function test_filter_widget_removal_keeps_tag_cloud_widget_when_post_tag_not_used_elsewhere() {
		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'post_tag', false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->filter_widget_removal( true, 'WP_Widget_Tag_Cloud' ) );
	}

	public function test_filter_widget_removal_passes_through_unrelated_widget_unchanged() {
		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->filter_widget_removal( true, 'WP_Widget_Links' ) );
		$this->assertFalse( $admin->filter_widget_removal( false, 'WP_Widget_Links' ) );
	}

	public function test_remove_admin_bar_links_removes_comments_menu_when_unsupported_elsewhere() {
		global $wp_admin_bar;
		$wp_admin_bar = Mockery::mock();
		$wp_admin_bar->shouldReceive( 'remove_menu' )->once()->with( 'comments' );
		$wp_admin_bar->shouldReceive( 'remove_node' )->once()->with( 'new-post' );

		$this->stub_feature_cache_hit( 'comments', false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_admin_bar_links();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_admin_bar_links_keeps_comments_menu_when_supported_elsewhere() {
		global $wp_admin_bar;
		$wp_admin_bar = Mockery::mock();
		$wp_admin_bar->shouldNotReceive( 'remove_menu' );
		$wp_admin_bar->shouldReceive( 'remove_node' )->once()->with( 'new-post' );

		$this->stub_feature_cache_hit( 'comments', array( 'book' ) );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->remove_admin_bar_links();

		$this->addToAssertionCount( 1 );
	}

	public function test_remove_writing_options_false_by_default() {
		$this->stub_remove_writing_options( false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->remove_writing_options() );
	}

	public function test_remove_writing_options_dwpb_remove_options_writing_filter_can_enable_it() {
		$this->stub_remove_writing_options( true );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->remove_writing_options() );
	}

	public function test_admin_body_class_appends_class_when_front_page_set() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'page' );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 5 );
		WP_Mock::userFunction( 'absint' )->with( 5 )->andReturn( 5 );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertSame( 'some-classes disabled-blog', $admin->admin_body_class( 'some-classes' ) );
	}

	public function test_admin_body_class_unchanged_when_no_front_page_set() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'posts' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertSame( 'some-classes', $admin->admin_body_class( 'some-classes' ) );
	}

	public function test_has_front_page_true_when_static_front_page_set() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'page' );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 5 );
		WP_Mock::userFunction( 'absint' )->with( 5 )->andReturn( 5 );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertTrue( $admin->has_front_page() );
	}

	/**
	 * page_on_front isn't stubbed, so reading it would fail the test.
	 */
	public function test_has_front_page_false_when_show_on_front_is_not_page() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'posts' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->has_front_page() );
	}

	public function test_has_front_page_false_when_page_on_front_is_zero() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'page' );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 0 );
		WP_Mock::userFunction( 'absint' )->with( 0 )->andReturn( 0 );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->assertFalse( $admin->has_front_page() );
	}

	public function test_disable_press_this_terminates_via_wp_die() {
		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$this->expectException( Exception::class );
		$this->expectExceptionMessage( '"Press This" functionality has been disabled.' );

		$admin->disable_press_this();
	}

	public function test_enqueue_styles_registers_expected_handle_and_version() {
		WP_Mock::userFunction( 'plugin_dir_url' )
			->once()
			->andReturn( 'https://example.test/wp-content/plugins/disable-blog/includes/' );
		WP_Mock::userFunction( 'wp_enqueue_style' )
			->once()
			->with(
				'disable-blog',
				'https://example.test/wp-content/plugins/disable-blog/includes/../assets/css/disable-blog-admin.css',
				array(),
				'0.5.6',
				'all'
			);

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->enqueue_styles();

		$this->addToAssertionCount( 1 );
	}

	public function test_enqueue_scripts_localizes_expected_vars() {
		global $pagenow;
		$pagenow = 'edit.php';

		WP_Mock::userFunction( 'wp_enqueue_script' )
			->once()
			->with( 'disable-blog', DWPB_URL . 'assets/js/disable-blog-admin.js', array(), '0.5.6', true );

		$this->stub_tax_lookup_plumbing();
		$this->stub_post_types_with_tax_result( 'category', array( 'book' ) );
		$this->stub_post_types_with_tax_result( 'post_tag', false );
		$this->stub_feature_cache_hit( 'comments', false );

		WP_Mock::userFunction( 'wp_localize_script' )
			->once()
			->with(
				'disable-blog',
				'dwpb',
				Mockery::on(
					function ( $js_vars ) {
						// with() compares arrays loosely, so a truthy string would pass for true.
						// The script needs the exact types.
						$this->assertSame(
							array(
								'page'                => 'edit',
								'categoriesSupported' => true,
								'tagsSupported'       => false,
								'commentsSupported'   => false,
							),
							$js_vars
						);
						return true;
					}
				)
			);

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->enqueue_scripts();

		$this->addToAssertionCount( 1 );
	}

	public function test_customizer_styles_outputs_style_block_when_front_page_set() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'page' );
		WP_Mock::userFunction( 'get_option' )->with( 'page_on_front' )->andReturn( 5 );
		WP_Mock::userFunction( 'absint' )->with( 5 )->andReturn( 5 );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		ob_start();
		$admin->customizer_styles();
		$output = ob_get_clean();

		$this->assertStringContainsString( '#customize-control-show_on_front', $output );
	}

	public function test_customizer_styles_outputs_nothing_when_no_front_page_set() {
		WP_Mock::userFunction( 'get_option' )->with( 'show_on_front' )->andReturn( 'posts' );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		ob_start();
		$admin->customizer_styles();
		$output = ob_get_clean();

		$this->assertSame( '', $output );
	}

	public function test_customizer_scripts_enqueues_and_localizes_expected_vars() {
		WP_Mock::userFunction( 'wp_enqueue_script' )
			->once()
			->with(
				'disable-blog-customizer-scripts',
				DWPB_URL . 'assets/js/disable-blog-customizer.js',
				array( 'jquery', 'customize-controls' ),
				'0.5.6',
				true
			);

		WP_Mock::userFunction( 'wp_localize_script' )
			->once()
			->with(
				'disable-blog-customizer-scripts',
				'dwpbCustomizer',
				array(
					'homepageSettingsText' => "You can choose what's displayed on the homepage of your site. To set a static homepage, create or select the page below.",
				)
			);

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );
		$admin->customizer_scripts();

		$this->addToAssertionCount( 1 );
	}

	public function test_plugin_links_returns_unchanged_links_when_user_cannot_install_plugins() {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'install_plugins' )->andReturn( false );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$links = array( 'deactivate' => '<a>Deactivate</a>' );
		$this->assertSame( $links, $admin->plugin_links( $links, 'disable-blog/disable-blog.php' ) );
	}

	public function test_plugin_links_adds_meta_links_for_this_plugins_file() {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'install_plugins' )->andReturn( true );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$links  = array( 'deactivate' => '<a>Deactivate</a>' );
		$result = $admin->plugin_links( $links, 'disable-blog/disable-blog.php' );

		$this->assertArrayHasKey( 'deactivate', $result );
		$this->assertArrayHasKey( 'support', $result );
		$this->assertArrayHasKey( 'review', $result );
		$this->assertArrayHasKey( 'donate', $result );
		$this->assertArrayHasKey( 'github', $result );
		$this->assertCount( 5, $result );
	}

	public function test_plugin_links_returns_unchanged_links_for_a_different_plugin_file() {
		WP_Mock::userFunction( 'current_user_can' )->once()->with( 'install_plugins' )->andReturn( true );

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$links = array( 'deactivate' => '<a>Deactivate</a>' );
		$this->assertSame( $links, $admin->plugin_links( $links, 'some-other-plugin/some-other-plugin.php' ) );
	}
}
