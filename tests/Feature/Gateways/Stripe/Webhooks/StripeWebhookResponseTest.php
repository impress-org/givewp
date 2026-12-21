<?php

namespace Give\Tests\Feature\Gateways\Stripe\Webhooks;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Exceptions\DonationBusy;
use Give\PaymentGateways\Gateways\Stripe\CreditCardGateway;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners\PaymentIntentPaymentFailed;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Webhooks\Listeners\PaymentIntentSucceeded;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\StripeWebhookHandler;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\Framework\PaymentGateways\Returns\HasDonationLocks;
use Give\Tests\Unit\PaymentGateways\Stripe\Webhooks\Support\UsesFakeStripeApi;
use Stripe\Event;
use Stripe\Exception\ApiConnectionException;
use Stripe\Stripe;

/**
 * @since 4.21.0
 */
final class StripeWebhookResponseTest extends TestCase
{
    use HasDonationLocks;
    use HasMockStripeAccounts;
    use RefreshDatabase;
    use UsesFakeStripeApi;

    private const EVENT_ID = 'evt_webhook_fetch';
    private const INTENT_ID = 'pi_webhook_fetch';

    /**
     * @since 4.21.0
     *
     * @dataProvider fetchFailureProvider
     */
    public function testFetchFailureLeavesDonationAndSubscriptionUnchanged(
        ?int $upstreamStatus,
        array $body,
        int $expectedStatus
    ): void {
        $this->addMockStripeAccounts();
        $subscription = Subscription::factory()->createWithDonation(
            [
                'gatewayId' => StripePaymentElementGateway::id(),
                'gatewaySubscriptionId' => 'sub_webhook_fetch',
                'status' => SubscriptionStatus::PENDING(),
            ],
            [
                'gatewayTransactionId' => self::INTENT_ID,
                'status' => DonationStatus::PROCESSING(),
            ]
        );
        $donation = $subscription->initialDonation();
        $initialState = $this->getPaymentState($donation->id, $subscription->id);
        $listenerCalls = did_action('give_stripe_processing_payment_intent_succeeded');
        $dispatchCalls = did_action('give_stripe_event_payment_intent.succeeded');

        if ($upstreamStatus === null) {
            $this->stripe->queueException(new ApiConnectionException('Operation timed out'));
        } else {
            $this->stripe->queue($upstreamStatus, $body);
        }

        $this->assertSame($expectedStatus, $this->responseStatus(Event::constructFrom($this->eventBody())));
        $this->assertSame($initialState, $this->getPaymentState($donation->id, $subscription->id));
        $this->assertSame($listenerCalls, did_action('give_stripe_processing_payment_intent_succeeded'));
        $this->assertSame($dispatchCalls, did_action('give_stripe_event_payment_intent.succeeded'));
        $this->assertSame(['get'], array_column($this->stripe->requests, 'method'));
        $this->assertSame(
            '/v1/events/' . self::EVENT_ID,
            parse_url($this->stripe->requests[0]['absUrl'], PHP_URL_PATH)
        );
    }

    /**
     * @since 4.21.0.1 Add an invalid secret key, which is not retried.
     * @since 4.21.0
     */
    public static function fetchFailureProvider(): array
    {
        return [
            'connection timeout' => [null, [], 503],
            'rate limit' => [429, ['error' => ['type' => 'rate_limit_error', 'message' => 'Rate limited']], 503],
            'Stripe server error' => [500, ['error' => ['type' => 'api_error', 'message' => 'Unavailable']], 503],
            'gateway error without Stripe error object' => [502, ['message' => 'Bad gateway'], 503],
            'invalid secret key' => [
                401,
                ['error' => ['type' => 'invalid_request_error', 'message' => 'Invalid API Key provided']],
                200,
            ],
            'event absent from account' => [
                404,
                ['error' => [
                    'type' => 'invalid_request_error',
                    'code' => 'resource_missing',
                    'message' => 'No such event',
                ]],
                200,
            ],
        ];
    }

    /**
     * @since 4.21.0.1
     */
    public function testUnreadableSecretKeyAsksStripeToRetryWithoutFetching(): void
    {
        $this->addMockStripeAccounts();
        $donation = Donation::factory()->create([
            'gatewayId' => StripePaymentElementGateway::id(),
            'gatewayTransactionId' => self::INTENT_ID,
            'status' => DonationStatus::PROCESSING(),
        ]);
        $noteCount = $donation->notes()->count();
        $changeSalt = static function () {
            return 'a-different-salt';
        };
        add_filter('salt', $changeSalt);

        try {
            $this->assertSame(503, $this->responseStatus(Event::constructFrom($this->eventBody())));
        } finally {
            remove_filter('salt', $changeSalt);
        }

        $this->assertSame([], $this->stripe->requests);
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
        $this->assertSame($noteCount, $donation->notes()->count());
    }

    /**
     * @since 4.21.0
     */
    public function testIgnoredEventsAreAcknowledgedWithoutFetchingFromStripe(): void
    {
        $this->assertSame(200, $this->responseStatus(Event::constructFrom($this->eventBody())));
        $this->assertSame(200, $this->responseStatus(Event::constructFrom($this->eventBody('customer.created'))));
        $this->assertSame([], $this->stripe->requests);
    }

    /**
     * @since 4.21.0
     */
    public function testRedeliveredPaymentIntentCompletesTheDonationOnce(): void
    {
        $this->addMockStripeAccounts();
        $donation = Donation::factory()->create([
            'gatewayId' => StripePaymentElementGateway::id(),
            'gatewayTransactionId' => self::INTENT_ID,
            'status' => DonationStatus::PROCESSING(),
        ]);
        $noteCount = $donation->notes()->count();
        $body = $this->eventBody();
        $event = Event::constructFrom($body);

        $this->stripe->queueException(new ApiConnectionException('Operation timed out'));
        $this->assertSame(503, $this->responseStatus($event));
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
        $this->assertSame($noteCount, $donation->notes()->count());

        // Use the real Payment Element processor without terminating the PHPUnit process.
        $hook = 'give_stripe_processing_payment_intent_succeeded';
        $disableExit = "give_disable_hook-{$hook}:" . PaymentIntentSucceeded::class . '@__invoke';
        $processEvent = [give(PaymentIntentSucceeded::class), 'processEvent'];
        add_filter($disableExit, '__return_true');
        add_action($hook, $processEvent);

        try {
            $this->stripe->queue(200, $body);
            $this->assertSame(200, $this->responseStatus($event));
            $this->assertTrue(Donation::find($donation->id)->status->isComplete());
            $this->assertSame(
                1,
                $donation->notes()->where('comment_content', 'Payment succeeded in Stripe.')->count()
            );
            $completedNoteCount = $donation->notes()->count();

            $this->stripe->queue(200, $body);
            $this->assertSame(200, $this->responseStatus($event));
            $this->assertTrue(Donation::find($donation->id)->status->isComplete());
            $this->assertSame($completedNoteCount, $donation->notes()->count());
        } finally {
            remove_action($hook, $processEvent);
            remove_filter($disableExit, '__return_true');
        }
    }

    /**
     * The request holding the donation may stop before it saves, so Stripe has to send the event again.
     *
     * @since TBD
     */
    public function testBusyDonationAsksStripeToRetryAFailedPayment(): void
    {
        $this->addMockStripeAccounts();
        $donation = Donation::factory()->create([
            'gatewayId' => CreditCardGateway::id(),
            'gatewayTransactionId' => self::INTENT_ID,
            'status' => DonationStatus::PROCESSING(),
        ]);
        $body = $this->eventBody('payment_intent.payment_failed');
        $event = Event::constructFrom($body);
        $this->lockDonationFromAnotherRequest($donation->id);

        $this->stripe->queue(200, $body);
        $this->assertSame(503, $this->responseStatus($event));
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());

        $this->closeOtherRequests();

        $this->stripe->queue(200, $body);
        $this->assertSame(200, $this->responseStatus($event));
        $this->assertTrue(Donation::find($donation->id)->status->isFailed());
    }

    /**
     * @since TBD
     */
    public function testBusyDonationLetsThePaymentElementListenerAskStripeToRetry(): void
    {
        $this->addMockStripeAccounts();
        $donation = Donation::factory()->create([
            'gatewayId' => StripePaymentElementGateway::id(),
            'gatewayTransactionId' => self::INTENT_ID,
            'status' => DonationStatus::PROCESSING(),
        ]);
        $this->lockDonationFromAnotherRequest($donation->id);
        $this->expectException(DonationBusy::class);

        (new PaymentIntentPaymentFailed())(Event::constructFrom($this->eventBody('payment_intent.payment_failed')));
    }

    /**
     * @since 4.21.0
     */
    private function getPaymentState(int $donationId, int $subscriptionId): array
    {
        $donation = Donation::find($donationId);
        $subscription = Subscription::find($subscriptionId);

        return [
            $donation->status->getValue(),
            $donation->gatewayTransactionId,
            $subscription->status->getValue(),
            $subscription->gatewaySubscriptionId,
            $donation->notes()->count(),
            $subscription->notes()->count(),
        ];
    }

    /**
     * @since 4.21.0
     */
    private function eventBody(string $type = 'payment_intent.succeeded'): array
    {
        return [
            'object' => 'event',
            'id' => self::EVENT_ID,
            'type' => $type,
            'data' => ['object' => [
                'object' => 'payment_intent',
                'id' => self::INTENT_ID,
                'status' => 'succeeded',
            ]],
        ];
    }

    /**
     * @since 4.21.0
     */
    private function responseStatus(Event $event): int
    {
        $apiKey = Stripe::getApiKey();
        $apiVersion = Stripe::getApiVersion();
        $status = null;
        $recordStatus = static function (string $header, int $code) use (&$status): string {
            $status = $code;

            return $header;
        };
        add_filter('status_header', $recordStatus, 10, 2);

        try {
            $handler = give(StripeWebhookHandler::class);
            $handler->respondToEvent($event, [$handler, 'process']);
        } finally {
            remove_filter('status_header', $recordStatus);
            Stripe::setApiKey($apiKey);
            Stripe::setApiVersion($apiVersion);
        }

        $this->assertNotNull($status, 'The webhook did not send an HTTP status.');

        return $status;
    }
}
