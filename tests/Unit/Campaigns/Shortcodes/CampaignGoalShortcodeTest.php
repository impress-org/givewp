<?php

namespace Give\Tests\Unit\Campaigns\Shortcodes;

use Give\Campaigns\Shortcodes\CampaignGoalShortcode;
use Give\Tests\TestCase;

/**
 * @since TBD
 */
final class CampaignGoalShortcodeTest extends TestCase
{
    /**
     * WordPress prints a file once only when everything enqueues it under one handle, so a page with
     * the block and the shortcode needs the shortcode to use the block's handles.
     *
     * @since TBD
     */
    public function testLoadAssetsEnqueuesTheBlockHandles(): void
    {
        (new CampaignGoalShortcode())->loadAssets();

        $this->assertTrue(wp_script_is(generate_block_asset_handle('givewp/campaign-goal', 'viewScript'), 'enqueued'));
        $this->assertTrue(wp_style_is(generate_block_asset_handle('givewp/campaign-goal', 'style'), 'enqueued'));
    }
}
