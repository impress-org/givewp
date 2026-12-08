<?php

namespace Give\DonationForms\Actions;

/**
 * Prints the site's home URL as a global before a donation form embed script, so the script can
 * recognize its own site's origin even where the page's own origin differs from it (a reverse
 * proxy, a secondary domain). Every script that renders an embed root needs this, not only the
 * block's own handle, so each one calls this action on its own handle.
 *
 * @since 4.20.0.2
 */
class AddEmbedHomeUrlInlineScript
{
    /**
     * @since 4.20.0.2
     */
    public function __invoke(string $handle)
    {
        $line = 'window.givewpDonationFormEmbedHomeUrl = ' . wp_json_encode(home_url('/')) . ';';

        $existing = (array)wp_scripts()->get_data($handle, 'before');

        if (in_array($line, $existing, true)) {
            return;
        }

        wp_add_inline_script($handle, $line, 'before');
    }
}
