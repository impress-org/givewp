<?php

namespace Give\Campaigns\Shortcodes;

use Give\Campaigns\Actions\LoadCampaignPublicOptions;
use Give\Helpers\Language;

/**
 * @since 4.7.0
 */
class CampaignGoalShortcode
{
    /**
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

        $renderFile = GIVE_PLUGIN_DIR . 'src/Campaigns/Blocks/CampaignGoal/render.php';

        return ShortcodeRenderController::renderWithBlockContext(
            $renderFile,
            'givewp/campaign-goal-block',
            $attributes
        );
    }

    /**
     * The block registers the same script and stylesheet from its block.json, and WordPress loads a
     * file once only when it has one handle, so the shortcode enqueues the block's own handles.
     *
     * @since TBD Enqueue the Campaign Goal block's script and style handles.
     * @since 4.7.0
     */
    public function loadAssets(): void
    {
        give(LoadCampaignPublicOptions::class)();

        $handleName = generate_block_asset_handle('givewp/campaign-goal', 'viewScript');

        wp_enqueue_script($handleName);

        Language::setScriptTranslations($handleName);

        wp_enqueue_style(generate_block_asset_handle('givewp/campaign-goal', 'style'));

        wp_enqueue_style('givewp-design-system-foundation');
    }

    /**
     * @since 4.7.0
     */
    private function parseAttributes($atts): array
    {
        $atts = shortcode_atts([
            'campaign_id' => 0,
        ], $atts, 'givewp_campaign_goal');

        return [
            'campaignId' => (int) $atts['campaign_id'],
        ];
    }
}
