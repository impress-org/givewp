<?php

namespace Give\PaymentGateways\Gateways\Stripe\Traits;

use Give\Donations\Models\Donation;
use Give\PaymentGateways\Gateways\Stripe\Actions\HasPaymentIntentFailed;
use Stripe\Exception\ApiErrorException;

/**
 * @since TBD
 */
trait VerifiesStripePaymentFailure
{
    /**
     * @since TBD
     *
     * @throws ApiErrorException
     */
    public function hasPaymentAttemptFailed(Donation $donation): bool
    {
        return (new HasPaymentIntentFailed())($donation);
    }
}
