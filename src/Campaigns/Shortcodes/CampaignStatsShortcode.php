<?php

namespace Give\Campaigns\Shortcodes;

use Give\Helpers\Language;

/**
 * @since 4.7.0
 */
class CampaignStatsShortcode
{
    /**
     * @since 4.7.0 updated to use ShortcodeRenderController
     * @since 4.7.0
     *
     * @param array<string, mixed> $atts
     *
     * @return string
     */
    public function renderShortcode($atts): string
    {
        $this->loadAssets();
        $attributes = $this->parseAttributes($atts);

        $renderFile = GIVE_PLUGIN_DIR . 'src/Campaigns/Blocks/CampaignStats/render.php';

        return ShortcodeRenderController::renderWithBlockContext(
            $renderFile,
            'givewp/campaign-stats-block',
            $attributes
        );
    }

    /**
     * @since 4.21.1 Enqueue the block's own script and style handles, so the files load once.
     * @since 4.7.0
     */
    public function loadAssets(): void
    {
        $handleName = generate_block_asset_handle('givewp/campaign-stats-block', 'viewScript');

        wp_enqueue_script($handleName);

        Language::setScriptTranslations($handleName);

        wp_enqueue_style(generate_block_asset_handle('givewp/campaign-stats-block', 'style'));

        wp_enqueue_style('givewp-design-system-foundation');
    }

    /**
     * @since 4.7.0
     */
    private function parseAttributes($atts): array
    {
        $atts = shortcode_atts([
            'campaign_id' => 0,
            'statistic'   => 'top-donation',
        ], $atts, 'givewp_campaign_stats');

        return [
            'campaignId' => (int) $atts['campaign_id'],
            'statistic'  => $atts['statistic'],
        ];
    }
}
