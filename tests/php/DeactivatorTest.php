<?php
/**
 * @package DisableBlog
 */

/**
 * Records the call to terminate(), which would otherwise end the test run.
 */
class DeactivatorTerminateSpy extends Disable_Blog_Deactivator {

	/**
	 * @var bool
	 */
	public static $terminated = false;

	protected static function terminate() {
		self::$terminated = true;
	}
}

/**
 * @covers Disable_Blog_Deactivator
 */
class DeactivatorTest extends PluginLifecycleTestCase {

	protected function target_class(): string {
		return Disable_Blog_Deactivator::class;
	}

	protected function terminate_spy_class(): string {
		return DeactivatorTerminateSpy::class;
	}

	protected function lifecycle_method(): string {
		return 'deactivate';
	}

	protected function single_nonce_action_prefix(): string {
		return 'deactivate-plugin_';
	}

	protected function single_action_value(): string {
		return 'deactivate';
	}

	protected function bulk_action_value(): string {
		return 'deactivate-selected';
	}
}
