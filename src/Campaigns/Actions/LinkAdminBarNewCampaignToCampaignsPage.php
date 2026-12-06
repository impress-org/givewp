<?php

namespace Give\Campaigns\Actions;

use Give\Campaigns\CampaignsAdminPage;
use WP_Admin_Bar;

/**
 * @since TBD
 */
class LinkAdminBarNewCampaignToCampaignsPage
{
    /**
     * Point the admin bar's "New > Campaign" item at the new campaign modal instead of the option-based form editor.
     *
     * @since TBD
     */
    public function __invoke(WP_Admin_Bar $adminBar)
    {
        if ( ! $adminBar->get_node('new-give_forms')) {
            return;
        }

        $adminBar->add_node([
            'id' => 'new-give_forms',
            'href' => add_query_arg('new', 'campaign', CampaignsAdminPage::getUrl()),
        ]);
    }
}
