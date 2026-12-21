<?php

namespace Give\Framework\PaymentGateways\Actions;

use Exception;
use Give\Donations\Models\Donation;

/**
 * @since TBD
 */
class FailPaymentAttempt
{
    /**
     * @since TBD
     *
     * @throws Exception
     */
    public function __invoke(int $donationId): void
    {
        (new ChangeDonationExclusively())->unlessBusy($donationId, static function (Donation $donation) {
            (new FailUnpaidDonation())($donation);
            (new HoldSubscriptionOfFailedFirstPayment())($donation);
        });
    }
}
