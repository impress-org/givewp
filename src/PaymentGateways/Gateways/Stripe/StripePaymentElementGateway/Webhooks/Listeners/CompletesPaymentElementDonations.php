<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners;

use Exception;
use Give\Donations\Models\DonationNote;
use Give\PaymentGateways\Gateways\Stripe\Actions\CompleteStripeDonation;

/**
 * @since TBD
 */
trait CompletesPaymentElementDonations
{
    /**
     * @since TBD
     *
     * @throws Exception
     */
    private function completePaymentElementDonation(int $donationId): void
    {
        if (!(new CompleteStripeDonation())($donationId)) {
            return;
        }

        DonationNote::create([
            'donationId' => $donationId,
            'content' => __('Payment succeeded in Stripe.', 'give'),
        ]);
    }
}
