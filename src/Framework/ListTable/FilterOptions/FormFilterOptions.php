<?php

namespace Give\Framework\ListTable\FilterOptions;

use Give\Framework\Database\DB;
use Give\Framework\Permissions\Facades\UserPermissions;
use Give\Framework\QueryBuilder\QueryBuilder;

/**
 * Donation forms that are published, draft, pending or private. A draft form has a "(Draft)" suffix.
 *
 * @since 4.21.0
 */
class FormFilterOptions extends AbstractFilterOptionSource
{
    /**
     * @since 4.21.0
     */
    public function currentUserCanView(): bool
    {
        return UserPermissions::donationForms()->canView();
    }

    /**
     * @since 4.21.0
     */
    protected function query(): QueryBuilder
    {
        return DB::table('posts')
            ->where('post_type', 'give_forms')
            ->whereIn('post_status', ['publish', 'draft', 'pending', 'private']);
    }

    /**
     * @since 4.21.0
     */
    protected function idColumn(): string
    {
        return 'ID';
    }

    /**
     * @since 4.21.0
     */
    protected function labelColumn(): string
    {
        return 'post_title';
    }

    /**
     * @since 4.21.0
     */
    protected function selectColumns(QueryBuilder $query): QueryBuilder
    {
        return parent::selectColumns($query)->select('post_status');
    }

    /**
     * @since 4.21.0
     */
    protected function optionLabel(string $label, object $row): string
    {
        $title = parent::optionLabel($label, $row);

        if ($row->post_status !== 'draft') {
            return $title;
        }

        /* translators: %s: form title. */
        return sprintf(__('%s (Draft)', 'give'), $title);
    }
}
