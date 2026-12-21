<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks;

use Exception;
use Give\Framework\PaymentGateways\Exceptions\DonationBusy;
use Give\Log\Log;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Exceptions\RetryableEventFetchException;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\ChargeRefunded;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\CheckoutSessionCompleted;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\PaymentIntentPaymentFailed;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\PaymentIntentSucceeded;
use Stripe\Event;

/**
 * @since 4.21.0
 * @internal
 */
final class StripeWebhookHandler
{
    /**
     * Send the HTTP status and return the message for a parsed Stripe event.
     *
     * @since TBD Ask Stripe to retry while another request holds the donation.
     * @since 4.21.0
     */
    public function respondToEvent(Event $event, callable $process): string
    {
        $status = 200;

        try {
            $processedEvent = $process($event);
            $message = $processedEvent
                ? sprintf(
                    /* translators: 1. Processing result. */
                    __('Processed event: %s', 'give'),
                    $processedEvent
                )
                : __('Something went wrong with processing the payment gateway event.', 'give');
        } catch (RetryableEventFetchException $e) {
            $status = 503;
            $message = __('Unable to retrieve the Stripe webhook event. Please retry.', 'give');

            Log::error('Stripe - Webhook Event Fetch Failed', [
                'category' => 'Payment',
                'source' => 'Stripe Webhooks',
                'event_id' => $event->id,
                'event_type' => $event->type,
                'stripe_error' => get_class($e->getPrevious() ?? $e),
            ]);
        } catch (DonationBusy $e) {
            $status = 503;
            $message = __('The donation is being changed by another request. Please retry.', 'give');
        } catch (Exception $e) {
            $message = sprintf(
                'Unable to process %1$s event on %2$s. Error: %3$s',
                $event->type,
                home_url(),
                $e->getMessage()
            );
        }

        status_header($status);

        return $message;
    }

    /**
     * @since 4.21.0
     * @return string
     * @throws \Give\Framework\Exceptions\Primitives\Exception
     */
    public function process(Event $event)
    {
        $eventListeners = [
            'checkout.session.completed' => CheckoutSessionCompleted::class,
            'payment_intent.succeeded' => PaymentIntentSucceeded::class,
            'payment_intent.payment_failed' => PaymentIntentPaymentFailed::class,
            'charge.refunded' => ChargeRefunded::class
        ];

        if (array_key_exists($event->type, $eventListeners)) {
            /* @var StripeEventListener $stripeEvent */
            $stripeEvent = give($eventListeners[$event->type]);
            $stripeEvent($event);
        }

        do_action('give_stripe_event_' . $event->type, $event);

        return $event->type;
    }
}
