=== KoraSMTP – Amazon SES SMTP & API Mailer with Email Logs and Bounce Tracking ===
Contributors: slbarriosdev
Tags: amazon ses, aws ses, smtp, email log, email deliverability
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.3.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WordPress email with Amazon SES via SMTP or API. View logs, resend emails and track bounces with Amazon SNS. All plugin features are free.

== Description ==

**Did a customer miss a WooCommerce order email?** Find the message in WordPress, see which Amazon SES connection handled it and check whether the recipient's mail server accepted it when SNS delivery notifications are enabled.

Connect your own Amazon SES (AWS SES) account via SMTP or the SES v2 API. KoraSMTP includes email logs, resend tools, fallback connections and failure alerts. No paid plugin upgrade is required. AWS usage charges may apply.

Amazon SES is one of the cheapest and most reliable ways to send transactional email. KoraSMTP connects it to WordPress in a few minutes with a step-by-step wizard, then shows you exactly what happened to each email: sent, delivered, bounced or marked as spam.

= Why KoraSMTP? =

* **100% free.** Amazon SES, email logs, alerts, bounce and complaint handling, fallback and statistics are all included. There is no Pro version, no ads and no tracking.
* **Made only for Amazon SES.** Every screen is built around SES: regions, SMTP credentials, the SES v2 API, sandbox status, sending quota, identities, DKIM and SNS notifications.
* **Know what happened to every email.** A full email log with the SES Message-ID, delivery status from Amazon SNS, resend and an automatic suppression list for bounced addresses.
* **A backup when sending fails.** If Amazon SES rejects an email, a fallback connection can retry it right away, and you can be alerted by email, Slack, Discord, Telegram, Pushover or webhook.

= Works with every plugin that sends email =

Anything that uses wp_mail(), which is practically all of WordPress, is sent through Amazon SES: WooCommerce order emails, Contact Form 7, WPForms, Gravity Forms, Elementor forms, Fluent Forms, password resets, new user and comment notifications, membership and LMS plugins.

= Connections =

* Multiple Amazon SES connections, each over SMTP or the SES v2 API (HTTPS, port 443).
* Step-by-step wizard to create connections and an info page per connection.
* Additional senders per connection and automatic routing by the From address.
* Default connection and fallback connection (another SES connection or PHP mail()) with transparent retry.
* Health status per connection ("needs attention").

= Sending =

* SMTP connection to any Amazon SES region (STARTTLS 587/2587, TLS 465/2465, 25) or to a custom endpoint (FIPS/VPC).
* Credentials stored encrypted (AES-256 + HMAC) or defined in wp-config.php.
* Forced sender email and name, Return-Path, default Reply-To.
* Configuration Sets (X-SES-CONFIGURATION-SET) and message tags (X-SES-MESSAGE-TAGS).
* Connection test (handshake + AUTH without sending) and test email with the full SMTP transcript.
* Simulation mode, global on/off switch and automatic plain-text version.

= Email logs and dashboard =

* Every email is logged with its SES Message-ID, status, source (plugin/theme), headers, body and attachments.
* Search, status and date filters, sandboxed HTML preview, single and bulk resend, delete.
* Automatic cleanup based on the retention period.
* Dashboard with sending chart, day/hour heatmap, sending per connection, recent activity and sources; WordPress dashboard widget.
* Resend to the original recipient, to your own email or to another address.

= Amazon SES account (optional, with an IAM key) =

* Daily sending quota, maximum send rate, sandbox/production status.
* List, verify and delete identities (domains and email addresses); DKIM records ready to copy into your DNS.
* SMTP password generator from a Secret Access Key.

= Bounces, complaints and alerts =

* HTTPS endpoint for Amazon SNS with signature verification: confirms the subscription, marks emails as delivered, bounced or complaint and keeps a local suppression list, which protects your SES sender reputation.
* Failure alerts by email, Slack, Discord, Telegram, Pushover and JSON webhook, with rate limiting.
* Daily or weekly sending summary.

= Languages =

* Fully translatable (English by default). The plugin follows the site or user language.

= For developers =

* WP-CLI: `wp ses-smtp connections|check|test|stats|prune`.
* Credentials can be defined as constants in wp-config.php.
* Multisite, light/dark theme, clean uninstall.

= Trademarks =

KoraSMTP for Amazon SES is an independent plugin. It is not affiliated with, endorsed or sponsored by Amazon.com, Inc. or Amazon Web Services, Inc. Amazon Web Services, AWS and Amazon SES are trademarks of Amazon.com, Inc. or its affiliates.

== External services ==

This plugin connects to the third-party services below. Nothing is sent to any of them until you configure and enable the related feature, and no data is ever sent to the plugin author.

= Amazon Simple Email Service (Amazon SES) =

The core service of the plugin: it delivers your site's emails. When WordPress sends an email (or you send a test), the plugin connects to the Amazon SES SMTP endpoint of the region you chose (`email-smtp.<region>.amazonaws.com`) or to the SES v2 API (`email.<region>.amazonaws.com`) and sends the full message: sender, recipients, subject, headers, body and attachments, authenticated with your SMTP credentials or IAM key. If you add an IAM key, the plugin also calls the SES API when you open the dashboard or the identities screen, to read your sending quota and account status and to list, create or delete identities.

* Terms: https://aws.amazon.com/service-terms/
* Privacy policy: https://aws.amazon.com/privacy/

= Amazon Simple Notification Service (Amazon SNS) =

Only if you enable "Bounces & complaints (Amazon SNS)". Amazon SNS posts bounce, complaint and delivery notifications to a REST endpoint of your site. To verify each notification, the plugin downloads the SNS signing certificate from `sns.<region>.amazonaws.com`, and when a new subscription arrives it calls the SubscribeURL sent by SNS to confirm it. No site data is sent in these requests.

* Terms: https://aws.amazon.com/service-terms/
* Privacy policy: https://aws.amazon.com/privacy/

= Slack =

Only if you enable Slack alerts. When an email fails (or you send a test alert), the plugin posts the site name, the subject, recipients, connection and error of the failed emails, and a link to the logs to the Slack Incoming Webhook URL you entered.

* Terms: https://slack.com/terms-of-service
* Privacy policy: https://slack.com/trust/privacy/privacy-policy

= Discord =

Only if you enable Discord alerts. Same data as Slack, sent to the Discord webhook URL you entered.

* Terms: https://discord.com/terms
* Privacy policy: https://discord.com/privacy

= Telegram =

Only if you enable Telegram alerts. Same data as Slack, sent to `api.telegram.org` with your bot token and chat ID. When you click the button to find chats, the plugin calls the Telegram Bot API (getUpdates) with your bot token to list the chats that wrote to the bot.

* Terms: https://telegram.org/tos
* Privacy policy: https://telegram.org/privacy

= Pushover =

Only if you enable Pushover alerts. Same data as Slack, sent to `api.pushover.net` with your application token and user key.

* Terms: https://pushover.net/terms
* Privacy policy: https://pushover.net/privacy

= Custom webhook =

Only if you enable the JSON webhook. The plugin posts the site URL, the alert title, the failed emails (subject, recipients, connection, error) and a link to the logs to the URL you entered. That service is chosen and controlled by you.

== Source code ==

All the plugin code is included uncompiled and unminified: there is no build step. `assets/js/admin.js` and `assets/css/admin.css` are the hand-written source files of the admin screen and can be read and edited directly. The plugin bundles no third-party libraries.

== Installation ==

1. Upload the `korasmtp-for-amazon-ses` folder to `/wp-content/plugins/`, or install it from Plugins → Add New, and activate it.
2. Open KoraSMTP for Amazon SES in the left admin menu → Settings → Add connection.
3. Follow the wizard: sending method (SMTP or API), credentials, verified sender.
4. Click "Test credentials" and then send a test email.

= Defining credentials in wp-config.php =

    define( 'ASES_SMTP_USERNAME', 'AKIA...' );
    define( 'ASES_SMTP_PASSWORD', '...' );
    define( 'ASES_SMTP_REGION', 'us-east-1' );
    define( 'ASES_AWS_ACCESS_KEY_ID', 'AKIA...' );       // optional, API
    define( 'ASES_AWS_SECRET_ACCESS_KEY', '...' );       // optional, API
    define( 'ASES_ENCRYPTION_KEY', '...' );              // optional
    define( 'ASES_KEEP_DATA', true );                    // keep data when the plugin is deleted

== Frequently Asked Questions ==

= Is KoraSMTP free? =

Yes, completely. There is no Pro version and no feature is locked. You only pay Amazon for the emails you send through Amazon SES, at their usual prices.

= Do I need an Amazon Web Services account? =

Yes. The plugin sends through your own Amazon SES account. You need a verified domain or email address in Amazon SES and either SMTP credentials or an IAM access key.

= How do I get my Amazon SES SMTP credentials? =

In the AWS console, open Amazon SES, choose the region you want to send from, go to "SMTP settings" and click "Create SMTP credentials". AWS shows an SMTP username and password once: paste them into the KoraSMTP connection wizard. If you already have an IAM Secret Access Key, the plugin can also generate the SMTP password from it.

= Should I use SMTP or the Amazon SES API? =

Both deliver the same way. SMTP only needs SMTP credentials and works on most hosts. The SES v2 API sends over HTTPS (port 443), which helps when your host blocks SMTP ports such as 587 or 465, and it needs an IAM access key.

= My Amazon SES account is in the sandbox. What does that mean? =

New Amazon SES accounts start in the sandbox: you can only send to verified addresses and the daily quota is low. Request production access from the Amazon SES account dashboard in the AWS console. The KoraSMTP dashboard shows whether your account is in the sandbox or in production (with an IAM key).

= Why do my emails still go to spam? =

Verify your whole domain in Amazon SES and publish the three DKIM records it gives you: this is what makes your emails pass DMARC. With SES's default MAIL FROM domain you do not need to change your SPF record. If you set up a custom MAIL FROM domain, add the MX and SPF records SES shows you for that subdomain. If your domain has no DMARC record, start with one in monitoring mode (p=none). Send from an address on the verified domain; KoraSMTP can force it for every plugin.

= Does it work with WooCommerce and contact form plugins? =

Yes. Anything that uses wp_mail(), which is practically all of WordPress (WooCommerce, Contact Form 7, WPForms, Gravity Forms, Elementor forms, password resets…), is sent through Amazon SES.

= Which Amazon SES regions are supported? =

All of them. You choose the region when you create a connection, and you can also enter a custom endpoint (for example FIPS or a VPC endpoint).

= Can I switch from another SMTP plugin? =

Yes. Install KoraSMTP, create your Amazon SES connection and send a test email, then deactivate the other SMTP or mailer plugin so only one plugin handles wp_mail(). Your Amazon SES credentials work the same in any plugin.

= How do I track bounces and complaints? =

Enable "Bounces & complaints (Amazon SNS)" in KoraSMTP, create an Amazon SNS topic, subscribe the HTTPS endpoint the plugin shows you, and point your SES identity notifications to that topic. The plugin confirms the subscription, updates each email in the log and, if you enable the suppression list, stops sending to addresses that bounced or complained.

= Where are the credentials stored? =

Encrypted (AES-256 + HMAC) in the WordPress database, keyed from your site's salts, or not stored at all if you define them in wp-config.php.

= What happens if Amazon SES fails? =

If you set a fallback connection, the same email is retried right away with it (another SES connection or PHP mail()), and you can be alerted.

== Hooks ==

* `ases_manage_capability` (filter): capability required (default `manage_options`).
* `ases_sns_event` (action): `( $type, $event, $log )` for every SNS event received.

== Screenshots ==

1. Dashboard: sent and failed emails, sending activity chart, activity heatmap and recent emails.
2. Connection wizard: choose between Amazon SES SMTP and the Amazon SES API (HTTPS).
3. Email logs: search and filter every email WordPress sends, view its content or resend it.
4. Alerts: failure notifications by email, Slack, Discord, Telegram, Pushover or webhook, plus a periodic sending summary.
5. Send test email: check that WordPress delivers correctly through Amazon SES.

== Changelog ==

= 1.3.3 =
* Fix: a test email no longer reports success when the tested connection fails and the email leaves through a fallback (another connection or PHP mail()). Tests are also refused, with a clear message, when the connection is incomplete or sending through Amazon SES is disabled.
* Fix: SNS delivery notifications now mark emails sent by a fallback SES connection as delivered, keeping the note that the fallback was used.
* Dashboard: no more "100% success" when there are no emails or logging is off; shows how many deliveries were confirmed by SNS.
* Getting started: the "Verify your domain" step is no longer shown as done without being checked.
* Corrected advice: no SPF change is needed with SES's default MAIL FROM domain, and the DMARC suggestion no longer replaces an existing record.
* Clearer plugin directory description.
* After 7 days of use and some emails sent, the plugin dashboard asks once for an honest review on WordPress.org, with "Maybe later" and "Don't ask again" options. Only on the plugin's own page, never as an admin notice.

= 1.3.2 =
* Clearer plugin directory page: new description, more FAQs (SMTP credentials, sandbox, spam, SMTP vs API, bounces) and updated tags.

= 1.3.1 =
* A link to leave a review on WordPress.org now appears in the plugin footer, after a successful test email, at the end of the test email and in Documentation → Useful links. No admin notices or pop-ups.

= 1.3.0 =
* Renamed to "KoraSMTP for Amazon SES" (slug and text domain `korasmtp-for-amazon-ses`). Settings, logs and SNS endpoints from earlier versions keep working.
* Translations are now provided by translate.wordpress.org.
* New logo and colors.
* WordPress.org guidelines: external services documented, inline scripts and styles enqueued, stricter escaping and SQL preparation.

= 1.2.2 =
* KoraSMTP for Amazon SES now has its own entry in the left admin menu, with the plugin logo and links to Dashboard, Settings, Send test, Logs, Alerts and Documentation. The old Settings address redirects there.

= 1.2.1 =
* The admin screen now uses the full width of the window (no maximum width).

= 1.2.0 =
* The interface is now in English and translatable. It follows the site/user language.
* Dates and numbers use the user's locale format.
* The SMTP server field can be edited in the connection wizard.

= 1.1.0 =
* Multiple connections, API transport, additional senders, routing and fallback, wizard, heatmap, Telegram and Pushover, resend to another address.

= 1.0.0 =
* Initial release.
