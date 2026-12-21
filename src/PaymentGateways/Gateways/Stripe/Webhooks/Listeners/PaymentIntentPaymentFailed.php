<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners;

use Give\Framework\PaymentGateways\Actions\ChangeDonationExclusively;
use Give\Framework\PaymentGateways\Actions\FailUnpaidDonation;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\StripeEventListener;
use Stripe\Event;

class PaymentIntentPaymentFailed extends StripeEventListener
{

    /**
     * @since TBD Fail only unpaid donations, and only once.
     * @since 2.21.0
     *
     * @inheritDoc
     */
    public function processEvent(Event $event)
    {
        /**
         * @since 2.26.0
         */
        do_action('give_stripe_processing_payment_intent_failed', $event);

        $donation = $this->getDonation($event);

        if ($donation) {
            (new ChangeDonationExclusively())->unlessBusy($donation->id, new FailUnpaidDonation());
        }

        $this->addSupportForLegacyActionHook($event);
    }

    /**
     * @since 2.21.0
     */
    private function addSupportForLegacyActionHook(Event $event)
    {
        /**
         * This action hook will be used to extend processing the payment intent failed event.
         *
         * @since 2.5.5
         */
        do_action('give_stripe_process_payment_intent_failed', $event);
    }
}
