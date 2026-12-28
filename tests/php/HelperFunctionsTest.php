<?php
/**
 * @package DisableBlog
 */

/**
 * @covers ::dwpb_post_types_with_feature
 * @covers ::dwpb_post_types_with_tax
 */
class HelperFunctionsTest extends TestCase {

	public function test_post_types_with_feature_falsy_feature_returns_false() {
		$this->assertFalse( dwpb_post_types_with_feature( '' ) );
		$this->assertFalse( dwpb_post_types_with_feature( 0 ) );
		$this->assertFalse( dwpb_post_types_with_feature( false ) );
		$this->assertFalse( dwpb_post_types_with_feature( null ) );
	}

	public function test_post_types_with_feature_non_string_feature_returns_false() {
		$this->assertFalse( dwpb_post_types_with_feature( array( 'comments' ) ) );
		$this->assertFalse( dwpb_post_types_with_feature( 42 ) );
	}

	public function test_post_types_with_feature_cache_miss_queries_and_populates_cache() {
		$feature = 'comments';
		$args    = array( 'public' => true );

		WP_Mock::userFunction( 'esc_attr' )
			->once()
			->with( $feature )
			->andReturn( $feature );

		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( 'post-types-supporting-comments', 'post-types-by-feature' )
			->andReturn( false );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $args, 'names' )
			->andReturn( array( 'post', 'page', 'attachment' ) );

		WP_Mock::userFunction( 'post_type_supports' )->with( 'post', $feature )->andReturn( true );
		WP_Mock::userFunction( 'post_type_supports' )->with( 'page', $feature )->andReturn( true );
		WP_Mock::userFunction( 'post_type_supports' )->with( 'attachment', $feature )->andReturn( false );

		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( 'post-types-supporting-comments', array( 'page' ), 'post-types-by-feature' );

		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )
			->with( array( 'page' ), $args )
			->reply( array( 'page' ) );

		$result = dwpb_post_types_with_feature( $feature, $args );

		$this->assertSame( array( 'page' ), $result );
	}

	public function test_post_types_with_feature_is_not_cached_before_all_post_types_are_registered() {
		$this->wp_loaded = false;

		WP_Mock::userFunction( 'esc_attr' )->with( 'comments' )->andReturn( 'comments' );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_post_types' )->once()->with( array(), 'names' )->andReturn( array( 'page' ) );
		WP_Mock::userFunction( 'post_type_supports' )->with( 'page', 'comments' )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_set' )->never();
		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )->with( array( 'page' ), array() )->reply( array( 'page' ) );

		$this->assertSame( array( 'page' ), dwpb_post_types_with_feature( 'comments' ) );
	}

	public function test_post_types_with_feature_cache_hit_returns_cached_value_without_querying() {
		$feature = 'comments';
		$cached  = array( 'page', 'book' );

		WP_Mock::userFunction( 'esc_attr' )
			->once()
			->with( $feature )
			->andReturn( $feature );

		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( 'post-types-supporting-comments', 'post-types-by-feature' )
			->andReturn( $cached );

		WP_Mock::userFunction( 'get_post_types' )->never();
		WP_Mock::userFunction( 'post_type_supports' )->never();
		WP_Mock::userFunction( 'wp_cache_set' )->never();

		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )->with( $cached, array() )->reply( $cached );

		$result = dwpb_post_types_with_feature( $feature );

		$this->assertSame( $cached, $result );
	}

	public function test_post_types_with_feature_no_matches_normalises_to_false() {
		$feature = 'comments';

		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );

		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( 'post-types-supporting-comments', 'post-types-by-feature' )
			->andReturn( false );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( array(), 'names' )
			->andReturn( array( 'post' ) );

		WP_Mock::userFunction( 'post_type_supports' )->with( 'post', $feature )->andReturn( true );

		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			// Compared strictly, because Mockery's default matching treats an empty array
			// as false.
			->with( 'post-types-supporting-comments', Mockery::isSame( false ), 'post-types-by-feature' );

		// Returned as received, because onFilter()->with( false ) also matches an empty
		// array.
		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )
			->with( false, array() )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $post_types ) {
						return $post_types;
					}
				)
			);

		$result = dwpb_post_types_with_feature( $feature );

		$this->assertFalse( $result );
	}

	public function test_post_types_with_feature_filter_overrides_result() {
		$feature  = 'comments';
		$args     = array();
		$override = array( 'custom_cpt' );

		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_post_types' )->once()->with( $args, 'names' )->andReturn( array( 'page' ) );
		WP_Mock::userFunction( 'post_type_supports' )->with( 'page', $feature )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_set' )->once();

		WP_Mock::onFilter( "dwpb_post_types_supporting_{$feature}" )
			->with( array( 'page' ), $args )
			->reply( $override );

		$result = dwpb_post_types_with_feature( $feature, $args );

		$this->assertSame( $override, $result );
	}

	public function test_post_types_with_tax_falsy_taxonomy_returns_false() {
		$this->assertFalse( dwpb_post_types_with_tax( '' ) );
		$this->assertFalse( dwpb_post_types_with_tax( 0 ) );
		$this->assertFalse( dwpb_post_types_with_tax( null ) );
		$this->assertFalse( dwpb_post_types_with_tax( false ) );
	}

	public function test_post_types_with_tax_non_string_non_object_taxonomy_returns_false() {
		$this->assertFalse( dwpb_post_types_with_tax( array( 'category' ) ) );
		$this->assertFalse( dwpb_post_types_with_tax( 42 ) );
	}

	public function test_post_types_with_tax_taxonomy_object_uses_name_property() {
		$taxonomy = (object) array( 'name' => 'category' );


		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( array(), 'names' )
			->andReturn( array( 'post', 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array( 'category', 'post_tag' ) );

		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, 'category', array( 'post', 'page' ), array(), 'names' )
			->reply( null );

		$result = dwpb_post_types_with_tax( $taxonomy );

		$this->assertSame( array( 'page' ), $result );
	}

	public function test_post_types_with_tax_matching_post_types_returned_excluding_post() {
		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( array(), 'names' )
			->andReturn( array( 'post', 'page', 'book' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )->with( 'page', 'names' )->andReturn( array( 'category' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->with( 'book', 'names' )->andReturn( array( 'genre' ) );

		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, 'category', array( 'post', 'page', 'book' ), array(), 'names' )
			->reply( null );

		$result = dwpb_post_types_with_tax( 'category' );

		$this->assertSame( array( 'page' ), $result );
	}

	/**
	 * Only null means no override.
	 */
	public function test_post_types_with_tax_filter_returning_false_is_honoured() {
		WP_Mock::userFunction( 'get_post_types' )->once()->with( array(), 'names' )->andReturn( array( 'page' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->once()->with( 'page', 'names' )->andReturn( array( 'category' ) );
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, 'category', array( 'page' ), array(), 'names' )
			->reply( false );

		$this->assertFalse( dwpb_post_types_with_tax( 'category' ) );
	}

	/**
	 * Some callers run before every custom post type is registered.
	 */
	public function test_post_types_with_tax_finds_a_post_type_registered_between_two_calls() {
		WP_Mock::userFunction( 'get_post_types' )
			->twice()
			->with( array(), 'names' )
			->andReturn( array( 'post' ), array( 'post', 'book' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->once()->with( 'book', 'names' )->andReturn( array( 'category' ) );
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )->with( null, 'category', array( 'post' ), array(), 'names' )->reply( null );
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )->with( null, 'category', array( 'post', 'book' ), array(), 'names' )->reply( null );

		$this->assertFalse( dwpb_post_types_with_tax( 'category' ) );
		$this->assertSame( array( 'book' ), dwpb_post_types_with_tax( 'category' ) );
	}

	public function test_post_types_with_tax_no_matches_returns_false() {
		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( array(), 'names' )
			->andReturn( array( 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array( 'post_tag' ) );

		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, 'category', array( 'page' ), array(), 'names' )
			->reply( null );

		$result = dwpb_post_types_with_tax( 'category' );

		$this->assertFalse( $result );
	}

	public function test_post_types_with_tax_filter_overrides_result_when_non_null() {
		$args     = array();
		$output   = 'names';
		$override = array( 'custom_cpt' );


		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $args, $output )
			->andReturn( array( 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array() );

		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, 'category', array( 'page' ), $args, $output )
			->reply( $override );

		$result = dwpb_post_types_with_tax( 'category', $args, $output );

		$this->assertSame( $override, $result );
	}

}
