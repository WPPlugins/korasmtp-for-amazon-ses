<?php
/**
 * Removes all plugin data when the plugin is deleted from WordPress.
 * Define ASES_KEEP_DATA as true in wp-config.php to keep it.
 */
defined('WP_UNINSTALL_PLUGIN') || exit;

if (defined('ASES_KEEP_DATA') && ASES_KEEP_DATA) {
    return;
}

function ases_uninstall_site()
{
    global $wpdb;
    // Removing the plugin's own tables and transients on uninstall needs direct queries; there is no WordPress API for it.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}ases_email_logs");
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}ases_suppressions");
    foreach (['ases_settings', 'ases_db_version', 'ases_sns_events', 'ases_alert_suppressed', 'ases_connection_health', 'ases_review'] as $option) {
        delete_option($option);
    }
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_ases\_account\_%' OR option_name LIKE '\_transient\_timeout\_ases\_account\_%' OR option_name LIKE '\_transient\_ases\_sns\_cert\_%' OR option_name LIKE '\_transient\_timeout\_ases\_sns\_cert\_%'");
    // phpcs:enable
    delete_transient('ases_alert_lock');
    wp_clear_scheduled_hook('ases_daily_tasks');
}

if (is_multisite()) {
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $ases_site_id) {
        switch_to_blog($ases_site_id);
        ases_uninstall_site();
        restore_current_blog();
    }
} else {
    ases_uninstall_site();
}
