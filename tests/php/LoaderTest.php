<?php
/**
 * @package DisableBlog
 */

/**
 * Stands in for the WP_Hook objects in $wp_filter, with only what
 * remove_filter() uses.
 */
class LoaderTestFakeWpHook {

	/**
	 * @var array
	 */
	public $callbacks = array();

	/**
	 * @var array
	 */
	public $remove_filter_calls = array();

	/**
	 * @var bool
	 */
	private $remove_filter_return;

	public function __construct( $remove_filter_return = true ) {
		$this->remove_filter_return = $remove_filter_return;
	}

	public function remove_filter( $tag, $function_to_remove, $priority ) {
		$this->remove_filter_calls[] = array( $tag, $function_to_remove, $priority );

		return $this->remove_filter_return;
	}
}

class LoaderTestFakeComponent {

	public function my_method() {}
}

/**
 * @covers Disable_Blog_Loader
 */
class LoaderTest extends TestCase {

	/**
	 * @var Disable_Blog_Loader
	 */
	private $loader;

	/**
	 * @var mixed
	 */
	private $original_wp_filter;

	protected function set_up() {
		parent::set_up();

		$this->loader = new Disable_Blog_Loader();

		global $wp_filter;
		$this->original_wp_filter = $wp_filter ?? null;
	}

	protected function tear_down() {
		global $wp_filter;
		$wp_filter = $this->original_wp_filter;

		parent::tear_down();
	}

	private function get_loader_property( $name ) {
		$property = new ReflectionProperty( Disable_Blog_Loader::class, $name );
		$this->make_accessible( $property );

		return $property->getValue( $this->loader );
	}

	private function includes_dir() {
		return dirname( __DIR__, 2 ) . '/includes';
	}

	/**
	 * Isolated, because other test files load this class too and PHPUnit loads
	 * every test file up front.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_autoloader_includes_file_for_a_class_it_should_load() {
		$includes_dir = $this->includes_dir();

		WP_Mock::userFunction( 'plugin_dir_path' )
			->once()
			->with( $includes_dir )
			->andReturn( dirname( $includes_dir ) . '/' );

		$this->assertFalse( class_exists( 'Disable_Blog_Functions', false ) );

		$this->loader->autoloader( 'Disable_Blog_Functions' );

		$this->assertTrue( class_exists( 'Disable_Blog_Functions', false ) );
	}

	public function test_autoloader_ignores_a_class_with_no_matching_file() {
		$includes_dir = $this->includes_dir();

		WP_Mock::userFunction( 'plugin_dir_path' )
			->once()
			->with( $includes_dir )
			->andReturn( dirname( $includes_dir ) . '/' );

		$this->loader->autoloader( 'Totally_Unrelated_Non_Plugin_Class' );

		$this->assertFalse( class_exists( 'Totally_Unrelated_Non_Plugin_Class', false ) );
	}

	public function test_add_action_buffers_the_tuple_with_default_priority_and_args() {
		$component = new stdClass();

		$this->loader->add_action( 'init', $component, 'my_callback' );

		$this->assertSame(
			array(
				array(
					'hook'          => 'init',
					'component'     => $component,
					'callback'      => 'my_callback',
					'priority'      => 10,
					'accepted_args' => 1,
				),
			),
			$this->get_loader_property( 'actions' )
		);
	}

	public function test_add_filter_buffers_the_tuple_with_default_priority_and_args() {
		$component = new stdClass();

		$this->loader->add_filter( 'the_content', $component, 'my_filter' );

		$this->assertSame(
			array(
				array(
					'hook'          => 'the_content',
					'component'     => $component,
					'callback'      => 'my_filter',
					'priority'      => 10,
					'accepted_args' => 1,
				),
			),
			$this->get_loader_property( 'filters' )
		);
	}

	public function test_add_filter_buffers_the_tuple_with_explicit_priority_and_args() {
		$component = new stdClass();

		$this->loader->add_filter( 'the_content', $component, 'my_filter', 20, 3 );

		$this->assertSame(
			array(
				array(
					'hook'          => 'the_content',
					'component'     => $component,
					'callback'      => 'my_filter',
					'priority'      => 20,
					'accepted_args' => 3,
				),
			),
			$this->get_loader_property( 'filters' )
		);
	}

	public function test_add_action_and_add_filter_append_independently_without_disturbing_each_other() {
		$component = new stdClass();

		$this->loader->add_filter( 'the_content', $component, 'filter_one' );
		$this->loader->add_action( 'init', $component, 'action_one' );
		$this->loader->add_filter( 'the_title', $component, 'filter_two', 5, 2 );

		$this->assertCount( 2, $this->get_loader_property( 'filters' ) );
		$this->assertCount( 1, $this->get_loader_property( 'actions' ) );
	}

	public function test_run_flushes_buffered_hooks_through_wordpress() {
		// Real objects, because WP_Mock's expectFilterAdded() and expectActionAdded()
		// need genuine callables.
		$filter_component = new class() {
			public function filter_cb() {}
		};
		$action_component = new class() {
			public function action_cb() {}
		};

		$this->loader->add_filter( 'the_content', $filter_component, 'filter_cb', 20, 2 );
		$this->loader->add_action( 'init', $action_component, 'action_cb' );

		WP_Mock::expectFilterAdded( 'the_content', array( $filter_component, 'filter_cb' ), 20, 2 );
		WP_Mock::expectActionAdded( 'init', array( $action_component, 'action_cb' ), 10, 1 );

		$this->loader->run();

		WP_Mock::assertHooksAdded();
	}

	public function test_remove_filter_removes_matching_callback_at_matching_priority() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		$result = $this->loader->remove_filter( 'some_tag', LoaderTestFakeComponent::class, 'my_method', 10 );

		$this->assertTrue( $result );
		$this->assertSame(
			array( array( 'some_tag', array( $component, 'my_method' ), 10 ) ),
			$hook->remove_filter_calls
		);
	}

	public function test_remove_filter_defaults_to_priority_ten() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		// Without a priority, 10 is assumed.
		$result = $this->loader->remove_filter( 'some_tag', LoaderTestFakeComponent::class, 'my_method' );

		$this->assertTrue( $result );
		$this->assertCount( 1, $hook->remove_filter_calls );
	}

	public function test_remove_filter_returns_false_when_priority_does_not_match() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[20] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		$result = $this->loader->remove_filter( 'some_tag', LoaderTestFakeComponent::class, 'my_method', 10 );

		$this->assertFalse( $result );
		$this->assertSame( array(), $hook->remove_filter_calls );
	}

	public function test_remove_filter_returns_false_when_method_name_does_not_match() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'a_different_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		$result = $this->loader->remove_filter( 'some_tag', LoaderTestFakeComponent::class, 'my_method', 10 );

		$this->assertFalse( $result );
		$this->assertSame( array(), $hook->remove_filter_calls );
	}

	public function test_remove_filter_returns_false_when_component_is_not_instance_of_class_name() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		$result = $this->loader->remove_filter( 'some_tag', stdClass::class, 'my_method', 10 );

		$this->assertFalse( $result );
		$this->assertSame( array(), $hook->remove_filter_calls );
	}

	/**
	 * A priority given as a string must not match, because PHP stores array keys
	 * such as 10 as integers.
	 */
	public function test_remove_filter_requires_strict_priority_match_not_loose() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		// Hides the type from PHPStan, which would report the string.
		$carrier            = new stdClass();
		$carrier->priority  = '10';
		$carrier_vars       = get_object_vars( $carrier );

		$result = $this->loader->remove_filter( 'some_tag', LoaderTestFakeComponent::class, 'my_method', $carrier_vars['priority'] );

		$this->assertFalse( $result );
		$this->assertSame( array(), $hook->remove_filter_calls );
	}

	public function test_remove_action_defaults_to_priority_ten() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		// Without a priority, 10 is assumed.
		$result = $this->loader->remove_action( 'some_tag', LoaderTestFakeComponent::class, 'my_method' );

		$this->assertTrue( $result );
		$this->assertCount( 1, $hook->remove_filter_calls );
	}

	public function test_remove_action_delegates_to_remove_filter_with_the_same_arguments() {
		$component = new LoaderTestFakeComponent();
		$hook      = new LoaderTestFakeWpHook( true );
		$hook->callbacks[10] = array(
			array( 'function' => array( $component, 'my_method' ) ),
		);

		global $wp_filter;
		$wp_filter = array( 'some_tag' => $hook );

		$result = $this->loader->remove_action( 'some_tag', LoaderTestFakeComponent::class, 'my_method', 10 );

		$this->assertTrue( $result );
		$this->assertSame(
			array( array( 'some_tag', array( $component, 'my_method' ), 10 ) ),
			$hook->remove_filter_calls
		);
	}
}
