<?php

namespace Give\Tests\Unit\Campaigns\Blocks;

use Give\Campaigns\Blocks\CampaignDonations\CampaignDonationsBlockViewModel;
use Give\Campaigns\Models\Campaign;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_Block_Supports;

/**
 * @since 4.16.9
 */
final class CampaignDonationsBlockDonorNameEscapingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A registered shortcode tag used to build deterministic payloads.
     */
    const TAG = 'svultag';

    /**
     * @since 4.16.9
     */
    public function setUp(): void
    {
        parent::setUp();

        add_shortcode(self::TAG, static function () {
            return 'RENDERED';
        });
    }

    /**
     * @since 4.16.9
     */
    public function tearDown(): void
    {
        remove_shortcode(self::TAG);

        parent::tearDown();
    }

    /**
     * The donor name rendered by the donations block must have its shortcode syntax neutralized,
     * including a self-nested tag that survives a single strip pass.
     *
     * @since 4.20.0.2 Update to the bracket-encoding fix, which runs on the finished markup.
     * @since 4.16.9
     */
    public function testNeutralizesShortcodesInDonorName(): void
    {
        $campaign = Campaign::factory()->create();

        $nameInput = '[svul[' . self::TAG . ']tag]Ada';

        $donation = (object)[
            'donorName' => $nameInput,
            'isAnonymous' => false,
            'amount' => '10.00',
            'date' => '2026-01-01 00:00:00',
            'donorAvatarId' => 0,
            'email' => 'donor@example.test',
        ];

        $attributes = [
            'sortBy' => 'recent-donations',
            'showButton' => false,
            'showIcon' => false,
        ];

        $html = $this->renderViewModel($campaign, [$donation], $attributes);

        $expectedName = give_encode_shortcode_brackets(esc_html($nameInput));

        $this->assertStringContainsString($expectedName, $html);
        $this->assertStringNotContainsString($nameInput, $html);
        $this->assertStringNotContainsString('[' . self::TAG . ']', $html);
        $this->assertStringNotContainsString('RENDERED', $html);
        // the_content runs do_shortcode() over this block's output on a real page view.
        $this->assertStringNotContainsString('RENDERED', do_shortcode($html));
    }

    /**
     * Capture the block's rendered HTML.
     *
     * @since 4.16.9
     */
    private function renderViewModel(Campaign $campaign, array $donations, array $attributes): string
    {
        // get_block_wrapper_attributes() in the view requires an active block-supports context.
        WP_Block_Supports::$block_to_render = ['blockName' => 'givewp/campaign-donations', 'attrs' => []];

        ob_start();
        (new CampaignDonationsBlockViewModel($campaign, $donations, $attributes))->render();
        $html = (string)ob_get_clean();

        WP_Block_Supports::$block_to_render = null;

        return $html;
    }
}
