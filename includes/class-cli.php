<?php
defined('ABSPATH') || exit;

/**
 * WP-CLI: wp ses-smtp <command>
 */
class ASES_Cli
{
    /**
     * Sends a test email through Amazon SES.
     *
     * ## OPTIONS
     *
     * <to>
     * : Recipient address.
     *
     * [--subject=<subject>]
     * : Subject line.
     *
     * [--connection=<id>]
     * : Connection id (see `wp ses-smtp connections`).
     *
     * ## EXAMPLES
     *
     *     wp ses-smtp test me@example.com
     */
    public function test($args, $assoc)
    {
        $to  = $args[0];
        $res = ASES_Mailer::send_debug($to, isset($assoc['subject']) ? $assoc['subject'] : 'KoraSMTP for Amazon SES CLI test', "Test email sent from WP-CLI.\n\n" . home_url(), [], isset($assoc['connection']) ? $assoc['connection'] : null);
        foreach ($res['log'] as $line) {
            WP_CLI::log($line);
        }
        $res['success'] ? WP_CLI::success('Email sent to ' . $to) : WP_CLI::error($res['error'] ?: 'Send failed');
    }

    /**
     * Checks the SMTP connection and authentication.
     */
    public function check($args, $assoc)
    {
        $conns = ASES_Settings::connections();
        if (!$conns) {
            WP_CLI::error('No connections configured.');
        }
        $failed = false;
        foreach ($conns as $id => $stored) {
            $c = ASES_Settings::connection($id);
            WP_CLI::log(sprintf('== %s (%s, %s) ==', $c['title'], $c['transport'], $c['region']));
            if ($c['transport'] === 'smtp') {
                $res = ASES_Ses_Api::test_smtp($c);
                $res['success'] ? WP_CLI::log('SMTP OK: ' . $res['message']) : WP_CLI::warning('SMTP: ' . $res['message']);
                $failed = $failed || !$res['success'];
            }
            if ($c['has_iam']) {
                $acc = (new ASES_Ses_Api($c['access_key'], $c['secret_key'], $c['region']))->account();
                if (is_wp_error($acc)) {
                    WP_CLI::warning('API: ' . $acc->get_error_message());
                    $failed = $failed || $c['transport'] === 'api';
                } else {
                    WP_CLI::log(sprintf('API OK: %s/24h, %s/s, %s', $acc['SendQuota']['Max24HourSend'] ?? 0, $acc['SendQuota']['MaxSendRate'] ?? 0, !empty($acc['ProductionAccessEnabled']) ? 'production' : 'sandbox'));
                }
            }
        }
        $failed ? WP_CLI::error('Some checks failed.') : WP_CLI::success('All connections OK.');
    }

    /**
     * Lists the configured connections.
     */
    public function connections()
    {
        $default  = ASES_Settings::default_id();
        $fallback = ASES_Settings::get('routing.fallback');
        $rows = [];
        foreach (ASES_Settings::connections() as $id => $c) {
            $rows[] = [
                'id'        => $id,
                'title'     => $c['title'],
                'transport' => $c['transport'],
                'region'    => $c['region'],
                'sender'    => $c['sender_email'],
                'senders'   => implode(', ', $c['senders']),
                'role'      => $id === $default ? 'default' : ($id === $fallback ? 'fallback' : ''),
            ];
        }
        WP_CLI\Utils\format_items('table', $rows, ['id', 'title', 'transport', 'region', 'sender', 'senders', 'role']);
    }

    /**
     * Shows sending statistics.
     */
    public function stats()
    {
        $c = ASES_Logger::counts();
        WP_CLI\Utils\format_items('table', array_map(function ($k) use ($c) {
            return ['status' => $k, 'total' => $c[$k]];
        }, array_keys($c)), ['status', 'total']);
    }

    /**
     * Deletes logs older than the retention period (or all with --all).
     *
     * [--all]
     * : Delete every log.
     */
    public function prune($args, $assoc)
    {
        if (!empty($assoc['all'])) {
            ASES_Logger::delete_all();
            WP_CLI::success('All logs deleted.');
            return;
        }
        WP_CLI::success(ASES_Logger::prune((int) ASES_Settings::get('general.log_retention')) . ' logs deleted.');
    }
}
