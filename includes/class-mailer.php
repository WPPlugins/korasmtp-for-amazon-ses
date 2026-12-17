<?php
defined('ABSPATH') || exit;

/**
 * Routes wp_mail() through Amazon SES and records every send.
 *
 *   wp_mail (filter)   -> capture():   own PHPMailer instance, suppression, log "pending"
 *   pre_wp_mail        -> pre_send():  simulation / all-suppressed short-circuit
 *   phpmailer_init     -> configure(): pick connection by From address, plan fallback
 *   PHPMailer::send    -> ASES_Transport_Mailer::asesSend(): SMTP or API, then fallback
 *   wp_mail_succeeded  -> succeeded(): "sent" + SES Message-ID + connection used
 *   wp_mail_failed     -> failed():    "failed" + alerts
 */
class ASES_Mailer
{
    private static $current = null;
    private static $plan = null;
    private static $bypass = false;
    private static $skip_log = false;
    private static $resend_id = null;
    private static $debug = null;
    private static $force_real = false;
    private static $force_connection = null;

    const SES_HEADERS = ['x-ses-configuration-set', 'x-ses-message-tags'];

    public static function init()
    {
        add_filter('wp_mail', [__CLASS__, 'capture'], PHP_INT_MAX);
        add_filter('pre_wp_mail', [__CLASS__, 'pre_send'], PHP_INT_MAX, 2);
        add_action('phpmailer_init', [__CLASS__, 'configure'], PHP_INT_MAX);
        add_action('wp_mail_succeeded', [__CLASS__, 'succeeded']);
        add_action('wp_mail_failed', [__CLASS__, 'failed']);
    }

    private static function active()
    {
        return ASES_Settings::get('general.enabled') && ASES_Settings::connections();
    }

    /* ------------------------------------------------------------------ */
    /* wp_mail filter                                                      */
    /* ------------------------------------------------------------------ */

    public static function capture($atts)
    {
        if (self::$skip_log || !is_array($atts)) {
            return $atts;
        }

        if (self::active() || self::$bypass) {
            self::ensure_phpmailer();
        }

        $suppressed = [];
        if (self::active() && ASES_Settings::get('sns.apply_suppression') && !empty($atts['to'])) {
            $to   = is_array($atts['to']) ? $atts['to'] : explode(',', (string) $atts['to']);
            $keep = [];
            foreach ($to as $address) {
                $address = trim($address);
                if ($address === '') {
                    continue;
                }
                if (ASES_Suppression::is_suppressed(self::extract_email($address))) {
                    $suppressed[] = $address;
                } else {
                    $keep[] = $address;
                }
            }
            if ($suppressed) {
                $atts['to'] = $keep;
            }
        }

        $log_id = 0;
        if (ASES_Settings::get('general.log_emails')) {
            if (self::$resend_id) {
                $log_id = (int) self::$resend_id;
                ASES_Logger::update($log_id, [
                    'status'       => 'pending',
                    'response'     => '',
                    'resent_count' => ASES_Logger::get_field($log_id, 'resent_count') + 1,
                ]);
            } else {
                $log_id = ASES_Logger::insert([
                    'to_email'    => self::recipients_for_log($atts, $suppressed),
                    'subject'     => isset($atts['subject']) ? (string) $atts['subject'] : '',
                    'body'        => ASES_Settings::get('general.store_body') && isset($atts['message']) ? (string) $atts['message'] : '',
                    'headers'     => isset($atts['headers']) ? $atts['headers'] : [],
                    'attachments' => isset($atts['attachments']) ? $atts['attachments'] : [],
                    'status'      => 'pending',
                    'source'      => self::detect_source(),
                ]);
            }
        }

        self::$current = ['log_id' => $log_id, 'atts' => $atts, 'suppressed' => $suppressed];

        return $atts;
    }

    /** Makes wp_mail() use our PHPMailer subclass (it accepts any PHPMailer instance). */
    private static function ensure_phpmailer()
    {
        global $phpmailer;
        if (!($phpmailer instanceof ASES_Transport_Mailer)) {
            // wp_mail() reuses the global $phpmailer if it is a PHPMailer instance; giving it our
            // subclass is how SES routing and fallback are applied. WordPress documents this global.
            $phpmailer = new ASES_Transport_Mailer(true); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        } elseif ($phpmailer->Mailer === 'ases') {
            // The instance persists between sends; start from WordPress' default.
            $phpmailer->isMail();
            $phpmailer->ases_plan = null;
        }
    }

    /* ------------------------------------------------------------------ */
    /* pre_wp_mail                                                         */
    /* ------------------------------------------------------------------ */

    public static function pre_send($return, $atts)
    {
        if (self::$skip_log) {
            return $return;
        }
        $log_id = self::$current ? self::$current['log_id'] : 0;

        if ($return !== null) {
            self::finish($log_id, $return ? 'sent' : 'failed', __('Handled by another plugin (pre_wp_mail).', 'korasmtp-for-amazon-ses'));
            return $return;
        }

        if (self::$current && self::$current['suppressed'] && empty($atts['to'])) {
            self::finish($log_id, 'suppressed', sprintf(
                /* translators: %s: value */
                __('Not sent: all recipients are on the suppression list (%s).', 'korasmtp-for-amazon-ses'),
                implode(', ', self::$current['suppressed'])
            ));
            return false;
        }

        if (ASES_Settings::get('general.simulate') && !self::$force_real) {
            self::finish($log_id, 'simulated', __('Simulation mode is on: the email was not sent.', 'korasmtp-for-amazon-ses'));
            return true;
        }

        return null;
    }

    /* ------------------------------------------------------------------ */
    /* phpmailer_init                                                      */
    /* ------------------------------------------------------------------ */

    public static function configure($phpmailer)
    {
        if ($phpmailer instanceof ASES_Transport_Mailer) {
            $phpmailer->ases_plan   = null;
            $phpmailer->ases_result = null;
            $phpmailer->ases_debug  = null;
        }

        if (self::$bypass) {
            $phpmailer->isMail();
            $phpmailer->SMTPDebug = 0;
            return;
        }

        if (!self::active()) {
            return;
        }

        $primary_id = self::$force_connection ?: ASES_Settings::route($phpmailer->From);
        $primary    = ASES_Settings::connection($primary_id);
        if (!$primary || !ASES_Settings::is_ready($primary)) {
            $primary = ASES_Settings::connection(ASES_Settings::default_id());
            if (!$primary || !ASES_Settings::is_ready($primary)) {
                return; // Nothing usable: WordPress keeps PHP mail().
            }
        }

        // A test of one connection never uses a fallback: if that connection
        // fails, the test must fail too.
        $fallback    = null;
        $fallback_id = self::$force_connection ? '' : (string) ASES_Settings::get('routing.fallback');
        if ($fallback_id === 'php_mail') {
            $fallback = 'php_mail';
        } elseif ($fallback_id && $fallback_id !== $primary['id'] && !self::$force_connection) {
            $fb = ASES_Settings::connection($fallback_id);
            if ($fb && ASES_Settings::is_ready($fb)) {
                $fallback = $fb;
            }
        }

        $user_ses_headers = [];
        foreach ($phpmailer->getCustomHeaders() as $h) {
            if (in_array(strtolower($h[0]), self::SES_HEADERS, true)) {
                $user_ses_headers[] = strtolower($h[0]);
            }
        }

        self::$plan = [
            'primary'          => $primary,
            'fallback'         => $fallback,
            'orig_from'        => $phpmailer->From,
            'orig_name'        => $phpmailer->FromName,
            'orig_reply'       => count($phpmailer->getReplyToAddresses()),
            'user_ses_headers' => $user_ses_headers,
        ];

        if (ASES_Settings::get('general.plain_text_alt') && $phpmailer->ContentType === 'text/html' && trim((string) $phpmailer->AltBody) === '') {
            $phpmailer->AltBody = $phpmailer->html2text((string) $phpmailer->Body);
        }

        self::apply_connection($phpmailer, $primary);

        if ($phpmailer instanceof ASES_Transport_Mailer) {
            $phpmailer->ases_plan = self::$plan;
            if (self::$debug !== null) {
                $phpmailer->ases_debug = function ($line) {
                    self::$debug[] = $line;
                };
            }
            $phpmailer->Mailer = 'ases';
        } elseif ($primary['transport'] === 'smtp') {
            // Another plugin replaced the PHPMailer instance: plain SMTP, no fallback.
            $phpmailer->isSMTP();
            $phpmailer->Host        = $primary['host'];
            $phpmailer->Port        = $primary['port'];
            $phpmailer->SMTPAuth    = true;
            $phpmailer->Username    = $primary['username'];
            $phpmailer->Password    = $primary['password'];
            $phpmailer->SMTPSecure  = in_array($primary['encryption'], ['tls', 'ssl'], true) ? $primary['encryption'] : '';
            $phpmailer->SMTPAutoTLS = $primary['encryption'] !== 'none';
            $phpmailer->Timeout     = max(5, (int) $primary['timeout']);
        }

        if (self::$current && self::$current['log_id']) {
            ASES_Logger::update(self::$current['log_id'], [
                'from_email' => self::format_address($phpmailer->From, $phpmailer->FromName),
                'connection' => $primary['id'],
            ]);
        }
    }

    /**
     * Applies a connection's sender rules and SES headers to the message.
     * Called for the primary connection and again for the fallback one.
     */
    public static function apply_connection($m, array $c)
    {
        $p    = self::$plan;
        $from = $p['orig_from'];
        $name = $p['orig_name'];

        $own = in_array(strtolower((string) $from), array_map('strtolower', array_merge([$c['sender_email']], (array) $c['senders'])), true);

        if (!$from || strcasecmp($from, self::wp_default_from()) === 0 || ($c['force_from_email'] && !$own)) {
            $from = $c['sender_email'];
        }
        if ($c['force_from_name'] || !$name || $name === 'WordPress') {
            $name = $c['sender_name'] !== '' ? $c['sender_name'] : $name;
        }

        try {
            $m->setFrom($from, $name, false);
        } catch (\Exception $e) {
            // SES will reject an invalid sender; the error is logged.
        }
        $m->Sender = $c['set_return_path'] ? $from : '';

        if (!$p['orig_reply']) {
            $m->clearReplyTos();
            if ($c['reply_to']) {
                $m->addReplyTo($c['reply_to']);
            }
        }

        self::strip_ses_headers($m);
        if ($c['transport'] === 'smtp') {
            if ($c['config_set'] !== '' && !in_array('x-ses-configuration-set', $p['user_ses_headers'], true)) {
                $m->addCustomHeader('X-SES-CONFIGURATION-SET', $c['config_set']);
            }
            $tags = self::tags_string($c['message_tags']);
            if ($tags && !in_array('x-ses-message-tags', $p['user_ses_headers'], true)) {
                $m->addCustomHeader('X-SES-MESSAGE-TAGS', $tags);
            }
        }

        $m->XMailer = 'KoraSMTP for Amazon SES (WordPress) ' . ASES_VERSION;
    }

    public static function restore_original_sender($m)
    {
        $p = self::$plan;
        try {
            $m->setFrom($p['orig_from'] ?: self::wp_default_from(), $p['orig_name'], false);
        } catch (\Exception $e) {
        }
        $m->Sender = '';
        self::strip_ses_headers($m);
    }

    private static function strip_ses_headers($m)
    {
        $user    = self::$plan ? self::$plan['user_ses_headers'] : [];
        $headers = $m->getCustomHeaders();
        $m->clearCustomHeaders();
        foreach ($headers as $h) {
            $n = strtolower($h[0]);
            if (in_array($n, self::SES_HEADERS, true) && !in_array($n, $user, true)) {
                continue;
            }
            $m->addCustomHeader($h[0], $h[1]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Results                                                             */
    /* ------------------------------------------------------------------ */

    public static function succeeded($mail_data)
    {
        if (self::$bypass) {
            return;
        }
        global $phpmailer;

        $log_id   = self::$current ? self::$current['log_id'] : 0;
        $status   = 'sent';
        $update   = [];
        $response = 'OK';

        if ($phpmailer instanceof ASES_Transport_Mailer && $phpmailer->ases_result) {
            $r = $phpmailer->ases_result;
            $update['message_id'] = $r['message_id'];
            $update['connection'] = $r['connection'];
            $response = $r['message_id'] ? 'Ok ' . $r['message_id'] : 'OK';
            if (!empty($r['fallback'])) {
                $status   = 'fallback';
                $response = trim($r['note'] . "\n" . $response);
            }
        } elseif (is_object($phpmailer) && $phpmailer->Mailer === 'smtp') {
            $tid = $phpmailer->getSMTPInstance()->getLastTransactionID();
            if (is_string($tid) && $tid !== '') {
                $update['message_id'] = $tid;
                $response = 'Ok ' . $tid;
            }
        } elseif (is_object($phpmailer) && $phpmailer->Mailer === 'mail') {
            $response = __('Sent with PHP mail() (no SES connection is ready).', 'korasmtp-for-amazon-ses');
            $update['connection'] = 'php_mail';
        }

        if (self::$current && !empty(self::$current['suppressed'])) {
            /* translators: %s: value */
            $response .= "\n" . sprintf(__('Skipped by suppression: %s', 'korasmtp-for-amazon-ses'), implode(', ', self::$current['suppressed']));
        }

        if ($log_id && $update) {
            ASES_Logger::update($log_id, $update);
        }
        self::finish($log_id, $status, $response);
    }

    public static function failed($error)
    {
        if (self::$bypass) {
            return;
        }
        $message = is_wp_error($error) ? $error->get_error_message() : __('Unknown error', 'korasmtp-for-amazon-ses');
        $current = self::$current;
        $log_id  = $current ? $current['log_id'] : 0;
        $conn    = self::$plan && is_array(self::$plan['primary']) ? self::$plan['primary']['title'] : '';

        self::finish($log_id, 'failed', $message);

        ASES_Alerts::queue_failure([
            'log_id'     => $log_id,
            'to'         => $current ? self::recipients_for_log($current['atts'], []) : [],
            'subject'    => $current && isset($current['atts']['subject']) ? (string) $current['atts']['subject'] : '',
            'error'      => $message,
            'connection' => $conn,
        ]);
    }

    private static function finish($log_id, $status, $response)
    {
        if ($log_id) {
            ASES_Logger::update($log_id, ['status' => $status, 'response' => $response]);
        }
        self::$current = null;
        self::$plan    = null;
    }

    /** Keeps a per-connection health flag; writes only on change. */
    public static function record_health($id, $ok, $message = '')
    {
        $health = (array) get_option('ases_connection_health', []);
        $prev   = isset($health[$id]) ? $health[$id] : null;
        if ($ok) {
            if ($prev && $prev['status'] === 'error') {
                $health[$id] = ['status' => 'ok', 'message' => '', 'time' => current_time('mysql')];
                update_option('ases_connection_health', $health, false);
            } elseif (!$prev) {
                $health[$id] = ['status' => 'ok', 'message' => '', 'time' => current_time('mysql')];
                update_option('ases_connection_health', $health, false);
            }
            return;
        }
        if (!$prev || $prev['status'] !== 'error' || $prev['message'] !== $message) {
            $health[$id] = ['status' => 'error', 'message' => mb_substr($message, 0, 300), 'time' => current_time('mysql')];
            update_option('ases_connection_health', $health, false);
        }
    }

    /* ------------------------------------------------------------------ */
    /* Public helpers                                                      */
    /* ------------------------------------------------------------------ */

    /** PHP mail(), unlogged — used for alerts (alerting through a failing SES is pointless). */
    public static function send_via_php_mail(array $atts)
    {
        $prev = [self::$bypass, self::$skip_log, self::$current, self::$plan];
        self::$bypass   = true;
        self::$skip_log = true;

        $ok = wp_mail(
            $atts['to'] ?? '',
            $atts['subject'] ?? '',
            $atts['message'] ?? '',
            $atts['headers'] ?? '',
            $atts['attachments'] ?? []
        );

        list(self::$bypass, self::$skip_log, self::$current, self::$plan) = $prev;
        return (bool) $ok;
    }

    /**
     * Real send (ignores simulation) through a given connection, returning the
     * transport transcript.
     */
    public static function send_debug($to, $subject, $message, $headers = [], $connection_id = null)
    {
        // Always test one specific connection (the default one if none is
        // given), and refuse to send when it cannot be used: otherwise the
        // email would leave through PHP mail() and the test would look fine.
        $connection_id = $connection_id ?: ASES_Settings::default_id();
        $conn          = $connection_id ? ASES_Settings::connection($connection_id) : null;
        if (!ASES_Settings::get('general.enabled')) {
            return self::debug_error(__('Sending through Amazon SES is disabled in Settings → General, so the test was not sent.', 'korasmtp-for-amazon-ses'), $connection_id);
        }
        if (!$conn) {
            return self::debug_error(__('There is no Amazon SES connection to test. Add a connection first.', 'korasmtp-for-amazon-ses'), '');
        }
        if (!ASES_Settings::is_ready($conn)) {
            return self::debug_error(__('This connection is incomplete: it needs a sender email and its credentials before it can be tested.', 'korasmtp-for-amazon-ses'), $conn['id']);
        }

        self::$debug            = [];
        self::$force_real       = true;
        self::$force_connection = $conn['id'];

        $error = null;
        $catch = function ($e) use (&$error) {
            $error = $e;
        };
        add_action('wp_mail_failed', $catch, 1);

        $ok = wp_mail($to, $subject, $message, $headers);

        remove_action('wp_mail_failed', $catch, 1);

        global $phpmailer;
        $result = $phpmailer instanceof ASES_Transport_Mailer ? $phpmailer->ases_result : null;
        $log    = self::$debug;

        self::$debug            = null;
        self::$force_real       = false;
        self::$force_connection = null;

        // Safety net: the test only counts if the tested connection sent it.
        if ($ok && $result && $result['connection'] !== $conn['id']) {
            $ok    = false;
            $error = new WP_Error('ases_wrong_route', __('The email was not sent through the tested connection, so the test does not confirm it works.', 'korasmtp-for-amazon-ses'));
        }

        return [
            'success'    => (bool) $ok,
            'error'      => $error ? $error->get_error_message() : '',
            'log'        => $log,
            'message_id' => $result ? $result['message_id'] : '',
            'connection' => $result ? $result['connection'] : $conn['id'],
        ];
    }

    private static function debug_error($message, $connection_id)
    {
        return [
            'success'    => false,
            'error'      => $message,
            'log'        => [],
            'message_id' => '',
            'connection' => (string) $connection_id,
        ];
    }

    /**
     * @param int         $log_id
     * @param string|null $to Override recipient (resend to a different address).
     */
    public static function resend($log_id, $to = null)
    {
        $log = ASES_Logger::find($log_id, true);
        if (!$log) {
            return new WP_Error('ases_not_found', __('Log entry not found.', 'korasmtp-for-amazon-ses'));
        }
        if ($log['body'] === '') {
            return new WP_Error('ases_no_body', __('The content of this email was not stored, so it cannot be resent.', 'korasmtp-for-amazon-ses'));
        }

        $attachments = array_values(array_filter((array) $log['attachments'], function ($file) {
            return is_string($file) && is_readable($file);
        }));

        $headers = $log['headers'];
        if ($to) {
            // Drop CC/BCC when sending a copy to someone else.
            $lines   = is_array($headers) ? $headers : preg_split('/\r\n|\r|\n/', (string) $headers);
            $headers = array_values(array_filter((array) $lines, function ($h) {
                return is_string($h) && !preg_match('/^\s*(cc|bcc)\s*:/i', $h);
            }));
            self::$resend_id = null;
            $ok = wp_mail($to, $log['subject'], $log['body'], $headers, $attachments);
        } else {
            self::$resend_id = (int) $log_id;
            $ok = wp_mail($log['to_raw'], $log['subject'], $log['body'], $headers, $attachments);
            self::$resend_id = null;
        }

        return (bool) $ok;
    }

    public static function tags_array($raw)
    {
        $tags = [];
        foreach (preg_split('/[\r\n,]+/', (string) $raw) as $pair) {
            $pair = trim($pair);
            if ($pair === '' || strpos($pair, '=') === false) {
                continue;
            }
            list($k, $v) = array_map('trim', explode('=', $pair, 2));
            if (preg_match('/^[A-Za-z0-9_-]{1,255}$/', $k) && preg_match('/^[A-Za-z0-9_\-.@]{1,255}$/', $v)) {
                $tags[] = ['Name' => $k, 'Value' => $v];
            }
        }
        return $tags;
    }

    private static function tags_string($raw)
    {
        return implode(', ', array_map(function ($t) {
            return $t['Name'] . '=' . $t['Value'];
        }, self::tags_array($raw)));
    }

    public static function wp_default_from()
    {
        $sitename = wp_parse_url(network_home_url(), PHP_URL_HOST);
        if (is_string($sitename) && strpos($sitename, 'www.') === 0) {
            $sitename = substr($sitename, 4);
        }
        return 'wordpress@' . $sitename;
    }

    private static function recipients_for_log($atts, $suppressed)
    {
        $to = isset($atts['to']) ? $atts['to'] : [];
        $to = is_array($to) ? $to : explode(',', (string) $to);
        return array_values(array_filter(array_map('trim', array_merge($to, (array) $suppressed))));
    }

    public static function extract_email($address)
    {
        if (preg_match('/<([^>]+)>/', $address, $m)) {
            $address = $m[1];
        }
        return strtolower(trim($address));
    }

    private static function format_address($email, $name)
    {
        return $name ? sprintf('%s <%s>', $name, $email) : $email;
    }

    private static function detect_source()
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 25);
        $file  = '';
        foreach ($trace as $frame) {
            if (isset($frame['function'], $frame['file']) && $frame['function'] === 'wp_mail') {
                $file = wp_normalize_path($frame['file']);
                break;
            }
        }
        if (!$file) {
            return 'WordPress';
        }
        if (strpos($file, wp_normalize_path(ASES_DIR)) === 0) {
            return 'KoraSMTP for Amazon SES';
        }
        $bases = [
            'plugin'    => wp_normalize_path(WP_PLUGIN_DIR) . '/',
            'mu-plugin' => wp_normalize_path(WPMU_PLUGIN_DIR) . '/',
            'theme'     => wp_normalize_path(get_theme_root()) . '/',
        ];
        foreach ($bases as $type => $base) {
            if (strpos($file, $base) === 0) {
                return $type . ':' . strtok(substr($file, strlen($base)), '/');
            }
        }
        return 'WordPress';
    }
}
