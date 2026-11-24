<?php
defined('ABSPATH') || exit;

if (!class_exists('\PHPMailer\PHPMailer\PHPMailer', false)) {
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
}
if (!class_exists('WP_PHPMailer', false) && file_exists(ABSPATH . WPINC . '/class-wp-phpmailer.php')) {
    require_once ABSPATH . WPINC . '/class-wp-phpmailer.php';
}

if (!class_exists('ASES_Transport_Mailer_Base', false)) {
    if (class_exists('WP_PHPMailer', false)) {
        class ASES_Transport_Mailer_Base extends WP_PHPMailer
        {
        }
    } else {
        class ASES_Transport_Mailer_Base extends \PHPMailer\PHPMailer\PHPMailer
        {
        }
    }
}

/**
 * The PHPMailer instance wp_mail() uses while this plugin is active.
 *
 * Setting Mailer = 'ases' makes PHPMailer::postSend() call asesSend(), which
 * delivers through the planned SES connection (SMTP or API) and, when it
 * fails, transparently through the fallback connection — so the caller of
 * wp_mail() only sees a failure when every route failed.
 */
class ASES_Transport_Mailer extends ASES_Transport_Mailer_Base
{
    /** @var array|null ['primary' => conn, 'fallback' => conn|'php_mail'|null, ...] */
    public $ases_plan = null;

    /** @var array|null ['connection' => id, 'message_id' => string, 'note' => string] */
    public $ases_result = null;

    /** @var callable|null Debug line collector. */
    public $ases_debug = null;

    /**
     * PHPMailer only uses RFC line endings (CRLF) for 'smtp'. Our transport
     * builds the message exactly like SMTP does, so present it as 'smtp'.
     */
    public function preSend()
    {
        if ($this->Mailer !== 'ases') {
            return parent::preSend();
        }
        $this->Mailer = 'smtp';
        try {
            return parent::preSend();
        } finally {
            $this->Mailer = 'ases';
        }
    }

    protected function asesSend($header, $body)
    {
        $plan = $this->ases_plan;
        if (!$plan || empty($plan['primary'])) {
            return $this->mailSend($header, $body);
        }
        $routes = [$plan['primary']];
        if (!empty($plan['fallback'])) {
            $routes[] = $plan['fallback'];
        }

        $errors = [];

        foreach ($routes as $i => $route) {
            try {
                if ($i > 0) {
                    $this->debug('— Retrying with the fallback connection —');
                    if ($route === 'php_mail') {
                        ASES_Mailer::restore_original_sender($this);
                        $this->Mailer = 'mail';
                        $this->preSend();
                        $this->mailSend($this->MIMEHeader, $this->MIMEBody);
                        $this->Mailer = 'ases';
                        $this->ases_result = [
                            'connection' => 'php_mail',
                            'message_id' => '',
                            'note'       => implode("\n", $errors) . "\n" . __('Sent with PHP mail() (fallback).', 'korasmtp-for-amazon-ses'),
                            'fallback'   => true,
                        ];
                        return true;
                    }
                    ASES_Mailer::apply_connection($this, $route);
                    $this->Mailer = 'ases';
                    $this->preSend();
                    $header = $this->MIMEHeader;
                    $body   = $this->MIMEBody;
                }

                $message_id = $route['transport'] === 'api'
                    ? $this->sendViaApi($route)
                    : $this->sendViaSmtp($route, $header, $body);

                $this->ases_result = [
                    'connection' => $route['id'],
                    'message_id' => (string) $message_id,
                    /* translators: %s: value */
                    'note'       => $errors ? implode("\n", $errors) . "\n" . sprintf(__('Sent with the fallback connection “%s”.', 'korasmtp-for-amazon-ses'), $route['title']) : '',
                    'fallback'   => $i > 0,
                ];
                ASES_Mailer::record_health($route['id'], true);
                return true;
            } catch (\Exception $e) {
                $label    = is_array($route) ? $route['title'] : 'PHP mail()';
                $errors[] = '[' . $label . '] ' . $e->getMessage();
                if (is_array($route)) {
                    ASES_Mailer::record_health($route['id'], false, $e->getMessage());
                }
                if ($this->Mailer === 'smtp' || $this->Mailer === 'ases') {
                    $this->smtpClose();
                }
            }
        }

        $this->ases_result = [
            'connection' => is_array($plan['primary']) ? $plan['primary']['id'] : '',
            'message_id' => '',
            'note'       => '',
            'fallback'   => false,
        ];

        // Exception messages are not output here; wp_mail() turns them into a WP_Error (escaped when displayed).
        throw new \PHPMailer\PHPMailer\Exception(implode(' | ', $errors)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
    }

    private function sendViaSmtp(array $c, $header, $body)
    {
        $this->Host          = $c['host'];
        $this->Port          = $c['port'];
        $this->SMTPAuth      = true;
        $this->Username      = $c['username'];
        $this->Password      = $c['password'];
        $this->SMTPSecure    = in_array($c['encryption'], ['tls', 'ssl'], true) ? $c['encryption'] : '';
        $this->SMTPAutoTLS   = $c['encryption'] !== 'none';
        $this->Timeout       = max(5, (int) $c['timeout']);
        $this->SMTPKeepAlive = false;

        if ($this->ases_debug) {
            $this->SMTPDebug   = 3;
            $collector         = $this->ases_debug;
            $this->Debugoutput = function ($line) use ($collector) {
                $line = rtrim($line);
                if (preg_match('/^CLIENT -> SERVER: [A-Za-z0-9+\/=]{8,}$/', $line)) {
                    $line = 'CLIENT -> SERVER: [credentials hidden]';
                }
                $collector($line);
            };
        } else {
            $this->SMTPDebug = 0;
        }

        // As 'smtp', PHPMailer appends the server's error details to failures.
        $this->Mailer = 'smtp';
        try {
            $this->smtpSend($header, $body);
        } finally {
            $this->Mailer = 'ases';
        }

        $tid = $this->getSMTPInstance()->getLastTransactionID();
        return is_string($tid) ? $tid : '';
    }

    private function sendViaApi(array $c)
    {
        $raw  = $this->getSentMIMEMessage();
        $dest = [];
        foreach ([$this->getToAddresses(), $this->getCcAddresses(), $this->getBccAddresses()] as $list) {
            foreach ($list as $address) {
                $dest[] = $address[0];
            }
        }

        $this->debug('POST https://email.' . $c['region'] . '.amazonaws.com/v2/email/outbound-emails (' . size_format(strlen($raw)) . ', ' . count($dest) . ' recipient(s))'); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Amazon SES API endpoint, not an offloaded asset.

        $api = new ASES_Ses_Api($c['access_key'], $c['secret_key'], $c['region']);
        $res = $api->send_raw($raw, array_values(array_unique($dest)), $c['config_set'], ASES_Mailer::tags_array($c['message_tags']));

        if (is_wp_error($res)) {
            $this->debug('← ' . $res->get_error_message());
            throw new \PHPMailer\PHPMailer\Exception($res->get_error_message()); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $this->debug('← 200 OK MessageId ' . ($res['MessageId'] ?? ''));

        return isset($res['MessageId']) ? $res['MessageId'] : '';
    }

    private function debug($line)
    {
        if ($this->ases_debug) {
            call_user_func($this->ases_debug, $line);
        }
    }
}
