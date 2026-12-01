<?php
defined('ABSPATH') || exit;
$ases_conn = isset($ases_conn) && $ases_conn ? $ases_conn : ASES_Settings::connection(ASES_Settings::default_id());
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr(get_bloginfo('language')); ?>">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html($subject); ?></title></head>
<body style="margin:0;padding:0;background:#F3F5FA;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#11171D;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#F3F5FA;padding:32px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#FFFFFF;border:1px solid #EAECF0;border-radius:10px;overflow:hidden;">
            <tr><td style="background:#1F2A44;padding:22px 28px;">
                <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#14B8A6;margin-right:8px;"></span>
                <span style="color:#FFFFFF;font-size:16px;font-weight:600;">KoraSMTP for Amazon SES</span>
            </td></tr>
            <tr><td style="padding:28px;">
                <h1 style="margin:0 0 12px;font-size:22px;line-height:1.3;"><?php esc_html_e('Your Amazon SES connection works!', 'korasmtp-for-amazon-ses'); ?></h1>
                <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#3d4350;">
                    <?php
                    echo wp_kses(
                        sprintf(
                            /* translators: %s: site name */
                            esc_html__('This test email was sent from %s using Amazon SES. If you are reading it, WordPress can now deliver its emails reliably.', 'korasmtp-for-amazon-ses'),
                            '<strong>' . esc_html(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)) . '</strong>'
                        ),
                        ['strong' => []]
                    );
                    ?>
                </p>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="font-size:13px;border:1px solid #EAECF0;border-radius:8px;">
                    <tr><td style="padding:10px 14px;color:#565865;border-bottom:1px solid #EAECF0;"><?php esc_html_e('Connection', 'korasmtp-for-amazon-ses'); ?></td><td style="padding:10px 14px;border-bottom:1px solid #EAECF0;"><?php echo esc_html($ases_conn ? $ases_conn['title'] : '-'); ?></td></tr>
                    <tr><td style="padding:10px 14px;color:#565865;border-bottom:1px solid #EAECF0;"><?php esc_html_e('Method', 'korasmtp-for-amazon-ses'); ?></td><td style="padding:10px 14px;border-bottom:1px solid #EAECF0;font-family:monospace;"><?php echo esc_html($ases_conn ? ($ases_conn['transport'] === 'api' ? 'SES API v2' : 'SMTP ' . $ases_conn['host'] . ':' . $ases_conn['port']) : '-'); ?></td></tr>
                    <tr><td style="padding:10px 14px;color:#565865;border-bottom:1px solid #EAECF0;"><?php esc_html_e('Region', 'korasmtp-for-amazon-ses'); ?></td><td style="padding:10px 14px;border-bottom:1px solid #EAECF0;"><?php echo esc_html($ases_conn ? $ases_conn['region'] : '-'); ?></td></tr>
                    <tr><td style="padding:10px 14px;color:#565865;"><?php esc_html_e('Date', 'korasmtp-for-amazon-ses'); ?></td><td style="padding:10px 14px;"><?php echo esc_html(wp_date('Y-m-d H:i:s')); ?></td></tr>
                </table>
            </td></tr>
            <tr><td style="padding:16px 28px;background:#F9FAFB;border-top:1px solid #EAECF0;font-size:12px;color:#8A8D92;">
                <?php echo esc_html(home_url()); ?>
            </td></tr>
        </table>
        <p style="max-width:560px;margin:16px auto 0;font-size:13px;line-height:1.5;color:#8A8D92;text-align:center;">
            <?php esc_html_e('PS: if you have a minute, please', 'korasmtp-for-amazon-ses'); ?>
            <a href="<?php echo esc_url(ASES_Admin::REVIEW_URL); ?>" style="color:#14B8A6;"><?php esc_html_e('leave a review for KoraSMTP', 'korasmtp-for-amazon-ses'); ?></a>.
        </p>
    </td></tr>
</table>
</body>
</html>
