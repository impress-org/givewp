<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners;

use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions\SendHeldProcessingReceipt;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Exceptions\RetryableEventFetchException;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\StripeEventListener;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;

/**
 * Handles `payment_intent.processing` and `payment_intent.requires_action`.
 *
 * @since TBD
 */
class PaymentIntentInProgress extends StripeEventListener
{
    /**
     * @since TBD
     *
     * @return void
     * @throws RetryableEventFetchException|ApiErrorException
     */
    public function processEvent(Event $event)
    {
        $donation = $this->getDonation($event);

        if (!$donation) {
            return;
        }

        try {
            give(SendHeldProcessingReceipt::class)($donation);
        } catch (\Exception $exception) {
            if ($this->isRetryableFetchFailure($exception)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $exception is the previous exception, not output.
                throw new RetryableEventFetchException('Unable to read the Stripe payment.', 0, $exception);
            }

            throw $exception;
        }
    }
}
