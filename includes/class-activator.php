<?php
defined('ABSPATH') || exit;

class ASES_Activator
{
    public static function activate($network_wide = false)
    {
        if (is_multisite() && $network_wide) {
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
                switch_to_blog($site_id);
                self::install();
                restore_current_blog();
            }
            return;
        }
        self::install();
    }

    public static function install()
    {
        self::create_tables();
        if (false === get_option(ASES_Settings::OPTION)) {
            add_option(ASES_Settings::OPTION, ASES_Settings::defaults(), '', false);
        }
        update_option('ases_db_version', ASES_DB_VERSION, false);
        ASES_Cron::schedule();
    }

    public static function maybe_upgrade()
    {
        if (get_option('ases_db_version') !== ASES_DB_VERSION) {
            self::install();
        }
    }

    public static function create_tables()
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $logs    = ASES_Logger::table();
        $supp    = ASES_Suppression::table();

        dbDelta("CREATE TABLE {$logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            message_id VARCHAR(191) NULL,
            to_email TEXT NULL,
            from_email VARCHAR(255) NULL,
            subject VARCHAR(255) NULL,
            body LONGTEXT NULL,
            headers LONGTEXT NULL,
            attachments LONGTEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            response TEXT NULL,
            source VARCHAR(191) NULL,
            connection VARCHAR(64) NULL,
            resent_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY created_at_status (created_at,status),
            KEY message_id (message_id)
        ) {$charset};");

        dbDelta("CREATE TABLE {$supp} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            email VARCHAR(191) NOT NULL,
            reason VARCHAR(30) NOT NULL DEFAULT 'manual',
            details TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY email (email)
        ) {$charset};");
    }

    public static function deactivate()
    {
        ASES_Cron::unschedule();
    }
}
