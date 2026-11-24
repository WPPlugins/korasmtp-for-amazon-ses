<?php
defined('ABSPATH') || exit;

/**
 * Failure alerts on every enabled channel (email via PHP mail(), Slack,
 * Discord, Telegram, Pushover, generic webhook) and the email summary.
 */
class ASES_Alerts
{
    private static $queue = [];

    const CHANNELS = ['email', 'slack', 'discord', 'telegram', 'pushover', 'webhook'];

    public static function init()
    {
        add_action('shutdown', [__CLASS__, 'flush']);
    }

    public static function queue_failure(array $failure)
    {
        if (ASES_Settings::get('alerts.enabled')) {
            self::$queue[] = $failure;
        }
    }

    /** Runs at shutdown so alerts never run inside a failing wp_mail(). */
    public static function flush()
    {
        if (!self::$queue) {
            return;
        }
        $throttle = max(0, (int) ASES_Settings::get('alerts.throttle')) * MINUTE_IN_SECONDS;
        if ($throttle && get_transient('ases_alert_lock')) {
            update_option('ases_alert_suppressed', (int) get_option('ases_alert_suppressed', 0) + count(self::$queue), false);
            self::$queue = [];
            return;
        }

        $failures    = self::$queue;
        self::$queue = [];
        $skipped     = (int) get_option('ases_alert_suppressed', 0);
        delete_option('ases_alert_suppressed');

        if ($throttle) {
            set_transient('ases_alert_lock', 1, $throttle);
        }
        self::send($failures, $skipped);
    }

    /**
     * @param string|null $only Send only to this channel (tests).
     * @return array channel => bool
     */
    public static function send(array $failures, $skipped = 0, $is_test = false, $only = null)
    {
        $a     = ASES_Settings::get('alerts');
        $site  = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $logs  = ASES_Admin::url('logs');
        $title = $is_test
            /* translators: %s: value */
            ? sprintf(__('[%s] KoraSMTP for Amazon SES alert test', 'korasmtp-for-amazon-ses'), $site)
            /* translators: %s: value */
            : sprintf(_n('[%s] An email failed to send', '[%s] Several emails failed to send', count($failures), 'korasmtp-for-amazon-ses'), $site);

        $lines = [];
        foreach ($failures as $f) {
            $lines[] = sprintf(
                "• %s → %s%s\n  %s",
                $f['subject'] !== '' ? $f['subject'] : __('(no subject)', 'korasmtp-for-amazon-ses'),
                implode(', ', (array) $f['to']),
                !empty($f['connection']) ? ' (' . $f['connection'] . ')' : '',
                $f['error']
            );
        }
        $text = implode("\n", $lines);
        if ($skipped) {
            /* translators: %d: number */
            $text .= "\n\n" . sprintf(__('Also, %d failures were skipped because of the alert limit.', 'korasmtp-for-amazon-ses'), $skipped);
        }

        $results = [];
        $want    = function ($ch) use ($a, $only) {
            return $only ? $only === $ch : !empty($a[$ch . '_enabled']);
        };

        if ($want('email') && is_email($a['email'])) {
            $results['email'] = ASES_Mailer::send_via_php_mail([
                'to'      => $a['email'],
                'subject' => $title,
                'message' => $title . "\n\n" . $text . "\n\n" . __('View email logs:', 'korasmtp-for-amazon-ses') . ' ' . $logs,
                'headers' => ['Content-Type: text/plain; charset=UTF-8'],
            ]);
        }
        if ($want('slack') && $a['slack_url']) {
            $results['slack'] = self::post_json($a['slack_url'], ['text' => "*{$title}*\n{$text}\n<{$logs}|" . __('Open logs', 'korasmtp-for-amazon-ses') . '>']);
        }
        if ($want('discord') && $a['discord_url']) {
            $results['discord'] = self::post_json($a['discord_url'], ['content' => mb_substr("**{$title}**\n{$text}\n{$logs}", 0, 1990)]);
        }
        if ($want('telegram') && $a['telegram_token'] && $a['telegram_chat']) {
            $results['telegram'] = self::post_json('https://api.telegram.org/bot' . $a['telegram_token'] . '/sendMessage', [
                'chat_id'                  => $a['telegram_chat'],
                'text'                     => mb_substr("{$title}\n\n{$text}\n\n{$logs}", 0, 4000),
                'disable_web_page_preview' => true,
            ]);
        }
        if ($want('pushover') && $a['pushover_token'] && $a['pushover_user']) {
            $res = wp_remote_post('https://api.pushover.net/1/messages.json', [
                'timeout' => 10,
                'body'    => [
                    'token'     => $a['pushover_token'],
                    'user'      => $a['pushover_user'],
                    'title'     => mb_substr($title, 0, 250),
                    'message'   => mb_substr($text, 0, 1000),
                    'url'       => $logs,
                    'url_title' => __('Open logs', 'korasmtp-for-amazon-ses'),
                ],
            ]);
            $results['pushover'] = !is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200;
        }
        if ($want('webhook') && $a['webhook_url']) {
            $results['webhook'] = self::post_json($a['webhook_url'], [
                'event'    => $is_test ? 'test' : 'email_failed',
                'site'     => home_url(),
                'title'    => $title,
                'failures' => $failures,
                'skipped'  => $skipped,
                'logs_url' => $logs,
            ]);
        }

        return $results;
    }

    /** Chats that recently wrote to the bot, to help find the chat ID. */
    public static function telegram_chats($token)
    {
        $res = wp_remote_get('https://api.telegram.org/bot' . rawurlencode($token) . '/getUpdates', ['timeout' => 10]);
        if (is_wp_error($res)) {
            return $res;
        }
        $json = json_decode(wp_remote_retrieve_body($res), true);
        if (empty($json['ok'])) {
            return new WP_Error('ases_telegram', isset($json['description']) ? $json['description'] : __('Invalid Telegram token.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
        }
        $chats = [];
        foreach ((array) $json['result'] as $u) {
            $m = $u['message'] ?? ($u['channel_post'] ?? ($u['my_chat_member'] ?? null));
            if (!empty($m['chat']['id'])) {
                $c = $m['chat'];
                $chats[$c['id']] = [
                    'id'   => (string) $c['id'],
                    'name' => $c['title'] ?? trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: ($c['username'] ?? ''),
                    'type' => $c['type'] ?? '',
                ];
            }
        }
        return array_values($chats);
    }

    private static function post_json($url, array $payload)
    {
        $res = wp_remote_post($url, [
            'headers' => ['Content-Type' => 'application/json'],
            'body'    => wp_json_encode($payload),
            'timeout' => 10,
        ]);
        return !is_wp_error($res) && wp_remote_retrieve_response_code($res) < 300;
    }

    /* ------------------------------------------------------------------ */
    /* Summary                                                             */
    /* ------------------------------------------------------------------ */

    public static function maybe_send_summary()
    {
        $a = ASES_Settings::get('alerts');
        if (!$a['summary'] || !is_email($a['email'])) {
            return;
        }
        if ($a['summary_freq'] === 'weekly' && strtolower(current_time('D')) !== $a['summary_day']) {
            return;
        }
        self::send_summary($a['summary_freq'] === 'daily' ? 1 : 7);
    }

    public static function send_summary($days = 7)
    {
        $email = ASES_Settings::get('alerts.email');
        if (!is_email($email)) {
            return false;
        }

        $now    = time();
        $from   = wp_date('Y-m-d 00:00:00', $now - $days * DAY_IN_SECONDS);
        $to     = wp_date('Y-m-d 23:59:59', $now - DAY_IN_SECONDS);
        $counts = ASES_Logger::counts($from, $to);
        $site   = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $label  = $days === 1 ? __('Daily email summary', 'korasmtp-for-amazon-ses') : __('Weekly email summary', 'korasmtp-for-amazon-ses');

        $rows = [
            __('Total logged', 'korasmtp-for-amazon-ses') => $counts['total'],
            __('Sent', 'korasmtp-for-amazon-ses')          => $counts['sent'] + $counts['delivered'] + $counts['fallback'],
            __('Delivered (SNS)', 'korasmtp-for-amazon-ses')  => $counts['delivered'],
            __('Via fallback', 'korasmtp-for-amazon-ses')      => $counts['fallback'],
            __('Failed', 'korasmtp-for-amazon-ses')          => $counts['failed'],
            __('Bounces', 'korasmtp-for-amazon-ses')           => $counts['bounced'],
            __('Complaints', 'korasmtp-for-amazon-ses')            => $counts['complaint'],
        ];

        $conns = ASES_Settings::connections();
        $per   = [];
        foreach (ASES_Logger::by_connection($days) as $id => $c) {
            $per[] = [isset($conns[$id]) ? $conns[$id]['title'] : ($id === 'php_mail' ? 'PHP mail()' : ($id ?: '—')), $c['sent'], $c['failed']];
        }

        $td  = 'style="padding:8px 0;border-bottom:1px solid #EAECF0"';
        $html = '<div style="font-family:-apple-system,Segoe UI,Roboto,sans-serif;max-width:560px;margin:0 auto;color:#11171D">';
        $html .= '<h2 style="font-size:18px">' . esc_html($label . ' — ' . $site) . '</h2>';
        $html .= '<p style="color:#565865">' . esc_html(substr($from, 0, 10) . ' → ' . substr($to, 0, 10)) . '</p><table style="width:100%;border-collapse:collapse">';
        foreach ($rows as $l => $v) {
            $html .= '<tr><td ' . $td . '>' . esc_html($l) . '</td><td ' . $td . ' align="right"><strong>' . (int) $v . '</strong></td></tr>';
        }
        $html .= '</table>';
        if ($per) {
            $html .= '<h3 style="font-size:15px;margin-top:24px">' . esc_html__('By connection', 'korasmtp-for-amazon-ses') . '</h3><table style="width:100%;border-collapse:collapse">';
            $html .= '<tr><th align="left" ' . $td . '>' . esc_html__('Connection', 'korasmtp-for-amazon-ses') . '</th><th align="right" ' . $td . '>' . esc_html__('Sent', 'korasmtp-for-amazon-ses') . '</th><th align="right" ' . $td . '>' . esc_html__('Failed', 'korasmtp-for-amazon-ses') . '</th></tr>';
            foreach ($per as $p) {
                $html .= '<tr><td ' . $td . '>' . esc_html($p[0]) . '</td><td ' . $td . ' align="right">' . (int) $p[1] . '</td><td ' . $td . ' align="right">' . (int) $p[2] . '</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '<p style="margin-top:24px"><a href="' . esc_url(ASES_Admin::url()) . '">' . esc_html__('Open KoraSMTP for Amazon SES', 'korasmtp-for-amazon-ses') . '</a></p></div>';

        return wp_mail($email, sprintf('[%s] %s', $site, $label), $html, ['Content-Type: text/html; charset=UTF-8']);
    }
}
