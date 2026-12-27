<?php
/**
 * A class of common functions.
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://github.com/joshuadavidnelson/disable-blog
 * @since      0.4.0
 * @package    DisableBlog
 * @author     Joshua Nelson <josh@joshuadnelson.com>
 */

/**
 * Exit if accessed directly.
 *
 * Prevent direct access to this file.
 *
 * @since 0.5.6
 */
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Get all the post types that support a featured (like 'comments')
 *
 * @link http://codex.wordpress.org/Function_Reference/register_post_type#Arguments
 *
 * @since 0.1.0
 * @since 0.4.0 pulled out of class, unique function.
 * @since 0.5.0 added $args parameter for passing specific arguments to get_post_types.
 * @since 0.5.3 added caching.
 * @see register_post_types(), get_post_types(), get_object_taxonomies()
 * @param string $feature the feature in question.
 * @param array  $args    the arguments passed to get_post_types.
 * @return array|bool A list of post type names that support the featured or false if nothing found.
 */
function dwpb_post_types_with_feature( $feature, $args = array() ) {

	// Bail if no feature is passed.
	if ( ! $feature || ! is_string( $feature ) ) {
		return false;
	}

	// Check the cache.
	$cache_name              = 'post-types-supporting-' . esc_attr( $feature );
	$post_types_with_feature = wp_cache_get( $cache_name, 'post-types-by-feature' );

	// If the cache is empty, then get the post types.
	if ( false === $post_types_with_feature || ! is_array( $post_types_with_feature ) ) {

		$post_types = get_post_types( $args, 'names' );

		$post_types_with_feature = array();
		foreach ( $post_types as $post_type ) {
			if ( post_type_supports( $post_type, $feature ) && 'post' !== $post_type ) {
				$post_types_with_feature[] = $post_type;
			}
		}

		// Store false when nothing is found, which reads back as a cache miss. The
		// first lookup can run before custom post types are registered, so an empty
		// result must be worked out again rather than cached.
		$post_types_with_feature = empty( $post_types_with_feature ) ? false : $post_types_with_feature;

		wp_cache_set( $cache_name, $post_types_with_feature, 'post-types-by-feature' );
	}

	// Return the documented false, not an empty array, when nothing is found.
	if ( empty( $post_types_with_feature ) ) {
		$post_types_with_feature = false;
	}

	/**
	 * Filter the returned "post types with feature".
	 *
	 * This function is used to determine if there are any post types with a specific
	 * feature, not including the `post` type. Often this toggles on/off options in
	 * the plugin. For instance, if comments are only support by posts, then they will
	 * be disabled and the options-discussion.php admin page redirected.
	 *
	 * @since 0.4.0
	 * @since 0.5.0 Added the $args parameter.
	 * @param array|bool $post_types_with_feature an array of post types support this feature or false if none.
	 * @param array      $args                    the arguments passed to get_post_types.
	 * @return array|bool A list of post type names that support the featured or false if nothing found.
	 */
	return apply_filters( "dwpb_post_types_supporting_{$feature}", $post_types_with_feature, $args );
}

/**
 * Get post types that have a specific taxonomy
 *  (a combination of get_post_types and get_object_taxonomies)
 *
 * Basically, we need to know if there are post types, other than 'post'
 * that support the taxonomy.
 *
 * @since 0.2.0
 * @since 0.4.0 pulled out of class, unique function.
 * @since 0.5.7 added caching.
 * @see register_post_types(), get_post_types(), get_object_taxonomies()
 * @uses get_post_types(), get_object_taxonomies(), apply_filters()
 * @param string|object $taxonomy Required. The taxonomy object or taxonomy slug.
 * @param array|string  $args     Optional. An array of key => value arguments to match against the post type objects. Default empty array.
 * @param string        $output   Optional. The type of output to return. Accepts post type 'names' or 'objects'. Default 'names'.
 * @return array|bool A list of post type names or objects that have the taxonomy or false if nothing found.
 */
function dwpb_post_types_with_tax( $taxonomy, $args = array(), $output = 'names' ) {

	if ( ! $taxonomy || ( ! is_object( $taxonomy ) && ! is_string( $taxonomy ) ) ) {
		return false;
	}

	// We just need the taxonomy name.
	if ( is_object( $taxonomy ) ) {
		$taxonomy = $taxonomy->name;
	}

	// Get all the post types matching $args -- computed unconditionally, cache hit or not,
	// because the dwpb_taxonomy_support filter below documents this as one of its
	// arguments on every call.
	$post_types = get_post_types( $args, $output );

	// Check the cache. The key must incorporate $args and $output too, since either
	// changes the result for the same taxonomy. Each component is hashed separately
	// (rather than concatenated raw) so that no combination of $taxonomy/$output values
	// can straddle the '-' delimiter and collide with a different combination.
	$cache_name          = 'post-types-with-tax-' . md5( esc_attr( $taxonomy ) ) . '-' . md5( $output ) . '-' . md5( maybe_serialize( $args ) );
	$post_types_with_tax = wp_cache_get( $cache_name, 'post-types-by-tax' );

	// If the cache is empty, then work out which of the post types above use the taxonomy.
	if ( false === $post_types_with_tax || ! is_array( $post_types_with_tax ) ) {

		// setup the finished product.
		$post_types_with_tax = array();
		foreach ( $post_types as $post_type ) {

			// If post types are objects.
			if ( is_object( $post_type ) ) {
				$type = $post_type->name;
				// If post types are strings.
			} else {
				$type = (string) $post_type;
			}

			// is the post included in this post type, but not 'post' type.
			if ( ! empty( $type ) && 'post' !== $type ) {
				$taxonomies = get_object_taxonomies( $type, 'names' );
				if ( in_array( $taxonomy, $taxonomies, true ) ) {
					$post_types_with_tax[] = $post_type;
				}
			}
		}

		// Store false when nothing is found, so an empty result is worked out again
		// (see dwpb_post_types_with_feature() for why).
		$post_types_with_tax = empty( $post_types_with_tax ) ? false : $post_types_with_tax;

		wp_cache_set( $cache_name, $post_types_with_tax, 'post-types-by-tax' );
	}

	/**
	 * Filter the returned value of "post types with tax".
	 *
	 * This function is used to determine if there are any post types using a taxonomy,
	 * not including the `post` type. This is used to determine if there are custom
	 * post types using the built-in `post_tag` and `category` taxonomies and toggle
	 * off related features if they are not being used by anything other than built-in posts.
	 *
	 * @since 0.4.0
	 * @param mixed         $null       Null for no override, otherwise pass an array of post type slugs.
	 * @param string|object $taxonomy   The current taxonomy slug.
	 * @param array         $post_types Every registered post type matching $args, as returned by
	 *                                  get_post_types(). Not narrowed to the post types using this
	 *                                  taxonomy.
	 * @param array         $args       An array of key => value arguments to match against the post type objects. Default empty array.
	 * @param string        $output     The type of output to return, either 'names' or 'objects'.
	 * @return mixed A list of post type names that use this taxonomy or false if nothing found.
	 */
	$override = apply_filters( 'dwpb_taxonomy_support', null, $taxonomy, $post_types, $args, $output );
	if ( ! is_null( $override ) ) {
		return $override;
	}

	// If there aren't any results, return false.
	if ( empty( $post_types_with_tax ) ) {
		return false;
	} else {
		return $post_types_with_tax;
	}
}
