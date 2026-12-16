<?php

namespace Give\Tests\Feature\Gateways\Stripe\StripePaymentElement\Webhooks\Listeners;

use Exception;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners\CustomerSubscriptionDeleted;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\ValueObjects\SubscriptionPeriod;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Stripe\Event;

class CustomerSubscriptionDeletedTest extends TestCase
{
    use RefreshDatabase, HasMockStripeAccounts;

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    public function testShouldCancelSubscriptionEndedInStripe()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::ACTIVE(), 0);

        $this->processDeletedEvent($subscription);

        $this->assertTrue(Subscription::find($subscription->id)->status->isCancelled());
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    public function testShouldCancelFailingSubscriptionStripeEndedAfterRetries()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::FAILING(), 12);

        $this->processDeletedEvent($subscription);

        $this->assertTrue(Subscription::find($subscription->id)->status->isCancelled());
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    public function testShouldKeepSubscriptionWithFinishedInstallmentsCompleted()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::COMPLETED(), 1);

        $this->processDeletedEvent($subscription);

        $this->assertTrue(Subscription::find($subscription->id)->status->isCompleted());
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    public function testShouldCompleteActiveSubscriptionWithEveryInstallmentPaid()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::ACTIVE(), 1);

        $this->processDeletedEvent($subscription);

        $this->assertTrue(Subscription::find($subscription->id)->status->isCompleted());
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    public function testShouldCancelPendingSubscriptionWhoseOnlyPaymentFailed()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::PENDING(), 1);

        $this->processDeletedEvent($subscription);

        $this->assertTrue(Subscription::find($subscription->id)->status->isCancelled());
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    public function testShouldKeepCancelledSubscriptionCancelled()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::CANCELLED(), 1);

        $this->processDeletedEvent($subscription);

        $this->assertTrue(Subscription::find($subscription->id)->status->isCancelled());
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    private function createSubscription(SubscriptionStatus $status, int $installments): Subscription
    {
        $this->addMockStripeAccounts();

        $subscription = Subscription::factory()->createWithDonation([
            'status' => $status,
            'installments' => $installments,
            'frequency' => 1,
            'period' => SubscriptionPeriod::MONTH(),
            'gatewaySubscriptionId' => 'stripe-subscription-id',
            'gatewayId' => StripePaymentElementGateway::id(),
        ]);

        $donation = $subscription->initialDonation();
        $donation->gatewayTransactionId = 'stripe-payment-intent-id';
        $donation->save();

        return Subscription::find($subscription->id);
    }

    /**
     * @since 4.21.1
     *
     * @throws Exception
     */
    private function processDeletedEvent(Subscription $subscription)
    {
        $event = Event::constructFrom([
            'data' => [
                'object' => \Stripe\Subscription::constructFrom([
                    'id' => $subscription->gatewaySubscriptionId,
                    'status' => 'canceled',
                ]),
            ],
        ]);

        $this->assertTrue((new CustomerSubscriptionDeleted())->processEvent($event));
    }
}
