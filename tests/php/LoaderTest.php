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
		$property->setAccessible( true );

		return $property->getValue( $this->loader );
	}

	private function includes_dir() {
		return dirname( __DIR__, 2 ) . '/includes';
	}

	/**
	 * Isolated, because DisableBlogTest.php loads the Disable_Blog class too and
	 * PHPUnit loads every test file up front.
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

		$this->assertFalse( class_exists( 'Disable_Blog', false ) );

		$this->loader->autoloader( 'Disable_Blog' );

		$this->assertTrue( class_exists( 'Disable_Blog', false ) );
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

	private function register_callback( $priority, $method = 'my_method' ) {
		global $wp_filter;

		$hook                        = new LoaderTestFakeWpHook();
		$hook->callbacks[ $priority ] = array(
			array( 'function' => array( new LoaderTestFakeComponent(), $method ) ),
		);
		$wp_filter                   = array( 'some_tag' => $hook );

		return $hook;
	}

	public function data_matching_callbacks() {
		return array(
			'remove_filter'                   => array( 'remove_filter', 20, array( 20 ) ),
			'remove_filter, default priority' => array( 'remove_filter', 10, array() ),
			'remove_action'                   => array( 'remove_action', 20, array( 20 ) ),
			'remove_action, default priority' => array( 'remove_action', 10, array() ),
		);
	}

	/**
	 * @dataProvider data_matching_callbacks
	 */
	public function test_remove_filter_and_action_remove_a_matching_callback( $remove, $priority, array $priority_argument ) {
		$hook = $this->register_callback( $priority );

		$this->assertTrue( $this->loader->$remove( 'some_tag', LoaderTestFakeComponent::class, 'my_method', ...$priority_argument ) );
		$this->assertSame(
			array( array( 'some_tag', $hook->callbacks[ $priority ][0]['function'], $priority ) ),
			$hook->remove_filter_calls
		);
	}

	public function data_callbacks_that_do_not_match() {
		return array(
			'another priority' => array( 20, 'my_method', LoaderTestFakeComponent::class ),
			'another method'   => array( 10, 'a_different_method', LoaderTestFakeComponent::class ),
			'another class'    => array( 10, 'my_method', stdClass::class ),
		);
	}

	/**
	 * @dataProvider data_callbacks_that_do_not_match
	 */
	public function test_remove_filter_leaves_other_callbacks_alone( $priority, $method, $class_name ) {
		$hook = $this->register_callback( $priority, $method );

		$this->assertFalse( $this->loader->remove_filter( 'some_tag', $class_name, 'my_method', 10 ) );
		$this->assertSame( array(), $hook->remove_filter_calls );
	}
}
