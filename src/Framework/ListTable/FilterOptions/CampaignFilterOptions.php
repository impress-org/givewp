<?php

namespace Give\Framework\ListTable\FilterOptions;

use Give\Framework\Database\DB;
use Give\Framework\Permissions\Facades\UserPermissions;
use Give\Framework\QueryBuilder\QueryBuilder;

/**
 * Every campaign, in any status.
 *
 * @since 4.21.0
 */
class CampaignFilterOptions extends AbstractFilterOptionSource
{
    /**
     * @since 4.21.0
     */
    public function currentUserCanView(): bool
    {
        return UserPermissions::campaigns()->canView();
    }

    /**
     * @since 4.21.0
     */
    protected function query(): QueryBuilder
    {
        return DB::table('give_campaigns');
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
        return 'campaign_title';
    }
}
