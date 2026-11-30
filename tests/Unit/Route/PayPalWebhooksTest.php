<?php

namespace Give\Tests\Unit\Route;

use Give\Controller\PayPalWebhooks as Controller;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\Log\LogModel;
use Give\Log\LogRepository;
use Give\Log\ValueObjects\LogType;
use Give\Route\PayPalWebhooks;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @since TBD
 *
 * @covers \Give\Route\PayPalWebhooks
 */
class PayPalWebhooksTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testRespondsOkWhenTheEventIsHandled(): void
    {
        $this->mock(Controller::class)->expects($this->once())->method('handle');

        $this->assertSame(200, (new PayPalWebhooks())->handleEvent('{}', []));
        $this->assertSame([], $this->rejectedEventLogs());
    }

    /**
     * PayPal sends an event again unless the response is a success.
     *
     * @since TBD
     */
    public function testRespondsWithAnErrorAndLogsTheEventWhenItFails(): void
    {
        $this->failingController('Failed event verification');

        $body = json_encode([
            'id' => 'WH-123',
            'event_type' => 'PAYMENT.SALE.COMPLETED',
            'resource' => [
                'id' => '8AB12345CD',
                'billing_agreement_id' => 'I-SUBSCRIPTION',
                'payer' => ['email_address' => 'donor@example.com'],
            ],
        ]);

        $status = (new PayPalWebhooks())->handleEvent($body, ['Paypal-Transmission-Id' => 'transmission-1']);

        $this->assertSame(500, $status);

        $logs = $this->rejectedEventLogs();
        $this->assertCount(1, $logs);

        $context = $logs[0]->getContext();
        $this->assertSame('Failed event verification', $context['reason']);
        $this->assertSame('PAYMENT.SALE.COMPLETED', $context['event type']);
        $this->assertSame('WH-123', $context['event id']);
        $this->assertSame('8AB12345CD', $context['resource id']);
        $this->assertSame('I-SUBSCRIPTION', $context['subscription id']);
        $this->assertSame('transmission-1', $context['transmission id']);
        $this->assertStringNotContainsString('donor@example.com', json_encode($context));
    }

    /**
     * @since TBD
     */
    public function testReadsTheSubscriptionFromSubscriptionEvents(): void
    {
        $this->failingController('Failed event verification');

        (new PayPalWebhooks())->handleEvent(
            json_encode(['event_type' => 'BILLING.SUBSCRIPTION.CANCELLED', 'resource' => ['id' => 'I-CANCELLED']]),
            ['PAYPAL_TRANSMISSION_ID' => 'transmission-2']
        );

        $context = $this->rejectedEventLogs()[0]->getContext();
        $this->assertSame('I-CANCELLED', $context['subscription id']);
        $this->assertSame('transmission-2', $context['transmission id']);
    }

    /**
     * Anyone can post to the listener.
     *
     * @since TBD
     */
    public function testLogsRequestsThatAreNotEvents(): void
    {
        $this->failingController('Missing PayPal headers');

        $this->assertSame(500, (new PayPalWebhooks())->handleEvent('not json', []));
        $this->assertSame('Missing PayPal headers', $this->rejectedEventLogs()[0]->getContext()['reason']);
    }

    /**
     * @since TBD
     */
    private function failingController(string $reason): void
    {
        $this->mock(Controller::class)->method('handle')->willThrowException(new Exception($reason));
    }

    /**
     * @since TBD
     *
     * @return LogModel[]
     */
    private function rejectedEventLogs(): array
    {
        return array_values(
            array_filter(
                give(LogRepository::class)->getLogsByType(LogType::ERROR),
                static function (LogModel $log) {
                    return $log->getMessage() === 'PayPal webhook event was not processed';
                }
            )
        );
    }
}
