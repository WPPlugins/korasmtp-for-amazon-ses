<?php
defined('ABSPATH') || exit;

class ASES_Admin
{
    const PAGE = 'korasmtp-for-amazon-ses';

    /** WordPress.org review form. No rating is suggested. */
    const REVIEW_URL = 'https://wordpress.org/support/plugin/korasmtp-for-amazon-ses/reviews/#new-post';

    /** Option with the review request state: since (first seen), snooze (until), done. */
    const REVIEW_OPTION = 'ases_review';

    /** Review request rules: days of use, emails sent and snooze period. */
    const REVIEW_AFTER_DAYS = 7;
    const REVIEW_MIN_SENT   = 10;
    const REVIEW_SNOOZE     = 30;

    private static function review_data()
    {
        $data = get_option(self::REVIEW_OPTION);
        if (!is_array($data) || empty($data['since'])) {
            // Existing installs start counting from the update that adds this.
            $data = ['since' => time(), 'snooze' => 0, 'done' => false];
            update_option(self::REVIEW_OPTION, $data, false);
        }
        return $data;
    }

    /**
     * Whether to show the review request on the plugin dashboard. Only after
     * some real use, never again once answered, and never asking for a rating.
     *
     * @param int $sent Emails sent successfully (from the logs).
     */
    public static function review_due($sent)
    {
        $data = self::review_data();
        if (!empty($data['done']) || time() < (int) $data['snooze']) {
            return false;
        }
        if (time() - (int) $data['since'] < self::REVIEW_AFTER_DAYS * DAY_IN_SECONDS) {
            return false;
        }
        if (!ASES_Settings::is_configured()) {
            return false;
        }
        // Without logs there is no count: days of use and a working setup are enough.
        return !ASES_Settings::get('general.log_emails') || (int) $sent >= self::REVIEW_MIN_SENT;
    }

    /** @param string $action 'later' (ask again in 30 days) or 'done' (never ask again). */
    public static function review_answer($action)
    {
        $data = self::review_data();
        if ($action === 'later') {
            $data['snooze'] = time() + self::REVIEW_SNOOZE * DAY_IN_SECONDS;
        } else {
            $data['done'] = true;
        }
        update_option(self::REVIEW_OPTION, $data, false);
    }

    public static function init()
    {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'legacy_redirect']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'assets']);
        add_action('admin_notices', [__CLASS__, 'notices']);
        add_action('wp_dashboard_setup', [__CLASS__, 'dashboard_widget']);
        add_action('admin_bar_menu', [__CLASS__, 'admin_bar'], 100);
        add_filter('plugin_action_links_' . plugin_basename(ASES_FILE), [__CLASS__, 'action_links']);
    }

    public static function is_page()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only compares the current admin page, no data is changed.
        return is_admin() && isset($_GET['page']) && sanitize_key(wp_unslash($_GET['page'])) === self::PAGE;
    }

    /** Admin URL of the app, optionally at a route (e.g. 'logs'). */
    public static function url($route = '')
    {
        return admin_url('admin.php?page=' . self::PAGE . ($route !== '' ? '#/' . $route : ''));
    }

    /** Top-level menu in the left sidebar, with the plugin logo and one entry per section. */
    public static function menu()
    {
        $cap = apply_filters('ases_manage_capability', 'manage_options');

        add_menu_page(
            __('KoraSMTP for Amazon SES', 'korasmtp-for-amazon-ses'),
            __('KoraSMTP for Amazon SES', 'korasmtp-for-amazon-ses'),
            $cap,
            self::PAGE,
            [__CLASS__, 'render'],
            self::menu_icon(),
            81
        );

        add_submenu_page(self::PAGE, __('Dashboard', 'korasmtp-for-amazon-ses'), __('Dashboard', 'korasmtp-for-amazon-ses'), $cap, self::PAGE, [__CLASS__, 'render']);

        global $submenu;
        if (!current_user_can($cap)) {
            return;
        }
        $base = 'admin.php?page=' . self::PAGE . '#/';
        foreach ([
            'settings' => __('Settings', 'korasmtp-for-amazon-ses'),
            'test'     => __('Send test', 'korasmtp-for-amazon-ses'),
            'logs'     => __('Logs', 'korasmtp-for-amazon-ses'),
            'alerts'   => __('Alerts', 'korasmtp-for-amazon-ses'),
            'docs'     => __('Documentation', 'korasmtp-for-amazon-ses'),
        ] as $route => $label) {
            $submenu[self::PAGE][] = [$label, $cap, $base . $route]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
        }
    }

    /** Monochrome version of the logo (envelope + check); WordPress recolors it to match the admin scheme. */
    private static function menu_icon()
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">'
            . '<path fill="black" fill-rule="evenodd" d="M3.2 3h13.6c.7 0 1.2.5 1.2 1.2v4.3h-1.5V4.5h-13v8h8v1.5H3.2c-.7 0-1.2-.5-1.2-1.2V4.2C2 3.5 2.5 3 3.2 3z"/>'
            . '<path fill="black" d="M3.6 4.6l.9-1.1L10 7.4l5.5-3.9.9 1.1L10 9.2z"/>'
            . '<path fill="black" fill-rule="evenodd" d="M15 10a4 4 0 1 1 0 8 4 4 0 0 1 0-8zm1.9 2.4l-2.5 2.6-1.3-1.3-.8.8 2.1 2.1 3.3-3.4z"/>'
            . '</svg>';
        // Encodes a static, inline SVG as a data URI for add_menu_page(); nothing is obfuscated.
        return 'data:image/svg+xml;base64,' . base64_encode($svg); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }

    /**
     * Older admin locations (Settings submenu, and the slug used before the
     * plugin was renamed) redirect to the current page.
     */
    public static function legacy_redirect()
    {
        global $pagenow;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing, no data is changed.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (
            ($pagenow === 'options-general.php' && in_array($page, [self::PAGE, 'smtp-for-amazon-ses', 'aws-ses-smtp'], true))
            || ($pagenow === 'admin.php' && in_array($page, ['smtp-for-amazon-ses', 'aws-ses-smtp'], true))
        ) {
            wp_safe_redirect(self::url());
            exit;
        }
    }

    public static function render()
    {
        echo '<div id="ases-app" class="ases-root"><div class="ases-boot"><span class="ases-spinner"></span></div></div>';
    }

    public static function assets($hook = '')
    {
        if ($hook === 'index.php' && ASES_Settings::get('general.dash_widget') && current_user_can('manage_options')) {
            wp_register_style('ases-dashboard-widget', false, [], ASES_VERSION);
            wp_enqueue_style('ases-dashboard-widget');
            wp_add_inline_style('ases-dashboard-widget', '
            .ases-w table{width:100%;border-collapse:collapse;margin-bottom:12px}
            .ases-w th,.ases-w td{padding:8px 6px;text-align:left;border-bottom:1px solid #EAECF0}
            .ases-w td.n{text-align:right;font-weight:600}
            .ases-w .ok{color:#137A5F}.ases-w .ko{color:#B12A07}
            .ases-w .bars{display:flex;align-items:flex-end;gap:6px;height:60px;margin:6px 0 4px}
            .ases-w .bars span{flex:1;background:#147DB3;border-radius:3px 3px 0 0;min-height:2px;position:relative}
            .ases-w .bars span i{position:absolute;left:0;right:0;bottom:0;background:#EB856B;border-radius:3px 3px 0 0}
            .ases-w .days{display:flex;gap:6px;font-size:11px;color:#8A8D92}.ases-w .days span{flex:1;text-align:center}
        ');
        }

        if (!self::is_page()) {
            return;
        }

        wp_enqueue_style('ases-admin', ASES_URL . 'assets/css/admin.css', [], ASES_VERSION);

        // Applies the stored light/dark theme in <head>, before paint, to avoid a light flash.
        wp_register_script('ases-theme', false, [], ASES_VERSION, false);
        wp_enqueue_script('ases-theme');
        wp_add_inline_script('ases-theme', "(function(){try{var m=localStorage.getItem('ases_theme')||'system';var d=m==='dark'||(m==='system'&&window.matchMedia&&window.matchMedia('(prefers-color-scheme: dark)').matches);document.documentElement.setAttribute('data-ases-theme',d?'dark':'light');}catch(e){}})();");

        wp_enqueue_script('ases-admin', ASES_URL . 'assets/js/admin.js', ['wp-api-fetch'], ASES_VERSION, true);

        $user = wp_get_current_user();

        self::review_data(); // Starts the days-of-use count on first visit.

        wp_localize_script('ases-admin', 'ASES', [
            'version'   => ASES_VERSION,
            'restNs'    => ASES_Rest::NS,
            'logo'      => ASES_URL . 'assets/images/logo.svg',
            'adminUrl'  => admin_url(),
            'siteName'  => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'homeUrl'   => home_url(),
            'user'      => [
                'name'  => $user->display_name,
                'email' => $user->user_email,
            ],
            'settings'  => ASES_Settings::for_client(),
            'dateFormat'=> get_option('date_format') . ' ' . get_option('time_format'),
            'wpVersion' => get_bloginfo('version'),
            'phpVersion'=> PHP_VERSION,
            'locale'    => str_replace('_', '-', get_user_locale()),
            'i18n'      => ASES_I18n::js_strings(),
            'reviewUrl' => self::REVIEW_URL,
        ]);

        // Only on the plugin's own page (this runs inside the page check above).
        add_filter('admin_footer_text', function () {
            return sprintf(
                /* translators: %s: plugin version */
                esc_html__('KoraSMTP for Amazon SES v%s · Send your WordPress emails through Amazon SES', 'korasmtp-for-amazon-ses'),
                ASES_VERSION
            ) . ' · <a href="' . esc_url(self::REVIEW_URL) . '" target="_blank" rel="noopener noreferrer">'
                . esc_html__('Leave a review', 'korasmtp-for-amazon-ses') . '</a>';
        });
        add_filter('update_footer', '__return_empty_string', 99);
    }

    public static function notices()
    {
        if (self::is_page() || !current_user_can('manage_options')) {
            return;
        }
        $url = self::url('settings');

        if (!ASES_Settings::is_configured()) {
            echo '<div class="notice notice-warning"><p><strong>KoraSMTP for Amazon SES:</strong> '
                . esc_html__('You have not set up your Amazon SES credentials yet. Emails are still being sent with PHP mail().', 'korasmtp-for-amazon-ses')
                . ' <a href="' . esc_url($url) . '">' . esc_html__('Set up now', 'korasmtp-for-amazon-ses') . '</a></p></div>';
        } elseif (ASES_Settings::get('general.simulate')) {
            echo '<div class="notice notice-info"><p><strong>KoraSMTP for Amazon SES:</strong> '
                . esc_html__('Simulation mode is on: no email leaves this site.', 'korasmtp-for-amazon-ses')
                . ' <a href="' . esc_url($url) . '">' . esc_html__('Disable', 'korasmtp-for-amazon-ses') . '</a></p></div>';
        }
    }

    public static function admin_bar($bar)
    {
        if (!current_user_can('manage_options') || !ASES_Settings::get('general.simulate')) {
            return;
        }
        $bar->add_node([
            'id'    => 'ases-simulation',
            'title' => '<span style="color:#14B8A6">●</span> ' . esc_html__('Email simulation is on', 'korasmtp-for-amazon-ses'),
            'href'  => self::url('settings'),
        ]);
    }

    public static function action_links($links)
    {
        array_unshift(
            $links,
            '<a href="' . esc_url(self::url('settings')) . '">' . esc_html__('Settings', 'korasmtp-for-amazon-ses') . '</a>',
            '<a href="' . esc_url(self::url('logs')) . '">' . esc_html__('Logs', 'korasmtp-for-amazon-ses') . '</a>'
        );
        return $links;
    }

    public static function dashboard_widget()
    {
        if (!ASES_Settings::get('general.dash_widget') || !current_user_can('manage_options')) {
            return;
        }
        wp_add_dashboard_widget('ases_dashboard_widget', __('Emails sent with Amazon SES', 'korasmtp-for-amazon-ses'), [__CLASS__, 'widget_content']);
    }

    public static function widget_content()
    {
        $now    = time();
        $today  = wp_date('Y-m-d', $now);
        $t      = ASES_Logger::counts($today . ' 00:00:00', $today . ' 23:59:59');
        $w      = ASES_Logger::counts(wp_date('Y-m-d 00:00:00', $now - 6 * DAY_IN_SECONDS), $today . ' 23:59:59');
        $a      = ASES_Logger::counts();
        $series = ASES_Logger::series(7);
        $max    = max(1, max(array_map(function ($d) {
            return $d['sent'] + $d['failed'];
        }, $series)));

        $ok = function ($c) {
            return (int) ($c['sent'] + $c['delivered'] + $c['fallback']);
        };
        $ko = function ($c) {
            return (int) ($c['failed'] + $c['bounced'] + $c['complaint']);
        };

        echo '<div class="ases-w">';
        echo '<div class="bars">';
        foreach ($series as $d) {
            $h  = round(($d['sent'] + $d['failed']) / $max * 100);
            $fh = $d['sent'] + $d['failed'] ? round($d['failed'] / ($d['sent'] + $d['failed']) * 100) : 0;
            echo '<span style="height:' . (int) $h . '%" title="' . esc_attr($d['date'] . ': ' . $d['sent'] . ' / ' . $d['failed']) . '"><i style="height:' . (int) $fh . '%"></i></span>';
        }
        echo '</div><div class="days">';
        foreach ($series as $d) {
            echo '<span>' . esc_html(date_i18n('D', strtotime($d['date']))) . '</span>';
        }
        echo '</div>';
        echo '<table><thead><tr><th></th><th class="ok">' . esc_html__('Sent', 'korasmtp-for-amazon-ses') . '</th><th class="ko">' . esc_html__('Failed', 'korasmtp-for-amazon-ses') . '</th></tr></thead><tbody>';
        foreach ([__('Today', 'korasmtp-for-amazon-ses') => $t, __('Last 7 days', 'korasmtp-for-amazon-ses') => $w, __('Total', 'korasmtp-for-amazon-ses') => $a] as $label => $c) {
            echo '<tr><td>' . esc_html($label) . '</td><td class="n ok">' . (int) $ok($c) . '</td><td class="n ko">' . (int) $ko($c) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<a class="button button-primary" href="' . esc_url(self::url()) . '">' . esc_html__('View dashboard', 'korasmtp-for-amazon-ses') . '</a> ';
        echo '<a class="button" href="' . esc_url(self::url('logs')) . '">' . esc_html__('Email logs', 'korasmtp-for-amazon-ses') . '</a>';
        echo '</div>';
    }
}
