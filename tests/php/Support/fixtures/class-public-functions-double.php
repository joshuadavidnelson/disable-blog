<?php
/**
 * @package DisableBlog
 */

class Disable_Blog_Public_Functions_Double extends Disable_Blog_Functions {

	/**
	 * @var bool
	 */
	public $disable_author_archives_return = false;

	/**
	 * @var array|bool
	 */
	public $author_archive_post_types_return = false;

	/**
	 * @var bool
	 */
	public $disable_feeds_return = false;

	/**
	 * @var string[]
	 */
	public $redirect_calls = array();

	public function disable_author_archives() {
		return $this->disable_author_archives_return;
	}

	public function author_archive_post_types() {
		return $this->author_archive_post_types_return;
	}

	public function disable_feeds( $post, $is_comment_feed = false ) {
		return $this->disable_feeds_return;
	}

	public function redirect( $redirect_url ) {
		$this->redirect_calls[] = $redirect_url;
	}
}
