<?php

namespace Give\Tests\Unit\Campaigns\Shortcodes;

use Give\Campaigns\Shortcodes\CampaignCommentsShortcode;
use Give\Campaigns\Shortcodes\CampaignFormShortcode;
use Give\Campaigns\Shortcodes\CampaignGoalShortcode;
use Give\Campaigns\Shortcodes\CampaignGridShortcode;
use Give\Campaigns\Shortcodes\CampaignShortcode;
use Give\Campaigns\Shortcodes\CampaignStatsShortcode;
use Give\Tests\TestCase;

/**
 * @since 4.21.1
 */
final class CampaignShortcodeBlockHandlesTest extends TestCase
{
    /**
     * WordPress prints a file once only when everything enqueues it under one handle, so a page with
     * a block and its shortcode needs the shortcode to use the block's handles.
     *
     * @since 4.21.1
     *
     * @dataProvider shortcodeProvider
     */
    public function testLoadAssetsEnqueuesTheBlockHandles(string $shortcodeClass, string $blockName, string $styleField): void
    {
        (new $shortcodeClass())->loadAssets();

        $this->assertTrue(wp_script_is(generate_block_asset_handle($blockName, 'viewScript'), 'enqueued'));
        $this->assertTrue(wp_style_is(generate_block_asset_handle($blockName, $styleField), 'enqueued'));
    }

    /**
     * The block.json field each block loads the shortcode's stylesheet from.
     *
     * @since 4.21.1
     */
    public function shortcodeProvider(): array
    {
        return [
            'campaign' => [CampaignShortcode::class, 'givewp/campaign-block', 'viewStyle'],
            'campaign comments' => [CampaignCommentsShortcode::class, 'givewp/campaign-comments-block', 'style'],
            'campaign form' => [CampaignFormShortcode::class, 'givewp/campaign-form', 'viewStyle'],
            'campaign goal' => [CampaignGoalShortcode::class, 'givewp/campaign-goal', 'style'],
            'campaign grid' => [CampaignGridShortcode::class, 'givewp/campaign-grid', 'viewStyle'],
            'campaign stats' => [CampaignStatsShortcode::class, 'givewp/campaign-stats-block', 'style'],
        ];
    }
}
