<?php
/**
 * @package DisableBlog
 */

/**
 * Records the call to terminate(), which would otherwise end the test run.
 */
class ActivatorTerminateSpy extends Disable_Blog_Activator {

	/**
	 * @var bool
	 */
	public static $terminated = false;

	protected static function terminate() {
		self::$terminated = true;
	}
}

/**
 * @covers Disable_Blog_Activator
 */
class ActivatorTest extends PluginLifecycleTestCase {

	protected function target_class(): string {
		return Disable_Blog_Activator::class;
	}

	protected function terminate_spy_class(): string {
		return ActivatorTerminateSpy::class;
	}

	protected function lifecycle_method(): string {
		return 'activate';
	}

	protected function single_nonce_action_prefix(): string {
		return 'activate-plugin_';
	}

	protected function single_action_value(): string {
		return 'activate';
	}

	protected function bulk_action_value(): string {
		return 'activate-selected';
	}
}
