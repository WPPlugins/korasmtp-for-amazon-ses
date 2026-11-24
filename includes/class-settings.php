<?php
defined('ABSPATH') || exit;

/**
 * Plugin configuration.
 *
 * Several Amazon SES connections can be stored. Each one sends through SMTP or
 * the SES v2 API, owns a primary sender plus optional additional senders, and
 * one of them is the default. A fallback connection (or PHP mail()) is tried
 * when the primary one fails.
 *
 * Secrets are encrypted at rest and never returned to the browser.
 */
class ASES_Settings
{
    const OPTION = 'ases_settings';

    private static $cache = null;

    public static function regions()
    {
        return [
            'us-east-1'      => 'US East (N. Virginia)',
            'us-east-2'      => 'US East (Ohio)',
            'us-west-1'      => 'US West (N. California)',
            'us-west-2'      => 'US West (Oregon)',
            'af-south-1'     => 'Africa (Cape Town)',
            'ap-south-1'     => 'Asia Pacific (Mumbai)',
            'ap-south-2'     => 'Asia Pacific (Hyderabad)',
            'ap-northeast-1' => 'Asia Pacific (Tokyo)',
            'ap-northeast-2' => 'Asia Pacific (Seoul)',
            'ap-northeast-3' => 'Asia Pacific (Osaka)',
            'ap-southeast-1' => 'Asia Pacific (Singapore)',
            'ap-southeast-2' => 'Asia Pacific (Sydney)',
            'ap-southeast-3' => 'Asia Pacific (Jakarta)',
            'ca-central-1'   => 'Canada (Central)',
            'eu-central-1'   => 'Europe (Frankfurt)',
            'eu-central-2'   => 'Europe (Zurich)',
            'eu-west-1'      => 'Europe (Ireland)',
            'eu-west-2'      => 'Europe (London)',
            'eu-west-3'      => 'Europe (Paris)',
            'eu-north-1'     => 'Europe (Stockholm)',
            'eu-south-1'     => 'Europe (Milan)',
            'il-central-1'   => 'Israel (Tel Aviv)',
            'me-south-1'     => 'Middle East (Bahrain)',
            'me-central-1'   => 'Middle East (UAE)',
            'sa-east-1'      => 'South America (São Paulo)',
            'us-gov-west-1'  => 'AWS GovCloud (US-West)',
            'us-gov-east-1'  => 'AWS GovCloud (US-East)',
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Defaults                                                            */
    /* ------------------------------------------------------------------ */

    public static function connection_defaults()
    {
        return [
            'id'               => '',
            'title'            => 'Amazon SES',
            'transport'        => 'smtp',   // smtp | api
            'region'           => 'us-east-1',
            'key_store'        => 'db',     // db | wp_config
            // SMTP
            'host'             => '',
            'port'             => 587,
            'encryption'       => 'tls',
            'username'         => '',
            'password'         => '',
            'timeout'          => 15,
            // IAM (required for the API transport, optional for SMTP stats)
            'access_key'       => '',
            'secret_key'       => '',
            // Sender
            'sender_email'     => '',
            'sender_name'      => '',
            'force_from_email' => true,
            'force_from_name'  => false,
            'set_return_path'  => true,
            'reply_to'         => '',
            'senders'          => [],
            // SES extras
            'config_set'       => '',
            'message_tags'     => '',
            'created_at'       => '',
        ];
    }

    public static function defaults()
    {
        return [
            'connections' => [],
            'routing'     => [
                'default'  => '',
                'fallback' => '',
            ],
            'general'     => [
                'enabled'        => true,
                'log_emails'     => true,
                'store_body'     => true,
                'log_retention'  => 30,
                'simulate'       => false,
                'plain_text_alt' => false,
                'dash_widget'    => true,
            ],
            'alerts'      => [
                'enabled'          => false,
                'throttle'         => 60,
                'summary'          => false,
                'summary_freq'     => 'weekly',
                'summary_day'      => 'mon',
                'email_enabled'    => true,
                'email'            => get_option('admin_email'),
                'slack_enabled'    => false,
                'slack_url'        => '',
                'discord_enabled'  => false,
                'discord_url'      => '',
                'telegram_enabled' => false,
                'telegram_token'   => '',
                'telegram_chat'    => '',
                'pushover_enabled' => false,
                'pushover_token'   => '',
                'pushover_user'    => '',
                'webhook_enabled'  => false,
                'webhook_url'      => '',
            ],
            'sns'         => [
                'enabled'           => false,
                'token'             => '',
                'auto_suppress'     => true,
                'suppress_soft'     => false,
                'apply_suppression' => true,
                'track_delivery'    => true,
            ],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Reading                                                             */
    /* ------------------------------------------------------------------ */

    public static function all()
    {
        if (self::$cache === null) {
            $stored = get_option(self::OPTION, []);
            $stored = is_array($stored) ? self::migrate($stored) : [];
            $all    = self::merge(self::defaults(), $stored);

            $conns = [];
            foreach ((array) ($stored['connections'] ?? []) as $id => $c) {
                if (is_array($c)) {
                    $c        = array_merge(self::connection_defaults(), array_intersect_key($c, self::connection_defaults()));
                    $c['id']  = (string) $id;
                    $c['senders'] = array_values(array_filter((array) $c['senders']));
                    $conns[$id] = $c;
                }
            }
            $all['connections'] = $conns;

            if (!$all['sns']['token']) {
                $all['sns']['token'] = wp_generate_password(24, false, false);
                $stored['sns'] = $all['sns'];
                update_option(self::OPTION, array_merge($stored, ['sns' => $all['sns']]), false);
            }
            if ($conns && !isset($conns[$all['routing']['default']])) {
                $all['routing']['default'] = (string) key($conns);
            }
            self::$cache = $all;
        }
        return self::$cache;
    }

    public static function get($path, $default = null)
    {
        $value = self::all();
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return $default;
            }
            $value = $value[$key];
        }
        return $value;
    }

    /** Raw stored connections (secrets still encrypted). */
    public static function connections()
    {
        return self::get('connections', []);
    }

    /**
     * A connection ready to use: secrets decrypted, wp-config constants applied.
     */
    public static function connection($id)
    {
        $all = self::connections();
        if (!isset($all[$id])) {
            return null;
        }
        $c = $all[$id];

        if ($c['key_store'] === 'wp_config') {
            $c['username']   = defined('ASES_SMTP_USERNAME') ? ASES_SMTP_USERNAME : '';
            $c['password']   = defined('ASES_SMTP_PASSWORD') ? ASES_SMTP_PASSWORD : '';
            $c['access_key'] = defined('ASES_AWS_ACCESS_KEY_ID') ? ASES_AWS_ACCESS_KEY_ID : '';
            $c['secret_key'] = defined('ASES_AWS_SECRET_ACCESS_KEY') ? ASES_AWS_SECRET_ACCESS_KEY : '';
            if (defined('ASES_SMTP_REGION') && ASES_SMTP_REGION) {
                $c['region'] = ASES_SMTP_REGION;
            }
        } else {
            $c['password']   = ASES_Crypto::decrypt($c['password']);
            $c['secret_key'] = ASES_Crypto::decrypt($c['secret_key']);
        }

        $c['host']    = self::host($c);
        $c['port']    = (int) $c['port'];
        $c['has_iam'] = $c['access_key'] !== '' && $c['secret_key'] !== '';

        return $c;
    }

    public static function host($c)
    {
        return !empty($c['host']) ? trim($c['host']) : 'email-smtp.' . $c['region'] . '.amazonaws.com'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon SES API endpoint, not an offloaded asset.
    }

    public static function default_id()
    {
        return (string) self::get('routing.default');
    }

    /** sender email (lowercase) => connection id */
    public static function mappings()
    {
        $map = [];
        foreach (self::connections() as $id => $c) {
            foreach (array_merge([$c['sender_email']], $c['senders']) as $email) {
                $email = strtolower(trim($email));
                if ($email && !isset($map[$email])) {
                    $map[$email] = $id;
                }
            }
        }
        return $map;
    }

    /** Connection id that should send an email from $from. */
    public static function route($from)
    {
        $map  = self::mappings();
        $from = strtolower(trim((string) $from));
        if ($from && isset($map[$from])) {
            return $map[$from];
        }
        return self::default_id();
    }

    public static function is_ready(array $c)
    {
        if (empty($c['sender_email'])) {
            return false;
        }
        return $c['transport'] === 'api'
            ? ($c['access_key'] !== '' && $c['secret_key'] !== '')
            : ($c['username'] !== '' && $c['password'] !== '');
    }

    public static function is_configured()
    {
        $id = self::default_id();
        $c  = $id ? self::connection($id) : null;
        return $c && self::is_ready($c);
    }

    /** Settings safe for the admin app. */
    public static function for_client()
    {
        $s      = self::all();
        $health = (array) get_option('ases_connection_health', []);

        foreach ($s['connections'] as $id => $c) {
            $s['connections'][$id]['has_password'] = $c['password'] !== '';
            $s['connections'][$id]['has_secret']   = $c['secret_key'] !== '';
            $s['connections'][$id]['password']     = '';
            $s['connections'][$id]['secret_key']   = '';
            $s['connections'][$id]['effective_host'] = self::host($c);
            $full = self::connection($id);
            $s['connections'][$id]['ready']   = self::is_ready($full);
            $s['connections'][$id]['has_iam'] = $full['has_iam'];
            $s['connections'][$id]['health']  = isset($health[$id]) ? $health[$id] : null;
        }
        $s['connections'] = array_values($s['connections']);

        $s['meta'] = [
            'configured'   => self::is_configured(),
            'regions'      => self::regions(),
            'wp_config'    => [
                'ASES_SMTP_USERNAME'         => defined('ASES_SMTP_USERNAME'),
                'ASES_SMTP_PASSWORD'         => defined('ASES_SMTP_PASSWORD'),
                'ASES_SMTP_REGION'           => defined('ASES_SMTP_REGION'),
                'ASES_AWS_ACCESS_KEY_ID'     => defined('ASES_AWS_ACCESS_KEY_ID'),
                'ASES_AWS_SECRET_ACCESS_KEY' => defined('ASES_AWS_SECRET_ACCESS_KEY'),
            ],
            'sns_endpoint' => rest_url(ASES_Rest::NS . '/sns/' . $s['sns']['token']),
            'encryption'   => ASES_Crypto::available(),
        ];

        return $s;
    }

    /* ------------------------------------------------------------------ */
    /* Writing                                                             */
    /* ------------------------------------------------------------------ */

    public static function save_connection(array $input)
    {
        $stored = self::stored();
        $all    = self::all();
        $id     = isset($input['id']) ? sanitize_key($input['id']) : '';
        $is_new = !$id || !isset($all['connections'][$id]);
        $cur    = $is_new ? self::connection_defaults() : $all['connections'][$id];

        if ($is_new) {
            $id = 'ses_' . strtolower(wp_generate_password(8, false, false));
            $cur['created_at'] = current_time('mysql');
        }

        $c = $cur;
        foreach (self::connection_defaults() as $key => $default) {
            if (in_array($key, ['id', 'created_at', 'password', 'secret_key', 'senders'], true) || !array_key_exists($key, $input)) {
                continue;
            }
            $v = $input[$key];
            if (is_bool($default)) {
                $c[$key] = filter_var($v, FILTER_VALIDATE_BOOLEAN);
            } elseif (is_int($default)) {
                $c[$key] = (int) $v;
            } elseif (in_array($key, ['sender_email', 'reply_to'], true)) {
                $c[$key] = strtolower(sanitize_email(is_scalar($v) ? (string) $v : ''));
            } elseif ($key === 'message_tags') {
                $c[$key] = sanitize_textarea_field($v);
            } else {
                $c[$key] = sanitize_text_field(is_scalar($v) ? (string) $v : '');
            }
        }
        $c['access_key'] = strtoupper(trim($c['access_key']));

        foreach (['password', 'secret_key'] as $secret) {
            $submitted = isset($input[$secret]) ? trim((string) $input[$secret]) : '';
            if ($submitted !== '') {
                $c[$secret] = ASES_Crypto::encrypt($submitted);
            }
            if (!empty($input['clear_' . $secret])) {
                $c[$secret] = '';
            }
        }
        if ($c['title'] === '') {
            $c['title'] = 'Amazon SES ' . $c['region'];
        }

        $errors = self::validate_connection($c, $id);
        if ($errors) {
            return new WP_Error('ases_validation', __('Please check the highlighted fields.', 'korasmtp-for-amazon-ses'), ['status' => 422, 'fields' => $errors]);
        }

        $c['id'] = $id;
        $stored['connections'][$id] = $c;
        if (empty($stored['routing']['default']) || !isset($stored['connections'][$stored['routing']['default']])) {
            $stored['routing']['default'] = $id;
        }
        self::write($stored);
        delete_transient('ases_account_' . $id);

        return ['id' => $id, 'settings' => self::for_client()];
    }

    public static function delete_connection($id)
    {
        $stored = self::stored();
        if (!isset($stored['connections'][$id])) {
            return new WP_Error('ases_not_found', __('Connection not found.', 'korasmtp-for-amazon-ses'), ['status' => 404]);
        }
        unset($stored['connections'][$id]);
        if (($stored['routing']['default'] ?? '') === $id) {
            $stored['routing']['default'] = $stored['connections'] ? (string) key($stored['connections']) : '';
        }
        if (($stored['routing']['fallback'] ?? '') === $id) {
            $stored['routing']['fallback'] = '';
        }
        self::write($stored);
        return self::for_client();
    }

    public static function set_senders($id, array $senders)
    {
        $stored = self::stored();
        if (!isset($stored['connections'][$id])) {
            return new WP_Error('ases_not_found', __('Connection not found.', 'korasmtp-for-amazon-ses'), ['status' => 404]);
        }
        $stored['connections'][$id]['senders'] = array_values(array_unique(array_filter(array_map(function ($e) {
            return strtolower(sanitize_email($e));
        }, $senders))));
        self::write($stored);
        return self::for_client();
    }

    /** general | alerts | sns | routing */
    public static function save_section($section, array $input)
    {
        $defaults = self::defaults();
        if (!isset($defaults[$section]) || $section === 'connections') {
            return new WP_Error('ases_bad_section', __('Unknown section.', 'korasmtp-for-amazon-ses'), ['status' => 400]);
        }

        $all   = self::all();
        $clean = [];

        foreach ($defaults[$section] as $key => $default) {
            if ($section === 'sns' && $key === 'token') {
                $clean[$key] = $all['sns']['token'];
                continue;
            }
            if (!array_key_exists($key, $input)) {
                $clean[$key] = $all[$section][$key];
                continue;
            }
            $v = $input[$key];
            if (is_bool($default)) {
                $clean[$key] = filter_var($v, FILTER_VALIDATE_BOOLEAN);
            } elseif (is_int($default)) {
                $clean[$key] = (int) $v;
            } elseif (!is_scalar($v)) {
                $clean[$key] = '';
            } elseif ($key === 'email') {
                $clean[$key] = sanitize_email((string) $v);
            } elseif (substr($key, -4) === '_url') {
                $clean[$key] = esc_url_raw(trim((string) $v));
            } else {
                $clean[$key] = sanitize_text_field(is_scalar($v) ? (string) $v : '');
            }
        }

        $errors = [];
        if ($section === 'routing') {
            $conns = $all['connections'];
            if ($clean['default'] !== '' && !isset($conns[$clean['default']])) {
                $errors['default'] = __('Invalid connection.', 'korasmtp-for-amazon-ses');
            }
            if ($clean['fallback'] !== '' && $clean['fallback'] !== 'php_mail' && !isset($conns[$clean['fallback']])) {
                $errors['fallback'] = __('Invalid connection.', 'korasmtp-for-amazon-ses');
            }
            if ($clean['fallback'] !== '' && $clean['fallback'] === $clean['default']) {
                $errors['fallback'] = __('The fallback connection must be different from the default one.', 'korasmtp-for-amazon-ses');
            }
        }
        if ($section === 'alerts') {
            if ($clean['email_enabled'] && !is_email($clean['email'])) {
                $errors['email'] = __('Invalid email.', 'korasmtp-for-amazon-ses');
            }
            foreach (['slack' => 'slack_url', 'discord' => 'discord_url', 'webhook' => 'webhook_url'] as $ch => $f) {
                if ($clean[$ch . '_enabled'] && !wp_http_validate_url($clean[$f])) {
                    $errors[$f] = __('Invalid URL.', 'korasmtp-for-amazon-ses');
                }
            }
            if ($clean['telegram_enabled'] && (!preg_match('/^\d+:[\w-]{20,}$/', $clean['telegram_token']) || $clean['telegram_chat'] === '')) {
                $errors['telegram_token'] = __('Enter the bot token and the chat ID.', 'korasmtp-for-amazon-ses');
            }
            if ($clean['pushover_enabled'] && ($clean['pushover_token'] === '' || $clean['pushover_user'] === '')) {
                $errors['pushover_token'] = __('Enter the application token and the user key.', 'korasmtp-for-amazon-ses');
            }
        }
        if ($errors) {
            return new WP_Error('ases_validation', __('Please check the highlighted fields.', 'korasmtp-for-amazon-ses'), ['status' => 422, 'fields' => $errors]);
        }

        $stored = self::stored();
        $stored[$section] = $clean;
        self::write($stored);

        if (in_array($section, ['general', 'alerts'], true)) {
            ASES_Cron::schedule();
        }

        return self::for_client();
    }

    public static function regenerate_sns_token()
    {
        $stored = self::stored();
        $stored['sns'] = array_merge(self::get('sns'), ['token' => wp_generate_password(24, false, false)]);
        self::write($stored);
    }

    public static function flush()
    {
        self::$cache = null;
    }

    /* ------------------------------------------------------------------ */

    private static function validate_connection(array $c, $id)
    {
        $e = [];
        if (!in_array($c['transport'], ['smtp', 'api'], true)) {
            $e['transport'] = __('Invalid sending method.', 'korasmtp-for-amazon-ses');
        }
        if (!isset(self::regions()[$c['region']]) && empty($c['host'])) {
            $e['region'] = __('Invalid region.', 'korasmtp-for-amazon-ses');
        }
        if (!is_email($c['sender_email'])) {
            $e['sender_email'] = __('Enter a valid sender email.', 'korasmtp-for-amazon-ses');
        } else {
            $owner = self::mappings()[$c['sender_email']] ?? null;
            if ($owner && $owner !== $id) {
                $e['sender_email'] = __('This email already belongs to another connection.', 'korasmtp-for-amazon-ses');
            }
        }
        if ($c['reply_to'] !== '' && !is_email($c['reply_to'])) {
            $e['reply_to'] = __('Invalid email.', 'korasmtp-for-amazon-ses');
        }
        if ($c['config_set'] !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $c['config_set'])) {
            $e['config_set'] = __('Only letters, numbers, hyphens and underscores (max. 64).', 'korasmtp-for-amazon-ses');
        }
        if ($c['key_store'] === 'db') {
            if ($c['transport'] === 'smtp') {
                if (!in_array((int) $c['port'], [25, 465, 587, 2465, 2587], true) && empty($c['host'])) {
                    $e['port'] = __('SES accepts ports 25, 465, 587, 2465 or 2587.', 'korasmtp-for-amazon-ses');
                }
                if ($c['username'] === '') {
                    $e['username'] = __('The SMTP username is required.', 'korasmtp-for-amazon-ses');
                }
                if ($c['password'] === '') {
                    $e['password'] = __('The SMTP password is required.', 'korasmtp-for-amazon-ses');
                }
            }
            if ($c['transport'] === 'api' || $c['access_key'] !== '') {
                if (!preg_match('/^[A-Z0-9]{16,128}$/', $c['access_key'])) {
                    $e['access_key'] = __('Invalid Access Key ID.', 'korasmtp-for-amazon-ses');
                }
                if ($c['secret_key'] === '') {
                    $e['secret_key'] = __('The Secret Access Key is required.', 'korasmtp-for-amazon-ses');
                }
            }
        }
        return $e;
    }

    private static function stored()
    {
        $stored = get_option(self::OPTION, []);
        $stored = is_array($stored) ? self::migrate($stored) : [];
        $all    = self::all();
        foreach (['routing', 'general', 'alerts', 'sns'] as $k) {
            $stored[$k] = isset($stored[$k]) && is_array($stored[$k]) ? array_merge($all[$k], $stored[$k]) : $all[$k];
        }
        $stored['connections'] = isset($stored['connections']) && is_array($stored['connections']) ? $stored['connections'] : [];
        return $stored;
    }

    private static function write(array $stored)
    {
        update_option(self::OPTION, $stored, false);
        self::$cache = null;
    }

    /** Converts the 1.0 single-connection format. */
    private static function migrate(array $s)
    {
        if (!isset($s['connection']) || !is_array($s['connection'])) {
            return $s;
        }
        $old = $s['connection'];
        $api = isset($s['api']) && is_array($s['api']) ? $s['api'] : [];

        if (!empty($old['username']) || !empty($old['password']) || ($old['key_store'] ?? '') === 'wp_config') {
            $c = array_merge(self::connection_defaults(), [
                'title'            => 'Amazon SES',
                'region'           => $old['region'] ?? 'us-east-1',
                'key_store'        => $old['key_store'] ?? 'db',
                'host'             => $old['host'] ?? '',
                'port'             => (int) ($old['port'] ?? 587),
                'encryption'       => $old['encryption'] ?? 'tls',
                'username'         => $old['username'] ?? '',
                'password'         => $old['password'] ?? '',
                'timeout'          => (int) ($old['timeout'] ?? 15),
                'access_key'       => !empty($api['enabled']) ? ($api['access_key'] ?? '') : '',
                'secret_key'       => !empty($api['enabled']) ? ($api['secret_key'] ?? '') : '',
                'sender_email'     => $old['from_email'] ?? '',
                'sender_name'      => $old['from_name'] ?? '',
                'force_from_email' => !empty($old['force_from_email']),
                'force_from_name'  => !empty($old['force_from_name']),
                'set_return_path'  => !empty($old['set_return_path']),
                'reply_to'         => $old['reply_to'] ?? '',
                'config_set'       => $old['config_set'] ?? '',
                'message_tags'     => $old['message_tags'] ?? '',
                'created_at'       => current_time('mysql'),
            ]);
            $c['id'] = 'ses_default';
            $s['connections'] = ['ses_default' => $c];
            $s['routing'] = ['default' => 'ses_default', 'fallback' => !empty($s['general']['fallback_php']) ? 'php_mail' : ''];
        }
        if (isset($s['alerts']['webhook_type']) && !empty($s['alerts']['webhook_url'])) {
            $type = $s['alerts']['webhook_type'];
            if (in_array($type, ['slack', 'discord'], true)) {
                $s['alerts'][$type . '_enabled'] = true;
                $s['alerts'][$type . '_url']     = $s['alerts']['webhook_url'];
                $s['alerts']['webhook_url']      = '';
            } elseif ($type === 'generic') {
                $s['alerts']['webhook_enabled'] = true;
            }
        }
        unset($s['connection'], $s['api'], $s['alerts']['webhook_type'], $s['general']['fallback_php']);
        update_option(self::OPTION, $s, false);
        return $s;
    }

    private static function merge(array $defaults, array $stored)
    {
        foreach ($defaults as $key => $value) {
            if ($key === 'connections') {
                continue;
            }
            if (is_array($value) && isset($stored[$key]) && is_array($stored[$key])) {
                $defaults[$key] = array_merge($value, array_intersect_key($stored[$key], $value));
            }
        }
        return $defaults;
    }
}
