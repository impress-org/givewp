<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners;

use Exception;
use Give\Framework\PaymentGateways\CommandHandlers\PaymentFailedHandler;
use Give\Framework\PaymentGateways\Commands\PaymentFailed;
use Stripe\Event;
use Stripe\PaymentIntent;

/**
 * @since 3.0.0
 */
class PaymentIntentPaymentFailed
{
    use StripeWebhookListenerRepository;

    /**
     * Processes payment_intent.payment_failed event.
     *
     * Occurs when a PaymentIntent has failed the attempt to create a payment method or a payment.
     *
     * @see https://stripe.com/docs/api/events/types#event_types-payment_intent.payment_failed
     *
     * @since 3.0.4 Add exit statement only when the event is successfully processed.
     * @since 3.0.0
     *
     * @return void
     * @throws Exception
     */
    public function __invoke(Event $event)
    {
        try {
            if ($this->processEvent($event)) {
                exit;
            }
        } catch (Exception $exception) {
            $this->logWebhookError($event, $exception);
        }
    }

    /**
     * @since TBD Leave a donation that is no longer waiting for its payment as it is.
     * @since 4.20.0 Fail the first donation of a subscription as well as a single donation.
     * @since 3.0.4 Return a bool value.
     * @since 3.0.0
     *
     * @throws Exception
     */
    public function processEvent(Event $event): bool
    {
        /* @var PaymentIntent $paymentIntent */
        $paymentIntent = $event->data->object;

        $donation = give()->donations->getByGatewayTransactionId($paymentIntent->id);

        if (!$donation || !$this->shouldProcessDonation($donation)) {
            return false;
        }

        if ($donation->type->isSubscription()) {
            $this->handleInitialSubscriptionPaymentFailed($donation);

            return true;
        }

        if ($donation->type->isSingle()) {
            $command = PaymentFailed::make($paymentIntent->id)
                ->setPaymentNotes(__('Payment failed in Stripe.', 'give'));

            (new PaymentFailedHandler($command))->handle($donation);
        }

        return true;
    }
}
