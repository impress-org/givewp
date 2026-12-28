<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce;

use Give\PaymentGateways\PayPalCommerce\Models\MerchantDetail;
use Give\PaymentGateways\PayPalCommerce\onBoardingRedirectHandler;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Repositories\PayPalAuth;
use Give\PaymentGateways\PayPalCommerce\Repositories\Settings;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\Tests\TestCase;
use ReflectionMethod;
use RuntimeException;

/**
 * @since TBD
 *
 * @covers \Give\PaymentGateways\PayPalCommerce\onBoardingRedirectHandler
 */
class OnBoardingRedirectHandlerTest extends TestCase
{
    /**
     * @since TBD
     */
    public function testReturnsToPayPalSettingsAfterConnecting(): void
    {
        $merchants = $this->createMock(MerchantDetails::class);
        $merchants->method('getDetails')->willReturn(new MerchantDetail());

        $auth = $this->createMock(PayPalAuth::class);
        $auth->method('getSellerOnBoardingDetailsFromPayPal')->willReturn([]);

        $handler = new onBoardingRedirectHandler(
            $this->createMock(Webhooks::class),
            $merchants,
            $this->createMock(Settings::class),
            $auth
        );

        $location = null;
        // Throwing stops the request before the handler reaches exit().
        add_filter('wp_redirect', static function ($url) use (&$location) {
            $location = $url;

            throw new RuntimeException('redirected');
        });

        $redirect = new ReflectionMethod($handler, 'redirectAccountConnected');
        $redirect->setAccessible(true);

        try {
            $redirect->invoke($handler);
        } catch (RuntimeException $exception) {
            $this->assertSame('redirected', $exception->getMessage());
        }

        $this->assertStringNotContainsString('&amp;', $location);
        parse_str(wp_parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('give-settings', $query['page']);
        $this->assertSame('paypal', $query['section']);
        $this->assertSame('1', $query['paypal-commerce-account-connected']);
        $this->assertNotFalse(wp_verify_nonce($query['_wpnonce'], 'give_paypal_account_connected'));
    }
}
