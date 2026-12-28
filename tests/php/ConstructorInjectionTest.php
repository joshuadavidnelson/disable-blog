<?php
/**
 * @package DisableBlog
 */

// Not in bootstrap.php, so that LoaderTest can show that the autoloader loads
// it.
require_once __DIR__ . '/../../includes/class-disable-blog-functions.php';
require_once __DIR__ . '/../../includes/class-disable-blog-admin.php';
require_once __DIR__ . '/../../includes/class-disable-blog-public.php';

/**
 * @covers Disable_Blog_Admin::__construct
 * @covers Disable_Blog_Public::__construct
 */
class ConstructorInjectionTest extends TestCase {

	public function test_admin_constructor_uses_the_injected_functions_instance() {
		$double = new class() extends Disable_Blog_Functions {
			/** @return string[] */
			public function author_archive_post_types() {
				return array( 'injected_cpt' );
			}
		};

		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6', $double );

		WP_Mock::onFilter( 'dwpb_admin_user_post_types' )
			->with( array( 'page', 'injected_cpt' ) )
			->reply( array( 'page', 'injected_cpt' ) );

		$reflection = new ReflectionMethod( $admin, 'user_column_post_types' );
		$this->make_accessible( $reflection );

		$this->assertSame( array( 'page', 'injected_cpt' ), $reflection->invoke( $admin ) );
	}

	public function test_admin_constructor_defaults_to_a_real_functions_instance_when_omitted() {
		$admin = new Disable_Blog_Admin( 'disable-blog', '0.5.6' );

		$property = new ReflectionProperty( $admin, 'functions' );
		$this->make_accessible( $property );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $admin ) );
	}

	/**
	 * A real instance reports no post types here, which disables the sitemap, so
	 * only the injected one can return the provider.
	 */
	public function test_public_constructor_uses_the_injected_functions_instance() {
		$double = new class() extends Disable_Blog_Functions {
			public function disable_author_archives() {
				return false;
			}
			/** @return string[] */
			public function author_archive_post_types() {
				return array( 'book' );
			}
		};

		$public   = new Disable_Blog_Public( 'disable-blog', '0.5.6', $double );
		$provider = new stdClass();

		WP_Mock::onFilter( 'dwpb_disable_user_sitemap' )->with( false )->reply( false );

		$this->assertSame( $provider, $public->wp_author_sitemaps( $provider, 'users' ) );
	}

	public function test_public_constructor_defaults_to_a_real_functions_instance_when_omitted() {
		$public = new Disable_Blog_Public( 'disable-blog', '0.5.6' );

		$property = new ReflectionProperty( $public, 'functions' );
		$this->make_accessible( $property );

		$this->assertInstanceOf( Disable_Blog_Functions::class, $property->getValue( $public ) );
	}
}
