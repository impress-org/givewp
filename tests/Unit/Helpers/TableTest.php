<?php

namespace Give\Tests\Unit\Helpers;

use Give\Helpers\Table;
use Give\Tests\TestCase;

/**
 * @since 4.21.0
 *
 * @covers \Give\Helpers\Table::tableExists
 */
final class TableTest extends TestCase
{
    /**
     * @since 4.21.0
     */
    public function testTableExistsEscapesTheLikeWildcardsInTheTableName(): void
    {
        global $wpdb;

        $queries = [];
        $collect = static function ($query) use (&$queries) {
            $queries[] = $query;

            return $query;
        };
        add_filter('query', $collect);

        Table::tableExists(Table::prefixTableName('give_events'));

        remove_filter('query', $collect);

        $this->assertContains(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'give_events')),
            $queries
        );
    }

    /**
     * @since 4.21.0
     */
    public function testTableExistsDoesNotMatchATableNamedWithAnyCharacterInPlaceOfTheUnderscore(): void
    {
        global $wpdb;

        $this->assertFalse(Table::tableExists($wpdb->prefix . 'give_not_a_table'));
        $this->assertTrue(Table::tableExists($wpdb->posts));
    }
}
