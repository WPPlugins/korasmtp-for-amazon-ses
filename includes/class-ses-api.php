<?php
defined('ABSPATH') || exit;

/**
 * Minimal Amazon SES v2 client (Signature Version 4): sending raw emails
 * (API transport) and the account features: quota, sandbox status and
 * sending identities.
 */
class ASES_Ses_Api
{
    private $access_key;
    private $secret_key;
    private $region;

    public function __construct($access_key, $secret_key, $region)
    {
        $this->access_key = trim($access_key);
        $this->secret_key = trim($secret_key);
        $this->region     = $region;
    }

    /**
     * API client for a stored connection (needs its IAM keys).
     */
    public static function for_connection($id)
    {
        $c = ASES_Settings::connection($id);
        if (!$c) {
            return new WP_Error('ases_not_found', __('Connection not found.', 'korasmtp-for-amazon-ses'), ['status' => 404]);
        }
        if (!$c['has_iam']) {
            return new WP_Error('ases_api_off', __('This connection has no IAM keys (Access Key / Secret Key). Add them when editing the connection to use the API.', 'korasmtp-for-amazon-ses'), ['status' => 422]);
        }
        return new self($c['access_key'], $c['secret_key'], $c['region']);
    }

    /** POST /v2/email/outbound-emails with raw MIME content. */
    public function send_raw($mime, array $destinations, $config_set = '', array $tags = [])
    {
        // The SES v2 API requires the raw MIME message base64-encoded.
        $body = ['Content' => ['Raw' => ['Data' => base64_encode($mime)]]]; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
        if ($destinations) {
            $body['Destination'] = ['ToAddresses' => array_values($destinations)];
        }
        if ($config_set !== '') {
            $body['ConfigurationSetName'] = $config_set;
        }
        if ($tags) {
            $body['EmailTags'] = $tags;
        }
        return $this->request('POST', '/v2/email/outbound-emails', [], $body);
    }

    /** GET /v2/email/account */
    public function account()
    {
        return $this->request('GET', '/v2/email/account');
    }

    /** GET /v2/email/identities (all pages) */
    public function identities()
    {
        $items = [];
        $token = null;
        $guard = 0;
        do {
            $query = ['PageSize' => 100];
            if ($token) {
                $query['NextToken'] = $token;
            }
            $res = $this->request('GET', '/v2/email/identities', $query);
            if (is_wp_error($res)) {
                return $res;
            }
            $items = array_merge($items, isset($res['EmailIdentities']) ? $res['EmailIdentities'] : []);
            $token = isset($res['NextToken']) ? $res['NextToken'] : null;
        } while ($token && ++$guard < 20);

        return $items;
    }

    /** GET /v2/email/identities/{identity} */
    public function identity($identity)
    {
        return $this->request('GET', '/v2/email/identities/' . rawurlencode($identity));
    }

    /** POST /v2/email/identities — email gets a verification mail, domain returns DKIM tokens. */
    public function create_identity($identity)
    {
        return $this->request('POST', '/v2/email/identities', [], ['EmailIdentity' => $identity]);
    }

    /** DELETE /v2/email/identities/{identity} */
    public function delete_identity($identity)
    {
        return $this->request('DELETE', '/v2/email/identities/' . rawurlencode($identity));
    }

    /* ------------------------------------------------------------------ */

    private function request($method, $path, array $query = [], $body = null)
    {
        $host    = 'email.' . $this->region . '.amazonaws.com'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon SES API endpoint, not an offloaded asset.
        $payload = $body === null ? '' : wp_json_encode($body);
        $amzdate = gmdate('Ymd\THis\Z');
        $date    = substr($amzdate, 0, 8);

        ksort($query);
        $qs = [];
        foreach ($query as $k => $v) {
            $qs[] = rawurlencode($k) . '=' . rawurlencode((string) $v);
        }
        $canonical_query = implode('&', $qs);

        $canonical_uri = implode('/', array_map(function ($seg) {
            return rawurlencode(rawurldecode($seg));
        }, explode('/', $path)));

        $headers = [
            'content-type' => 'application/json',
            'host'         => $host,
            'x-amz-date'   => $amzdate,
        ];

        $canonical_headers = '';
        foreach ($headers as $k => $v) {
            $canonical_headers .= $k . ':' . $v . "\n";
        }
        $signed_headers = implode(';', array_keys($headers));

        $canonical_request = implode("\n", [
            $method,
            $canonical_uri,
            $canonical_query,
            $canonical_headers,
            $signed_headers,
            hash('sha256', $payload),
        ]);

        $scope          = "{$date}/{$this->region}/ses/aws4_request";
        $string_to_sign = "AWS4-HMAC-SHA256\n{$amzdate}\n{$scope}\n" . hash('sha256', $canonical_request);

        $k_date    = hash_hmac('sha256', $date, 'AWS4' . $this->secret_key, true);
        $k_region  = hash_hmac('sha256', $this->region, $k_date, true);
        $k_service = hash_hmac('sha256', 'ses', $k_region, true);
        $k_signing = hash_hmac('sha256', 'aws4_request', $k_service, true);
        $signature = hash_hmac('sha256', $string_to_sign, $k_signing);

        $headers['Authorization'] = "AWS4-HMAC-SHA256 Credential={$this->access_key}/{$scope}, SignedHeaders={$signed_headers}, Signature={$signature}";
        unset($headers['host']);

        $url = 'https://' . $host . $canonical_uri . ($canonical_query ? '?' . $canonical_query : '');

        $response = wp_remote_request($url, [
            'method'  => $method,
            'headers' => $headers,
            'body'    => $payload === '' ? null : $payload,
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $json = json_decode(wp_remote_retrieve_body($response), true);

        if ($code < 200 || $code >= 300) {
            $msg = is_array($json) && isset($json['message']) ? $json['message'] : (is_array($json) && isset($json['Message']) ? $json['Message'] : wp_remote_retrieve_response_message($response));
            return new WP_Error('ases_api_' . $code, sprintf('Amazon SES (%d): %s', $code, $msg), ['status' => 400]);
        }

        return is_array($json) ? $json : [];
    }

    /* ------------------------------------------------------------------ */
    /* SMTP helpers                                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Derives the SES SMTP password from an IAM secret access key
     * (algorithm documented by AWS, version 4).
     */
    public static function smtp_password($secret_key, $region)
    {
        $sig = hash_hmac('sha256', '11111111', 'AWS4' . $secret_key, true);
        $sig = hash_hmac('sha256', $region, $sig, true);
        $sig = hash_hmac('sha256', 'ses', $sig, true);
        $sig = hash_hmac('sha256', 'aws4_request', $sig, true);
        $sig = hash_hmac('sha256', 'SendRawEmail', $sig, true);

        // SES SMTP password = base64(version byte + signature), as documented by AWS.
        return base64_encode(chr(0x04) . $sig); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }

    /**
     * Opens an SMTP session, negotiates TLS and authenticates, without
     * sending anything. Returns the transcript.
     */
    public static function test_smtp(array $c)
    {
        if (!class_exists('\PHPMailer\PHPMailer\SMTP')) {
            require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
            require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
        }

        $log   = [];
        $start = microtime(true);
        $smtp  = new \PHPMailer\PHPMailer\SMTP();
        $smtp->do_debug    = \PHPMailer\PHPMailer\SMTP::DEBUG_SERVER;
        $smtp->Timeout     = max(5, (int) $c['timeout']);
        $smtp->Debugoutput = function ($line) use (&$log) {
            $line = rtrim($line);
            if (preg_match('/^CLIENT -> SERVER: [A-Za-z0-9+\/=]{8,}$/', $line)) {
                $line = 'CLIENT -> SERVER: [credentials hidden]';
            }
            $log[] = $line;
        };

        $host = ($c['encryption'] === 'ssl' ? 'ssl://' : '') . $c['host'];
        $fail = function ($message) use (&$log, $smtp, $start) {
            $smtp->close();
            return [
                'success' => false,
                'message' => $message,
                'log'     => $log,
                'time'    => round((microtime(true) - $start) * 1000),
            ];
        };

        if (!$smtp->connect($host, $c['port'], $smtp->Timeout)) {
            $err = $smtp->getError();
            /* translators: %1$s: value, %2$d: number, %3$s: value */
            return $fail(sprintf(__('Could not connect to %1$s:%2$d. %3$s Check that your host allows outgoing connections on that port.', 'korasmtp-for-amazon-ses'), $c['host'], $c['port'], isset($err['error']) ? $err['error'] : ''));
        }

        $helo = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'localhost';

        if (!$smtp->hello($helo)) {
            return $fail(__('The server rejected the EHLO greeting.', 'korasmtp-for-amazon-ses'));
        }

        if ($c['encryption'] === 'tls') {
            if (!$smtp->startTLS()) {
                return $fail(__('Could not start STARTTLS. Try SSL on port 465.', 'korasmtp-for-amazon-ses'));
            }
            $smtp->hello($helo);
        }

        if (!$smtp->authenticate($c['username'], $c['password'])) {
            $err = $smtp->getError();
            /* translators: %1$s: value, %2$s: value */
            return $fail(sprintf(__('Authentication rejected by SES: %1$s Check the SMTP username/password and that they belong to the %2$s region.', 'korasmtp-for-amazon-ses'), trim((isset($err['error']) ? $err['error'] : '') . ' ' . (isset($err['smtp_code']) ? $err['smtp_code'] : '')) . '.', $c['region']));
        }

        $smtp->quit();
        $smtp->close();

        return [
            'success' => true,
            /* translators: %1$s: value, %2$d: number */
            'message' => sprintf(__('Connected and authenticated successfully with %1$s:%2$d.', 'korasmtp-for-amazon-ses'), $c['host'], $c['port']),
            'log'     => $log,
            'time'    => round((microtime(true) - $start) * 1000),
        ];
    }
}
