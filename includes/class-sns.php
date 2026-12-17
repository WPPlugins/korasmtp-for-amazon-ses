<?php
defined('ABSPATH') || exit;

/**
 * Receives Amazon SNS notifications for SES events (Bounce, Complaint,
 * Delivery…) and updates the email log / suppression list.
 *
 * Every message is verified against the SNS signing certificate before use.
 */
class ASES_Sns
{
    public static function handle(WP_REST_Request $request)
    {
        if (!ASES_Settings::get('sns.enabled')) {
            return new WP_REST_Response(['message' => 'disabled'], 403);
        }

        if (!hash_equals((string) ASES_Settings::get('sns.token'), (string) $request['token'])) {
            return new WP_REST_Response(['message' => 'forbidden'], 403);
        }

        $msg = json_decode($request->get_body(), true);
        if (!is_array($msg) || empty($msg['Type'])) {
            return new WP_REST_Response(['message' => 'bad request'], 400);
        }

        $verified = self::verify($msg);
        if (is_wp_error($verified)) {
            self::remember_event('error', $verified->get_error_message());
            return new WP_REST_Response(['message' => $verified->get_error_message()], 400);
        }

        switch ($msg['Type']) {
            case 'SubscriptionConfirmation':
                $url = isset($msg['SubscribeURL']) ? $msg['SubscribeURL'] : '';
                if (!self::is_aws_url($url)) {
                    return new WP_REST_Response(['message' => 'bad subscribe url'], 400);
                }
                $res = wp_remote_get($url, ['timeout' => 15]);
                $ok  = !is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200;
                self::remember_event($ok ? 'subscribed' : 'error', $ok ? (isset($msg['TopicArn']) ? $msg['TopicArn'] : '') : __('Could not confirm the SNS subscription.', 'korasmtp-for-amazon-ses'));
                return new WP_REST_Response(['confirmed' => $ok], $ok ? 200 : 500);

            case 'Notification':
                $payload = json_decode(isset($msg['Message']) ? $msg['Message'] : '', true);
                if (is_array($payload)) {
                    self::process_event($payload);
                }
                return new WP_REST_Response(['ok' => true], 200);

            default:
                return new WP_REST_Response(['ok' => true], 200);
        }
    }

    public static function process_event(array $event)
    {
        $type = isset($event['notificationType']) ? $event['notificationType'] : (isset($event['eventType']) ? $event['eventType'] : '');
        $mid  = isset($event['mail']['messageId']) ? $event['mail']['messageId'] : '';
        $log  = $mid ? ASES_Logger::find_by_message_id($mid) : null;

        $auto_suppress = ASES_Settings::get('sns.auto_suppress');

        switch ($type) {
            case 'Bounce':
                $bounce    = isset($event['bounce']) ? $event['bounce'] : [];
                $permanent = isset($bounce['bounceType']) && $bounce['bounceType'] === 'Permanent';
                $emails    = [];
                foreach ((array) ($bounce['bouncedRecipients'] ?? []) as $r) {
                    $email    = $r['emailAddress'] ?? '';
                    $emails[] = $email;
                    if ($auto_suppress && $email && ($permanent || ASES_Settings::get('sns.suppress_soft'))) {
                        ASES_Suppression::add($email, $permanent ? 'bounce' : 'soft_bounce', trim(($bounce['bounceSubType'] ?? '') . ' ' . ($r['diagnosticCode'] ?? '')));
                    }
                }
                if ($log) {
                    ASES_Logger::update($log['id'], [
                        'status'   => 'bounced',
                        'response' => sprintf('Bounce %s/%s: %s', $bounce['bounceType'] ?? '', $bounce['bounceSubType'] ?? '', implode(', ', $emails)),
                    ]);
                }
                self::remember_event('bounce', implode(', ', $emails));
                break;

            case 'Complaint':
                $complaint = isset($event['complaint']) ? $event['complaint'] : [];
                $emails    = [];
                foreach ((array) ($complaint['complainedRecipients'] ?? []) as $r) {
                    $email    = $r['emailAddress'] ?? '';
                    $emails[] = $email;
                    if ($auto_suppress && $email) {
                        ASES_Suppression::add($email, 'complaint', $complaint['complaintFeedbackType'] ?? '');
                    }
                }
                if ($log) {
                    ASES_Logger::update($log['id'], [
                        'status'   => 'complaint',
                        'response' => 'Complaint: ' . implode(', ', $emails),
                    ]);
                }
                self::remember_event('complaint', implode(', ', $emails));
                break;

            case 'Delivery':
                // 'fallback' too: an email sent by a fallback SES connection has
                // its own Message-ID. (PHP mail() has none, so it never matches.)
                // Bounced/complaint emails are never downgraded to delivered.
                if ($log && ASES_Settings::get('sns.track_delivery') && in_array($log['status'], ['sent', 'fallback'], true)) {
                    $d = $event['delivery'] ?? [];
                    ASES_Logger::update($log['id'], [
                        'status'   => 'delivered',
                        'response' => sprintf('Delivered %s — %s', $d['timestamp'] ?? '', $d['smtpResponse'] ?? '')
                            // Keep the record that the fallback was used.
                            . ($log['status'] === 'fallback' ? "\n" . ((string) ($log['response'] ?? '') !== '' ? $log['response'] : 'Sent with the fallback connection.') : ''),
                    ]);
                }
                self::remember_event('delivery', $mid);
                break;
        }

        do_action('ases_sns_event', $type, $event, $log);
    }

    /* ------------------------------------------------------------------ */

    private static function verify(array $msg)
    {
        if (!function_exists('openssl_verify')) {
            return new WP_Error('ases_sns', 'OpenSSL is required to verify SNS messages.');
        }

        $cert_url = isset($msg['SigningCertURL']) ? $msg['SigningCertURL'] : '';
        if (!self::is_aws_url($cert_url) || substr(wp_parse_url($cert_url, PHP_URL_PATH), -4) !== '.pem') {
            return new WP_Error('ases_sns', 'Invalid SigningCertURL.');
        }

        $keys = $msg['Type'] === 'Notification'
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

        $string = '';
        foreach ($keys as $k) {
            if (!isset($msg[$k])) {
                if ($k === 'Subject') {
                    continue;
                }
                return new WP_Error('ases_sns', 'Missing field ' . $k);
            }
            $string .= $k . "\n" . $msg[$k] . "\n";
        }

        $cache_key = 'ases_sns_cert_' . md5($cert_url);
        $cert      = get_transient($cache_key);
        if (!$cert) {
            $res = wp_remote_get($cert_url, ['timeout' => 10]);
            if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) {
                return new WP_Error('ases_sns', 'Could not download the SNS certificate.');
            }
            $cert = wp_remote_retrieve_body($res);
            set_transient($cache_key, $cert, DAY_IN_SECONDS);
        }

        $key = openssl_get_publickey($cert);
        if (!$key) {
            return new WP_Error('ases_sns', 'Invalid SNS certificate.');
        }

        $algo = (isset($msg['SignatureVersion']) && $msg['SignatureVersion'] === '2') ? OPENSSL_ALGO_SHA256 : OPENSSL_ALGO_SHA1;
        // SNS sends the signature base64-encoded.
        $ok   = openssl_verify($string, base64_decode($msg['Signature'] ?? ''), $key, $algo); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

        return $ok === 1 ? true : new WP_Error('ases_sns', 'SNS signature mismatch.');
    }

    private static function is_aws_url($url)
    {
        $p = wp_parse_url($url);
        return is_array($p)
            && isset($p['scheme'], $p['host'])
            && $p['scheme'] === 'https'
            && preg_match('/^sns\.[a-z0-9-]+\.amazonaws\.com(\.cn)?$/', $p['host']);
    }

    private static function remember_event($type, $detail)
    {
        $events = get_option('ases_sns_events', []);
        $events = is_array($events) ? $events : [];
        array_unshift($events, ['type' => $type, 'detail' => mb_substr((string) $detail, 0, 300), 'time' => current_time('mysql')]);
        update_option('ases_sns_events', array_slice($events, 0, 15), false);
    }
}
