# Install & Activate

Disable Blog needs WordPress 5.9 or later and PHP 7.4 or later.

### Install & Activate via WordPress Plugins Screen

1. From the WordPress admin screen, navigate to "Plugins."
2. Click on the "Add Plugin" button ("Add New Plugin" or "Add New" in older versions of WordPress).
3. In the Search bar enter `Disable Blog`.
4. Find the plugin in the results and click "Install Now."
5. After installation, activate the plugin by clicking "Activate."

### Install via FTP

1. Download the most current version of the plugin from the WP repository or GitHub release.
2. Access your site's FTP using the tool of your choice, such as FileZilla or Cyberduck.
3. Unzip the plugin files and upload the `disable-blog` plugin folder into your `wp-content/plugins/` folder.
4. From the WordPress admin screen, navigate to "Plugins."
5. Find the plugin and click "activate."

### Install & Activate via WP CLI

Install the plugin with wp-cli:

{% code overflow="wrap" %}
```bash
wp plugin install disable-blog
```
{% endcode %}

Activate the plugin with wp-cli:

{% code overflow="wrap" %}
```bash
wp plugin activate disable-blog
```
{% endcode %}

### Install via Composer

To add this plugin to your project as a dependency using Composer, use [wpackagist](https://wpackagist.org/).

Run this command:

{% code overflow="wrap" %}
```bash
composer require wpackagist-plugin/disable-blog
```
{% endcode %}

That command assumes wpackagist is already registered as a repository in your project.
If it is not, add it to your `composer.json` along with the plugin:

{% code overflow="wrap" %}
```json
{
    "repositories": [
        {
            "type": "composer",
            "url": "https://wpackagist.org"
        }
    ],
    "require": {
        "wpackagist-plugin/disable-blog": "^0.5"
    }
}
```
{% endcode %}

### Next step

Activating Disable Blog is not enough on its own. The plugin needs a static front page to redirect visitors to, or its page redirects will not work. See [Setting Up Your Site](setting-up.md) to finish the setup.
