<?php

namespace Give\Uninstall\Actions;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- finds GiveWP table names by prefix pattern, which WordPress has no function for; it runs once at uninstall or site deletion.

/**
 * Lists the database tables of GiveWP and its add-ons for the current site.
 *
 * A table belongs to GiveWP when its name starts with "{prefix}give_". The underscore is escaped, because in a
 * LIKE pattern it matches any character and "{prefix}give_%" also matches tables of other plugins
 * (for example "wp_givebutter_test").
 *
 * @since 4.21.0
 */
class GetGiveTableNames
{
    /**
     * @since 4.21.0
     *
     * @return string[]
     */
    public function __invoke(): array
    {
        global $wpdb;

        $tables = $wpdb->get_col(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'give_') . '%')
        );

        return is_array($tables) ? $tables : [];
    }
}
