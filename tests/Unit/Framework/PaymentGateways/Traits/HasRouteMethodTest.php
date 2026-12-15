<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Traits;

use Give\Donations\Models\Donation;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\Exceptions\PaymentGatewayException;
use Give\Framework\PaymentGateways\PaymentGateway;
use Give\Framework\PaymentGateways\PaymentGatewayRegister;
use Give\Framework\PaymentGateways\Routes\GatewayRoute;
use Give\Framework\PaymentGateways\SubscriptionModule;
use Give\Subscriptions\Models\Subscription;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\InterruptsRedirects;
use WPDieException;

/**
 * @since 2.20.0
 */
class HasRouteMethodTest extends TestCase
{
    use InterruptsRedirects;

    /**
     * @since 4.21.0.2
     */
    public function tearDown(): void
    {
        $_GET = [];
        give(PaymentGatewayRegister::class)->unregisterGateway(GatewayRouteTestGateway::id());

        parent::tearDown();
    }

    /**
     * @since 2.20.0
     */
    public function testRegisteredSubscriptionModuleRouteShouldExecute()
    {
        $this->registerGateway();
        $gateway = give(GatewayRouteTestGateway::class);
        $gatewayRouteMethod = 'gatewaySimpleRouteMethod';
        $routeMethod = 'handleSimpleRoute';
        $secureRouteMethod = 'handleSecureRoute';

        $this->assertEquals(
            GatewayRouteTestGateway::class . $gatewayRouteMethod,
            $gateway->callRouteMethod($gatewayRouteMethod, [])
        );

        $this->assertEquals(
            GatewayRouteTestGatewaySubscriptionModule::class . $routeMethod,
            $gateway->callRouteMethod($routeMethod, [])
        );

        $this->assertEquals(
            GatewayRouteTestGatewaySubscriptionModule::class . $secureRouteMethod,
            $gateway->callRouteMethod($secureRouteMethod, [])
        );
    }

    /**
     * @since 2.20.0
     */
    public function testThrowExceptionOnUnRegisteredRouteMethod()
    {
        $this->registerGateway();
        $gateway = give(GatewayRouteTestGateway::class);
        $routeMethod = 'UnRegisteredRoute';

        $this->expectException(PaymentGatewayException::class);

        $this->assertEquals(
            GatewayRouteTestGatewaySubscriptionModule::class . $routeMethod,
            $gateway->callRouteMethod($routeMethod, [])
        );
    }

    /**
     * @since 4.21.0.2
     */
    public function testSecureRouteMethodsIncludeThoseOfTheSubscriptionModule()
    {
        $this->registerGateway();
        $gateway = give(GatewayRouteTestGateway::class);

        $this->assertFalse($gateway->isSecureRouteMethod('gatewaySimpleRouteMethod'));
        $this->assertTrue($gateway->isSecureRouteMethod('gatewaySecureRouteMethod'));
        $this->assertFalse($gateway->isSecureRouteMethod('handleSimpleRoute'));
        $this->assertTrue($gateway->isSecureRouteMethod('handleSecureRoute'));
        $this->assertTrue($gateway->isSecureRouteMethod('handleSecureReturn'));
    }

    /**
     * @since 4.21.0.2
     */
    public function testMethodsNotListedAsPublicAreSecure()
    {
        $this->registerGateway();
        $gateway = give(GatewayRouteTestGateway::class);

        $this->assertTrue($gateway->isSecureRouteMethod('UnRegisteredRoute'));
        $this->assertTrue($gateway->isSecureRouteMethod('HANDLESIMPLEROUTE'));
    }

    /**
     * @since 4.21.0.2
     */
    public function testGatewayRouteRefusesAnUnsignedSubscriptionModuleSecureMethod()
    {
        $this->registerGateway();

        $_GET = [
            'give-listener' => 'give-gateway',
            'give-gateway-id' => GatewayRouteTestGateway::id(),
            'give-gateway-method' => 'handleSecureReturn',
            'donation-id' => '1',
        ];

        try {
            $this->captureRedirect(static function () {
                (new GatewayRoute())();
            });
            $this->fail('The route ran a secure subscription module method without a signature.');
        } catch (WPDieException $exception) {
            $this->assertStringContainsString('Forbidden', $exception->getMessage());
        }
    }

    /**
     * @since 4.21.0.2
     */
    public function testGatewayRouteRunsASignedSubscriptionModuleSecureMethod()
    {
        $this->registerGateway();

        $url = give(GatewayRouteTestGateway::class)->generateSecureGatewayRouteUrl(
            'handleSecureReturn',
            1,
            ['donation-id' => 1]
        );

        parse_str(parse_url($url, PHP_URL_QUERY), $_GET);

        $location = $this->captureRedirect(static function () {
            (new GatewayRoute())();
        });

        $this->assertSame('https://example.org/secure-return', $location);
    }

    /**
     * @since 4.21.0.2
     *
     * @dataProvider signatureParamProvider
     */
    public function testGatewayRouteRefusesASignatureParamSentAsAnArray(string $param)
    {
        $this->registerGateway();

        $url = give(GatewayRouteTestGateway::class)->generateSecureGatewayRouteUrl(
            'handleSecureReturn',
            1,
            ['donation-id' => 1]
        );

        parse_str(parse_url($url, PHP_URL_QUERY), $_GET);
        $_GET[$param] = [$_GET[$param]];

        try {
            $this->captureRedirect(static function () {
                (new GatewayRoute())();
            });
            $this->fail('The route accepted a signature param sent as an array.');
        } catch (WPDieException $exception) {
            $this->assertStringContainsString('Forbidden', $exception->getMessage());
        }
    }

    /**
     * @since 4.21.0.2
     */
    public function signatureParamProvider(): array
    {
        return [
            ['give-route-signature'],
            ['give-route-signature-id'],
            ['give-route-signature-args'],
        ];
    }

    private function registerGateway()
    {
        add_filter("givewp_gateway_GatewayRouteTestGateway_subscription_module", function () {
            return GatewayRouteTestGatewaySubscriptionModule::class;
        });

        // The test case turns wp_die() into WPDieException only for the default handler.
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);
        add_filter('wp_die_json_handler', [$this, 'get_wp_die_handler']);

        give(PaymentGatewayRegister::class)->registerGateway(GatewayRouteTestGateway::class);
    }
}

class GatewayRouteTestGateway extends PaymentGateway
{
    public $routeMethods = ['gatewaySimpleRouteMethod'];

    public $secureRouteMethods = ['gatewaySecureRouteMethod'];

    protected function gatewaySimpleRouteMethod($queryParams): string
    {
        return __CLASS__ . __FUNCTION__;
    }

    public function getLegacyFormFieldMarkup(int $formId, array $args): string
    {
        return '';
    }

    public static function id(): string
    {
        return 'GatewayRouteTestGateway';
    }

    public function getId(): string
    {
        return self::id();
    }

    public function getName(): string
    {
        return self::id();
    }

    public function getPaymentMethodLabel(): string
    {
        return self::id();
    }

    public function createPayment(Donation $donation, $gatewayData = null)
    {
    }

    public function refundDonation(Donation $donation)
    {
        // TODO: Implement refundDonation() method.
    }
}

class GatewayRouteTestGatewaySubscriptionModule extends SubscriptionModule
{
    public $routeMethods = [
        'handleSimpleRoute'
    ];

    public $secureRouteMethods = [
        'handleSecureRoute',
        'handleSecureReturn',
    ];

    public function createSubscription(
        Donation $donation,
        Subscription $subscription,
        $gatewayData = null
    ) {
    }

    protected function handleSimpleRoute($queryParams): string
    {
        return __CLASS__ . __FUNCTION__;
    }

    protected function handleSecureRoute($queryParams): string
    {
        return __CLASS__ . __FUNCTION__;
    }

    protected function handleSecureReturn($queryParams): RedirectResponse
    {
        return new RedirectResponse('https://example.org/secure-return');
    }

    public function cancelSubscription(Subscription $subscription)
    {
    }
}
