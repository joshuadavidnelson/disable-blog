# Plugin Integrations

Disable Blog has one built-in integration, for WooCommerce. It is automatic, and there is nothing to configure. [Disable Comments](https://wordpress.org/plugins/disable-comments/) works alongside Disable Blog without one.

### Disable Comments

The two plugins cover different post types, so you can run them together.

* Disable Blog hides comments on posts, whether or not Disable Comments is active.
* Disable Comments decides about every other post type, such as pages.

Disable Blog removes the Comments screen and Settings > Discussion only when no post type other than `post` supports comments. It checks that itself, so both stay if Disable Comments leaves comments on for pages, for example.

### WooCommerce

On WooCommerce 2.6.2 or earlier, Disable Blog adjusts the format of the site-wide comment count so those versions can read it. Later releases need no adjustment.

### Writing your own integration

`Disable_Blog_Integrations` is a small class of plugin-detection helpers, the same class behind the WooCommerce integration above. Its `is_plugin_active()` method wraps WordPress's own `is_plugin_active()` function, loading `wp-admin/includes/plugin.php` first if it is not already available, since that function does not normally exist outside `wp-admin`. `is_woocommerce_active()` builds on that method, checking WooCommerce's plugin path and, as a fallback, whether WooCommerce itself has loaded.

The WooCommerce setup lives in `plugin_integrations()` on the main plugin class, which runs once when Disable Blog boots. There is no formal registration API for third-party integrations. The supported way to make Disable Blog aware of another plugin is the same filters covered in [Hooks, Filters, and Actions](hooks-filters-and-actions.md), combined with your own `is_plugin_active()` check.

For example, to stop Disable Blog hiding comments on posts whenever some other comment-management plugin is active, add this as an [MU plugin](https://wordpress.org/documentation/article/must-use-plugins/). It does not work from a theme's `functions.php` file, because themes load after `plugins_loaded` has run:

{% code overflow="wrap" %}
```php
function my_dwpb_defer_to_comments_plugin() {
    if ( ! function_exists( 'is_plugin_active' ) ) {
        include_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    if ( is_plugin_active( 'some-other-comments-plugin/plugin.php' ) ) {
        add_filter( 'dwpb_filter_comment_queries', '__return_false' );
    }
}
// Priority 5 so this runs before Disable Blog's own setup, which hooks
// 'plugins_loaded' at the default priority of 10.
add_action( 'plugins_loaded', 'my_dwpb_defer_to_comments_plugin', 5 );
```
{% endcode %}

Swap in the real path of the plugin you need to detect, and swap the filter for whichever behavior in [Hooks, Filters, and Actions](hooks-filters-and-actions.md) you want to switch off.
