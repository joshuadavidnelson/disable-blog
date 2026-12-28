<?php
/**
 * Contains common functions used by other classes.
 *
 * @link       https://github.com/joshuadavidnelson/disable-blog
 * @since      0.5.0
 * @package    Disable_Blog
 * @subpackage Disable_Blog_Functions
 */

/**
 * Main class for functions used by other classes.
 *
 * @since 0.5.0
 */
class Disable_Blog_Functions {

	/**
	 * A count rather than a flag, so a nested call doesn't switch the rule back on
	 * early.
	 *
	 * @since 0.5.7
	 * @var int
	 */
	private static $unfiltered = 0;

	/**
	 * Run a callback with the comment rule switched off.
	 *
	 * @since 0.5.7
	 * @param callable     $callback Callback to run.
	 * @param array<mixed> $args     Arguments to pass it.
	 * @return mixed What the callback returns.
	 */
	public static function run_unfiltered( $callback, $args = array() ) {

		++self::$unfiltered;

		try {
			return call_user_func_array( $callback, $args );
		} finally {
			--self::$unfiltered;
		}
	}

	/**
	 * Whether a comment query asks for the replies or reactions of one note.
	 *
	 * Core runs these queries to trash or delete them with their note.
	 *
	 * Reads only query vars that are part of the query's cache key, so equal keys
	 * always give the same answer.
	 *
	 * @since 0.5.7
	 * @param WP_Comment_Query $query Comment query.
	 * @return bool
	 */
	public function is_note_children_query( $query ) {

		$vars = $query->query_vars;

		return isset( $vars['parent'], $vars['type'] )
			&& is_numeric( $vars['parent'] )
			&& (int) $vars['parent'] > 0
			&& in_array( $vars['type'], array( 'note', 'reaction' ), true );
	}

	/**
	 * Redirect function, checks that a redirect looks safe and then runs it.
	 *
	 * @since 0.5.0
	 * @param string $redirect_url the url to redirect to.
	 * @return void
	 */
	public function redirect( $redirect_url ) {

		// Get the current url.
		global $wp;
		if ( is_admin() ) {
			$current_url = admin_url( add_query_arg( array(), $wp->request ) );
		} else {

			// Only the origin of home_url() is used, because REQUEST_URI already holds
			// the path of a subdirectory install.
			$home        = wp_parse_url( home_url() );
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$current_url = $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . $request_uri;

			// Filter the safe redirect to avoid redirecting non-admin urls to the dashboard
			// if the fallback is used by the core wp_redirect.
			add_filter( 'wp_safe_redirect_fallback', array( $this, 'wp_safe_redirect_fallback' ), 9, 1 );
		}

		// Bail if there's no valid redirect url.
		if ( ! esc_url_raw( $redirect_url ) ) {
			return;
		}

		/**
		 * Should we pass url query string in the redirect?
		 *
		 * Default is false.
		 *
		 * @since 0.5.0
		 * @param bool $bool true to allow query strings on redirect.
		 * @return bool
		 */
		if ( apply_filters( 'dwpb_pass_query_string_on_redirect', false ) ) {
			$redirect_url = $this->parse_query_string( $redirect_url );
		}

		// Bail to avoid a loop if the urls match. The query string is included, and a
		// trailing slash on the path or a difference in encoding doesn't count.
		$trailing_slash = '#/(?=\?|$)#';
		if ( preg_replace( $trailing_slash, '', urldecode( $redirect_url ) ) === preg_replace( $trailing_slash, '', urldecode( $current_url ) ) ) {
			return;
		}

		wp_safe_redirect( esc_url_raw( $redirect_url ), $this->get_redirect_status_code( $current_url, $redirect_url ) ); // phpcs:ignore WordPressVIPMinimum.Security.ExitAfterRedirect.NoExit -- terminate() calls exit.
		$this->terminate();
	}

	/**
	 * A separate method, so tests can replace it.
	 *
	 * @since 0.5.7
	 * @return void
	 */
	protected function terminate() {
		exit;
	}

	/**
	 * Parse the current query string and add it, clean and filter, to the url.
	 *
	 * @since 0.5.0
	 * @param string $url the url any query string will be added to.
	 * @return string
	 */
	private function parse_query_string( $url ) {

		if ( ! isset( $_SERVER['QUERY_STRING'] ) || empty( $_SERVER['QUERY_STRING'] ) ) {
			return $url;
		}

		// Setup an array of the current query string variables.
		$query_vars = array();
		wp_parse_str( $_SERVER['QUERY_STRING'], $query_vars ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only allowed keys are used below.

		// Only allow specific query vars.
		$allowed_query_vars = $this->get_allowed_query_vars();
		if ( ! empty( $allowed_query_vars ) ) {

			// Only keep the allowed query vars, if there are any.
			// Sanitizing the keys and filtering out any empty values.
			// Let add_query_arg handle the sanitization of the values.
			$valid_query_var_keys = array_flip( $allowed_query_vars );
			$query_vars           = array_filter( array_intersect_key( $query_vars, $valid_query_var_keys ) );

			// if we have any query variables, add it to the url.
			if ( ! empty( $query_vars ) ) {
				$url = add_query_arg( $query_vars, $url );
			}
		}

		return $url;
	}

	/**
	 * Get the allowed query vars.
	 *
	 * @since 0.5.5
	 * @return array
	 */
	private function get_allowed_query_vars() {

		/**
		 * Filter for allowed query string variables.
		 *
		 * @since 0.5.0
		 * @param array $allowed_query_vars an array of the allowed query variable keys.
		 * @return array
		 */
		$allowed_query_vars = (array) apply_filters( 'dwpb_allowed_query_vars', array() );

		// Sanitizing the keys and filtering out any empty values.
		return array_filter( array_map( 'sanitize_key', $allowed_query_vars ) );
	}

	/**
	 * Return the status code used in the main redirect function.
	 *
	 * @since 0.5.0
	 * @param string $current_url the url being redirected FROM.
	 * @param string $redirect_url the url being redirected TO.
	 * @return int
	 */
	private function get_redirect_status_code( $current_url, $redirect_url ) {

		/**
		 * Filter the status code, must be a valid number to pass, defaults to 301.
		 *
		 * @since 0.5.0
		 * @param int $status_code the status code returned with the redirect.
		 * @param string $current_url the url being redirected FROM.
		 * @param string $redirect_url the url being redirected TO.
		 * @return int $status_code
		 */
		$status_code = apply_filters( 'dwpb_redirect_status_code', 301, $current_url, $redirect_url );

		// Make sure we have a valid redirect status code, if not we set to 301.
		// helps to stop a wp_die in wp_redirect if the filtered value returns something invalid.
		if ( ! absint( $status_code ) || 300 > $status_code || 399 < $status_code ) {
			return 301;
		}

		return absint( $status_code );
	}

	/**
	 * Filter the safe redirect fallback to prevent front-end users
	 * in public redirects from being redirected to the admin url
	 * which is the WP core default for safe redirects.
	 *
	 * @since 0.5.0
	 * @param string $url the fallback url.
	 * @return string
	 */
	public function wp_safe_redirect_fallback( $url ) {

		if ( ! is_admin() ) {
			return home_url();
		}

		return $url;
	}

	/**
	 * Check what post types are supporting author archives.
	 *
	 * @since 0.5.0
	 * @return bool|array $post_types Either an array of post types or false.
	 */
	public function author_archive_post_types() {

		/**
		 * The post types supported on author archives.
		 *
		 * By default only posts are shown on author archives, if other post types are to appear
		 * on the author archives, pass them with this filter.
		 *
		 * @since 0.5.0
		 * @param array|bool $post_types an array of post type slugs for author archives, false to disable.
		 */
		$post_types = apply_filters( 'dwpb_author_archive_post_types', array() );

		if ( ! empty( $post_types ) ) {
			return $post_types;
		}

		// Return false if there are no supported post types.
		return false;
	}

	/**
	 * Check if we are disabling author archives.
	 *
	 * Will only return true if the filter is actively set to true
	 * AND there are valid post types to show on the author archives.
	 *
	 * @since 0.5.0
	 * @return bool
	 */
	public function disable_author_archives() {

		/**
		 * Disable the author archives.
		 *
		 * Because many plugins and themes use author archives for profile pages,
		 * the ability to disable the author archive defaults to false.
		 *
		 * @since 0.5.0
		 * @param bool $bool True to disable author archives.
		 * @return bool
		 */
		return (bool) apply_filters( 'dwpb_disable_author_archives', false );
	}

	/**
	 * Toggle the disable feed via this filter.
	 *
	 * @since 0.5.1
	 * @param object $post            Global post object.
	 * @param bool   $is_comment_feed True if the feed is a comment feed.
	 */
	public function disable_feeds( $post, $is_comment_feed = false ) {

		/**
		 * Toggle the disable feed via this filter.
		 *
		 * @since 0.4.0
		 * @param bool $bool True to cancel the feed, assuming it's a post feed.
		 * @param object $post Global post object.
		 * @param bool $is_comment_feed True if the feed is a comment feed.
		 */
		return (bool) apply_filters( 'dwpb_disable_feed', true, $post, $is_comment_feed );
	}

	/**
	 * Whether the plugin narrows comment queries, counts and comment requests.
	 *
	 * Checked inside each callback rather than when hooks are registered, because
	 * Disable Comments can load after this plugin.
	 *
	 * @since 0.5.7
	 * @return bool
	 */
	public function should_filter_comments() {

		if ( self::$unfiltered > 0 ) {
			return false;
		}

		$integrations = new Disable_Blog_Integrations();

		if ( $integrations->is_disable_comments_active() ) {
			return false;
		}

		/**
		 * Filter whether the plugin hides comments.
		 *
		 * When true, comments on posts are left out. Return false to leave comments to
		 * core.
		 *
		 * @since 0.5.7
		 * @param bool $filter True to hide comments on posts, false to leave them alone.
		 */
		return (bool) apply_filters( 'dwpb_filter_comment_queries', true );
	}

	/**
	 * The SQL condition a comment must meet to be returned.
	 *
	 * A comment without a parent post passes. Columns are qualified with the table
	 * names, because the query may already join the posts table without an alias.
	 *
	 * @since 0.5.7
	 * @return string
	 */
	public function comment_rule_sql() {

		global $wpdb;

		return $wpdb->prepare(
			"{$wpdb->comments}.comment_post_ID NOT IN ( SELECT ID FROM {$wpdb->posts} WHERE post_type = %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names.
			'post'
		);
	}

	/**
	 * Whether a comment's parent is a post.
	 *
	 * @since 0.5.7
	 * @param int $comment_id Comment ID.
	 * @return bool
	 */
	public function is_post_comment( $comment_id ) {

		// get_comment() falls back to the global comment for an empty ID.
		if ( (int) $comment_id <= 0 ) {
			return false;
		}

		$comment = get_comment( (int) $comment_id );

		// get_post_type() falls back to the global post for an empty ID.
		if ( ! $comment instanceof WP_Comment || (int) $comment->comment_post_ID <= 0 ) {
			return false;
		}

		return 'post' === get_post_type( (int) $comment->comment_post_ID );
	}
}
