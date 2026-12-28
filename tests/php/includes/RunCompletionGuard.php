<?php
/**
 * @package DisableBlog
 */

use PHPUnit\Runner\AfterLastTestHook;
use PHPUnit\Runner\BeforeFirstTestHook;

/**
 * PHPUnit 9 exits with code 0 when the code under test reaches a real `exit`,
 * so a run that ends early would still pass in CI. Isolated tests don't load
 * extensions, but PHPUnit already reports an `exit` in those as an error.
 */
class RunCompletionGuard implements BeforeFirstTestHook, AfterLastTestHook {

	/**
	 * @var bool
	 */
	private $finished = false;

	public function executeBeforeFirstTest(): void {
		register_shutdown_function(
			function () {
				if ( ! $this->finished ) {
					echo PHP_EOL, 'The code under test ended the process before the last test ran.', PHP_EOL;
					exit( 1 );
				}
			}
		);
	}

	public function executeAfterLastTest(): void {
		$this->finished = true;
	}
}
