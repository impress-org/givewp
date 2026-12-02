<?php

/**
 * Uninstall Give
 *
 * @package     Give
 * @since       TBD Escape the underscore in the table name pattern so tables of other plugins are not dropped.
 * @since       4.20.0 Use give_ names for the loop variables.
 * @since       4.19.1 Delete only the options that start with a GiveWP prefix, prepare SQL with placeholders, and skip DROP TABLE when there are no tables.
 * @since       1.0
 * @copyright   Copyright (c) 2016, GiveWP
 * @license     https://opensource.org/licenses/gpl-license GNU Public License
 * @subpackage  Uninstall
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall script; it drops GiveWP tables and deletes its data once, so there is nothing to cache.

use Give\Uninstall\Actions\DeleteGiveOptions;
use Give\Uninstall\Actions\GetGiveTableNames;

// Exit if accessed directly.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Load Give file.
include_once __DIR__ . '/give.php';

/**
 * Initialize the main Give class, which includes loading the code necessary to process the uninstall.
 * This is included manually because the plugins_loaded hook does not run on uninstall.
 *
 * @since 2.7.4
 */
give()->init();

// Prevent checking for plugin updates
remove_filter('pre_set_site_transient_update_plugins', 'give_check_addon_updates', 999);

global $wpdb, $wp_roles;


if (give_is_setting_enabled(give_get_option('uninstall_on_delete'))) {

    // Delete All the Custom Post Types.
    $give_taxonomies = ['form_category', 'form_tag'];
    $give_post_types = ['give_forms', 'give_payment'];
    foreach ($give_post_types as $post_type) {

        foreach (get_object_taxonomies($post_type) as $taxonomy) {
            $give_taxonomies[] = $taxonomy;
        }

        $give_items = get_posts(
            [
                'post_type'   => $post_type,
                'post_status' => 'any',
                'numberposts' => -1,
                'fields'      => 'ids',
            ]
        );

        if ($give_items) {
            foreach ($give_items as $give_item) {
                wp_delete_post($give_item, true);
            }
        }
    }

    // Delete All the Terms & Taxonomies.
    foreach (array_unique(array_filter($give_taxonomies)) as $taxonomy) {

        $give_terms = $wpdb->get_results(
            $wpdb->prepare(
                "
				SELECT t.*, tt.*
				FROM $wpdb->terms AS t
				INNER JOIN $wpdb->term_taxonomy AS tt
					ON t.term_id = tt.term_id
				WHERE tt.taxonomy IN (%s)
				ORDER BY t.name ASC
				",
                $taxonomy
            )
        );

        // Delete Terms.
        if ($give_terms) {
            foreach ($give_terms as $term) {
                $wpdb->delete($wpdb->term_taxonomy, ['term_taxonomy_id' => $term->term_taxonomy_id]);
                $wpdb->delete($wpdb->terms, ['term_id' => $term->term_id]);
            }
        }

        // Delete Taxonomies.
        $wpdb->delete($wpdb->term_taxonomy, ['taxonomy' => $taxonomy], ['%s']);
    }

    // Delete the Plugin Pages.
    $give_created_pages = ['success_page', 'failure_page', 'history_page'];
    foreach ($give_created_pages as $give_page_key) {
        $page = give_get_option($give_page_key, false);
        if ($page) {
            wp_delete_post($page, true);
        }
    }

    // Delete Capabilities.
    give()->roles->remove_caps();

    // Delete the Roles.
    $give_roles = ['give_manager', 'give_accountant', 'give_worker', 'give_donor'];
    foreach ($give_roles as $role) {
        remove_role($role);
    }

    // Remove all give database tables.
    $give_tables = (new GetGiveTableNames())();
    if (!empty($give_tables)) {
        $wpdb->query($wpdb->prepare('DROP TABLE ' . implode(',', array_fill(0, count($give_tables), '%i')), $give_tables));
    }

    // Cleanup Cron Events.
    wp_clear_scheduled_hook('give_daily_scheduled_events');
    wp_clear_scheduled_hook('give_weekly_scheduled_events');
    wp_clear_scheduled_hook('give_daily_cron');
    wp_clear_scheduled_hook('give_weekly_cron');

    // Delete all the Plugin Options. Only options that start with a GiveWP prefix are deleted.
    (new DeleteGiveOptions())();
}
