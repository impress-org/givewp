<?php

namespace Give\Framework\ListTable\FilterOptions;

use Give\Framework\Database\DB;
use Give\Framework\Permissions\Facades\UserPermissions;
use Give\Framework\QueryBuilder\QueryBuilder;

/**
 * Every donor, by name. Only the id and the name are read: never the email, phone or address.
 *
 * @since 4.21.0
 */
class DonorFilterOptions extends AbstractFilterOptionSource
{
    /**
     * @since 4.21.0
     */
    public function currentUserCanView(): bool
    {
        return UserPermissions::donors()->canView();
    }

    /**
     * @since 4.21.0
     */
    protected function query(): QueryBuilder
    {
        return DB::table('give_donors');
    }

    /**
     * @since 4.21.0
     */
    protected function idColumn(): string
    {
        return 'id';
    }

    /**
     * @since 4.21.0
     */
    protected function labelColumn(): string
    {
        return 'name';
    }
}
