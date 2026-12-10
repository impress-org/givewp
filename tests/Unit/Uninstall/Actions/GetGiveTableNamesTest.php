<?php

namespace Give\Tests\Unit\Uninstall\Actions;

use Give\Tests\TestCase;
use Give\Uninstall\Actions\GetGiveTableNames;

/**
 * @since 4.21.0
 */
class GetGiveTableNamesTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function testItListsGiveWPTablesAndLeavesTablesOfOtherPlugins()
    {
        global $wpdb;

        $giveTable = $wpdb->prefix . 'give_test_uninstall_tables';
        $otherTables = [
            $wpdb->prefix . 'givebutter_test_uninstall_tables',
            $wpdb->prefix . 'giveXtest_uninstall_tables',
            $wpdb->prefix . 'forgive_test_uninstall_tables',
        ];

        // The WordPress test case turns CREATE TABLE into temporary tables, which SHOW TABLES does not list.
        remove_filter('query', [$this, '_create_temporary_tables']);
        remove_filter('query', [$this, '_drop_temporary_tables']);

        $created = array_merge([$giveTable], $otherTables);

        try {
            foreach ($created as $table) {
                $wpdb->query("CREATE TABLE `$table` (id INT)");
            }

            $names = (new GetGiveTableNames())();

            $this->assertContains($giveTable, $names);
            foreach ($otherTables as $table) {
                $this->assertNotContains($table, $names, "$table must not be listed");
            }
        } finally {
            foreach ($created as $table) {
                $wpdb->query("DROP TABLE IF EXISTS `$table`");
            }
            add_filter('query', [$this, '_create_temporary_tables']);
            add_filter('query', [$this, '_drop_temporary_tables']);
        }
    }

    /**
     * @since 4.21.0
     */
    public function testTheMultisiteDropFilterLeavesTablesOfOtherPlugins()
    {
        if (!is_multisite()) {
            $this->markTestSkipped('The wpmu_drop_tables filter needs multisite.');
        }

        global $wpdb;

        $giveTable = $wpdb->prefix . 'give_test_uninstall_tables';
        $otherTable = $wpdb->prefix . 'givebutter_test_uninstall_tables';

        remove_filter('query', [$this, '_create_temporary_tables']);
        remove_filter('query', [$this, '_drop_temporary_tables']);

        try {
            $wpdb->query("CREATE TABLE `$giveTable` (id INT)");
            $wpdb->query("CREATE TABLE `$otherTable` (id INT)");

            $tables = give_wpmu_drop_tables([], get_current_blog_id());

            $this->assertContains($giveTable, $tables);
            $this->assertNotContains($otherTable, $tables);
        } finally {
            $wpdb->query("DROP TABLE IF EXISTS `$giveTable`");
            $wpdb->query("DROP TABLE IF EXISTS `$otherTable`");
            add_filter('query', [$this, '_create_temporary_tables']);
            add_filter('query', [$this, '_drop_temporary_tables']);
        }
    }
}
