<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://github.com/joshuadavidnelson/disable-blog
 * @since      0.2.0
 * @package    Disable_Blog
 * @subpackage Disable_Blog_Public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and contains all the public functions.
 *
 * @since 0.2.0
 */
class Disable_Blog_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since  0.2.0
	 * @access private
	 * @var    string $plugin_name The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since  0.2.0
	 * @access private
	 * @var    string $version The current version of this plugin.
	 */
	private $version;

	/**
	 * Object with common utility functions.
	 *
	 * @since  0.5.0
	 * @access private
	 * @var    object
	 */
	private $functions;

	/**
	 * Whether the request is an author archive in the plain permalink format.
	 *
	 * @since  0.5.7
	 * @access private
	 * @var    bool
	 */
	private $is_plain_author_request = false;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since 0.2.0
	 * @param string                      $plugin_name The name of the plugin.
	 * @param string                      $version     The version of this plugin.
	 * @param Disable_Blog_Functions|null $functions   Optional. Defaults to a new instance.
	 */
	public function __construct( $plugin_name, $version, $functions = null ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		$this->functions   = $functions ? $functions : new Disable_Blog_Functions();
	}

	/**
	 * Redirect single post pages
	 *
	 * @uses dwpb_post_types_with_tax()
	 * @link http://codex.wordpress.org/Plugin_API/Action_Reference/template_redirect
	 * @since 0.2.0
	 * @since 0.4.9 added sitemap checks to avoid redirects on new sitemaps in WP v5.5.
	 * @since 0.5.0 renamed to redirect_public_pages
	 * @return void
	 */
	public function redirect_public_pages() {

		// Don't redirect on admin or sitemap, and only if there is a homepage to redirect to.
		$sitemap            = get_query_var( 'sitemap', false );
		$sitemap_styelsheet = get_query_var( 'sitemap-stylesheet', false );
		if ( is_admin()
			|| ! get_option( 'page_on_front' )
			|| ! empty( $sitemap )
			|| ! empty( $sitemap_styelsheet ) ) {
			return;
		}

		// Get the front page id and url.
		$page_id      = get_option( 'page_on_front' );
		$homepage_url = get_permalink( $page_id );
		$redirect_url = false;

		// Without the author parameter the main query is the homepage or another archive.
		$is_plain_author = $this->is_plain_author_request && ( is_front_page() || ! is_singular() );

		// The public pages to potentially be redirected.
		global $post;
		$public_redirects = array(
			'post'             => ( $post instanceof WP_Post && is_singular( 'post' ) ),
			'post_tag_archive' => ( is_tag() && ! is_search() && ! dwpb_post_types_with_tax( 'post_tag' ) ),
			'category_archive' => ( $this->is_category_archive_request() && ! dwpb_post_types_with_tax( 'category' ) ),
			'blog_page'        => is_home(),
			'date_archive'     => is_date(),
			'author_archive'   => ( ( is_author() || $is_plain_author ) && true === $this->functions->disable_author_archives() ),
		);

		// cycle through each public page, checking if we need to redirect.
		foreach ( $public_redirects as $filtername => $bool ) {

			// If this is the right page, then setup the redirect url.
			if ( true === $bool ) {

				// Custom function within this class used to check if the page needs to be redirected.
				$filter = 'dwpb_redirect_' . $filtername;

				/**
				 * The redirect url used for this public page.
				 *
				 * Example: use 'dwpb_redirect_post' to change the redirect url used
				 * on a post, or 'dwpb_redirect_post_tag_archive' to redirect tag archives.
				 *
				 * @since 0.4.0
				 * @since 0.5.0 combine filters.
				 * @param string $url the url to redirect to, defaults to homepage.
				 */
				$redirect_url = apply_filters( $filter, $homepage_url );

				break; // no need to keep looping.

			} // end if
		} // end foreach

		// Only continue if we have a redirect url.
		if ( ! $redirect_url ) {
			return;
		}

		/**
		 * Filter to toggle the plugin's front-end redirection.
		 *
		 * @since 0.2.0
		 * @since 0.4.0 added the current_url param.
		 * @since 0.5.0 removed 'redirect_url' && 'current_url' params.
		 * @param bool $bool True to enable, false to disable.
		 */
		if ( apply_filters( 'dwpb_redirect_front_end', true ) ) {

			/**
			 * Global public url redirect filter.
			 *
			 * @since 0.5.0
			 * @param string $redirect_url The redirect url.
			 */
			$redirect_url = apply_filters( 'dwpb_front_end_redirect_url', $redirect_url );

			$this->functions->redirect( $redirect_url );
		}
	}

	/**
	 * Determine if the current request is a category archive.
	 *
	 * When only posts use categories, the taxonomy has no query var, so WordPress
	 * treats a category's address as the posts page and is_category() is false.
	 *
	 * @since 0.5.7
	 * @return bool
	 */
	private function is_category_archive_request() {

		if ( is_search() ) {
			return false;
		}

		if ( is_category() ) {
			return true;
		}

		// The page set as the posts page has a queried object.
		return is_home() && ! get_queried_object() && ! empty( get_query_var( 'category_name' ) );
	}

	/**
	 * Ignore the `author` query parameter when author archives are disabled.
	 *
	 * With plain permalinks the parameter is the author archive address, so the request
	 * is noted here and redirected in redirect_public_pages().
	 *
	 * @since 0.5.7
	 * @param array $query_vars the requested query variables.
	 * @return array
	 */
	public function ignore_author_parameter( $query_vars ) {

		// The admin list tables use the same parameter to filter by author.
		if ( ! is_admin() && isset( $query_vars['author'] ) && $this->functions->disable_author_archives() ) {
			$this->is_plain_author_request = ! empty( $query_vars['author'] ) && ! get_option( 'permalink_structure' );
			unset( $query_vars['author'] );
		}

		return $query_vars;
	}

	/**
	 * Ignore the homepage setting when it points to a post, or to nothing.
	 *
	 * Posts aren't public while the plugin is active, so the homepage would return a
	 * 404, as it would for an ID that doesn't exist.
	 *
	 * @since 0.5.7
	 * @param mixed $page_id the page_on_front option.
	 * @return mixed
	 */
	public function ignore_post_as_front_page( $page_id ) {

		if ( $page_id && in_array( get_post_type( (int) $page_id ), array( 'post', false ), true ) ) {
			return 0;
		}

		return $page_id;
	}

	/**
	 * Modify query.
	 *
	 * Remove 'post' post type from any searches and archives.
	 *
	 * @uses $this->remove_post_from_array_in_query
	 *
	 * @link http://codex.wordpress.org/Plugin_API/Action_Reference/template_redirect
	 * @link http://stackoverflow.com/questions/7225070/php-array-delete-by-value-not-key#7225113
	 *
	 * @since 0.2.0
	 * @since 0.4.0 added remove_post_from_array_in_query function
	 * @since 0.4.9 remove 'post' from all archives.
	 * @since 0.4.10 update to just remove 'post' from built-in taxonomy archives,
	 * @since 0.5.0 remove 'post' type from author archives.
	 * @param object $query the query object.
	 * @return void
	 */
	public function modify_query( $query ) {

		// Bail if we're in the admin or not on the main query.
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		// Let's see if there are any post types supporting build-in taxonomies.
		$tag_post_types      = dwpb_post_types_with_tax( 'post_tag' );
		$category_post_types = dwpb_post_types_with_tax( 'category' );
		$author_post_types   = $this->functions->author_archive_post_types();

		// Remove existing posts from built-in taxonomy archives, if they are supported by another post type.
		if ( $query->is_tag() && $tag_post_types ) { // tag archives.

			$this->set_post_types_in_query( $query, $tag_post_types, 'dwpb_tag_post_types' );

		} elseif ( $query->is_category() && $category_post_types ) { // category archives.

			$this->set_post_types_in_query( $query, $category_post_types, 'dwpb_category_post_types' );

		} elseif ( $query->is_author() && ! empty( $author_post_types ) ) { // author archives, if supported, have a filter for setting the post types.

			$this->set_post_types_in_query( $query, $author_post_types );

		}
	}

	/**
	 * Set post types for tag and category archive queries, excluding 'post' as the default type.
	 *
	 * Used in $this->modify_query to remove 'post' type from built-in archive queries.
	 *
	 * @since 0.4.0
	 * @param object $query       the main query object.
	 * @param array  $post_types  the array of post types.
	 * @param string $filter the  filter to be applied.
	 * @return bool
	 */
	public function set_post_types_in_query( $query, $post_types = array(), $filter = '' ) {

		/**
		 * If there is a filter name passed, then a filter is applied on the array and query.
		 *
		 * Used for 'dwpb_tag_post_types' and 'dwpb_category_post_types' filters.
		 * Note that the 'dwpb_author_archive_post_types' filter is passed in another function,
		 * hence the reason $filter can be empty and not passed in this function.
		 *
		 * @see Disable_Blog_Public->modify_query
		 * @since 0.4.0
		 * @since 0.4.10 fix bug in 0.4.9 causing cpt weirdness, now always using the filter.
		 * @since 0.5.0 made the filter part of this function optional, since the author
		 *               post type filter is located in the functions class.
		 * @param array  $post_types An array of post type slugs.
		 * @param object $query      The query object being modified.
		 * @return array
		 */
		if ( ! empty( $filter ) ) {
			$set_to = apply_filters( $filter, $post_types, $query );
		} else {
			$set_to = $post_types;
		}
		if ( ! empty( $set_to ) && method_exists( $query, 'set' ) && is_array( $set_to ) ) {
			$query->set( 'post_type', $set_to );
			return true;
		}

		return false;
	}

	/**
	 * Disable Blog feeds.
	 *
	 * @since 0.1.0
	 * @since 0.4.0 add $is_comment_feed variable to feeds and check $is_comment_feed prior to redirect.
	 * @param bool $is_comment_feed true if a comment feed.
	 * @return void
	 */
	public function disable_feed( $is_comment_feed ) {

		// If this is a comment feed and comments are supported by other post types, bail.
		if ( $is_comment_feed && dwpb_post_types_with_feature( 'comments' ) ) {
			return;
		}

		// Option to override this via filter and check to confirm post type.
		global $post;

		// Check that we're disabling feeds and everything is good to go.
		if ( $this->functions->disable_feeds( $post, $is_comment_feed ) && $this->is_post_feed_request() ) {

			/**
			 * Filter the feed redirect url.
			 *
			 * @since 0.4.0
			 * @param string $url            The redirect url (defaults to homepage)
			 * @param object $post           The global post object.
			 * @param bool   $is_comment_feed True if the feed is a comment feed.
			 */
			$redirect_url = apply_filters( 'dwpb_redirect_feeds', home_url(), $post, $is_comment_feed );

			/**
			 * Filter to toggle on a message instead of a redirect.
			 *
			 * Defaults to false, so a redirect is the expacted default behavior.
			 *
			 * @since 0.4.0
			 * @since 0.4.9 updated variables passed to match other feed filters,
			 *              previously only $is_comment_feed was passed and now
			 *              the order is: bool, $post, $is_comment_feed.
			 *              Note that if you used this filter before
			 *              and relied on the $is_comment_feed, you'll need to update.
			 * @param bool   $bool            True to use a message, false to redirect.
			 * @param object $post            Global post object.
			 * @param bool   $is_comment_feed True if the feed is a comment feed.
			 */
			if ( apply_filters( 'dwpb_feed_message', false, $post, $is_comment_feed ) ) {

				// translators: This message appears when the feed is disabled instead of redirect, it should point to the homepage.
				$message = sprintf( '%s: <a href="%s">%s</a>', __( 'No feed available, please visit our homepage:', 'disable-blog' ), esc_url_raw( $redirect_url ), esc_url_raw( $redirect_url ) );

				/**
				 * Filter the feed die message.
				 *
				 * If the `dwpb_feed_message` is set to true, use this filter to set a custom message.
				 *
				 * @since 0.4.0
				 * @param string $message
				 */
				$message      = apply_filters( 'dwpb_feed_die_message', $message );
				$allowed_html = array(
					'a' => array(
						'href' => array(),
						'name' => array(),
						'id'   => array(),
					),
				);
				wp_die( wp_kses( $message, $allowed_html ) );

			} else { // Default option: redirect to homepage.

				$this->functions->redirect( $redirect_url );

			}
		}
	}

	/**
	 * Determine if the current request is for a feed that holds only posts.
	 *
	 * @since 0.5.7
	 * @uses dwpb_post_types_with_tax()
	 * @global WP_Query $wp_query The main query.
	 * @return bool
	 */
	private function is_post_feed_request() {

		global $wp_query;

		// Searches leave out posts, see Disable_Blog_Admin::modify_post_type_arguments().
		if ( ! $wp_query instanceof WP_Query || $wp_query->is_404() || $wp_query->is_search() ) {
			return false;
		}

		if ( $wp_query->is_singular() ) {
			return $wp_query->post instanceof WP_Post && 'post' === $wp_query->post->post_type;
		}

		// Set by the request, by modify_query() or by other code.
		$post_types = array_filter( (array) $wp_query->get( 'post_type' ) );

		if ( ! empty( $post_types ) ) {
			return array( 'post' ) === array_values( array_unique( $post_types ) );
		}

		// Without a post type, WordPress queries every post type that uses a custom
		// taxonomy, and only posts for anything else.
		if ( $wp_query->is_tax() ) {
			foreach ( array_keys( $wp_query->tax_query->queried_terms ) as $taxonomy ) {
				if ( dwpb_post_types_with_tax( $taxonomy ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Turn off the feed link.
	 *
	 * Only works for WordPress >= 4.4.0.
	 *
	 * @since 0.4.0
	 * @param bool $show true to show the posts feed link.
	 * @return bool
	 */
	public function feed_links_show_posts_feed( $show ) {
		return false;
	}

	/**
	 * Turn off the comment's feed link.
	 *
	 * Only works for WordPress >= 4.4.0.
	 *
	 * @since 0.4.0
	 * @param bool $show true to show the comments feed link.
	 * @return bool
	 */
	public function feed_links_show_comments_feed( $show ) {

		// If 'post' type is the only type supporting comments, then disable the comment feed link.
		if ( ! dwpb_post_types_with_feature( 'comments' ) ) {
			$show = false;
		}

		return $show;
	}

	/**
	 * Remove feed urls from head.
	 *
	 * @since 0.4.9
	 * @return void
	 */
	public function header_feeds() {

		// Various feed links.
		$feed = array(
			'feed_links'       => 2,
			'feed_links_extra' => 3,
			'rsd_link'         => 10,
			'wlwmanifest_link' => 10,
		);

		// Remove from head.
		foreach ( $feed as $function => $priority ) {
			remove_action( 'wp_head', $function, $priority );
		}
	}

	/**
	 * Unset all post-related xmlrpc methods.
	 *
	 * @see wp-includes/class-wp-xmlrpc-server.php
	 * @since 0.4.9
	 * @param array $methods the arrayve of xmlrpc methods.
	 * @return array
	 */
	public function xmlrpc_methods( $methods ) {

		$methods_to_remove = $this->get_disabled_xmlrpc_methods();

		if ( ! empty( $methods_to_remove ) && is_array( $methods_to_remove ) ) {
			foreach ( $methods_to_remove as $method ) {
				if ( isset( $methods[ $method ] ) ) {
					unset( $methods[ $method ] );
				}
			}
		}

		return $methods;
	}

	/**
	 * Route core's single comment XML-RPC methods through this class.
	 *
	 * A method another plugin has already replaced is left alone.
	 *
	 * @since 0.5.7
	 * @param array $methods XML-RPC methods.
	 * @return array
	 */
	public function wrap_xmlrpc_comment_methods( $methods ) {

		$wrappers = array(
			'wp.getComment'    => 'xmlrpc_get_comment',
			'wp.editComment'   => 'xmlrpc_edit_comment',
			'wp.deleteComment' => 'xmlrpc_delete_comment',
		);

		foreach ( $wrappers as $name => $wrapper ) {
			if ( isset( $methods[ $name ] ) && 'this:' . $this->core_xmlrpc_method( $name ) === $methods[ $name ] ) {
				$methods[ $name ] = array( $this, $wrapper );
			}
		}

		return $methods;
	}

	/**
	 * XML-RPC `wp.getComment`, with comments on posts reported as missing.
	 *
	 * @since 0.5.7
	 * @param array $args Method arguments.
	 * @return mixed
	 */
	public function xmlrpc_get_comment( $args ) {
		return $this->xmlrpc_comment_call( 'wp.getComment', $args );
	}

	/**
	 * XML-RPC `wp.editComment`, with comments on posts reported as missing.
	 *
	 * @since 0.5.7
	 * @param array $args Method arguments.
	 * @return mixed
	 */
	public function xmlrpc_edit_comment( $args ) {
		return $this->xmlrpc_comment_call( 'wp.editComment', $args );
	}

	/**
	 * XML-RPC `wp.deleteComment`, with comments on posts reported as missing.
	 *
	 * @since 0.5.7
	 * @param array $args Method arguments.
	 * @return mixed
	 */
	public function xmlrpc_delete_comment( $args ) {
		return $this->xmlrpc_comment_call( 'wp.deleteComment', $args );
	}

	/**
	 * Core's server method behind an XML-RPC method name, e.g. `wp_getComment`.
	 *
	 * @since 0.5.7
	 * @param string $name XML-RPC method name.
	 * @return string
	 */
	private function core_xmlrpc_method( $name ) {
		return str_replace( '.', '_', $name );
	}

	/**
	 * Run one of core's single comment XML-RPC methods, unless the comment is on a
	 * post.
	 *
	 * For a comment on a post, the reply matches core's for a comment that doesn't
	 * exist, including the credentials check and the `xmlrpc_call` action.
	 *
	 * @since 0.5.7
	 * @param string $name XML-RPC method name.
	 * @param array  $args Method arguments.
	 * @return mixed
	 */
	private function xmlrpc_comment_call( $name, $args ) {

		// Set after core applies xmlrpc_methods, but before it calls a method.
		global $wp_xmlrpc_server;

		if ( ! $wp_xmlrpc_server instanceof wp_xmlrpc_server ) {
			return new IXR_Error( -32601, 'server error. requested method ' . $name . ' does not exist.' );
		}

		if ( is_array( $args ) && isset( $args[3] )
			&& $this->functions->should_filter_comments()
			&& $this->functions->is_post_comment( (int) $args[3] )
		) {
			$escaped = $args;
			$wp_xmlrpc_server->escape( $escaped );

			if ( ! $wp_xmlrpc_server->login( isset( $escaped[1] ) ? $escaped[1] : '', isset( $escaped[2] ) ? $escaped[2] : '' ) ) {
				return $wp_xmlrpc_server->error;
			}

			// Core fires this before looking the comment up only in wp.getComment.
			if ( 'wp.getComment' === $name ) {
				/** This action is documented in wp-includes/class-wp-xmlrpc-server.php */
				do_action( 'xmlrpc_call', 'wp.getComment', $escaped, $wp_xmlrpc_server );
			}

			// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own string, so the fault matches core's.
			return new IXR_Error( 404, __( 'Invalid comment ID.' ) );
		}

		$method = $this->core_xmlrpc_method( $name );

		return $wp_xmlrpc_server->$method( $args );
	}

	/**
	 * Hide comments on posts from the comments feed.
	 *
	 * The feed queries the comments table without WP_Comment_Query.
	 *
	 * @since 0.5.7
	 * @see Disable_Blog_Functions::comment_rule_sql()
	 * @param string   $where The feed's WHERE clause, including the keyword.
	 * @param WP_Query $query The feed's query.
	 * @return string
	 */
	public function filter_comment_feed_where( $where, $query ) {

		if ( ! $this->functions->should_filter_comments() ) {
			return $where;
		}

		$rule     = $this->functions->comment_rule_sql();
		$existing = trim( (string) preg_replace( '/^\s*WHERE\b/i', '', (string) $where ) );

		return '' === $existing ? "WHERE {$rule}" : "WHERE ( {$existing} ) AND {$rule}";
	}

	/**
	 * Get the XML-RPC methods to disable.
	 *
	 * @since 0.5.0
	 * @return array|bool
	 */
	private function get_disabled_xmlrpc_methods() {

		// 'system.*' methods can't be removed here, because IXR_Server adds them back
		// after this filter runs.
		$methods_to_remove = array(
			'wp.getUsersBlogs',
			'wp.newPost',
			'wp.editPost',
			'wp.deletePost',
			'wp.getPost',
			'wp.getPosts',
			'blogger.getPost',
			'blogger.getRecentPosts',
			'blogger.newPost',
			'blogger.editPost',
			'blogger.deletePost',
			'metaWeblog.newPost',
			'metaWeblog.editPost',
			'metaWeblog.getPost',
			'metaWeblog.getRecentPosts',
			'metaWeblog.deletePost',
			'mt.getRecentPostTitles',
			'mt.getTrackbackPings',
			'mt.publishPost',
			'pingback.ping',
			'pingback.extensions.getPingbacks',
			'demo.sayHello',
			'demo.addTwoNumbers',
		);

		// Remove category / post tag terms, if not supported by another post type.
		$taxonomy_methods = array();
		if ( ! dwpb_post_types_with_tax( 'category' ) ) {
			$taxonomy_methods = array(
				'wp.newCategory',
				'wp.deleteCategory',
				'mt.getCategoryList',
				'wp.suggestCategories',
				'mt.getPostCategories',
				'mt.setPostCategories',
				'metaWeblog.getCategories',
			);
		}
		if ( ! dwpb_post_types_with_tax( 'post_tag' ) ) {
			$taxonomy_methods[] = 'wp.getTags';
		}

		$methods_to_remove = array_merge( $methods_to_remove, $taxonomy_methods );

		/**
		 * Filter the methods being disabled by the plugin.
		 *
		 * Return false to disable this functionality entirely and keep all methods in
		 * place. WordPress 7.1 removes `pingback.ping` itself outside production,
		 * whatever this filter returns.
		 *
		 * @since 0.5.0
		 * @param array $methods_to_remove an array of all the XMLRPC methods to disable.
		 * @return array|bool
		 */
		$methods_to_remove = apply_filters( 'dwpb_disabled_xmlrpc_methods', $methods_to_remove );

		// filter any invalid entries out before returning the array.
		return is_array( $methods_to_remove ) ? array_filter( $methods_to_remove, 'is_string' ) : false;
	}

	/**
	 * Remove the X-Pingback HTTP header.
	 *
	 * @since 0.4.0
	 * @since 0.5.1 moved to the public class.
	 * @param array $headers the pingback headers.
	 * @return array
	 */
	public function filter_wp_headers( $headers ) {

		/**
		 * Toggle the disable pinback header feature.
		 *
		 * @since 0.4.0
		 * @param bool $bool True to disable the header, false to keep it.
		 */
		if ( apply_filters( 'dwpb_remove_pingback_header', true ) && isset( $headers['X-Pingback'] ) ) {
			unset( $headers['X-Pingback'] );
		}

		return $headers;
	}

	/**
	 * Remove the X-Pingback header where it bypasses filter_wp_headers().
	 *
	 * WordPress before 6.1 sends it with header() in `WP::handle_404()`, so this
	 * runs on 'wp', which fires after that.
	 *
	 * @since 0.5.7
	 * @see Disable_Blog_Public::filter_wp_headers()
	 * @return void
	 */
	public function remove_pingback_header_fallback() {

		/**
		 * This filter is documented in filter_wp_headers().
		 *
		 * @since 0.4.0
		 * @param bool $bool True to disable the header, false to keep it.
		 */
		if ( ! apply_filters( 'dwpb_remove_pingback_header', true ) ) {
			return;
		}

		$this->do_remove_pingback_header();
	}

	/**
	 * A separate method, so tests can replace it.
	 *
	 * @since 0.5.7
	 * @return void
	 */
	protected function do_remove_pingback_header() {

		if ( ! headers_sent() ) {
			header_remove( 'X-Pingback' );
		}
	}

	/**
	 * Remove 'post' post type from sitemaps.
	 *
	 * @since 0.4.9
	 * @param array $post_types an array of post type strings supported in sitemaps.
	 * @return array
	 */
	public function wp_sitemaps_post_types( $post_types ) {

		if ( isset( $post_types['post'] ) ) {
			unset( $post_types['post'] );
		}

		return $post_types;
	}

	/**
	 * Conditionally remove built-in taxonomies from sitemaps, if they are not being used by a custom post type.
	 *
	 * @since 0.4.9
	 * @uses dwpb_post_types_with_tax()
	 * @param array $taxonomies an array of taxonomy strings supported in sitemaps.
	 * @return array
	 */
	public function wp_sitemaps_taxonomies( $taxonomies ) {

		$built_in_taxonomies = array(
			'post_tag',
			'category',
		);
		foreach ( $built_in_taxonomies as $tax ) {
			if ( isset( $taxonomies[ $tax ] ) && ! dwpb_post_types_with_tax( $tax ) ) {
				unset( $taxonomies[ $tax ] );
			}
		}

		return $taxonomies;
	}

	/**
	 * Remove author sitemaps.
	 *
	 * @since 0.5.0
	 * @link https://developer.wordpress.org/reference/hooks/wp_sitemaps_add_provider/
	 * @param object $provider Instance of a WP_Sitemaps_Provider.
	 * @param string $name     Name of the sitemap provider.
	 * @return object|bool Instance of a WP_Sitemaps_Provider or false.
	 */
	public function wp_author_sitemaps( $provider, $name ) {

		// If there are no author archives, then don't show the sitemap.
		$disable_author_archives = $this->functions->disable_author_archives();
		if ( true === $disable_author_archives ) {

			$disable_sitemap = true;

		} else { // Otherwise, we may show it?

			// Check if we have any post types supporting author archives.
			$author_archives_supported = $this->functions->author_archive_post_types();

			// Only show the sitemap if there are post types support on the archives.
			$disable_sitemap = empty( $author_archives_supported );
		}

		/**
		 * Turn off user/author sitemaps.
		 *
		 * @since 0.5.0
		 * @param bool $bool True to disable, defaults to true.
		 * @return bool
		 */
		if ( 'users' === $name && apply_filters( 'dwpb_disable_user_sitemap', $disable_sitemap ) ) {
			return false;
		}

		return $provider;
	}

	/**
	 * Send a 404 for the user sitemaps when this plugin has removed them.
	 *
	 * WordPress does this itself from 7.1.1.
	 *
	 * @since 0.5.7
	 * @return void
	 */
	public function disable_removed_sitemaps() {

		$sitemap = get_query_var( 'sitemap', '' );

		// Any other name can belong to another plugin.
		if ( 'users' !== $sitemap ) {
			return;
		}

		/**
		 * Filter whether removed user sitemaps return a 404.
		 *
		 * @since 0.5.7
		 * @param bool $bool True to return a 404, defaults to true.
		 */
		if ( ! apply_filters( 'dwpb_disable_removed_sitemaps', true ) ) {
			return;
		}

		if ( ! function_exists( 'wp_sitemaps_get_server' ) ) {
			return;
		}

		$server = wp_sitemaps_get_server();
		if ( ! $server instanceof WP_Sitemaps || ! $server->registry instanceof WP_Sitemaps_Registry ) {
			return;
		}

		$providers = $server->registry->get_providers();

		// WordPress handles the sitemap if it is still registered.
		if ( isset( $providers[ $sitemap ] ) ) {
			return;
		}

		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
