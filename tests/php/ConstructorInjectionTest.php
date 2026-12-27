<?php
/**
 * Tests for the Disable_Blog_Functions instance that Disable_Blog_Admin and
 * Disable_Blog_Public build for themselves.
 *
 * @package DisableBlog
 */

// Not required by tests/php/bootstrap.php on purpose (see LoaderTest's autoloader test,
// which needs Disable_Blog_Functions specifically to remain undefined until its own
// isolated process); load them here instead. require_once is safe regardless of which
// test file happens to load first.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/../../includes/class-disable-blog-admin.php';
require_once __DIR__ . '/../../includes/class-disable-blog-public.php';

/**
 * @covers Disable_Blog_Admin::__construct
 * @covers Disable_Blog_Public::__construct
 */
class ConstructorInjectionTest extends TestCase {

	/**
	 * The constructor must set up a real Disable_Blog_Functions instance.
	 */
	public function test_admin_constructor_builds_a_real_functions_instance() {
		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$property = new ReflectionProperty( $admin, 'functions' );
		$property->setAccessible( true );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $admin ) );
	}

	/**
	 * The constructor must set up a real Disable_Blog_Functions instance.
	 */
	public function test_public_constructor_builds_a_real_functions_instance() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$property = new ReflectionProperty( $public, 'functions' );
		$property->setAccessible( true );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $public ) );
	}
}
