<?php

namespace Give\Tests\Unit\Uninstall\Actions;

use Give\Campaigns\Actions\PreventDeleteDefaultForm;
use Give\Campaigns\Models\Campaign;
use Give\DonationForms\Models\DonationForm;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Uninstall\Actions\DeleteGivePosts;
use RuntimeException;
use WPDieException;

/**
 * @since 4.21.0
 */
final class DeleteGivePostsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since 4.21.0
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
     * @since 4.21.0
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
     * @since 4.21.0
     */
    public function testShouldKeepProtectingDefaultFormsOnceDone(): void
    {
        Campaign::factory()->create();

        (new DeleteGivePosts())(['give_forms']);

        $protectedCampaign = Campaign::factory()->create();

        /*
         * Another test in the same process may have defined DOING_AJAX, which sends wp_die() to the
         * ajax handler. That handler prints and exits instead of throwing.
         */
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);

        $this->expectException(WPDieException::class);

        wp_delete_post($protectedCampaign->defaultFormId, true);
    }

    /**
     * @since 4.21.0
     */
    public function testShouldRemoveTheProtectionBypassWhenDeletingThrows(): void
    {
        $disableHook = 'give_disable_hook-before_delete_post:' . PreventDeleteDefaultForm::class . '@__invoke';
        $form = DonationForm::factory()->create();
        $throw = static function () {
            throw new RuntimeException('Delete failed');
        };

        add_action('before_delete_post', $throw);

        try {
            (new DeleteGivePosts())(['give_forms']);

            $this->fail('Expected the exception to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Delete failed', $exception->getMessage());
        } finally {
            remove_action('before_delete_post', $throw);
        }

        $this->assertNotNull(get_post($form->id));
        $this->assertFalse(has_filter($disableHook, '__return_true'));
    }
}
