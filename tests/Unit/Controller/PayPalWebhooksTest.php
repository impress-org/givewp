<?php

namespace Give\Tests\Unit\Controller;

use Give\Controller\PayPalWebhooks;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\Framework\Exceptions\Primitives\HttpHeaderException;
use Give\Log\LogModel;
use Give\Log\LogRepository;
use Give\Log\ValueObjects\LogType;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\PaymentGateways\PayPalCommerce\Webhooks\Listeners\EventListener;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookRegister;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Throwable;
use TypeError;

/**
 * @since TBD
 *
 * @covers \Give\Controller\PayPalWebhooks
 * @covers \Give\PaymentGateways\PayPalCommerce\DataTransferObjects\PayPalWebhookHeaders
 */
class PayPalWebhooksTest extends TestCase
{
    use RefreshDatabase;

    private const HEADERS = [
        'Paypal-Transmission-Id' => 'transmission-1',
        'Paypal-Transmission-Time' => '2026-01-01T00:00:00Z',
        'Paypal-Transmission-Sig' => 'signature',
        'Paypal-Cert-Url' => 'https://api.paypal.com/cert',
        'Paypal-Auth-Algo' => 'SHA256withRSA',
    ];

    /**
     * @since TBD
     */
    public function testFailsAndLogsEventsThatWereKeptWhileDisconnected(): void
    {
        $controller = $this->controller(
            json_encode(['id' => 'WH-1', 'event_type' => 'BILLING.SUBSCRIPTION.CANCELLED', 'resource' => ['id' => 'I-1']]),
            ['PAYPAL_TRANSMISSION_ID' => 'transmission-2'],
            ['connected' => false, 'keptWebhooks' => true]
        );

        $this->assertThrows(Exception::class, $controller);

        $context = $this->onlyErrorLog()->getContext();
        $this->assertSame('BILLING.SUBSCRIPTION.CANCELLED', $context['event type']);
        $this->assertSame('WH-1', $context['event id']);
        $this->assertSame('I-1', $context['subscription id']);
        $this->assertSame('transmission-2', $context['transmission id']);
    }

    /**
     * @since TBD
     */
    public function testIgnoresEventsWhenNothingWasKept(): void
    {
        $this->controller('{}', [], ['connected' => false])->handle();

        $this->assertSame([], $this->errorLogs());
    }

    /**
     * @since TBD
     */
    public function testLogsAFailedVerificationOnceWithoutDonorDetails(): void
    {
        $body = json_encode([
            'id' => 'WH-2',
            'event_type' => 'PAYMENT.SALE.COMPLETED',
            'resource' => [
                'id' => '8AB12345CD',
                'billing_agreement_id' => 'I-2',
                'payer' => ['email_address' => 'donor@example.com'],
            ],
        ]);

        $this->assertThrows(Exception::class, $this->controller($body, self::HEADERS));

        $log = $this->onlyErrorLog();
        $context = $log->getContext();
        $this->assertSame('PayPal webhook event was not processed', $log->getMessage());
        $this->assertSame('Failed event verification', $context['reason']);
        $this->assertSame('8AB12345CD', $context['resource id']);
        $this->assertSame('I-2', $context['subscription id']);
        $this->assertSame('transmission-1', $context['transmission id']);
        $this->assertStringNotContainsString('donor@example.com', json_encode($context));
    }

    /**
     * An Error is not an Exception, and must be logged like one.
     *
     * @since TBD
     */
    public function testLogsErrorsOfAnEventHandler(): void
    {
        $handler = $this->createMock(EventListener::class);
        $handler->method('processEvent')->willThrowException(new TypeError('Broken handler'));

        $controller = $this->controller(
            json_encode(['event_type' => 'PAYMENT.CAPTURE.REFUNDED']),
            self::HEADERS,
            ['verified' => true, 'handler' => $handler]
        );

        $this->assertThrows(TypeError::class, $controller);
        $this->assertSame('Broken handler', $this->onlyErrorLog()->getContext()['reason']);
    }

    /**
     * @since TBD
     */
    public function testLeavesMissingHeadersToTheirOwnLogEntry(): void
    {
        $controller = $this->controller(json_encode(['event_type' => 'PAYMENT.CAPTURE.REFUNDED']), []);

        $this->assertThrows(HttpHeaderException::class, $controller);
        $this->assertSame('Missing PayPal webhook header', $this->onlyErrorLog()->getMessage());
    }

    /**
     * Anyone can post to the listener.
     *
     * @since TBD
     */
    public function testIgnoresRequestsThatAreNotEvents(): void
    {
        $this->controller('not json', self::HEADERS)->handle();

        $this->assertSame([], $this->errorLogs());
    }

    /**
     * @since TBD
     */
    private function controller(string $body, array $headers, array $options = []): PayPalWebhooks
    {
        $merchants = $this->createMock(MerchantDetails::class);
        $merchants->method('accountIsConnected')->willReturn($options['connected'] ?? true);

        $webhooks = $this->createMock(Webhooks::class);
        $webhooks->method('hasKeptWebhooks')->willReturn($options['keptWebhooks'] ?? false);
        $webhooks->method('verifyEventSignature')->willReturn($options['verified'] ?? false);

        $register = $this->createMock(WebhookRegister::class);
        $register->method('hasEventRegistered')->willReturn(true);

        if (isset($options['handler'])) {
            $register->method('getEventHandler')->willReturn($options['handler']);
        }

        $controller = $this->getMockBuilder(PayPalWebhooks::class)
            ->setConstructorArgs([$merchants, $register, $webhooks])
            ->onlyMethods(['getRequestBody', 'getRequestHeaders'])
            ->getMock();
        $controller->method('getRequestBody')->willReturn($body);
        $controller->method('getRequestHeaders')->willReturn($headers);

        return $controller;
    }

    /**
     * @since TBD
     */
    private function assertThrows(string $class, PayPalWebhooks $controller): void
    {
        try {
            $controller->handle();
        } catch (Throwable $throwable) {
            $this->assertInstanceOf($class, $throwable);

            return;
        }

        $this->fail("Expected $class to be thrown");
    }

    /**
     * @since TBD
     */
    private function onlyErrorLog(): LogModel
    {
        $logs = $this->errorLogs();
        $this->assertCount(1, $logs);

        return $logs[0];
    }

    /**
     * @since TBD
     *
     * @return LogModel[]
     */
    private function errorLogs(): array
    {
        return give(LogRepository::class)->getLogsByType(LogType::ERROR);
    }
}
