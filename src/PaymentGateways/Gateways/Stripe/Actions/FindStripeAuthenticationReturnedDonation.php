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

        if (!is_string($paymentIntentId) || $paymentIntentId === '') {
            return null;
        }

        // Successful payments are not touched: no query, no API call.
        if (($queryParams['redirect_status'] ?? '') === 'succeeded') {
            return null;
        }

        return give()->donations->getByGatewayTransactionId($paymentIntentId);
    }
}
