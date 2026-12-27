<?php
/**
 * @package DisableBlog
 */

require __DIR__ . '/../../vendor/autoload.php';

// WP_Mock keeps an ABSPATH that is already defined. The fixtures hold the
// wp-admin/includes/plugin.php that IntegrationsTest includes.
define( 'ABSPATH', __DIR__ . '/Support/fixtures/' );

WP_Mock::setUsePatchwork( true );

// Makes a WordPress function without a stub fail in every test. Otherwise it
// fails only until some earlier test has declared that function. Must run
// before bootstrap().
WP_Mock::activateStrictMode();
WP_Mock::bootstrap();

require __DIR__ . '/Support/WpPolyfills.php';
require __DIR__ . '/includes/TestCase.php';
require __DIR__ . '/includes/PluginLifecycleTestCase.php';

// Loaded once here, because several test files use them.
require __DIR__ . '/Support/fixtures/class-wp-post-stub.php';
require __DIR__ . '/Support/fixtures/class-public-query-double.php';

require __DIR__ . '/../../includes/functions.php';
require __DIR__ . '/../../includes/class-disable-blog-loader.php';
require __DIR__ . '/../../includes/class-disable-blog-i18n.php';
require __DIR__ . '/../../includes/class-disable-blog-integrations.php';
require __DIR__ . '/../../includes/class-disable-blog-activator.php';
require __DIR__ . '/../../includes/class-disable-blog-deactivator.php';

// Disable_Blog_Functions is left out, so that LoaderTest can show that the
// autoloader loads it.
require __DIR__ . '/../../includes/class-disable-blog-public.php';
require __DIR__ . '/../../includes/class-disable-blog-admin.php';
