<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Returns;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;

/**
 * @since TBD
 */
trait HasReturnedDonations
{
    /**
     * @since TBD
     */
    private function createDonation(DonationStatus $status, array $attributes = []): Donation
    {
        return Donation::factory()->create(array_merge(['status' => $status], $attributes));
    }

    /**
     * @since TBD
     */
    private function publishFailurePage(): string
    {
        $pageId = self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);
        // The options cache outlives the database rollback, so an equal old value would skip the update.
        give_delete_option('failure_page');
        give_update_option('failure_page', $pageId);
        $this->assertSame($pageId, (int)give_get_option('failure_page'));

        return give_get_failed_transaction_uri();
    }
}
