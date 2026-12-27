<?php
/**
 * @package DisableBlog
 */

/**
 * @covers Disable_Blog_Admin::__construct
 * @covers Disable_Blog_Public::__construct
 */
class ConstructorInjectionTest extends TestCase {

	public function test_admin_constructor_builds_a_real_functions_instance() {
		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$property = new ReflectionProperty( $admin, 'functions' );
		$property->setAccessible( true );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $admin ) );
	}

	public function test_public_constructor_builds_a_real_functions_instance() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$property = new ReflectionProperty( $public, 'functions' );
		$property->setAccessible( true );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $public ) );
	}
}
