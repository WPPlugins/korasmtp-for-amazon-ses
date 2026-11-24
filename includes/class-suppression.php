<?php
defined('ABSPATH') || exit;

/*
 * This class reads and writes the plugin's own table ({prefix}ases_suppressions),
 * which has no WordPress API, so direct queries are required and results are
 * not cached (the list changes with every SNS event). The table name comes from
 * $wpdb->prefix plus a constant, and every WHERE clause is built only from
 * fixed SQL with placeholders; all values go through $wpdb->prepare().
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

/**
 * Local suppression list: addresses that hard-bounced, complained, or were
 * added manually. Sending to them is skipped to protect the SES reputation.
 */
class ASES_Suppression
{
    private static $memo = [];

    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ases_suppressions';
    }

    public static function is_suppressed($email)
    {
        global $wpdb;
        $email = strtolower(trim($email));
        if ($email === '') {
            return false;
        }
        if (!array_key_exists($email, self::$memo)) {
            self::$memo[$email] = (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM " . self::table() . " WHERE email = %s", $email));
        }
        return self::$memo[$email];
    }

    public static function add($email, $reason = 'manual', $details = '')
    {
        global $wpdb;
        $email = strtolower(sanitize_email($email));
        if (!is_email($email)) {
            return new WP_Error('ases_bad_email', __('Invalid email.', 'korasmtp-for-amazon-ses'));
        }
        $wpdb->replace(self::table(), [
            'email'      => $email,
            'reason'     => sanitize_key($reason),
            'details'    => mb_substr((string) $details, 0, 2000),
            'created_at' => current_time('mysql'),
        ]);
        self::$memo[$email] = true;
        return true;
    }

    public static function remove(array $emails)
    {
        global $wpdb;
        $n = 0;
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            $n += (int) $wpdb->delete(self::table(), ['email' => $email]);
            unset(self::$memo[$email]);
        }
        return $n;
    }

    public static function query($search = '', $page = 1, $per_page = 20)
    {
        global $wpdb;
        $table  = self::table();
        $where  = '1=1';
        $params = [];
        if ($search !== '') {
            $where    = 'email LIKE %s';
            $params[] = '%' . $wpdb->esc_like($search) . '%';
        }
        $count = "SELECT COUNT(*) FROM {$table} WHERE {$where}";
        $total = (int) ($params ? $wpdb->get_var($wpdb->prepare($count, $params)) : $wpdb->get_var($count));
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT email, reason, details, created_at FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT %d OFFSET %d",
            array_merge($params, [$per_page, ($page - 1) * $per_page])
        ), ARRAY_A);

        return ['items' => $rows, 'total' => $total, 'page' => $page, 'pages' => (int) ceil($total / $per_page)];
    }

    public static function count()
    {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM " . self::table());
    }
}
