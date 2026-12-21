<?php

namespace Give\PaymentGateways\Gateways\Stripe\Actions;

use Give\Donations\Models\Donation;
use Stripe\PaymentIntent;

/**
 * The gateways create the PaymentIntent from the donation amount, so any difference means the
 * PaymentIntent is not the one this donation was charged with.
 *
 * @since TBD
 */
class PaymentIntentMatchesDonation
{
    /**
     * @since TBD
     *
     * @return bool Whether the PaymentIntent amount and currency equal the donation's.
     */
    public function __invoke(PaymentIntent $paymentIntent, Donation $donation): bool
    {
        return (int)$paymentIntent->amount === (int)$donation->amount->formatToMinorAmount()
            && strtoupper((string)$paymentIntent->currency) === $donation->amount->getCurrency()->getCode();
    }
}
