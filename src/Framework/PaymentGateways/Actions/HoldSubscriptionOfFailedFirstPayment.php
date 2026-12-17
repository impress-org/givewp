<?php

namespace Give\Framework\PaymentGateways\Actions;

use Exception;
use Give\Donations\Models\Donation;
use Give\Framework\PaymentGateways\Webhooks\EventHandlers\Actions\UpdateSubscriptionStatus;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;

/**
 * @since TBD
 */
class HoldSubscriptionOfFailedFirstPayment
{
    /**
     * A subscription set to active before its first payment was confirmed goes back to pending.
     *
     * @since TBD
     *
     * @throws Exception
     */
    public function __invoke(Donation $donation): void
    {
        if (!$donation->type->isSubscription() || !$donation->status->isFailed()) {
            return;
        }

        $subscription = $donation->subscription;

        if (!$subscription || !$subscription->status->isActive()) {
            return;
        }

        (new UpdateSubscriptionStatus())(
            $subscription,
            SubscriptionStatus::PENDING(),
            __('The subscription was moved to pending because its first payment failed.', 'give')
        );
    }
}
