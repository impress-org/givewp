<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners;

use Give\Donations\Models\Donation;
use Give\Donations\Models\DonationNote;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Actions\ChangeDonationExclusively;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\Framework\PaymentGateways\Webhooks\EventHandlers\Actions\UpdateSubscriptionStatus;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions\UpdateStripeInvoiceMetaData;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Decorators\SubscriptionModelDecorator;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;
use Stripe\Invoice;
use Stripe\Subscription as StripeSubscription;

/**
 * @since 3.0.0
 */
class InvoicePaymentSucceeded
{
    use StripeWebhookListenerRepository;

    /**
     * Processes invoice.payment_succeeded event.
     *
     * Occurs whenever an invoice payment attempt succeeds.
     *
     * @see https://stripe.com/docs/api/events/types#event_types-invoice.payment_succeeded
     *
     * @since 3.0.4 Add exit statement only when the event is successfully processed.
     * @since 3.0.0
     *
     * @throws \Exception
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
     * @since 4.20.0 Ignore invoices that are not linked to a subscription.
     * 4.14.1 Added $formId parameter and stripe_account option for Stripe Connect support
     * @since 4.8.0 Add support for Stripe API version 2025-03-31.basil and later versions
     * @since 4.3.0 Update Stripe Invoice metadata
     * @since 3.0.4 Return a bool value.
     * @since 3.0.0
     * @throws \Exception
     */
    public function processEvent(Event $event): bool
    {
        /* @var Invoice $invoice */
        $invoice = $event->data->object;

        $gatewaySubscriptionId = $this->getGatewaySubscriptionId($invoice);

        // A Stripe account also sends invoices that no subscription created, such as one-off invoices.
        if (!$gatewaySubscriptionId) {
            return false;
        }

        $subscription = give()->subscriptions->queryByGatewaySubscriptionId($gatewaySubscriptionId)->get();

        // only use this for next gen for now
        if (!$subscription || !$this->shouldProcessSubscription($subscription)) {
            return false;
        }

        /**
         * This checking is necessary because the invoice data returned in webhook events
         * can be incomplete and may not include the payment_intent property, especially
         * with newer Stripe API versions like 2025-03-31.basil. By making a direct
         * API call to retrieve the invoice, we ensure we get all properties including
         * the payment_intent which is required for processing this webhook.
         */
        if (is_null($invoice->payment_intent)) {
            $invoice = $this->getCompleteInvoiceFromStripe($event->data->object->id, $subscription->donationFormId);
        }

        $gatewayTransactionId = $invoice->payment_intent;
        $initialDonation = give()->donations->getByGatewayTransactionId($gatewayTransactionId);
        if ($initialDonation) {
            $this->handleInitialDonation($initialDonation);
            $this->updateStripeInvoiceMetaData($invoice, $initialDonation);
        } else {
            $subscriptionModel = $this->getSubscriptionModelDecorator($subscription);

            if ($subscriptionModel->shouldCreateRenewal()) {
                $subscriptionModel = $subscriptionModel->handleRenewal($invoice);
                $renewalDonation = $subscriptionModel->subscription->donations[0];
                $this->updateStripeInvoiceMetaData($invoice, $renewalDonation);
            }

            if ($subscriptionModel->shouldEndSubscription()) {
                $this->cancelSubscription($subscriptionModel);
                $subscriptionModel->handleSubscriptionCompleted();
            }
        }

        return true;
    }

    /**
     * @since 3.0.0
     */
    protected function getSubscriptionModelDecorator(Subscription $subscription): SubscriptionModelDecorator
    {
        return new SubscriptionModelDecorator($subscription);
    }

    /**
     * @since TBD Take turns with other changes to the donation.
     * @since 4.20.0 Set a pending subscription to active once its first donation is complete.
     * @since 3.0.0
     *
     * @throws Exception
     */
    protected function handleInitialDonation(Donation $initialDonation)
    {
        // update initial donation
        // TODO: the payment_intent.succeeded event has this same logic
        (new ChangeDonationExclusively())->evenIfBusy($initialDonation->id, function (Donation $donation) {
            $this->completeDonation($donation);
        });

        $subscription = $initialDonation->subscription;

        if ($subscription && $subscription->status->isPending()) {
            (new UpdateSubscriptionStatus())(
                $subscription,
                SubscriptionStatus::ACTIVE(),
                __('The subscription was activated because its first payment succeeded in Stripe.', 'give')
            );
        }
    }

    /**
     * @since TBD
     *
     * @throws Exception
     */
    private function completeDonation(Donation $donation): void
    {
        if ($donation->status->isComplete()) {
            return;
        }

        $donation->status = DonationStatus::COMPLETE();
        $donation->save();

        DonationNote::create([
            'donationId' => $donation->id,
            'content' => __('Payment succeeded in Stripe.', 'give'),
        ]);
    }

    /**
     * Stops the subscription in Stripe without marking it cancelled in Give, so a subscription that
     * finished its installments is only completed and sends no cancellation emails.
     *
     * @since 4.21.1 Cancel the subscription in Stripe only, instead of cancelling it in Give.
     * @since 3.0.0
     * @throws Exception
     */
    protected function cancelSubscription(SubscriptionModelDecorator $subscriptionModel)
    {
        $subscription = $subscriptionModel->subscription;

        try {
            StripeSubscription::retrieve(
                $subscription->gatewaySubscriptionId,
                $this->getStripeRequestOptions($subscription->donationFormId)
            )->cancel();
        } catch (ApiErrorException $exception) {
            throw new Exception(
                sprintf(
                    'Failed to cancel finished subscription %s in Stripe: %s',
                    esc_html($subscription->gatewaySubscriptionId),
                    $exception->getMessage() // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught by __invoke() and only logged via Log::error(), never displayed.
                )
            );
        }
    }

    /**
     * @since 4.3.0
     */
    protected function updateStripeInvoiceMetaData(Invoice $invoice, Donation $donation)
    {
        give(UpdateStripeInvoiceMetaData::class)($invoice, $donation);
    }
}
