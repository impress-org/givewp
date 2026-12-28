<?php

namespace Give\Email;

/**
 * The markup of the {reset_password_link} email tag.
 *
 * @since 4.21.1.1
 */
class ResetPasswordLink
{
    /**
     * @since 4.21.1.1
     */
    public static function lostPassword(string $contentType): string
    {
        return self::format(
            $contentType,
            wp_lostpassword_url(),
            __('Lost your password? &raquo;', 'give'),
            __('Lost your password?', 'give')
        );
    }

    /**
     * @since 4.21.1.1
     */
    public static function setPassword(string $contentType, string $url): string
    {
        return self::format(
            $contentType,
            $url,
            __('Set your password &raquo;', 'give'),
            __('Set your password:', 'give')
        );
    }

    /**
     * @since 4.21.1.1
     */
    private static function format(string $contentType, string $url, string $htmlLabel, string $textLabel): string
    {
        if ($contentType === 'text/plain') {
            return sprintf('%1$s %2$s', $textLabel, esc_url_raw($url));
        }

        return sprintf('<a href="%1$s" target="_blank">%2$s</a>', esc_url($url), $htmlLabel);
    }
}
