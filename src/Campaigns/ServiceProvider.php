<?php

namespace Give\Campaigns;

use Give\Campaigns\Actions\AddCampaignFormFromRequest;
use Give\Campaigns\Actions\AddNewBadgeToAdminMenuItem;
use Give\Campaigns\Actions\ArchiveCampaignFormsAsDraftStatus;
use Give\Campaigns\Actions\ArchiveCampaignPagesAsDraftStatus;
use Give\Campaigns\Actions\AssociateCampaignPageWithCampaign;
use Give\Campaigns\Actions\CacheCampaignData;
use Give\Campaigns\Actions\CreateCampaignPage;
use Give\Campaigns\Actions\CreateDefaultCampaignForm;
use Give\Campaigns\Actions\FormInheritsCampaignGoal;
use Give\Campaigns\Actions\LoadCampaignAdminOptions;
use Give\Campaigns\Actions\PreventDeleteDefaultForm;
use Give\Campaigns\Actions\ReplaceGiveFormsCptLabels;
use Give\Campaigns\Actions\UnarchiveCampaignFormAsPublishStatus;
use Give\Campaigns\ListTable\Routes\DeleteCampaignListTable;
use Give\Campaigns\ListTable\Routes\GetCampaignsListTable;
use Give\Campaigns\Migrations\CacheCampaignsData;
use Give\Campaigns\Migrations\FlushCampaignsDataCache;
use Give\Campaigns\Migrations\Donations\AddCampaignId as DonationsAddCampaignId;
use Give\Campaigns\Migrations\MigrateFormsToCampaignForms;
use Give\Campaigns\Migrations\P2P\SetCampaignType;
use Give\Campaigns\Migrations\RevenueTable\AddCampaignID as RevenueTableAddCampaignID;
use Give\Campaigns\Migrations\RevenueTable\AddIndexes;
use Give\Campaigns\Migrations\RevenueTable\AssociateDonationsToCampaign;
use Give\Campaigns\Migrations\Tables\AddUniqueFormIdToCampaignFormsTable;
use Give\Campaigns\Migrations\Tables\CreateCampaignFormsTable;
use Give\Campaigns\Migrations\Tables\CreateCampaignsTable;
use Give\Campaigns\Models\Campaign;
use Give\Campaigns\Repositories\CampaignRepository;
use Give\Campaigns\Repositories\TestModeStatsCache;
use Give\Campaigns\ValueObjects\CampaignPageMetaKeys;
use Give\Donations\Models\Donation;
use Give\Framework\Migrations\MigrationsRegister;
use Give\Helpers\Hooks;
use Give\ServiceProviders\ServiceProvider as ServiceProviderInterface;
use Give_Payment;

/**
 * @since 4.0.0
 */
class ServiceProvider implements ServiceProviderInterface
{
    /**
     * @since 4.0.0
     * @inheritDoc
     */
    public function register(): void
    {
        give()->singleton('campaigns', CampaignRepository::class);
        $this->registerTableNames();
    }

    /**
     * @since 4.8.0 add registerCampaignCache
     * @since 4.0.0
     * @inheritDoc
     */
    public function boot(): void
    {
        $this->registerMenus();
        $this->replaceGiveFormsCptLabels();
        $this->registerActions();
        $this->setupCampaignPages();
        $this->registerMigrations();
        $this->registerListTableRoutes();
        $this->registerCampaignBlocks();
        $this->setupCampaignForms();
        $this->loadCampaignAdminOptions();
        $this->addNewBadgeToMenu();
        $this->registerCampaignCache();
    }

    /**
     * @since 4.2.0 Move V3 routes to top level API folder and rename method
     * @since 4.0.0
     */
    private function registerListTableRoutes()
    {
        Hooks::addAction('rest_api_init', GetCampaignsListTable::class, 'registerRoute');
        Hooks::addAction('rest_api_init', DeleteCampaignListTable::class, 'registerRoute');
    }

    /**
     * @since 4.19.0 add AddUniqueFormIdToCampaignFormsTable
     * @since 4.8.0 add CacheCampaignData
     * @since 4.0.0
     */
    private function registerMigrations(): void
    {
        give(MigrationsRegister::class)->addMigrations(
            [
                CreateCampaignsTable::class,
                SetCampaignType::class,
                CreateCampaignFormsTable::class,
                MigrateFormsToCampaignForms::class,
                RevenueTableAddCampaignID::class,
                AssociateDonationsToCampaign::class,
                AddIndexes::class,
                DonationsAddCampaignId::class,
                CacheCampaignsData::class,
                FlushCampaignsDataCache::class,
                AddUniqueFormIdToCampaignFormsTable::class,
            ]
        );
    }

    /**
     * @since 4.0.0
     */
    private function registerTableNames(): void
    {
        global $wpdb;

        $wpdb->give_campaigns = $wpdb->prefix . 'give_campaigns';
        $wpdb->give_campaign_forms = $wpdb->prefix . 'give_campaign_forms';
    }

    /**
     * @since 4.0.0
     */
    private function registerActions(): void
    {
        Hooks::addAction('givewp_campaign_updated', ArchiveCampaignFormsAsDraftStatus::class);
        Hooks::addAction('givewp_campaign_updated', UnarchiveCampaignFormAsPublishStatus::class);
        Hooks::addAction('givewp_campaign_updated', ArchiveCampaignPagesAsDraftStatus::class);
        Hooks::addAction('givewp_donation_form_creating', FormInheritsCampaignGoal::class);
        Hooks::addAction('givewp_campaign_page_created', AssociateCampaignPageWithCampaign::class);
        Hooks::addAction('give_form_duplicated', Actions\AssignDuplicatedFormToCampaign::class, '__invoke', 10, 2);

        Hooks::addAction('before_delete_post', PreventDeleteDefaultForm::class);
        Hooks::addAction('transition_post_status', PreventDeleteDefaultForm::class, 'preventTrashStatusChange', 10, 3);

        $noticeActions = [
            'givewp_campaign_interaction_notice',
            'givewp_campaign_existing_user_intro_notice',
            'givewp_campaign_form_goal_notice',
        ];

        foreach ($noticeActions as $metaKey) {
            register_meta('user', $metaKey, [
                'type' => 'boolean',
                'show_in_rest' => true,
                'single' => true,
            ]);
        }
        // notices
        $notices = [
            'givewp_campaign_interaction_notice',
            'givewp_campaign_listtable_notice',
            'givewp_campaign_form_notice',
            'givewp_campaign_settings_notice'
        ];

        foreach ($notices as $name) {
            add_action('wp_ajax_' . $name, static function () use ($name) {
                add_user_meta(
                    get_current_user_id(),
                    $name,
                    time(),
                    true
                );
            });
        }
    }

    /**
     * @since 4.0.0
     */
    private function registerMenus()
    {
        Hooks::addAction('admin_menu', CampaignsAdminPage::class, 'addCampaignsSubmenuPage', 999);
    }

    /**
     * @since TBD Add a Campaign item to the admin bar's "New" menu and link its Donation Form item to the form builder.
     * @since 4.0.0
     */
    private function replaceGiveFormsCptLabels()
    {
        Hooks::addFilter('give_forms_labels', ReplaceGiveFormsCptLabels::class);
        Hooks::addAction('admin_bar_menu', Actions\AddAdminBarNewContentItems::class, '__invoke', 80);
    }

    /**
     * @since 4.14.0 update permission capability to use facade
     * @since 4.0.0
     */
    private function setupCampaignPages()
    {
        Hooks::addAction('enqueue_block_editor_assets', Actions\EnqueueCampaignPageEditorAssets::class);
        Hooks::addFilter('map_meta_cap', Actions\AllowGiveRolesToEditCampaignPages::class, 'mapMetaCap', 10, 4);
        Hooks::addFilter('user_has_cap', Actions\AllowGiveRolesToEditCampaignPages::class, 'grantPublishCapability', 10, 4);
    }

    /**
     * @since TBD The "Forms" tab data is localized by LoadCampaignDetailsAssets.
     * @since 4.0.0
     */
    private function setupCampaignForms()
    {
        Hooks::addAction('save_post_give_forms', AddCampaignFormFromRequest::class, 'optionBasedFormEditor', 10, 3);
        Hooks::addAction('givewp_donation_form_created', AddCampaignFormFromRequest::class, 'visualFormBuilder');
        Hooks::addAction('givewp_campaign_created', CreateDefaultCampaignForm::class);
        Hooks::addAction('givewp_campaign_created', CreateCampaignPage::class);
    }

    /**
     * @since 4.0.0
     */
    private function registerCampaignBlocks()
    {
        register_meta('post',
            CampaignPageMetaKeys::CAMPAIGN_ID,
            [
                'type' => 'integer',
                'description' => 'Campaign ID for GiveWP',
                'single' => true,
                'show_in_rest' => true,
            ]
        );

        Hooks::addAction('rest_api_init', Actions\RegisterCampaignIdRestField::class);
        Hooks::addAction('init', Actions\RegisterCampaignBlocks::class);
        Hooks::addAction('enqueue_block_assets', Actions\RegisterCampaignBlocks::class, 'loadBlockEditorAssets');
        Hooks::addAction('init', Actions\RegisterCampaignShortcodes::class);
    }

    /**
     * @since 4.6.1 Move to admin_enqueue_scripts hook
     * @since 4.0.0
     */
    private function loadCampaignAdminOptions()
    {
        add_action('admin_enqueue_scripts', function () {
            if (CampaignsAdminPage::isShowingDetailsPage()) {
                give(LoadCampaignAdminOptions::class)();
            }
        });
    }

    /**
     * @since 4.0.0
     *
     * @return void
     */
    private function addNewBadgeToMenu(): void
    {
        (new AddNewBadgeToAdminMenuItem())();
    }

    /**
     * @since TBD Refresh the cache when a donation leaves the complete statuses.
     * @since 4.14.0 dispatch cache campaign data action when donation is deleted
     * @since 4.13.1 added givewp_campaigns_merged hook
     * @since 4.8.0
     */
    private function registerCampaignCache(): void
    {
        add_action('givewp_cache_campaign_data', function (int $campaignId) {
            give(CacheCampaignData::class)->handleCache($campaignId);
        });

        Hooks::addAction('give_insert_payment', CacheCampaignData::class, '__invoke', 11, 1);
        Hooks::addAction('give_update_payment_status', CacheCampaignData::class, '__invoke', 11, 3);

        add_action('givewp_donation_deleted', function (Donation $donation) {
            give(CacheCampaignData::class)->dispatch($donation->campaignId);
        });

        add_action('give_recurring_add_subscription_payment', function (Give_Payment $legacyPayment) {
            give(CacheCampaignData::class)((int)$legacyPayment->ID);
        }, 11, 1);

        add_action('givewp_campaigns_merged', function (Campaign $campaign) {
            give(CacheCampaignData::class)->dispatch($campaign->id);
        });

        $this->clearTestModeStatsOnChanges();
    }

    /**
     * The test mode stats cache is dropped, not refreshed, when a donation or subscription changes. It is
     * cleared whatever the current mode: a test donation can change while the site is live.
     *
     * @since TBD
     */
    private function clearTestModeStatsOnChanges(): void
    {
        $hooks = [
            'give_insert_payment',
            'give_update_payment_status',
            'give_updated_edited_donation',
            'give_payment_deleted',
            'give_recurring_add_subscription_payment',
            'givewp_donation_created',
            'givewp_donation_updated',
            'givewp_donation_deleted',
            'givewp_donation_trashed',
            'givewp_donation_untrashed',
            'givewp_subscription_created',
            'givewp_subscription_updated',
            'givewp_subscription_deleted',
            'give_subscription_inserted',
            'give_subscription_updated',
            'give_subscription_deleted',
            'givewp_campaigns_merged',
        ];

        foreach ($hooks as $hook) {
            add_action($hook, [TestModeStatsCache::class, 'clear']);
        }
    }
}
