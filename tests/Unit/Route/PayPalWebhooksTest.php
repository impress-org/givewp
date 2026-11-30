<?php

namespace Give\Tests\Unit\Route;

use Give\Controller\PayPalWebhooks as Controller;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\Route\PayPalWebhooks;
use Give\Tests\TestCase;
use TypeError;

/**
 * PayPal sends an event again unless the response is a success.
 *
 * @since TBD
 *
 * @covers \Give\Route\PayPalWebhooks
 */
class PayPalWebhooksTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testRespondsOkWhenTheEventIsHandled(): void
    {
        $this->mock(Controller::class)->expects($this->once())->method('handle');

        $this->assertSame(200, (new PayPalWebhooks())->getResponseStatus());
    }

    /**
     * @since TBD
     */
    public function testRespondsWithAnErrorForExceptionsAndErrors(): void
    {
        foreach ([new Exception('Failed event verification'), new TypeError('Broken handler')] as $throwable) {
            $this->mock(Controller::class)->method('handle')->willThrowException($throwable);

            $this->assertSame(500, (new PayPalWebhooks())->getResponseStatus());
        }
    }
}
