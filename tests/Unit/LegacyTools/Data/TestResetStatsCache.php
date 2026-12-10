<?php

namespace Give\Tests\Unit\LegacyTools\Data;

use Give\Tests\TestCase;
use Give_Tools_Reset_Stats;

/**
 * Covers how Reset Stats clears the object cache after its raw option delete, and which options,
 * user meta and tables it deletes.
 *
 * @since 4.19.1
 *
 * @covers \Give_Tools_Reset_Stats::get_data
 */
final class TestResetStatsCache extends TestCase
{
    /**
     * The settings cache as it was before each test.
     *
     * @var array
     */
    private $settingsSnapshot;

    /**
     * @since 4.21.0 Snapshot the settings cache.
     * @since 4.19.1
     */
    public function setUp(): void
    {
        require_once \GIVE_PLUGIN_DIR . 'includes/admin/tools/export/class-export.php';
        require_once \GIVE_PLUGIN_DIR . 'includes/admin/tools/export/class-batch-export.php';
        require_once \GIVE_PLUGIN_DIR . 'includes/admin/tools/data/class-give-tools-reset-stats.php';

        parent::setUp();

        $this->settingsSnapshot = $this->settingsProperty()->getValue(\Give_Cache_Setting::get_instance());
    }

    /**
     * The rollback puts the options back in the database, but the settings cache keeps the values
     * these tests seeded, and reloading it only overwrites keys still in the database. Put the
     * snapshot back so the next test in this process reads the restored options.
     *
     * @since 4.21.0
     */
    public function tearDown(): void
    {
        parent::tearDown();

        $this->settingsProperty()->setValue(\Give_Cache_Setting::get_instance(), $this->settingsSnapshot);
        wp_cache_flush();
    }

    /**
     * @since 4.21.0
     */
    private function settingsProperty(): \ReflectionProperty
    {
        $property = new \ReflectionProperty(\Give_Cache_Setting::class, 'settings');
        $property->setAccessible(true);

        return $property;
    }

    /**
     * @since 4.19.1
     */
    public function testClearsDeletedOptionsFromTheCacheAndKeepsTheRestOfTheCache(): void
    {
        $postId = wp_insert_post(['post_type' => 'give_payment', 'post_status' => 'publish', 'post_title' => 'Donation']);
        update_option('give_reset_stats_test_option', 'value');
        update_option('give_temp_reset_ids', wp_json_encode([['id' => $postId, 'type' => 'give_payment']]), false);
        wp_cache_set('unrelated_key', 'kept', 'unrelated_group');

        $this->assertSame('value', get_option('give_reset_stats_test_option'));

        (new Give_Tools_Reset_Stats(1))->get_data();

        $this->assertFalse(get_option('give_reset_stats_test_option'));
        $this->assertSame('kept', wp_cache_get('unrelated_key', 'unrelated_group'));
    }

    /**
     * @since 4.21.0
     */
    public function testDeletesGiveOptionsAndUserMetaAndKeepsOtherPluginsLicensesAndVersions(): void
    {
        global $wpdb;

        $postId = wp_insert_post(['post_type' => 'give_payment', 'post_status' => 'publish', 'post_title' => 'Donation']);
        $userId = self::factory()->user->create();

        $deleted = ['give_reset_stats_test_option', 'give_reset_stats_test_cache_item'];
        $kept = [
            'givebutter_api_key',
            'forgiveness_plugin_setting',
            'give_licenses',
            'give_recurring_version',
            'give_recurring_version_upgraded_from',
            $wpdb->prefix . 'give_donors_db_version',
            'give_install_pages_created',
            'give_recurring_pages_created',
        ];

        foreach (array_merge($deleted, $kept) as $name) {
            update_option($name, 'value', false);
        }
        update_option('give_temp_reset_ids', wp_json_encode([['id' => $postId, 'type' => 'give_payment']]), false);

        update_user_meta($userId, 'givebutter_pref', 'kept');
        update_user_meta($userId, 'give_user_public_key', 'deleted');
        update_user_meta($userId, 'givewp-goal-notice-dismissed', 'deleted');

        (new Give_Tools_Reset_Stats(1))->get_data();

        foreach ($deleted as $name) {
            $this->assertFalse(get_option($name), $name);
        }
        foreach ($kept as $name) {
            $this->assertSame('value', get_option($name), $name);
        }
        $this->assertSame('kept', get_user_meta($userId, 'givebutter_pref', true));
        $this->assertSame('', get_user_meta($userId, 'give_user_public_key', true));
        $this->assertSame('', get_user_meta($userId, 'givewp-goal-notice-dismissed', true));
    }

    /**
     * @since 4.21.0
     */
    public function testDoesNotQueryTheEventTablesWhenTheyDoNotExist(): void
    {
        global $wpdb;

        $postId = wp_insert_post(['post_type' => 'give_payment', 'post_status' => 'publish', 'post_title' => 'Donation']);
        update_option('give_temp_reset_ids', wp_json_encode([['id' => $postId, 'type' => 'give_payment']]), false);

        $queries = [];
        $collect = static function ($query) use (&$queries) {
            $queries[] = $query;

            return $query;
        };
        add_filter('query', $collect);

        (new Give_Tools_Reset_Stats(1))->get_data();

        remove_filter('query', $collect);

        $eventTablesExist = (bool)$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'give_events')));
        $eventQueries = array_filter($queries, static function ($query) {
            return 0 === strpos($query, 'DELETE FROM') && false !== strpos($query, 'give_event');
        });

        $this->assertSame($eventTablesExist, count($eventQueries) > 0);
    }

    /**
     * @since 4.21.0
     */
    public function testDeletesTheActionsOfTheDeletedActionSchedulerGroups(): void
    {
        $postId = wp_insert_post(['post_type' => 'give_payment', 'post_status' => 'publish', 'post_title' => 'Donation']);
        update_option('give_temp_reset_ids', wp_json_encode([['id' => $postId, 'type' => 'give_payment']]), false);

        $batchHook = 'givewp-batch-give-events-create-events-tickets-table';
        $otherHook = 'otherplugin_batch_hook';
        as_enqueue_async_action($batchHook, [1, 2], 'give-events-create-events-tickets-table');
        as_enqueue_async_action($otherHook, [1, 2], 'otherplugin-group');

        (new Give_Tools_Reset_Stats(1))->get_data();

        $this->assertSame([], as_get_scheduled_actions(['hook' => $batchHook, 'per_page' => -1], 'ids'));
        $this->assertCount(1, as_get_scheduled_actions(['hook' => $otherHook, 'per_page' => -1], 'ids'));
    }
}
