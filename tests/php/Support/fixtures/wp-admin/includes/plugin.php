<?php
/**
 * Included by the isolated test in IntegrationsTest, which points ABSPATH at
 * this directory.
 *
 * @package DisableBlog
 */

function is_plugin_active( $plugin ) {
	return 'fixture-plugin/fixture-plugin.php' === $plugin;
}
