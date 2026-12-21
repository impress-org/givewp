<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce\Repositories;

use Give\PaymentGateways\PayPalCommerce\DataTransferObjects\PayPalWebhookHeaders;
use Give\PaymentGateways\PayPalCommerce\Models\WebhookConfig;
use Give\PaymentGateways\PayPalCommerce\PayPalClient;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookRegister;
use Give\Route\PayPalWebhooks as WebhooksRoute;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use PayPalCheckoutSdk\Core\PayPalHttpClient;
use PayPalHttp\HttpException;

/**
 * @since TBD
 *
 * @covers \Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks
 */
class WebhooksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testHasKeptWebhooksWithAStoredOrAnEarlierWebhook(): void
    {
        $repository = $this->repository();
        $this->assertFalse($repository->hasKeptWebhooks());

        $repository->previous()->add('WH-OLD', 'merchant@example.org');
        $this->assertTrue($repository->hasKeptWebhooks());

        $repository->previous()->remove('WH-OLD');
        $repository->saveWebhookConfig(new WebhookConfig('WH-NOW', 'https://example.org', []));
        $this->assertTrue($repository->hasKeptWebhooks());
    }

    /**
     * @since TBD
     */
    public function testHasKeptWebhooksWithAnIdTheSiteSupplies(): void
    {
        add_filter('give_paypal_commerce_previous_webhook_ids', static function ($ids) {
            return array_merge($ids, ['WH-LOST']);
        });

        $this->assertTrue($this->repository()->hasKeptWebhooks());
    }

    /**
     * @since TBD
     */
    public function testStopAcceptingTheStoredWebhookWhileDisconnectedDeletesItsConfig(): void
    {
        $repository = $this->repository();
        $repository->saveWebhookConfig(new WebhookConfig('WH-1', 'https://example.org', []));
        $repository->previous()->add('WH-1', 'merchant@example.org');

        $repository->stopAccepting('WH-1', false);

        $this->assertNull($repository->getWebhookConfig());
        $this->assertSame([], $repository->previous()->ids());
    }

    /**
     * @since TBD
     */
    public function testStopAcceptingKeepsTheConfigOfTheConnectedAccount(): void
    {
        $repository = $this->repository();
        $repository->saveWebhookConfig(new WebhookConfig('WH-1', 'https://example.org', []));
        $repository->previous()->add('WH-1', 'merchant@example.org');

        $repository->stopAccepting('WH-1', true);

        $this->assertSame('WH-1', $repository->getWebhookConfig()->id);
    }

    /**
     * A site that disconnected before this list existed still has the kept webhook stored when it
     * reconnects.
     *
     * @since TBD
     */
    public function testReplacingTheStoredWebhookKeepsTheEarlierOne(): void
    {
        $repository = $this->repository();
        $repository->saveWebhookConfig(new WebhookConfig('WH-1', 'https://example.org', []));
        $repository->saveWebhookConfig(new WebhookConfig('WH-1', 'https://example.org', []));
        $this->assertSame([], $repository->previous()->ids());

        $repository->saveWebhookConfig(new WebhookConfig('WH-2', 'https://example.org', []));

        $this->assertSame(['WH-1'], $repository->previous()->ids());
        $this->assertSame('', $repository->previous()->all()[0]->accountEmail);
    }

    /**
     * @since TBD
     */
    public function testReplacingAnAlreadyKeptWebhookKeepsItsEmail(): void
    {
        $repository = $this->repository();
        $repository->saveWebhookConfig(new WebhookConfig('WH-1', 'https://example.org', []));
        $repository->previous()->add('WH-1', 'merchant@example.org');

        $repository->saveWebhookConfig(new WebhookConfig('WH-2', 'https://example.org', []));

        $this->assertSame('merchant@example.org', $repository->previous()->all()[0]->accountEmail);
    }

    /**
     * @since TBD
     *
     * @testWith [403]
     *           [422]
     */
    public function testAnyOtherRefusalOfAnIdMovesOn(int $status): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-NOW' => new HttpException('no', $status, []), 'WH-OLD' => 'SUCCESS'], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');

        $this->assertTrue($repository->verifyEventSignature($this->event(), $this->headers()));
    }

    /**
     * @since TBD
     *
     * @testWith [401]
     *           [429]
     */
    public function testBadCredentialsOrRateLimitStopAtOnce(int $status): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-NOW' => new HttpException('no', $status, [])], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');
        $this->expectException(HttpException::class);

        $repository->verifyEventSignature($this->event(), $this->headers());
    }

    /**
     * @since TBD
     */
    public function testCurrentWebhookNeedsOneCall(): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-NOW' => 'SUCCESS'], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');

        $this->assertTrue($repository->verifyEventSignature($this->event(), $this->headers()));
        $this->assertSame(['WH-NOW'], $asked);
    }

    /**
     * @since TBD
     */
    public function testEventOfARememberedWebhookIsVerifiedAndDatesIt(): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-OLD' => 'SUCCESS'], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');

        $this->assertTrue($repository->verifyEventSignature($this->event(), $this->headers()));
        $this->assertSame(['WH-NOW', 'WH-OLD'], $asked);
        $this->assertGreaterThan(0, $repository->previous()->all()[0]->lastEventAt);
    }

    /**
     * @since TBD
     */
    public function testUnknownEventIsRejected(): void
    {
        $asked = [];
        $repository = $this->verifier([], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');

        $this->assertFalse($repository->verifyEventSignature($this->event(), $this->headers()));
        $this->assertSame(['WH-NOW', 'WH-OLD'], $asked);
    }

    /**
     * @since TBD
     */
    public function testARejectedIdDoesNotStopTheOthers(): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-NOW' => new HttpException('gone', 404, []), 'WH-OLD' => 'SUCCESS'], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');

        $this->assertTrue($repository->verifyEventSignature($this->event(), $this->headers()));
    }

    /**
     * @since TBD
     */
    public function testAServerErrorStopsAtOnce(): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-NOW' => new HttpException('down', 503, [])], $asked);
        $repository->previous()->add('WH-OLD', 'merchant@example.org');

        try {
            $repository->verifyEventSignature($this->event(), $this->headers());
            $this->fail('A PayPal outage must not look like a bad signature.');
        } catch (HttpException $exception) {
            $this->assertSame(['WH-NOW'], $asked);
        }
    }

    /**
     * @since TBD
     */
    public function testForeignCertUrlIsRejectedWithoutCallingPayPal(): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-NOW' => 'SUCCESS'], $asked);

        foreach (['https://paypal.com.example.org/c', 'http://api.paypal.com/c', 'https://evilpaypal.com/c', ''] as $url) {
            $this->assertFalse($repository->verifyEventSignature($this->event(), $this->headers($url)), $url);
        }
        $this->assertSame([], $asked);
    }

    /**
     * @since TBD
     */
    public function testASiteCanSupplyAnEarlierId(): void
    {
        $asked = [];
        $repository = $this->verifier(['WH-LOST' => 'SUCCESS'], $asked);

        add_filter('give_paypal_commerce_previous_webhook_ids', static function ($ids, $mode) {
            return 'sandbox' === $mode ? array_merge($ids, ['WH-LOST', 'WH-LOST', '', null]) : $ids;
        }, 10, 2);

        $this->assertTrue($repository->verifyEventSignature($this->event(), $this->headers()));
        $this->assertSame(['WH-NOW', 'WH-LOST'], $asked);
    }

    /**
     * @since TBD
     */
    private function verifier(array $answers, array &$asked): Webhooks
    {
        $httpClient = $this->createMock(PayPalHttpClient::class);
        $httpClient->method('execute')->willReturnCallback(static function ($request) use ($answers, &$asked) {
            $id = json_decode($request->body, true)['webhook_id'];
            $asked[] = $id;
            $answer = $answers[$id] ?? 'FAILURE';

            if ($answer instanceof \Exception) {
                throw $answer;
            }

            return (object)['statusCode' => 200, 'result' => (object)['verification_status' => $answer]];
        });

        $payPalClient = $this->createMock(PayPalClient::class);
        $payPalClient->method('getHttpClient')->willReturn($httpClient);

        $repository = $this->repository($payPalClient);
        $repository->saveWebhookConfig(new WebhookConfig('WH-NOW', 'https://example.org', []));

        return $repository;
    }

    /**
     * @since TBD
     */
    private function event(): object
    {
        return (object)['id' => 'EVT', 'event_type' => 'BILLING.SUBSCRIPTION.CANCELLED'];
    }

    /**
     * @since TBD
     */
    private function headers(string $certUrl = 'https://api.sandbox.paypal.com/v1/notifications/certs/CERT'): PayPalWebhookHeaders
    {
        $headers = new PayPalWebhookHeaders();
        $headers->transmissionId = 'id';
        $headers->transmissionTime = 'time';
        $headers->transmissionSig = 'sig';
        $headers->certUrl = $certUrl;
        $headers->authAlgo = 'SHA256withRSA';

        return $headers;
    }

    /**
     * @since TBD
     */
    private function repository(?PayPalClient $payPalClient = null): Webhooks
    {
        // Not give(): the container shares one instance, so a changed mode would leak into other tests.
        $repository = new Webhooks(
            give(WebhooksRoute::class),
            $payPalClient ?: $this->createMock(PayPalClient::class),
            give(WebhookRegister::class)
        );

        return $repository->setMode('sandbox');
    }
}
