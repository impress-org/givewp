<?php

namespace Give\PaymentGateways\Gateways\Stripe\Actions;

use Give\Donations\Models\Donation;
use Stripe\Exception\ApiErrorException;
use Stripe\HttpClient\CurlClient;
use Stripe\PaymentIntent;

/**
 * @since TBD
 */
class HasPaymentIntentFailed
{
    private const TIMEOUT_IN_SECONDS = 10;

    /**
     * A new intent is also "requires_payment_method", so an error is needed as proof of an attempt.
     *
     * @since TBD
     *
     * @throws ApiErrorException
     */
    public function __invoke(Donation $donation): bool
    {
        $paymentIntent = $this->retrievePaymentIntent($donation);

        if ($paymentIntent->status === PaymentIntent::STATUS_CANCELED) {
            return true;
        }

        return $paymentIntent->status === PaymentIntent::STATUS_REQUIRES_PAYMENT_METHOD
            && !empty($paymentIntent->last_payment_error);
    }

    /**
     * @since TBD
     *
     * @throws ApiErrorException
     */
    protected function retrievePaymentIntent(Donation $donation): PaymentIntent
    {
        give_stripe_set_app_info($donation->formId);

        $client = CurlClient::instance();
        $previousTimeout = $client->getTimeout();
        $previousConnectTimeout = $client->getConnectTimeout();
        $client->setTimeout(self::TIMEOUT_IN_SECONDS);
        $client->setConnectTimeout(self::TIMEOUT_IN_SECONDS);

        try {
            return PaymentIntent::retrieve(
                $donation->gatewayTransactionId,
                (new GetDonationStripeRequestOptions())($donation)
            );
        } finally {
            $client->setTimeout($previousTimeout);
            $client->setConnectTimeout($previousConnectTimeout);
        }
    }
}
