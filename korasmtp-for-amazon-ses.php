<?php
/**
 * Plugin Name:       KoraSMTP – Amazon SES SMTP & API Mailer with Email Logs and Bounce Tracking
 * Description:       Sends WordPress emails through Amazon SES (SMTP or API): multiple connections with sender routing and fallback, email logs, dashboard, identities, alerts and SNS bounces/complaints.
 * Version:           1.3.3
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            SL Barrios
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       korasmtp-for-amazon-ses
 * Domain Path:       /languages
 *
 * KoraSMTP for Amazon SES is not affiliated with, endorsed or sponsored by Amazon.com, Inc. or Amazon Web Services, Inc.
 * Amazon Web Services, AWS and Amazon SES are trademarks of Amazon.com, Inc. or its affiliates.
 */

defined('ABSPATH') || exit;

// Another copy of this plugin (for example the folder used before the rename) is already loaded.
if (defined('ASES_VERSION')) {
    add_action('admin_notices', function () {
        if (current_user_can('activate_plugins')) {
            echo '<div class="notice notice-error"><p>'
                . esc_html__('KoraSMTP for Amazon SES is active twice. Deactivate and delete the older copy of the plugin.', 'korasmtp-for-amazon-ses')
                . '</p></div>';
        }
    });
    return;
}

define('ASES_VERSION', '1.3.3');
define('ASES_DB_VERSION', '1.1.0');
define('ASES_FILE', __FILE__);
define('ASES_DIR', plugin_dir_path(__FILE__));
define('ASES_URL', plugin_dir_url(__FILE__));
define('ASES_SLUG', 'korasmtp-for-amazon-ses');

spl_autoload_register(function ($class) {
    if (strpos($class, 'ASES_') !== 0) {
        return;
    }
    $file = ASES_DIR . 'includes/class-' . strtolower(str_replace('_', '-', substr($class, 5))) . '.php';
    if (is_readable($file)) {
        require_once $file;
    }
});

register_activation_hook(__FILE__, ['ASES_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['ASES_Activator', 'deactivate']);

add_action('plugins_loaded', function () {
    ASES_Plugin::instance()->boot();
});
