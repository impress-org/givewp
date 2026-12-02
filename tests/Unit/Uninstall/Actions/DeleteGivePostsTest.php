<?php

namespace Give\Tests\Unit\Uninstall\Actions;

use Give\Campaigns\Models\Campaign;
use Give\DonationForms\Models\DonationForm;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Uninstall\Actions\DeleteGivePosts;
use WPDieException;

/**
 * @since TBD
 */
final class DeleteGivePostsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testShouldDeleteCampaignDefaultFormsAndOtherForms(): void
    {
        $campaign = Campaign::factory()->create();
        $otherForm = DonationForm::factory()->create();

        (new DeleteGivePosts())(['give_forms']);

        $this->assertNull(get_post($campaign->defaultFormId));
        $this->assertNull(get_post($otherForm->id));
    }

    /**
     * @since TBD
     */
    public function testShouldOnlyDeletePostsOfTheGivenTypes(): void
    {
        $form = DonationForm::factory()->create();
        $pageId = self::factory()->post->create(['post_type' => 'page']);

        (new DeleteGivePosts())(['give_forms']);

        $this->assertNull(get_post($form->id));
        $this->assertNotNull(get_post($pageId));
    }

    /**
     * @since TBD
     */
    public function testShouldKeepProtectingDefaultFormsOnceDone(): void
    {
        Campaign::factory()->create();

        (new DeleteGivePosts())(['give_forms']);

        $protectedCampaign = Campaign::factory()->create();

        $this->expectException(WPDieException::class);

        wp_delete_post($protectedCampaign->defaultFormId, true);
    }
}
