<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce\Webhooks;

use Give\Framework\Exceptions\Primitives\Exception;
use Give\PaymentGateways\PayPalCommerce\Models\MerchantDetail;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Webhooks\Listeners\PayPalCommerce\PaymentCaptureRefunded;
use Give\Repositories\PaymentsRepository;
use Give\Tests\TestCase;
use WP_Error;

/**
 * The refund event names the URL to read the capture from, and the request carries the merchant's
 * access token.
 *
 * @since TBD
 *
 * @covers \Give\PaymentGateways\PayPalCommerce\Webhooks\Listeners\PayPalCommerce\PaymentCaptureRefunded
 */
class PaymentCaptureRefundedTest extends TestCase
{
    private const CAPTURE_URL = 'https://api.sandbox.paypal.com/v2/payments/captures/CAPTURE1';

    /**
     * @var string[]
     */
    private $requested = [];

    /**
     * @var array Arguments of the last request.
     */
    private $requestArgs = [];

    /**
     * @since TBD
     */
    public function testTheTokenIsOnlySentToPayPal(): void
    {
        $this->answerWith(200, '{"id":"CAPTURE1"}');
        $payments = $this->createMock(PaymentsRepository::class);
        $payments->expects($this->never())->method('getDonationByPayment');

        foreach (['https://example.org/c', 'http://api.paypal.com/c', 'https://api.paypal.com.example.org/c'] as $url) {
            $this->listener($payments)->processEvent($this->event($url));
        }

        $this->assertSame([], $this->requested);
    }

    /**
     * @since TBD
     */
    public function testFindsTheDonationOfThePayPalCapture(): void
    {
        $this->answerWith(200, '{"id":"CAPTURE1"}');
        $payments = $this->createMock(PaymentsRepository::class);
        $payments->expects($this->once())->method('getDonationByPayment')->with('CAPTURE1')->willReturn(null);

        $this->listener($payments)->processEvent($this->event(self::CAPTURE_URL));

        $this->assertSame([self::CAPTURE_URL], $this->requested);
        $this->assertSame('Bearer test-token', $this->requestArgs['headers']['Authorization']);
        $this->assertSame(0, $this->requestArgs['redirection']);
    }

    /**
     * A capture of an earlier PayPal account is not readable with the connected one.
     *
     * @since TBD
     *
     * @testWith [403]
     *           [404]
     */
    public function testACaptureThisAccountCannotReadIsIgnored(int $status): void
    {
        $this->answerWith($status, '{"name":"NOT_AUTHORIZED"}');
        $payments = $this->createMock(PaymentsRepository::class);
        $payments->expects($this->never())->method('getDonationByPayment');

        $this->listener($payments)->processEvent($this->event(self::CAPTURE_URL));
    }

    /**
     * @since TBD
     *
     * @dataProvider failedReads
     */
    public function testAFailedReadFailsTheEventSoPayPalRetries($code, string $body): void
    {
        $this->answerWith($code, $body);
        $payments = $this->createMock(PaymentsRepository::class);
        $payments->expects($this->never())->method('getDonationByPayment');
        $this->expectException(Exception::class);

        $this->listener($payments)->processEvent($this->event(self::CAPTURE_URL));
    }

    /**
     * @since TBD
     */
    public function failedReads(): array
    {
        return [
            'bad token' => [401, '{"name":"AUTHENTICATION_FAILURE"}'],
            'server error' => [503, ''],
            'no id' => [200, '{}'],
            'connection error' => [null, ''],
        ];
    }

    /**
     * @since TBD
     */
    private function answerWith($code, string $body): void
    {
        add_filter('pre_http_request', function ($pre, $args, $url) use ($code, $body) {
            $this->requested[] = $url;
            $this->requestArgs = $args;

            return null === $code
                ? new WP_Error('http_request_failed', 'timed out')
                : ['response' => ['code' => $code], 'body' => $body, 'headers' => []];
        }, 10, 3);
    }

    /**
     * @since TBD
     */
    private function listener(PaymentsRepository $payments): PaymentCaptureRefunded
    {
        $merchants = $this->createMock(MerchantDetails::class);
        $merchant = new MerchantDetail();
        $merchant->accessToken = 'test-token';
        $merchants->method('getDetails')->willReturn($merchant);

        return new PaymentCaptureRefunded($payments, $merchants);
    }

    /**
     * @since TBD
     */
    private function event(string $url): object
    {
        return (object)['resource' => (object)['links' => [(object)['rel' => 'up', 'href' => $url, 'method' => 'GET']]]];
    }
}
