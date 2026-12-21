<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners;

use Give\PaymentGateways\Gateways\Stripe\Actions\CompleteStripeDonation;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\StripeEventListener;
use Stripe\Event;
use Stripe\PaymentIntent;

/**
 * @since 2.21.0
 */
class PaymentIntentSucceeded extends StripeEventListener
{

    /**
     * @since TBD Take turns with other changes to the donation.
     * @since 2.21.0
     * @inheritDoc
     */
    public function processEvent(Event $event)
    {
        /**
         * @since 2.26.0
         */
        do_action('give_stripe_processing_payment_intent_succeeded', $event);

        /* @var PaymentIntent $paymentIntent */
        $paymentIntent = $event->data->object;

        if (PaymentIntent::STATUS_SUCCEEDED === $paymentIntent->status) {
            $donationId = $this->getDonation($event)->id;

            if ((new CompleteStripeDonation())($donationId)) {
                give_insert_payment_note($donationId, __('Charge succeeded in Stripe.', 'give'));
            }
        }

        $this->addSupportForLegacyActionHook($event);
    }

    /**
     * @since 2.21.0
     */
    private function addSupportForLegacyActionHook(Event $event)
    {
        /**
         * This action hook will be used to extend processing the payment intent succeeded event.
         *
         * @since 2.5.5
         */
        do_action('give_stripe_process_payment_intent_succeeded', $event);
    }
}
