<?php

namespace Give\Tests\Unit\Campaigns\Blocks;

use Give\Campaigns\Blocks\CampaignDonors\CampaignDonorsBlockViewModel;
use Give\Campaigns\Models\Campaign;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use WP_Block_Supports;

/**
 * @since 4.16.9
 */
final class CampaignDonorsBlockDonorNameEscapingTest extends TestCase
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
     * Both the donor name and the donor company are rendered on a public page and must have
     * their shortcode syntax neutralized before output.
     *
     * @since 4.20.0.2 Update to the bracket-encoding fix, which runs on the finished markup rather than
     *   stripping each field separately.
     * @since 4.16.9
     */
    public function testNeutralizesShortcodesInDonorNameAndCompany(): void
    {
        $campaign = Campaign::factory()->create();

        $nameInput = '[svul[' . self::TAG . ']tag]Ada';
        $companyInput = '[' . self::TAG . ']Acme';

        $donor = (object)[
            'name' => $nameInput,
            'company' => $companyInput,
            'isAnonymous' => false,
            'amount' => '10.00',
            'avatarId' => 0,
            'email' => 'donor@example.test',
        ];

        $attributes = [
            'sortBy' => 'recent-donors',
            'showButton' => false,
            'showAvatar' => false,
            'showCompanyName' => true,
        ];

        $html = $this->renderViewModel($campaign, [$donor], $attributes);

        $expectedName = give_encode_shortcode_brackets(esc_html($nameInput));
        $expectedCompany = give_encode_shortcode_brackets(esc_html($companyInput));

        $this->assertStringContainsString($expectedName, $html);
        $this->assertStringContainsString($expectedCompany, $html);

        // The raw payloads and the executed shortcode output must never reach the page.
        $this->assertStringNotContainsString($nameInput, $html);
        $this->assertStringNotContainsString($companyInput, $html);
        $this->assertStringNotContainsString('[' . self::TAG . ']', $html);
        $this->assertStringNotContainsString('RENDERED', $html);
    }

    /**
     * A tag split across the name and the company field, two separate strings on two different
     * donors, must not recombine into a live tag once both fields land in the same rendered list.
     *
     * @since 4.20.0.2
     */
    public function testKeepsMarkupInertWhenTagSpansNameAndCompanyAcrossDonors(): void
    {
        $campaign = Campaign::factory()->create();

        $donorOne = (object)[
            'name' => '[' . self::TAG,
            'company' => 'Acme',
            'isAnonymous' => false,
            'amount' => '10.00',
            'avatarId' => 0,
            'email' => 'one@example.test',
        ];

        $donorTwo = (object)[
            'name' => 'Bea',
            'company' => ']',
            'isAnonymous' => false,
            'amount' => '10.00',
            'avatarId' => 0,
            'email' => 'two@example.test',
        ];

        $attributes = [
            'sortBy' => 'recent-donors',
            'showButton' => false,
            'showAvatar' => false,
            'showCompanyName' => true,
        ];

        $html = $this->renderViewModel($campaign, [$donorOne, $donorTwo], $attributes);

        // the_content runs do_shortcode() over this block's output on a real page view.
        $this->assertStringNotContainsString('RENDERED', do_shortcode($html));
    }

    /**
     * Capture the block's rendered HTML.
     *
     * @since 4.16.9
     */
    private function renderViewModel(Campaign $campaign, array $donors, array $attributes): string
    {
        // get_block_wrapper_attributes() in the view requires an active block-supports context.
        WP_Block_Supports::$block_to_render = ['blockName' => 'givewp/campaign-donors', 'attrs' => []];

        ob_start();
        (new CampaignDonorsBlockViewModel($campaign, $donors, $attributes))->render();
        $html = (string)ob_get_clean();

        WP_Block_Supports::$block_to_render = null;

        return $html;
    }
}
