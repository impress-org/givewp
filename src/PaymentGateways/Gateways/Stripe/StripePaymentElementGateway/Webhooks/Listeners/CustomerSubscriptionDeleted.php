<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners;

use Exception;
use Give\Framework\PaymentGateways\Webhooks\EventHandlers\Actions\UpdateSubscriptionStatus;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use Stripe\Event;
use Stripe\Subscription as StripeSubscription;

/**
 * @since 3.0.0
 */
class CustomerSubscriptionDeleted
{
    use StripeWebhookListenerRepository;

    /**
     * Processes customer.subscription.deleted event.
     *
     * Occurs whenever a customer’s subscription ends.
     *
     * @see https://stripe.com/docs/api/events/types#event_types-customer.subscription.deleted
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
     * @since 4.21.1 Cancel a subscription that Stripe ended before all of its installments were paid.
     * @since 3.0.4 Return a bool value.
     * @since 3.0.0
     * @throws Exception
     */
    public function processEvent(Event $event): bool
    {
        /* @var StripeSubscription $stripeSubscription */
        $stripeSubscription = $event->data->object;

        $subscription = give()->subscriptions->queryByGatewaySubscriptionId($stripeSubscription->id)->get();

        // only use this for next gen for now
        if (!$subscription || !$this->shouldProcessSubscription($subscription)) {
            return false;
        }

        if ($subscription->status->isCancelled() || $subscription->status->isCompleted()) {
            return true;
        }

        /*
         * Give cancels the Stripe subscription itself once the last installment is paid, so a
         * subscription with every installment paid is completed. Any other subscription was ended
         * in Stripe, from the dashboard or after its payment retries failed. A pending subscription
         * has no successful payment yet, so its unpaid first donation does not count as one.
         */
        if (!$subscription->status->isPending() && $subscription->shouldEndSubscription()) {
            (new UpdateSubscriptionStatus())($subscription, SubscriptionStatus::COMPLETED());
        } else {
            (new UpdateSubscriptionStatus())(
                $subscription,
                SubscriptionStatus::CANCELLED(),
                __('Stripe cancelled the subscription.', 'give')
            );
        }

        return true;
    }
}
