<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions;

use Give\Donations\Models\Donation;

/**
 * @since TBD
 */
class FindPaymentElementReturnedDonation
{
    /**
     * @since TBD
     */
    public function __invoke(array $queryParams): ?Donation
    {
        $paymentIntentId = $queryParams['payment_intent'] ?? '';
        $receiptId = $queryParams['givewp-receipt-id'] ?? $queryParams['receipt-id'] ?? '';

        if (!$this->isFilledString($paymentIntentId) || !$this->isFilledString($receiptId)) {
            return null;
        }

        // Successful payments are not touched: no query, no API call.
        if (($queryParams['redirect_status'] ?? '') === 'succeeded') {
            return null;
        }

        $donation = give()->donations->getByReceiptId($receiptId);

        return $donation && hash_equals((string)$donation->gatewayTransactionId, $paymentIntentId) ? $donation : null;
    }

    /**
     * @since TBD
     */
    private function isFilledString($value): bool
    {
        return is_string($value) && $value !== '';
    }
}
