<?php

namespace Give\PaymentGateways\Gateways\Stripe\Actions;

use Give\Donations\Models\Donation;

/**
 * @since TBD
 */
class FindStripeAuthenticationReturnedDonation
{
    /**
     * @since TBD
     */
    public function __invoke(array $queryParams): ?Donation
    {
        $paymentIntentId = $queryParams['payment_intent'] ?? '';

        // Stripe adds "source_type" to this kind of return; checking it first avoids a query.
        if (!isset($queryParams['source_type']) || !is_string($paymentIntentId) || $paymentIntentId === '') {
            return null;
        }

        return give()->donations->getByGatewayTransactionId($paymentIntentId);
    }
}
