<?php

namespace Give\Tests\Unit\Campaigns\Actions;

use Give\Campaigns\CampaignsAdminPage;
use Give\Tests\TestCase;
use WP_Admin_Bar;

/**
 * @since TBD
 *
 * @covers \Give\Campaigns\Actions\LinkAdminBarNewCampaignToCampaignsPage
 */
final class LinkAdminBarNewCampaignToCampaignsPageTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testNewCampaignItemOpensTheNewCampaignModal(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $node = $this->buildAdminBar()->get_node('new-give_forms');

        $this->assertNotNull($node);
        $this->assertSame(add_query_arg('new', 'campaign', CampaignsAdminPage::getUrl()), $node->href);
    }

    /**
     * @since TBD
     */
    public function testDoesNotAddTheItemForUsersWhoCannotCreateForms(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        $this->assertNull($this->buildAdminBar()->get_node('new-give_forms'));
    }

    /**
     * @since TBD
     */
    private function buildAdminBar(): WP_Admin_Bar
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

        $adminBar = new WP_Admin_Bar();
        $adminBar->add_menus();
        do_action_ref_array('admin_bar_menu', [&$adminBar]);

        return $adminBar;
    }
}
