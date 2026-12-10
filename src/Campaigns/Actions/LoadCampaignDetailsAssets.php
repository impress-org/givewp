<?php

namespace Give\Campaigns\Actions;

use Give\DonationForms\V2\DonationFormsAdminPage;
use Give\Framework\ListTable\Actions\RegisterListTableAssets;
use Give\Framework\Support\Facades\Scripts\ScriptAsset;
use Give\Helpers\Language;

/**
 * @since 4.0.0
 */
class LoadCampaignDetailsAssets
{
    /**
     * @since 4.21.0 Localize the "Forms" tab data on this script instead of loading the forms list script.
     * @since 4.3.0 set script translations
     * @since 4.0.0
     */
    public function __invoke()
    {
        $handleName = 'givewp-admin-campaign-details';
        $scriptAsset = ScriptAsset::get(GIVE_PLUGIN_DIR . 'build/campaignDetails.asset.php');

        wp_enqueue_editor();

        wp_register_script(
            $handleName,
            GIVE_PLUGIN_URL . 'build/campaignDetails.js',
            array_merge([RegisterListTableAssets::HANDLE], $scriptAsset['dependencies']),
            $scriptAsset['version'],
            true
        );

        give(DonationFormsAdminPage::class)->localizeScriptData($handleName);

        wp_enqueue_script($handleName);

        Language::setScriptTranslations($handleName);

        wp_enqueue_style('givewp-design-system-foundation');
        wp_enqueue_style(
            $handleName,
            GIVE_PLUGIN_URL . 'build/campaignDetails.css',
            /** @see https://developer.wordpress.org/block-editor/reference-guides/packages/packages-components/#usage */
            ['wp-components'],
            $scriptAsset['version']
        );
    }
}
