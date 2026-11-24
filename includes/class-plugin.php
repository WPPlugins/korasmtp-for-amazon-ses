<?php
defined('ABSPATH') || exit;

class ASES_Plugin
{
    private static $instance = null;

    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function boot()
    {
        ASES_Activator::maybe_upgrade();

        ASES_Mailer::init();
        ASES_Alerts::init();
        ASES_Cron::init();
        ASES_Rest::init();

        if (is_admin()) {
            ASES_Admin::init();
        }

        if (defined('WP_CLI') && WP_CLI) {
            WP_CLI::add_command('ses-smtp', 'ASES_Cli');
        }

        add_action('wp_initialize_site', function ($site) {
            switch_to_blog($site->blog_id);
            ASES_Activator::install();
            restore_current_blog();
        }, 20);
    }
}
