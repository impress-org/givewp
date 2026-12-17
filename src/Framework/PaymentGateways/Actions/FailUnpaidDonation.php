<?php

namespace Give\Framework\PaymentGateways\Actions;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Webhooks\EventHandlers\Actions\UpdateDonationStatus;

/**
 * @since TBD
 */
class FailUnpaidDonation
{
    /**
     * @since TBD
     *
     * @throws Exception
     */
    public function __invoke(Donation $donation): void
    {
        if (!$donation->status->isPending() && !$donation->status->isProcessing()) {
            return;
        }

        (new UpdateDonationStatus())($donation, DonationStatus::FAILED());
    }
}
