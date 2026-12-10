<?php

namespace Give\Campaigns\Actions;

use Give\Campaigns\CampaignsAdminPage;
use Give\FormBuilder\FormBuilderRouteBuilder;
use Give\Framework\Permissions\Facades\UserPermissions;
use WP_Admin_Bar;

/**
 * @since 4.21.0
 */
class AddAdminBarNewContentItems
{
    /**
     * Add a "Give Campaign" item to the admin bar's "New" menu and rename its donation form item to "Give Form", which
     * opens the visual form builder like the Forms screen's "Add form" button. Campaigns are not a post type, so
     * WordPress does not add an item for them.
     *
     * @since 4.21.0
     */
    public function __invoke(WP_Admin_Bar $adminBar)
    {
        /*
         * The admin bar lists items in the order they were added, so the form item is added again after the campaign
         * item to keep the two together. Core items are left where WordPress put them.
         */
        $hasFormItem = (bool)$adminBar->get_node('new-give_forms');
        $adminBar->remove_node('new-give_forms');

        if ($adminBar->get_node('new-content') && UserPermissions::campaigns()->canCreate()) {
            $adminBar->add_node([
                'parent' => 'new-content',
                'id' => 'new-give-campaign',
                'title' => __('Give Campaign', 'give'),
                'href' => add_query_arg('new', 'campaign', CampaignsAdminPage::getUrl()),
            ]);
        }

        if (!$hasFormItem) {
            return;
        }

        $adminBar->add_node([
            'parent' => 'new-content',
            'id' => 'new-give_forms',
            'title' => __('Give Form', 'give'),
            'href' => FormBuilderRouteBuilder::makeCreateFormRoute()->getUrl(),
        ]);
    }
}
