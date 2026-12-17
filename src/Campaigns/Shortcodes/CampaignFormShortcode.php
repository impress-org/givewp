<?php

namespace Give\Campaigns\Shortcodes;

use Give\Helpers\Language;

/**
 * @since 4.3.0
 */
class CampaignFormShortcode
{
    /**
     * @since 4.7.0 updated to use ShortcodeRenderController
     * @since 4.3.0
     *
     * @param array $atts
     *
     * @return string
     */
    public function renderShortcode($atts): string
    {
        $this->loadAssets();
        $attributes = $this->parseAttributes($atts);

        $renderFile = GIVE_PLUGIN_DIR . 'src/Campaigns/Blocks/CampaignForm/render.php';

        return ShortcodeRenderController::renderWithBlockContext(
            $renderFile,
            'givewp/campaign-form-block',
            $attributes
        );
    }

    /**
     * @since 4.21.1 Enqueue the block's own script and style handles, so the files load once.
     * @since 4.3.0
     */
    public function loadAssets()
    {
        $handleName = generate_block_asset_handle('givewp/campaign-form', 'viewScript');

        wp_enqueue_script($handleName);

        Language::setScriptTranslations($handleName);

        wp_enqueue_style(generate_block_asset_handle('givewp/campaign-form', 'viewStyle'));

        wp_enqueue_style('givewp-design-system-foundation');
    }

    /**
     * @since 4.3.0
     */
    private function parseAttributes($atts): array
    {
        $atts = shortcode_atts([
            'campaign_id'        => 0,
            'block_id'           => '',
            'prev_id'            => 0,
            'id'                => 0,
            'display_style'      => 'onpage',
            'continue_button_title' => __('Donate Now', 'give'),
            'show_title'         => true,
            'content_display'    => 'above',
            'show_goal'          => true,
            'show_content'       => true,
            'use_default_form'   => true,
        ], $atts, 'givewp_campaign_form');

        return [
            'campaignId'           => (int) $atts['campaign_id'],
            'blockId'              => (string) $atts['block_id'],
            'prevId'               => (int) $atts['prev_id'],
            'id'                   => (int) $atts['id'],
            'displayStyle'         => $atts['display_style'],
            'continueButtonTitle'  => sanitize_text_field($atts['continue_button_title']),
            'showTitle'            => filter_var($atts['show_title'], FILTER_VALIDATE_BOOLEAN),
            'contentDisplay'       => $atts['content_display'],
            'showGoal'             => filter_var($atts['show_goal'], FILTER_VALIDATE_BOOLEAN),
            'showContent'          => filter_var($atts['show_content'], FILTER_VALIDATE_BOOLEAN),
            'useDefaultForm'       => filter_var($atts['use_default_form'], FILTER_VALIDATE_BOOLEAN),
        ];
    }
}
