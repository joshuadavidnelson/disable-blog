<?php
/**
 * @package DisableBlog
 */

/**
 * @covers Disable_Blog_Admin::__construct
 * @covers Disable_Blog_Public::__construct
 */
class ConstructorInjectionTest extends TestCase {

	public function test_admin_constructor_uses_the_functions_instance_it_gets() {
		$functions = new class() extends Disable_Blog_Functions {
			/** @return string[] */
			public function author_archive_post_types() {
				return array( 'book' );
			}
		};
		$admin     = new Disable_Blog_Admin( 'disable-blog', '0.5.7', $functions );

		WP_Mock::onFilter( 'dwpb_admin_user_post_types' )
			->with( array( 'page', 'book' ) )
			->reply( array( 'page', 'book' ) );

		$method = $this->accessible( new ReflectionMethod( $admin, 'user_column_post_types' ) );

		$this->assertSame( array( 'page', 'book' ), $method->invoke( $admin ) );
	}

	/**
	 * Without the instance passed in, no post type has author archives and the
	 * sitemap is disabled.
	 */
	public function test_public_constructor_uses_the_functions_instance_it_gets() {
		$functions = new class() extends Disable_Blog_Functions {
			public function disable_author_archives() {
				return false;
			}
			/** @return string[] */
			public function author_archive_post_types() {
				return array( 'book' );
			}
		};
		$public    = new Disable_Blog_Public( 'disable-blog', '0.5.7', $functions );
		$provider  = new stdClass();

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( false )->reply( false );

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function test_admin_constructor_builds_its_own_functions_instance_by_default() {
		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$property = $this->accessible( new ReflectionProperty( $admin, 'functions' ) );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $admin ) );
	}

	public function test_public_constructor_builds_its_own_functions_instance_by_default() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$property = $this->accessible( new ReflectionProperty( $public, 'functions' ) );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $public ) );
	}
}
