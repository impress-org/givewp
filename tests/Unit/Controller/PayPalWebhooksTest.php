<?php

namespace Give\Tests\Unit\Controller;

use Give\Controller\PayPalWebhooks;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookRegister;
use Give\Tests\TestCase;

/**
 * @since TBD
 *
 * @covers \Give\Controller\PayPalWebhooks
 */
class PayPalWebhooksTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testFailsEventsThatWereKeptWhileDisconnected(): void
    {
        $this->expectException(Exception::class);

        $this->disconnectedController(true)->handle();
    }

    /**
     * @since TBD
     */
    public function testIgnoresEventsWhenNothingWasKept(): void
    {
        $this->assertNull($this->disconnectedController(false)->handle());
    }

    /**
     * @since TBD
     */
    private function disconnectedController(bool $hasKeptWebhooks): PayPalWebhooks
    {
        $merchants = $this->createMock(MerchantDetails::class);
        $merchants->method('accountIsConnected')->willReturn(false);

        $webhooks = $this->createMock(Webhooks::class);
        $webhooks->method('hasKeptWebhooks')->willReturn($hasKeptWebhooks);

        return new PayPalWebhooks($merchants, give(WebhookRegister::class), $webhooks);
    }
}
