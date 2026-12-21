<?php

namespace Give\Tests\Unit\PaymentGateways\Gateways\Stripe;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\PaymentGateways\Gateways\Stripe\CreditCardGateway;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners\PaymentIntentSucceeded as PaymentElementSucceeded;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\CheckoutSessionCompleted;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\PaymentIntentSucceeded;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\Framework\PaymentGateways\Returns\HasDonationLocks;
use Stripe\Event;

/**
 * A success waits for a failure being written for the same donation, so it is never overwritten.
 *
 * @since TBD
 */
class TestStripeSuccessWebhooks extends TestCase
{
    use HasDonationLocks;
    use HasMockStripeAccounts;
    use RefreshDatabase;

    private const INTENT_ID = 'pi_paid';

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->addMockStripeAccounts();
    }

    /**
     * @since TBD
     *
     * @dataProvider successListenerProvider
     */
    public function testShouldTakeTurnsWithOtherChangesAndStillComplete(string $listener, string $gatewayId)
    {
        $donation = Donation::factory()->create([
            'gatewayId' => $gatewayId,
            'gatewayTransactionId' => self::INTENT_ID,
            'status' => DonationStatus::PROCESSING(),
        ]);
        $this->lockDonationFromAnotherRequest($donation->id);
        $startedAt = microtime(true);

        (new $listener())->processEvent(Event::constructFrom([
            'data' => [
                'object' => ['id' => self::INTENT_ID, 'status' => 'succeeded', 'payment_intent' => self::INTENT_ID],
            ],
        ]));

        $this->assertGreaterThan(4, microtime(true) - $startedAt);
        $this->assertTrue(Donation::find($donation->id)->status->isComplete());
    }

    /**
     * @since TBD
     */
    public function successListenerProvider(): array
    {
        return [
            'Payment Element' => [PaymentElementSucceeded::class, StripePaymentElementGateway::id()],
            'card' => [PaymentIntentSucceeded::class, CreditCardGateway::id()],
            'Checkout' => [CheckoutSessionCompleted::class, CreditCardGateway::id()],
        ];
    }
}
