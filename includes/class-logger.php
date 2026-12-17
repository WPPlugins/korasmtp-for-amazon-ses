<?php
defined('ABSPATH') || exit;

/*
 * This class reads and writes the plugin's own table ({prefix}ases_email_logs),
 * which has no WordPress API, so direct queries are required and results are
 * not cached (logs change on every email). The table name comes from
 * $wpdb->prefix plus a constant, and every WHERE clause is built only from
 * fixed SQL with placeholders; all values go through $wpdb->prepare().
 */
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

class ASES_Logger
{
    const STATUSES = ['pending', 'sent', 'failed', 'fallback', 'simulated', 'suppressed', 'delivered', 'bounced', 'complaint'];

    public static function table()
    {
        global $wpdb;
        return $wpdb->prefix . 'ases_email_logs';
    }

    public static function insert(array $row)
    {
        global $wpdb;
        $now = current_time('mysql');

        $wpdb->insert(self::table(), [
            'to_email'    => maybe_serialize(array_values((array) $row['to_email'])),
            'from_email'  => isset($row['from_email']) ? mb_substr((string) $row['from_email'], 0, 255) : '',
            'subject'     => mb_substr((string) $row['subject'], 0, 255),
            'body'        => (string) $row['body'],
            'headers'     => maybe_serialize($row['headers']),
            'attachments' => maybe_serialize(self::normalize_attachments($row['attachments'])),
            'status'      => $row['status'],
            'source'      => mb_substr((string) $row['source'], 0, 191),
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);

        return (int) $wpdb->insert_id;
    }

    public static function update($id, array $data)
    {
        global $wpdb;
        $data['updated_at'] = current_time('mysql');
        return $wpdb->update(self::table(), $data, ['id' => (int) $id]);
    }

    public static function get_field($id, $field)
    {
        global $wpdb;
        if (!in_array($field, ['resent_count'], true)) {
            return 0;
        }
        return (int) $wpdb->get_var($wpdb->prepare("SELECT `{$field}` FROM " . self::table() . " WHERE id = %d", $id));
    }

    public static function find($id, $raw = false)
    {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . self::table() . " WHERE id = %d", $id), ARRAY_A);
        return $row ? self::format($row, true, $raw) : null;
    }

    public static function find_by_message_id($message_id)
    {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT id, status, response FROM " . self::table() . " WHERE message_id = %s LIMIT 1", $message_id), ARRAY_A);
    }

    /**
     * Paginated list for the admin table.
     */
    public static function query(array $args)
    {
        global $wpdb;

        $per_page = min(100, max(5, (int) ($args['per_page'] ?? 20)));
        $page     = max(1, (int) ($args['page'] ?? 1));
        $where    = ['1=1'];
        $params   = [];

        if (!empty($args['status']) && in_array($args['status'], self::STATUSES, true)) {
            $where[]  = 'status = %s';
            $params[] = $args['status'];
        }
        if (!empty($args['connection'])) {
            $where[]  = 'connection = %s';
            $params[] = sanitize_key($args['connection']);
        }
        if (!empty($args['search'])) {
            $like     = '%' . $wpdb->esc_like($args['search']) . '%';
            $where[]  = '(subject LIKE %s OR to_email LIKE %s OR from_email LIKE %s OR message_id LIKE %s)';
            array_push($params, $like, $like, $like, $like);
        }
        if (!empty($args['date_from'])) {
            $where[]  = 'created_at >= %s';
            $params[] = sanitize_text_field($args['date_from']) . ' 00:00:00';
        }
        if (!empty($args['date_to'])) {
            $where[]  = 'created_at <= %s';
            $params[] = sanitize_text_field($args['date_to']) . ' 23:59:59';
        }

        $sql_where = implode(' AND ', $where);
        $table     = self::table();

        $count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}";
        $total     = (int) ($params ? $wpdb->get_var($wpdb->prepare($count_sql, $params)) : $wpdb->get_var($count_sql));

        $list_sql = "SELECT id, message_id, to_email, from_email, subject, status, response, source, connection, resent_count, created_at, attachments
                     FROM {$table} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d";
        $rows = $wpdb->get_results($wpdb->prepare($list_sql, array_merge($params, [$per_page, ($page - 1) * $per_page])), ARRAY_A);

        return [
            'items'    => array_map(function ($r) {
                return self::format($r, false);
            }, $rows),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => (int) ceil($total / $per_page),
        ];
    }

    public static function delete(array $ids)
    {
        global $wpdb;
        $ids = array_filter(array_map('intval', $ids));
        if (!$ids) {
            return 0;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        return (int) $wpdb->query($wpdb->prepare("DELETE FROM " . self::table() . " WHERE id IN ({$placeholders})", $ids));
    }

    public static function delete_all()
    {
        global $wpdb;
        return $wpdb->query("TRUNCATE TABLE " . self::table());
    }

    public static function prune($days)
    {
        global $wpdb;
        $days = (int) $days;
        if ($days <= 0) {
            return 0;
        }
        $cutoff = wp_date('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        $total  = 0;
        do {
            $deleted = (int) $wpdb->query($wpdb->prepare("DELETE FROM " . self::table() . " WHERE created_at < %s LIMIT 1000", $cutoff));
            $total  += $deleted;
        } while ($deleted === 1000);
        return $total;
    }

    /* ------------------------------------------------------------------ */
    /* Statistics                                                          */
    /* ------------------------------------------------------------------ */

    public static function counts($from = null, $to = null)
    {
        global $wpdb;
        $table = self::table();
        $sql   = "SELECT status, COUNT(*) AS total FROM {$table}";
        if ($from) {
            $sql .= $wpdb->prepare(" WHERE created_at BETWEEN %s AND %s", $from, $to);
        }
        $sql .= " GROUP BY status";

        $out = array_fill_keys(self::STATUSES, 0);
        foreach ((array) $wpdb->get_results($sql, ARRAY_A) as $r) {
            $out[$r['status']] = (int) $r['total'];
        }
        $out['total'] = array_sum($out);
        return $out;
    }

    public static function series($days)
    {
        global $wpdb;
        $days  = max(1, min(365, (int) $days));
        $now   = time();
        $start = wp_date('Y-m-d 00:00:00', $now - ($days - 1) * DAY_IN_SECONDS);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(created_at) AS day,
                    SUM(status IN ('sent','delivered','fallback')) AS sent,
                    SUM(status IN ('failed','bounced','complaint')) AS failed
             FROM " . self::table() . " WHERE created_at >= %s GROUP BY DATE(created_at)",
            $start
        ), ARRAY_A);

        $map = [];
        foreach ($rows as $r) {
            $map[$r['day']] = $r;
        }

        $series = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = wp_date('Y-m-d', $now - $i * DAY_IN_SECONDS);
            $series[] = [
                'date'   => $day,
                'sent'   => isset($map[$day]) ? (int) $map[$day]['sent'] : 0,
                'failed' => isset($map[$day]) ? (int) $map[$day]['failed'] : 0,
            ];
        }
        return $series;
    }

    /** 7x24 matrix of sends by weekday (0 = Monday) and hour. */
    public static function heatmap($days = 30)
    {
        global $wpdb;
        $start = wp_date('Y-m-d 00:00:00', time() - ($days - 1) * DAY_IN_SECONDS);
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT WEEKDAY(created_at) AS d, HOUR(created_at) AS h, COUNT(*) AS total
             FROM " . self::table() . " WHERE created_at >= %s GROUP BY d, h",
            $start
        ), ARRAY_A);
        $grid = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($rows as $r) {
            $grid[(int) $r['d']][(int) $r['h']] = (int) $r['total'];
        }
        return $grid;
    }

    /** Sent / failed totals per connection id. */
    public static function by_connection($days = 30)
    {
        global $wpdb;
        $start = wp_date('Y-m-d 00:00:00', time() - ($days - 1) * DAY_IN_SECONDS);
        $rows  = $wpdb->get_results($wpdb->prepare(
            "SELECT connection,
                    SUM(status IN ('sent','delivered','fallback')) AS sent,
                    SUM(status IN ('failed','bounced','complaint')) AS failed
             FROM " . self::table() . " WHERE created_at >= %s GROUP BY connection",
            $start
        ), ARRAY_A);
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['connection']] = ['sent' => (int) $r['sent'], 'failed' => (int) $r['failed']];
        }
        return $out;
    }

    public static function top_sources($days = 30)
    {
        global $wpdb;
        $start = wp_date('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        return $wpdb->get_results($wpdb->prepare(
            "SELECT source, COUNT(*) AS total FROM " . self::table() . " WHERE created_at >= %s GROUP BY source ORDER BY total DESC LIMIT 6",
            $start
        ), ARRAY_A);
    }

    public static function recent($limit = 6)
    {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, to_email, subject, status, created_at, from_email, source, connection, resent_count, response, message_id, attachments FROM " . self::table() . " ORDER BY id DESC LIMIT %d",
            $limit
        ), ARRAY_A);
        return array_map(function ($r) {
            return self::format($r, false);
        }, $rows);
    }

    /* ------------------------------------------------------------------ */

    private static function format(array $r, $full, $raw = false)
    {
        $to = maybe_unserialize($r['to_email']);
        $to = is_array($to) ? $to : array_filter([(string) $to]);

        $attachments = isset($r['attachments']) ? maybe_unserialize($r['attachments']) : [];
        $attachments = is_array($attachments) ? $attachments : [];

        $out = [
            'id'           => (int) $r['id'],
            'message_id'   => (string) $r['message_id'],
            'to'           => array_values($to),
            'from'         => (string) $r['from_email'],
            'subject'      => (string) $r['subject'],
            'status'       => (string) $r['status'],
            'response'     => (string) $r['response'],
            'source'       => (string) $r['source'],
            'connection'   => isset($r['connection']) ? (string) $r['connection'] : '',
            'resent_count' => (int) $r['resent_count'],
            'created_at'   => (string) $r['created_at'],
            'attachments_count' => count($attachments),
        ];

        if ($full) {
            $headers = maybe_unserialize($r['headers']);
            $out['headers']     = $raw ? $headers : self::headers_as_lines($headers);
            $out['body']        = (string) $r['body'];
            $out['is_html']     = self::looks_html($out['body'], $headers);
            $out['attachments'] = $raw ? $attachments : array_map(function ($file) {
                return [
                    'name'   => is_string($file) ? basename($file) : __('(in memory)', 'korasmtp-for-amazon-ses'),
                    'exists' => is_string($file) && is_readable($file),
                ];
            }, $attachments);
            $out['updated_at']  = (string) $r['updated_at'];
            if ($raw) {
                $out['to_raw'] = $out['to'];
            }
        }

        return $out;
    }

    private static function headers_as_lines($headers)
    {
        if (is_string($headers)) {
            $headers = preg_split('/\r\n|\r|\n/', $headers);
        }
        $lines = [];
        foreach ((array) $headers as $k => $v) {
            if (is_array($v)) {
                $v = implode(', ', $v);
            }
            $lines[] = is_string($k) ? $k . ': ' . $v : (string) $v;
        }
        return array_values(array_filter($lines));
    }

    private static function looks_html($body, $headers)
    {
        foreach ((array) (is_string($headers) ? preg_split('/\r\n|\n/', $headers) : $headers) as $k => $h) {
            $line = is_string($k) ? $k . ': ' . (is_array($h) ? implode(',', $h) : $h) : (string) $h;
            if (stripos($line, 'content-type') !== false && stripos($line, 'text/html') !== false) {
                return true;
            }
        }
        return $body !== wp_strip_all_tags($body);
    }

    private static function normalize_attachments($attachments)
    {
        if (is_string($attachments)) {
            $attachments = preg_split('/\r\n|\r|\n/', $attachments);
        }
        $out = [];
        foreach ((array) $attachments as $file) {
            if (is_string($file) && $file !== '') {
                $out[] = $file;
            }
        }
        return $out;
    }
}
