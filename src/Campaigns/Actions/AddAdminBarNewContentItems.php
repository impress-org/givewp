<?php

namespace Give\Campaigns\Actions;

use Give\Campaigns\CampaignsAdminPage;
use Give\FormBuilder\FormBuilderRouteBuilder;
use Give\Framework\Permissions\Facades\UserPermissions;
use WP_Admin_Bar;

/**
 * @since TBD
 */
class AddAdminBarNewContentItems
{
    /**
     * Give the admin bar's "New" menu a Campaign item for the new campaign modal, and point the Donation Form item at
     * the visual form builder, the same place the Forms screen's "Add form" button goes.
     *
     * Campaigns are not a post type, so WordPress does not add an item for them.
     *
     * @since TBD
     */
    public function __invoke(WP_Admin_Bar $adminBar)
    {
        if ($adminBar->get_node('new-give_forms')) {
            $adminBar->add_node([
                'id' => 'new-give_forms',
                'href' => FormBuilderRouteBuilder::makeCreateFormRoute()->getUrl(),
            ]);
        }

        if (!$adminBar->get_node('new-content') || !UserPermissions::campaigns()->canCreate()) {
            return;
        }

        /*
         * The admin bar lists items in the order they were added, and WordPress adds User after every post type.
         * Re-adding the Donation Form and User items after Campaign keeps Campaign and Donation Form together.
         */
        $following = array_filter([$adminBar->get_node('new-give_forms'), $adminBar->get_node('new-user')]);

        foreach ($following as $node) {
            $adminBar->remove_node($node->id);
        }

        $adminBar->add_node([
            'parent' => 'new-content',
            'id' => 'new-give-campaign',
            'title' => __('Campaign', 'give'),
            'href' => add_query_arg('new', 'campaign', CampaignsAdminPage::getUrl()),
        ]);

        foreach ($following as $node) {
            $adminBar->add_node((array)$node);
        }
    }
}
