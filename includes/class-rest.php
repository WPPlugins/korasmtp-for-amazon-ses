<?php
defined('ABSPATH') || exit;

class ASES_Rest
{
    const NS        = 'korasmtp-for-amazon-ses/v1';
    const LEGACY_NS = ['smtp-for-amazon-ses/v1', 'aws-ses-smtp/v1'];

    public static function init()
    {
        add_action('rest_api_init', [__CLASS__, 'routes']);
    }

    public static function can_manage()
    {
        return current_user_can(apply_filters('ases_manage_capability', 'manage_options'));
    }

    public static function routes()
    {
        $r = function ($route, $methods, $callback) {
            register_rest_route(self::NS, $route, [
                'methods'             => $methods,
                'callback'            => $callback,
                'permission_callback' => [__CLASS__, 'can_manage'],
            ]);
        };

        /* Settings ------------------------------------------------------- */
        $r('/settings', 'GET', function () {
            return ASES_Settings::for_client();
        });
        $r('/settings/(?P<section>general|alerts|sns|routing)', 'POST', function (WP_REST_Request $req) {
            return ASES_Settings::save_section($req['section'], (array) $req->get_json_params());
        });
        $r('/settings/sns/regenerate', 'POST', function () {
            ASES_Settings::regenerate_sns_token();
            return ASES_Settings::for_client();
        });

        /* Connections ---------------------------------------------------- */
        $r('/connections', 'POST', function (WP_REST_Request $req) {
            return ASES_Settings::save_connection((array) $req->get_json_params());
        });
        $r('/connections/delete', 'POST', function (WP_REST_Request $req) {
            return ASES_Settings::delete_connection(sanitize_key((string) $req['id']));
        });
        $r('/connections/test', 'POST', [__CLASS__, 'test_connection']);
        $r('/connections/(?P<id>[a-z0-9_]+)/info', 'GET', [__CLASS__, 'connection_info']);
        $r('/connections/(?P<id>[a-z0-9_]+)/senders', 'POST', [__CLASS__, 'save_senders']);
        $r('/connections/(?P<id>[a-z0-9_]+)/identities', 'GET', function (WP_REST_Request $req) {
            $api = ASES_Ses_Api::for_connection($req['id']);
            return is_wp_error($api) ? $api : $api->identities();
        });
        $r('/connections/(?P<id>[a-z0-9_]+)/identities', 'POST', [__CLASS__, 'create_identity']);
        $r('/connections/(?P<id>[a-z0-9_]+)/identities/delete', 'POST', function (WP_REST_Request $req) {
            $api = ASES_Ses_Api::for_connection($req['id']);
            if (is_wp_error($api)) {
                return $api;
            }
            $res = $api->delete_identity(sanitize_text_field((string) $req['identity']));
            return is_wp_error($res) ? $res : ['deleted' => true];
        });
        $r('/connections/(?P<id>[a-z0-9_]+)/identity', 'GET', function (WP_REST_Request $req) {
            $api = ASES_Ses_Api::for_connection($req['id']);
            return is_wp_error($api) ? $api : $api->identity(sanitize_text_field((string) $req['identity']));
        });
        $r('/connections/(?P<id>[a-z0-9_]+)/account', 'GET', function (WP_REST_Request $req) {
            return self::account($req['id'], (bool) $req['refresh']);
        });

        /* Sending -------------------------------------------------------- */
        $r('/email/test', 'POST', [__CLASS__, 'send_test']);
        $r('/dashboard', 'GET', [__CLASS__, 'dashboard']);
        $r('/review', 'POST', function (WP_REST_Request $req) {
            ASES_Admin::review_answer($req['action'] === 'later' ? 'later' : 'done');
            return ['ok' => true];
        });

        $r('/tools/smtp-password', 'POST', function (WP_REST_Request $req) {
            $secret = trim((string) $req['secret']);
            $region = sanitize_text_field((string) $req['region']);
            if ($secret === '' || !isset(ASES_Settings::regions()[$region])) {
                return new WP_Error('ases_bad', __('Enter the Secret Access Key and a valid region.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
            }
            return ['password' => ASES_Ses_Api::smtp_password($secret, $region)];
        });

        /* Logs ----------------------------------------------------------- */
        $r('/logs', 'GET', function (WP_REST_Request $req) {
            return ASES_Logger::query($req->get_params());
        });
        $r('/logs/(?P<id>\d+)', 'GET', function (WP_REST_Request $req) {
            $log = ASES_Logger::find((int) $req['id']);
            return $log ?: new WP_Error('ases_not_found', __('Log entry not found.', 'korasmtp-for-amazon-ses'), ['status' => 404]);
        });
        $r('/logs/delete', 'POST', function (WP_REST_Request $req) {
            if ($req['all']) {
                ASES_Logger::delete_all();
                return ['deleted' => 'all'];
            }
            return ['deleted' => ASES_Logger::delete((array) $req['ids'])];
        });
        $r('/logs/resend', 'POST', function (WP_REST_Request $req) {
            $to = $req['to'] ? sanitize_email((string) $req['to']) : null;
            if ($req['to'] && !is_email($to)) {
                return new WP_Error('ases_bad', __('Invalid recipient email.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
            }
            $ok = 0;
            $failed = 0;
            $errors = [];
            foreach (array_slice((array) $req['ids'], 0, 50) as $id) {
                $res = ASES_Mailer::resend((int) $id, $to);
                if ($res === true) {
                    $ok++;
                } else {
                    $failed++;
                    if (is_wp_error($res)) {
                        $errors[] = $res->get_error_message();
                    }
                }
            }
            return ['sent' => $ok, 'failed' => $failed, 'errors' => array_values(array_unique($errors))];
        });

        /* Alerts --------------------------------------------------------- */
        $r('/alerts/test', 'POST', function (WP_REST_Request $req) {
            $channel = in_array($req['channel'], ASES_Alerts::CHANNELS, true) ? $req['channel'] : null;
            $res = ASES_Alerts::send([[
                'log_id'     => 0,
                'to'         => ['recipient@example.com'],
                'subject'    => __('Test email', 'korasmtp-for-amazon-ses'),
                'error'      => __('This is a test alert. No email has failed.', 'korasmtp-for-amazon-ses'),
                'connection' => '',
            ]], 0, true, $channel);
            if (!$res) {
                return new WP_Error('ases_alerts', __('No alert channels are configured.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
            }
            return $res;
        });
        $r('/alerts/telegram-chats', 'POST', function (WP_REST_Request $req) {
            return ASES_Alerts::telegram_chats(trim((string) $req['token']));
        });
        $r('/alerts/summary-test', 'POST', function () {
            return ['sent' => (bool) ASES_Alerts::send_summary(7)];
        });

        /* Suppression & SNS ---------------------------------------------- */
        $r('/suppressions', 'GET', function (WP_REST_Request $req) {
            return ASES_Suppression::query(sanitize_text_field((string) $req['search']), max(1, (int) $req['page']));
        });
        $r('/suppressions', 'POST', function (WP_REST_Request $req) {
            $res = ASES_Suppression::add((string) $req['email'], 'manual', __('Added manually', 'korasmtp-for-amazon-ses'));
            return is_wp_error($res) ? $res : ['added' => true];
        });
        $r('/suppressions/delete', 'POST', function (WP_REST_Request $req) {
            return ['removed' => ASES_Suppression::remove((array) $req['emails'])];
        });
        $r('/sns/events', 'GET', function () {
            return array_values((array) get_option('ases_sns_events', []));
        });

        /*
         * Public webhook for Amazon SNS, which cannot authenticate as a
         * WordPress user. It is still protected: it only works when enabled
         * in the settings, the URL carries a random secret token compared with
         * hash_equals(), and every message is verified against the Amazon SNS
         * signing certificate before it is used (see ASES_Sns::handle()).
         * The legacy namespace keeps SNS subscriptions created before the
         * plugin was renamed working.
         */
        foreach (array_merge([self::NS], self::LEGACY_NS) as $ns) {
            register_rest_route($ns, '/sns/(?P<token>[A-Za-z0-9]+)', [
                'methods'             => 'POST',
                'callback'            => ['ASES_Sns', 'handle'],
                'permission_callback' => '__return_true',
            ]);
        }
    }

    /* ------------------------------------------------------------------ */

    /** Tests a saved connection or the unsaved values of the editor form. */
    public static function test_connection(WP_REST_Request $req)
    {
        $in  = (array) $req->get_json_params();
        $id  = isset($in['id']) ? sanitize_key($in['id']) : '';
        $c   = $id ? ASES_Settings::connection($id) : null;
        $c   = $c ?: array_merge(ASES_Settings::connection_defaults(), ['has_iam' => false]);

        foreach (['transport', 'region', 'host', 'port', 'encryption', 'username', 'password', 'access_key', 'secret_key', 'key_store', 'timeout'] as $k) {
            if (isset($in[$k]) && $in[$k] !== '') {
                $c[$k] = sanitize_text_field((string) $in[$k]);
            }
        }
        if (array_key_exists('host', $in) && $in['host'] === '') {
            $c['host'] = '';
        }
        if ($c['key_store'] === 'wp_config') {
            $c['username']   = defined('ASES_SMTP_USERNAME') ? ASES_SMTP_USERNAME : '';
            $c['password']   = defined('ASES_SMTP_PASSWORD') ? ASES_SMTP_PASSWORD : '';
            $c['access_key'] = defined('ASES_AWS_ACCESS_KEY_ID') ? ASES_AWS_ACCESS_KEY_ID : '';
            $c['secret_key'] = defined('ASES_AWS_SECRET_ACCESS_KEY') ? ASES_AWS_SECRET_ACCESS_KEY : '';
        }
        $c['host'] = ASES_Settings::host(array_merge($c, ['host' => isset($in['host']) ? $in['host'] : $c['host']]));
        $c['port'] = (int) $c['port'];

        $out = ['success' => true, 'checks' => [], 'log' => [], 'time' => 0];

        if ($c['transport'] === 'smtp') {
            if (!$c['username'] || !$c['password']) {
                return new WP_Error('ases_missing', __('The SMTP username or password is missing.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
            }
            $smtp = ASES_Ses_Api::test_smtp($c);
            $out['checks'][] = ['label' => 'SMTP', 'success' => $smtp['success'], 'message' => $smtp['message']];
            $out['log']      = $smtp['log'];
            $out['time']     = $smtp['time'];
            $out['success']  = $smtp['success'];
        }

        if ($c['transport'] === 'api' || ($c['access_key'] && $c['secret_key'])) {
            if (!$c['access_key'] || !$c['secret_key']) {
                return new WP_Error('ases_missing', __('The Access Key or Secret Key is missing.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
            }
            $start = microtime(true);
            $api   = new ASES_Ses_Api($c['access_key'], $c['secret_key'], $c['region']);
            $acc   = $api->account();
            $ok    = !is_wp_error($acc);
            $msg   = $ok
                ? sprintf(
                    /* translators: %1$s: value, %2$s: value, %3$s: value */
                    __('API OK. Quota: %1$s emails/24 h, %2$s/sec, %3$s.', 'korasmtp-for-amazon-ses'),
                    number_format_i18n($acc['SendQuota']['Max24HourSend'] ?? 0),
                    number_format_i18n($acc['SendQuota']['MaxSendRate'] ?? 0),
                    !empty($acc['ProductionAccessEnabled']) ? __('production', 'korasmtp-for-amazon-ses') : __('sandbox', 'korasmtp-for-amazon-ses')
                )
                : $acc->get_error_message();
            $out['checks'][] = ['label' => 'API', 'success' => $ok, 'message' => $msg];
            $out['time']    += round((microtime(true) - $start) * 1000);
            if ($c['transport'] === 'api') {
                $out['success'] = $ok;
            }
            $out['log'][] = 'GET https://email.' . $c['region'] . '.amazonaws.com/v2/email/account → ' . ($ok ? '200 OK' : $msg); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon SES API endpoint, not an offloaded asset.
        }

        $out['message'] = implode(' ', array_map(function ($ch) {
            return $ch['message'];
        }, $out['checks']));

        return $out;
    }

    public static function connection_info(WP_REST_Request $req)
    {
        $id = sanitize_key($req['id']);
        $c  = ASES_Settings::connection($id);
        if (!$c) {
            return new WP_Error('ases_not_found', __('Connection not found.', 'korasmtp-for-amazon-ses'), ['status' => 404]);
        }

        $info = [
            'id'       => $id,
            'stats'    => ASES_Logger::by_connection(30)[$id] ?? ['sent' => 0, 'failed' => 0],
            'account'  => null,
            'error'    => '',
            'identities' => null,
            'verified_domains' => [],
            'verified_emails'  => [],
        ];

        if ($c['has_iam']) {
            $acc = self::account($id, (bool) $req['refresh']);
            if (is_wp_error($acc)) {
                $info['error'] = $acc->get_error_message();
            } else {
                $info['account'] = $acc;
                $ids = (new ASES_Ses_Api($c['access_key'], $c['secret_key'], $c['region']))->identities();
                if (!is_wp_error($ids)) {
                    $info['identities'] = $ids;
                    foreach ($ids as $i) {
                        if (($i['VerificationStatus'] ?? '') === 'SUCCESS' || !empty($i['SendingEnabled'])) {
                            if (($i['IdentityType'] ?? '') === 'DOMAIN') {
                                $info['verified_domains'][] = strtolower($i['IdentityName']);
                            } else {
                                $info['verified_emails'][] = strtolower($i['IdentityName']);
                            }
                        }
                    }
                }
            }
        }

        return $info;
    }

    public static function save_senders(WP_REST_Request $req)
    {
        $id = sanitize_key($req['id']);
        $c  = ASES_Settings::connection($id);
        if (!$c) {
            return new WP_Error('ases_not_found', __('Connection not found.', 'korasmtp-for-amazon-ses'), ['status' => 404]);
        }

        $senders = array_values(array_unique(array_filter(array_map(function ($e) {
            return strtolower(sanitize_email($e));
        }, (array) $req['senders']))));

        $map = ASES_Settings::mappings();
        foreach ($senders as $email) {
            if (!is_email($email)) {
                /* translators: %s: value */
                return new WP_Error('ases_bad', sprintf(__('“%s” is not a valid email.', 'korasmtp-for-amazon-ses'), $email), ['status' => 422]);
            }
            if ($email === strtolower($c['sender_email'])) {
                return new WP_Error('ases_bad', __('The main sender already belongs to this connection.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
            }
            if (isset($map[$email]) && $map[$email] !== $id) {
                /* translators: %s: value */
                return new WP_Error('ases_bad', sprintf(__('“%s” already belongs to another connection.', 'korasmtp-for-amazon-ses'), $email), ['status' => 422]);
            }
        }

        // When the IAM keys allow it, only accept addresses SES can send from.
        if ($c['has_iam'] && $senders) {
            $ids = (new ASES_Ses_Api($c['access_key'], $c['secret_key'], $c['region']))->identities();
            if (!is_wp_error($ids)) {
                $ok_domains = [];
                $ok_emails  = [];
                foreach ($ids as $i) {
                    if (($i['VerificationStatus'] ?? '') === 'SUCCESS' || !empty($i['SendingEnabled'])) {
                        if (($i['IdentityType'] ?? '') === 'DOMAIN') {
                            $ok_domains[] = strtolower($i['IdentityName']);
                        } else {
                            $ok_emails[] = strtolower($i['IdentityName']);
                        }
                    }
                }
                foreach ($senders as $email) {
                    $domain = substr(strrchr($email, '@'), 1);
                    $parent = false;
                    foreach ($ok_domains as $d) {
                        if ($domain === $d || substr($domain, -strlen('.' . $d)) === '.' . $d) {
                            $parent = true;
                        }
                    }
                    if (!$parent && !in_array($email, $ok_emails, true)) {
                        /* translators: %1$s: value, %2$s: value */
                        return new WP_Error('ases_unverified', sprintf(__('“%1$s” does not belong to any verified identity in SES (%2$s).', 'korasmtp-for-amazon-ses'), $email, $c['region']), ['status' => 422]);
                    }
                }
            }
        }

        return ASES_Settings::set_senders($id, $senders);
    }

    public static function create_identity(WP_REST_Request $req)
    {
        $identity  = strtolower(trim(sanitize_text_field((string) $req['identity'])));
        $is_email  = (bool) is_email($identity);
        $is_domain = (bool) preg_match('/^(?!-)([a-z0-9-]{1,63}\.)+[a-z]{2,63}$/', $identity);
        if (!$is_email && !$is_domain) {
            return new WP_Error('ases_bad', __('Enter a valid email or domain.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
        }
        $api = ASES_Ses_Api::for_connection($req['id']);
        return is_wp_error($api) ? $api : $api->create_identity($identity);
    }

    public static function account($id, $refresh = false)
    {
        $key = 'ases_account_' . $id;
        if (!$refresh && ($cached = get_transient($key))) {
            return $cached;
        }
        $api = ASES_Ses_Api::for_connection($id);
        if (is_wp_error($api)) {
            return $api;
        }
        $res = $api->account();
        if (!is_wp_error($res)) {
            set_transient($key, $res, 5 * MINUTE_IN_SECONDS);
        }
        return $res;
    }

    public static function send_test(WP_REST_Request $req)
    {
        if (!ASES_Settings::connections()) {
            return new WP_Error('ases_not_configured', __('Add a connection before sending a test.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
        }

        $to = sanitize_email((string) $req['to']);
        if (!is_email($to)) {
            return new WP_Error('ases_bad_to', __('Enter a valid recipient email.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
        }

        $conn_id = sanitize_key((string) $req['connection']);
        $from    = sanitize_email((string) $req['from']);
        if (!$conn_id && $from) {
            $conn_id = ASES_Settings::route($from);
        }
        $conn    = ASES_Settings::connection($conn_id ?: ASES_Settings::default_id());
        $html    = (bool) $req['html'];
        $subject = sanitize_text_field((string) ($req['subject'] ?: __('KoraSMTP for Amazon SES test email', 'korasmtp-for-amazon-ses')));
        $headers = [];
        if ($from) {
            $headers[] = 'From: ' . ($conn && $conn['sender_name'] ? $conn['sender_name'] : get_bloginfo('name')) . ' <' . $from . '>';
        }

        if ($html) {
            $headers[] = 'Content-Type: text/html; charset=UTF-8';
            $ases_conn = $conn;
            ob_start();
            include ASES_DIR . 'views/test-email.php';
            $message = ob_get_clean();
        } else {
            $message = sprintf(
                /* translators: %1$s: site URL, %2$s: connection name, %3$s: date and time */
                __("Hello!\n\nThis is a test email sent from %1\$s through Amazon SES.\n\nIf you are reading it, your setup is working correctly.\n\nConnection: %2\$s\nDate: %3\$s\n\n— KoraSMTP for Amazon SES (WordPress)", 'korasmtp-for-amazon-ses'),
                home_url(),
                $conn ? $conn['title'] : '-',
                wp_date('Y-m-d H:i:s')
            );
        }

        return ASES_Mailer::send_debug($to, $subject, $message, $headers, $conn ? $conn['id'] : null);
    }

    public static function dashboard(WP_REST_Request $req)
    {
        $days  = in_array((int) $req['days'], [7, 14, 30, 90], true) ? (int) $req['days'] : 7;
        $now   = time();
        $today = wp_date('Y-m-d', $now);
        $from  = wp_date('Y-m-d 00:00:00', $now - ($days - 1) * DAY_IN_SECONDS);

        $senders = 0;
        foreach (ASES_Settings::connections() as $c) {
            $senders += 1 + count($c['senders']);
        }

        $all_time = ASES_Logger::counts();
        $sent_ok  = $all_time['sent'] + $all_time['delivered'] + $all_time['fallback'];

        return [
            'review'        => ASES_Admin::review_due($sent_ok),
            'configured'    => ASES_Settings::is_configured(),
            'enabled'       => (bool) ASES_Settings::get('general.enabled'),
            'simulate'      => (bool) ASES_Settings::get('general.simulate'),
            'logging'       => (bool) ASES_Settings::get('general.log_emails'),
            'sns_enabled'   => (bool) ASES_Settings::get('sns.enabled'),
            'connections'   => count(ASES_Settings::connections()),
            'senders'       => $senders,
            'all_time'      => $all_time,
            'range'         => ASES_Logger::counts($from, wp_date('Y-m-d 23:59:59', $now)),
            'today'         => ASES_Logger::counts($today . ' 00:00:00', $today . ' 23:59:59'),
            'series'        => ASES_Logger::series($days),
            'heatmap'       => ASES_Logger::heatmap($days),
            'by_connection' => ASES_Logger::by_connection($days),
            'recent'        => ASES_Logger::recent(6),
            'sources'       => ASES_Logger::top_sources($days),
            'suppressed'    => ASES_Suppression::count(),
            'days'          => $days,
        ];
    }
}
