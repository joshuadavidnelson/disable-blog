<?php
/**
 * @package DisableBlog
 */

class Disable_Blog_Admin_Functions_Double extends Disable_Blog_Functions {

	/**
	 * @var string[]
	 */
	public $redirect_calls = array();

	public function redirect( $redirect_url ) {
		$this->redirect_calls[] = $redirect_url;
	}
}
