<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Actions\ChangeDonationExclusively;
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
     * @inerhitDoc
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
            (new ChangeDonationExclusively())->evenIfBusy(
                $this->getDonation($event)->id,
                function (Donation $donation) {
                    $this->completeDonation($donation);
                }
            );
        }

        $this->addSupportForLegacyActionHook($event);
    }

    /**
     * @since TBD
     */
    private function completeDonation(Donation $donation): void
    {
        if ($donation->status->isComplete()) {
            return;
        }

        $donation->status = DonationStatus::COMPLETE();
        $donation->save();

        give_insert_payment_note($donation->id, __('Charge succeeded in Stripe.', 'give'));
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
