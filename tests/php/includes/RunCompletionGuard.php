<?php
/**
 * PHPUnit extension that fails a run which stops before its last test.
 *
 * @package DisableBlog
 */

use PHPUnit\Runner\AfterLastTestHook;
use PHPUnit\Runner\BeforeFirstTestHook;

/**
 * PHPUnit 9 exits with code 0 when the code under test reaches a real `exit`, so a redirect
 * that no longer throws its test exception would end the run early and still pass in CI.
 *
 * Registered in phpunit.xml.dist. Tests run in a separate process don't load extensions, but
 * PHPUnit already reports an `exit` in one of those as an error.
 */
class RunCompletionGuard implements BeforeFirstTestHook, AfterLastTestHook {

	/**
	 * Whether PHPUnit got past the last test.
	 *
	 * @var bool
	 */
	private $finished = false;

	/**
	 * Watches for the process ending while tests are still running.
	 *
	 * @return void
	 */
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

	/**
	 * Records that every test ran.
	 *
	 * @return void
	 */
	public function executeAfterLastTest(): void {
		$this->finished = true;
	}
}
