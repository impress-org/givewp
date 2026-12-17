<?php

namespace Give\PaymentGateways\Gateways\Stripe\Traits;

use Give\Donations\Models\Donation;
use Give\PaymentGateways\Gateways\Stripe\Actions\FindStripeAuthenticationReturnedDonation;

/**
 * @since TBD
 */
trait VerifiesStripeAuthenticationReturn
{
    use VerifiesStripePaymentFailure;

    /**
     * @since TBD
     */
    public function findReturnedDonation(array $queryParams): ?Donation
    {
        return (new FindStripeAuthenticationReturnedDonation())($queryParams);
    }
}
