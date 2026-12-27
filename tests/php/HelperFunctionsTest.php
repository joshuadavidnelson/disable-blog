<?php
/**
 * @package DisableBlog
 */

/**
 * @covers ::dwpb_post_types_with_feature
 * @covers ::dwpb_post_types_with_tax
 */
class HelperFunctionsTest extends TestCase {

	private function stub_tax_cache_key_helpers( $taxonomy, $args = array() ) {
		WP_Mock::userFunction( 'esc_attr' )->with( $taxonomy )->andReturn( $taxonomy );
		WP_Mock::userFunction( 'maybe_serialize' )->with( $args )->andReturn( serialize( $args ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	/**
	 * with() compares loosely, so false and an empty array would match each other.
	 */
	private function strict_false() {
		return Mockery::on(
			static function ( $value ) {
				return false === $value;
			}
		);
	}

	/**
	 * with() compares loosely, so false and an empty array would match each other.
	 */
	private function strict_empty_array() {
		return Mockery::on(
			static function ( $value ) {
				return array() === $value;
			}
		);
	}

	private function tax_cache_key( $taxonomy, $args = array(), $output = 'names' ) {
		return 'post-types-with-tax-' . md5( $taxonomy ) . '-' . md5( $output ) . '-' . md5( serialize( $args ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
	}

	/**
	 * WP_Mock can't tell false, '', null and an empty array apart, so the real
	 * arguments are checked too.
	 */
	private function stub_post_types_supporting_filter( $filter, $post_types_with_feature, $args, $reply ) {
		WP_Mock::onFilter( $filter )
			->with( $post_types_with_feature, $args )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $received_post_types_with_feature, $received_args ) use ( $filter, $post_types_with_feature, $args, $reply ) {
						$this->assertSame( $post_types_with_feature, $received_post_types_with_feature, "{$filter} must receive the exact post types value it documents." );
						$this->assertSame( $args, $received_args, "{$filter} must receive the exact \$args value it documents." );

						return $reply;
					}
				)
			);
	}

	/**
	 * WP_Mock can't tell false, '', null and an empty array apart, so the real
	 * arguments are checked too.
	 */
	private function stub_taxonomy_support_filter( $taxonomy, $post_types, $args, $output, $reply ) {
		WP_Mock::onFilter( 'dwpb_taxonomy_support' )
			->with( null, $taxonomy, $post_types, $args, $output )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $received_null, $received_taxonomy, $received_post_types, $received_args, $received_output ) use ( $args, $reply ) {
						$this->assertSame( $args, $received_args, 'dwpb_taxonomy_support must receive the exact $args value it documents.' );

						return $reply;
					}
				)
			);
	}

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

		// WP_Mock also matches a one-item array with its bare item, so the real
		// argument is checked.
		WP_Mock::onFilter( 'dwpb_post_types_supporting_comments' )
			->with( array( 'page' ), $args )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $post_types_with_feature ) {
						$this->assertSame( array( 'page' ), $post_types_with_feature );

						return array( 'page' );
					}
				)
			);

		$result = dwpb_post_types_with_feature( $feature, $args );

		$this->assertSame( array( 'page' ), $result );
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

		$this->stub_post_types_supporting_filter( 'dwpb_post_types_supporting_comments', $cached, array(), $cached );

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
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'post' ) );

		WP_Mock::userFunction( 'post_type_supports' )->with( 'post', $feature )->andReturn( true );

		// False reads back as a cache miss, so an empty result is worked out again.
		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( 'post-types-supporting-comments', $this->strict_false(), 'post-types-by-feature' );

		$this->stub_post_types_supporting_filter( 'dwpb_post_types_supporting_comments', false, array(), false );

		$result = dwpb_post_types_with_feature( $feature );

		$this->assertFalse( $result );
	}

	public function test_post_types_with_feature_filter_overrides_result() {
		$feature  = 'comments';
		$args     = array();
		$override = array( 'custom_cpt' );

		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		WP_Mock::userFunction( 'get_post_types' )->once()->with( $this->strict_empty_array(), 'names' )->andReturn( array( 'page' ) );
		WP_Mock::userFunction( 'post_type_supports' )->with( 'page', $feature )->andReturn( true );
		WP_Mock::userFunction( 'wp_cache_set' )->once();

		// WP_Mock also matches a one-item array with its bare item, so the real
		// argument is checked.
		WP_Mock::onFilter( "dwpb_post_types_supporting_{$feature}" )
			->with( array( 'page' ), $args )
			->reply(
				new WP_Mock\InvokedFilterValue(
					function ( $post_types_with_feature ) use ( $override ) {
						$this->assertSame( array( 'page' ), $post_types_with_feature );

						return $override;
					}
				)
			);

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

		$this->stub_tax_cache_key_helpers( 'category' );
		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( $this->tax_cache_key( 'category' ), 'post-types-by-tax' )
			->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( $this->tax_cache_key( 'category' ), array( 'page' ), 'post-types-by-tax' );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'post', 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array( 'category', 'post_tag' ) );

		$this->stub_taxonomy_support_filter( 'category', array( 'post', 'page' ), array(), 'names', null );

		$result = dwpb_post_types_with_tax( $taxonomy );

		$this->assertSame( array( 'page' ), $result );
	}

	public function test_post_types_with_tax_matching_post_types_returned_excluding_post() {
		$this->stub_tax_cache_key_helpers( 'category' );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( $this->tax_cache_key( 'category' ), array( 'page' ), 'post-types-by-tax' );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'post', 'page', 'book' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )->with( 'page', 'names' )->andReturn( array( 'category' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->with( 'book', 'names' )->andReturn( array( 'genre' ) );

		$this->stub_taxonomy_support_filter( 'category', array( 'post', 'page', 'book' ), array(), 'names', null );

		$result = dwpb_post_types_with_tax( 'category' );

		$this->assertSame( array( 'page' ), $result );
	}

	public function test_post_types_with_tax_no_matches_returns_false() {
		$this->stub_tax_cache_key_helpers( 'category' );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		// False reads back as a cache miss, so an empty result is worked out again.
		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( $this->tax_cache_key( 'category' ), $this->strict_false(), 'post-types-by-tax' );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array( 'post_tag' ) );

		$this->stub_taxonomy_support_filter( 'category', array( 'page' ), array(), 'names', null );

		$result = dwpb_post_types_with_tax( 'category' );

		$this->assertFalse( $result );
	}

	public function test_post_types_with_tax_filter_overrides_result_when_non_null() {
		$args     = array();
		$output   = 'names';
		$override = array( 'custom_cpt' );

		$this->stub_tax_cache_key_helpers( 'category', $args );
		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );
		WP_Mock::userFunction( 'wp_cache_set' )->once();

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $this->strict_empty_array(), $output )
			->andReturn( array( 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array() );

		$this->stub_taxonomy_support_filter( 'category', array( 'page' ), $args, $output, $override );

		$result = dwpb_post_types_with_tax( 'category', $args, $output );

		$this->assertSame( $override, $result );
	}

	public function test_post_types_with_tax_cache_miss_queries_and_populates_cache() {
		$taxonomy = 'category';
		$args     = array( 'public' => true );
		$output   = 'names';

		$this->stub_tax_cache_key_helpers( $taxonomy, $args );

		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( $this->tax_cache_key( $taxonomy, $args, $output ), 'post-types-by-tax' )
			->andReturn( false );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $args, $output )
			->andReturn( array( 'post', 'page', 'book' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )->with( 'page', 'names' )->andReturn( array( 'category' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->with( 'book', 'names' )->andReturn( array( 'genre' ) );

		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( $this->tax_cache_key( $taxonomy, $args, $output ), array( 'page' ), 'post-types-by-tax' );

		$this->stub_taxonomy_support_filter( $taxonomy, array( 'post', 'page', 'book' ), $args, $output, null );

		$result = dwpb_post_types_with_tax( $taxonomy, $args, $output );

		$this->assertSame( array( 'page' ), $result );
	}

	/**
	 * get_post_types() still runs on a hit, because the filter receives its result.
	 */
	public function test_post_types_with_tax_cache_hit_returns_cached_value_without_querying_taxonomies() {
		$taxonomy = 'category';
		$cached   = array( 'page', 'book' );

		$this->stub_tax_cache_key_helpers( $taxonomy );

		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( $this->tax_cache_key( $taxonomy ), 'post-types-by-tax' )
			->andReturn( $cached );

		WP_Mock::userFunction( 'get_post_types' )->once()->with( $this->strict_empty_array(), 'names' )->andReturn( array( 'page' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->never();
		WP_Mock::userFunction( 'wp_cache_set' )->never();

		$this->stub_taxonomy_support_filter( $taxonomy, array( 'page' ), array(), 'names', null );

		$result = dwpb_post_types_with_tax( $taxonomy );

		$this->assertSame( $cached, $result );
	}

	/**
	 * The filter runs on a cache hit too.
	 */
	public function test_post_types_with_tax_cache_hit_still_runs_dwpb_taxonomy_support_filter() {
		$taxonomy = 'category';
		$cached   = array( 'page', 'book' );
		$override = array( 'custom_cpt' );

		$this->stub_tax_cache_key_helpers( $taxonomy );

		WP_Mock::userFunction( 'wp_cache_get' )
			->once()
			->with( $this->tax_cache_key( $taxonomy ), 'post-types-by-tax' )
			->andReturn( $cached );

		WP_Mock::userFunction( 'get_post_types' )->once()->with( $this->strict_empty_array(), 'names' )->andReturn( array( 'page' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )->never();
		WP_Mock::userFunction( 'wp_cache_set' )->never();

		$this->stub_taxonomy_support_filter( $taxonomy, array( 'page' ), array(), 'names', $override );

		$result = dwpb_post_types_with_tax( $taxonomy );

		$this->assertSame( $override, $result );
	}

	/**
	 * Joined without hashing, these two calls would share one cache key.
	 */
	public function test_post_types_with_tax_cache_key_does_not_collide_across_taxonomy_output_boundary() {
		WP_Mock::userFunction( 'esc_attr' )->with( 'cat' )->andReturn( 'cat' );
		WP_Mock::userFunction( 'esc_attr' )->with( 'cat-single' )->andReturn( 'cat-single' );
		WP_Mock::userFunction( 'maybe_serialize' )->with( $this->strict_empty_array() )->andReturn( serialize( array() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize

		WP_Mock::userFunction( 'get_post_types' )->with( $this->strict_empty_array(), 'single-tag' )->andReturn( array() );
		WP_Mock::userFunction( 'get_post_types' )->with( $this->strict_empty_array(), 'tag' )->andReturn( array() );

		$seen_keys = array();
		WP_Mock::userFunction( 'wp_cache_get' )
			->twice()
			->andReturnUsing(
				function ( $key ) use ( &$seen_keys ) {
					$seen_keys[] = $key;

					return false;
				}
			);
		WP_Mock::userFunction( 'wp_cache_set' )->twice();

		$this->stub_taxonomy_support_filter( 'cat', array(), array(), 'single-tag', null );
		$this->stub_taxonomy_support_filter( 'cat-single', array(), array(), 'tag', null );

		dwpb_post_types_with_tax( 'cat', array(), 'single-tag' );
		dwpb_post_types_with_tax( 'cat-single', array(), 'tag' );

		$this->assertCount( 2, array_unique( $seen_keys ) );
	}

	public function test_post_types_with_tax_cache_key_distinguishes_calls_that_differ_only_by_output() {
		$this->stub_tax_cache_key_helpers( 'category' );

		WP_Mock::userFunction( 'get_post_types' )->with( $this->strict_empty_array(), 'names' )->andReturn( array() );
		WP_Mock::userFunction( 'get_post_types' )->with( $this->strict_empty_array(), 'objects' )->andReturn( array() );

		$seen_keys = array();
		WP_Mock::userFunction( 'wp_cache_get' )
			->twice()
			->andReturnUsing(
				function ( $key ) use ( &$seen_keys ) {
					$seen_keys[] = $key;

					return false;
				}
			);
		WP_Mock::userFunction( 'wp_cache_set' )->twice();

		$this->stub_taxonomy_support_filter( 'category', array(), array(), 'names', null );
		$this->stub_taxonomy_support_filter( 'category', array(), array(), 'objects', null );

		dwpb_post_types_with_tax( 'category', array(), 'names' );
		dwpb_post_types_with_tax( 'category', array(), 'objects' );

		$this->assertCount( 2, array_unique( $seen_keys ) );
	}

	/**
	 * The first lookup can run before custom post types are registered.
	 */
	public function test_post_types_with_feature_finds_a_post_type_registered_after_an_empty_lookup() {
		$feature = 'comments';
		$stored  = array();

		WP_Mock::userFunction( 'esc_attr' )->with( $feature )->andReturn( $feature );
		$this->stub_working_cache( $stored );

		WP_Mock::userFunction( 'get_post_types' )
			->twice()
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'post' ), array( 'post', 'book' ) );
		WP_Mock::userFunction( 'post_type_supports' )->andReturn( true );

		$this->stub_post_types_supporting_filter( 'dwpb_post_types_supporting_comments', false, array(), false );
		$this->stub_post_types_supporting_filter( 'dwpb_post_types_supporting_comments', array( 'book' ), array(), array( 'book' ) );

		$this->assertFalse( dwpb_post_types_with_feature( $feature ) );
		$this->assertSame( array( 'book' ), dwpb_post_types_with_feature( $feature ) );
	}

	public function test_post_types_with_tax_finds_a_post_type_registered_after_an_empty_lookup() {
		$taxonomy = 'category';
		$stored   = array();

		$this->stub_tax_cache_key_helpers( $taxonomy );
		$this->stub_working_cache( $stored );

		WP_Mock::userFunction( 'get_post_types' )
			->twice()
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'post' ), array( 'post', 'book' ) );
		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'book', 'names' )
			->andReturn( array( 'category' ) );

		$this->stub_taxonomy_support_filter( $taxonomy, array( 'post' ), array(), 'names', null );
		$this->stub_taxonomy_support_filter( $taxonomy, array( 'post', 'book' ), array(), 'names', null );

		$this->assertFalse( dwpb_post_types_with_tax( $taxonomy ) );
		$this->assertSame( array( 'book' ), dwpb_post_types_with_tax( $taxonomy ) );
	}

	private function stub_working_cache( array &$stored ) {
		WP_Mock::userFunction( 'wp_cache_get' )->andReturnUsing(
			static function ( $key, $group ) use ( &$stored ) {
				return isset( $stored[ $group ][ $key ] ) ? $stored[ $group ][ $key ] : false;
			}
		);
		WP_Mock::userFunction( 'wp_cache_set' )->andReturnUsing(
			static function ( $key, $value, $group ) use ( &$stored ) {
				$stored[ $group ][ $key ] = $value;

				return true;
			}
		);
	}

	/**
	 * A loose comparison would let `true` match any taxonomy.
	 */
	public function test_post_types_with_tax_strict_comparison_excludes_loosely_equal_value() {
		$taxonomy = 'category';

		$this->stub_tax_cache_key_helpers( $taxonomy );

		WP_Mock::userFunction( 'wp_cache_get' )->once()->andReturn( false );

		// Not checked, because what is stored depends on the comparison under test.
		WP_Mock::userFunction( 'wp_cache_set' )
			->once()
			->with( $this->tax_cache_key( $taxonomy ), Mockery::any(), 'post-types-by-tax' );

		WP_Mock::userFunction( 'get_post_types' )
			->once()
			->with( $this->strict_empty_array(), 'names' )
			->andReturn( array( 'page' ) );

		WP_Mock::userFunction( 'get_object_taxonomies' )
			->once()
			->with( 'page', 'names' )
			->andReturn( array( true ) );

		$this->stub_taxonomy_support_filter( $taxonomy, array( 'page' ), array(), 'names', null );

		$result = dwpb_post_types_with_tax( $taxonomy );

		$this->assertFalse( $result );
	}
}
