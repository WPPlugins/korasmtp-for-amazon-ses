<?php
defined('ABSPATH') || exit;

class ASES_Cron
{
    const DAILY = 'ases_daily_tasks';

    public static function init()
    {
        add_action(self::DAILY, [__CLASS__, 'daily']);
    }

    public static function schedule()
    {
        if (!wp_next_scheduled(self::DAILY)) {
            wp_schedule_event(strtotime('tomorrow 03:00') ?: time(), 'daily', self::DAILY);
        }
    }

    public static function unschedule()
    {
        wp_clear_scheduled_hook(self::DAILY);
    }

    public static function daily()
    {
        ASES_Logger::prune((int) ASES_Settings::get('general.log_retention'));

        ASES_Alerts::maybe_send_summary();
    }
}
