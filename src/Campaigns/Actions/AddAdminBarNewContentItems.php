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
     * Add a "Give Campaign" item to the admin bar's "New" menu and rename its donation form item to "Give Form", which
     * opens the visual form builder like the Forms screen's "Add form" button. Campaigns are not a post type, so
     * WordPress does not add an item for them.
     *
     * @since TBD
     */
    public function __invoke(WP_Admin_Bar $adminBar)
    {
        if (!$adminBar->get_node('new-give_forms')) {
            return;
        }

        /*
         * The admin bar lists items in the order they were added, and WordPress adds User after every post type.
         * Removing the form and User items and adding them back keeps the GiveWP items together, above User.
         */
        $user = $adminBar->get_node('new-user');
        $adminBar->remove_node('new-give_forms');
        $adminBar->remove_node('new-user');

        if (UserPermissions::campaigns()->canCreate()) {
            $adminBar->add_node([
                'parent' => 'new-content',
                'id' => 'new-give-campaign',
                'title' => __('Give Campaign', 'give'),
                'href' => add_query_arg('new', 'campaign', CampaignsAdminPage::getUrl()),
            ]);
        }

        $adminBar->add_node([
            'parent' => 'new-content',
            'id' => 'new-give_forms',
            'title' => __('Give Form', 'give'),
            'href' => FormBuilderRouteBuilder::makeCreateFormRoute()->getUrl(),
        ]);

        if ($user) {
            $adminBar->add_node((array)$user);
        }
    }
}
