<?php

namespace Give\Tests\Unit\Campaigns\Actions;

use Give\Campaigns\CampaignsAdminPage;
use Give\Tests\TestCase;
use WP_Admin_Bar;

/**
 * @since TBD
 *
 * @covers \Give\Campaigns\Actions\AddAdminBarNewContentItems
 */
final class AddAdminBarNewContentItemsTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testCampaignItemOpensTheNewCampaignModal(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $node = $this->buildAdminBar()->get_node('new-give-campaign');

        $this->assertNotNull($node);
        $this->assertSame('new-content', $node->parent);
        $this->assertSame('Give Campaign', $node->title);
        $this->assertSame(add_query_arg('new', 'campaign', CampaignsAdminPage::getUrl()), $node->href);
    }

    /**
     * @since TBD
     */
    public function testDonationFormItemOpensTheVisualFormBuilder(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $node = $this->buildAdminBar()->get_node('new-give_forms');

        $this->assertNotNull($node);
        $this->assertSame('Give Form', $node->title);

        parse_str((string)parse_url($node->href, PHP_URL_QUERY), $query);
        $this->assertSame('givewp-form-builder', $query['page']);
        $this->assertSame('new', $query['donationFormID']);
    }

    /**
     * @since TBD
     */
    public function testCampaignAndFormItemsAreListedTogetherAfterCoreItems(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));

        $items = array_keys(array_filter($this->buildAdminBar()->get_nodes(), static function ($node) {
            return 'new-content' === $node->parent;
        }));

        $this->assertSame(['new-user', 'new-give-campaign', 'new-give_forms'], array_slice($items, -3));
    }

    /**
     * @since TBD
     */
    public function testCampaignItemStaysWhenTheFormItemIsHidden(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        get_post_type_object('give_forms')->show_in_admin_bar = false;

        try {
            $adminBar = $this->buildAdminBar();
        } finally {
            get_post_type_object('give_forms')->show_in_admin_bar = true;
        }

        $this->assertNotNull($adminBar->get_node('new-give-campaign'));
        $this->assertNull($adminBar->get_node('new-give_forms'));
    }

    /**
     * @since TBD
     */
    public function testUsersWhoCannotCreateFormsGetNeitherItem(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        $adminBar = $this->buildAdminBar();

        $this->assertNull($adminBar->get_node('new-give-campaign'));
        $this->assertNull($adminBar->get_node('new-give_forms'));
    }

    /**
     * @since TBD
     */
    private function buildAdminBar(): WP_Admin_Bar
    {
        require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';

        $adminBar = new WP_Admin_Bar();
        $adminBar->initialize();
        $adminBar->add_menus();
        do_action_ref_array('admin_bar_menu', [&$adminBar]);

        return $adminBar;
    }
}
