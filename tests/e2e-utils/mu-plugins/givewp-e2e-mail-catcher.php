<?php
/**
 * Plugin Name: Give E2E mail catcher
 * Description: Keeps every email WordPress sends in an option instead of sending it, so Playwright can read it back.
 *
 * wp-env has no mail server, so wp_mail() would fail and the email would be lost. `.wp-env.json` maps
 * this folder over mu-plugins for the E2E site only; it is never part of the plugin.
 *
 * @since 4.21.1
 */

if (!defined('ABSPATH')) {
    exit;
}

// A developer who wants the site's mail to go out, to Mailpit or an SMTP plugin, sets this in .wp-env.override.json.
if (defined('GIVEWP_E2E_SEND_MAIL') && GIVEWP_E2E_SEND_MAIL) {
    return;
}

define('GIVEWP_E2E_MAIL_CATCHER', 'givewp_e2e_mail');

add_filter('pre_wp_mail', static function ($return, array $atts) {
    // Only the latest emails are kept, so a long run does not grow the option without bound.
    $mail = array_slice((array)get_option(GIVEWP_E2E_MAIL_CATCHER, []), -49);

    $mail[] = [
        'to' => array_map('trim', is_array($atts['to']) ? $atts['to'] : explode(',', (string)$atts['to'])),
        'subject' => (string)$atts['subject'],
        'message' => (string)$atts['message'],
    ];

    update_option(GIVEWP_E2E_MAIL_CATCHER, $mail, false);

    // Anything but null short-circuits wp_mail(); true reports the email as sent.
    return true;
}, 10, 2);
