<?php

namespace Give\Framework\PaymentGateways\Webhooks\EventHandlers\Actions;

use Exception;
use Give\Framework\PaymentGateways\Log\PaymentGatewayLog;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\Models\SubscriptionNote;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;

/**
 * @since 3.6.0
 */
class UpdateSubscriptionStatus
{
    /**
     * @since 4.21.1 Name the subscription's gateway in the note, so a deleted first donation does not stop it.
     * @since 4.19.1 Number the placeholders and add translators comments.
     * @since 4.16.0 Add note to subscription
     * @since 3.6.0
     *
     * @throws Exception
     */
    public function __invoke(
        Subscription $subscription,
        SubscriptionStatus $status,
        string $message = ''
    ) {
        $subscription->status = $status;
        $subscription->save();

        if (empty($message)) {
            $message = $this->getMessageFromStatus($status);
        }

        SubscriptionNote::create([
            'subscriptionId' => $subscription->id,
            'content' => $message . ' ' . sprintf(
                    /* translators: 1: Payment gateway name, 2: Subscription ID from the gateway */
                    __('%1$s subscription ID: %2$s', 'give'),
                    $subscription->gateway()->getName(),
                    $subscription->gatewaySubscriptionId
                ),
        ]);

        PaymentGatewayLog::info(
            $message . ' ' . sprintf('Subscription ID: %s.', $subscription->id),
            [
                'Payment Gateway' => $subscription->gatewayId,
                'Gateway Subscription Id' => $subscription->gatewaySubscriptionId,
                'Subscription ID' => $subscription->id,
            ]
        );
    }


    /**
     * @since 4.5.0 Add support for PAUSED and PENDING statuses
     * @since 3.6.0
     */
    protected function getMessageFromStatus(SubscriptionStatus $status): string
    {
        $message = '';

        switch (true):
            case ($status->isCompleted()):
                $message = __('Subscription Completed.', 'give');
                break;
            case ($status->isExpired()):
                $message = __('Subscription Expired.', 'give');
                break;
            case ($status->isActive()):
                $message = __('Subscription Active.', 'give');
                break;
            case ($status->isCancelled()):
                $message = __('Subscription Cancelled.', 'give');
                break;
            case ($status->isFailing()):
                $message = __('Subscription Failing.', 'give');
                break;
            case ($status->isPaused()):
                $message = __('Subscription Paused.', 'give');
                break;
            case ($status->isPending()):
                $message = __('Subscription Pending.', 'give');
                break;
            case ($status->isSuspended()):
                $message = __('Subscription Suspended.', 'give');
                break;
        endswitch;

        return $message;
    }
}
