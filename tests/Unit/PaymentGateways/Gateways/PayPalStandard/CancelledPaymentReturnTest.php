<?php

namespace Give\Tests\Unit\PaymentGateways\Gateways\PayPalStandard;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\PaymentGatewayRegister;
use Give\Framework\PaymentGateways\Routes\GatewayRoute;
use Give\PaymentGateways\Gateways\PayPalStandard\PayPalStandard;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\InterruptsRedirects;
use Give\Tests\TestTraits\RefreshDatabase;
use WPDieException;

/**
 * @since 4.21.1.1
 */
class CancelledPaymentReturnTest extends TestCase
{
    use InterruptsRedirects;
    use RefreshDatabase;

    /**
     * @since 4.21.1.1
     */
    public function setUp(): void
    {
        parent::setUp();

        $register = give(PaymentGatewayRegister::class);

        if (!$register->hasPaymentGateway(PayPalStandard::id())) {
            $register->registerGateway(PayPalStandard::class);
        }

        // The test case turns wp_die() into WPDieException only for the default handler.
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);
        add_filter('wp_die_json_handler', [$this, 'get_wp_die_handler']);
    }

    /**
     * @since 4.21.1.1
     */
    public function tearDown(): void
    {
        $_GET = [];

        parent::tearDown();
    }

    /**
     * @since 4.21.1.1
     */
    public function testReturnFromPayPalCancelsThePendingDonationTheLinkWasMadeFor()
    {
        $donation = $this->createDonation('paypal', DonationStatus::PENDING());

        $location = $this->followCancelUrl($this->cancelUrl($donation));

        $this->assertSame('https://example.org/cancelled', $location);
        $this->assertTrue($this->freshStatus($donation)->isCancelled());
    }

    /**
     * @since 4.21.1.1
     */
    public function testReturnFromPayPalLeavesADonationThatIsNotPendingAlone()
    {
        $donation = $this->createDonation('paypal', DonationStatus::COMPLETE());

        $this->followCancelUrl($this->cancelUrl($donation));

        $this->assertTrue($this->freshStatus($donation)->isComplete());
    }

    /**
     * @since 4.21.1.1
     */
    public function testReturnFromPayPalLeavesADonationOfAnotherGatewayAlone()
    {
        $donation = $this->createDonation('manual', DonationStatus::PENDING());

        $this->followCancelUrl($this->cancelUrl($donation));

        $this->assertTrue($this->freshStatus($donation)->isPending());
    }

    /**
     * A signature that does not cover the donation id is not enough to name a donation to cancel.
     *
     * @since 4.21.1.1
     */
    public function testReturnFromPayPalRefusesASignatureWhoseExpirationCarriesTheSignedArgs()
    {
        $own = $this->createDonation('paypal', DonationStatus::PENDING());
        $other = $this->createDonation('paypal', DonationStatus::COMPLETE());

        // An empty return URL keeps the signed args free of characters the request cleaning would change.
        parse_str(parse_url($this->cancelUrl($own, ''), PHP_URL_QUERY), $query);

        $query['give-route-signature-expiration'] .= '|' . http_build_query([
            'donation-id' => $own->id,
            'givewp-return-url' => '',
        ]);
        $query['givewp-return-url'] = 'https://example.org/cancelled';
        $query['donation-id'] = (string)$other->id;
        unset($query['give-route-signature-args']);

        $_GET = $query;

        try {
            $this->captureRedirect(static function () {
                (new GatewayRoute())();
            });
            $this->fail('The route accepted a signature whose expiration is not a timestamp.');
        } catch (WPDieException $exception) {
            $this->assertStringContainsString('Forbidden', $exception->getMessage());
        }

        $this->assertTrue($this->freshStatus($other)->isComplete());
    }

    /**
     * @since 4.21.1.1
     */
    public function testHandlerDoesNotFailForAMissingDonation()
    {
        $response = give(PayPalStandard::class)->callRouteMethod('handleCancelledPaymentReturn', [
            'donation-id' => '999999',
            'givewp-return-url' => 'https://example.org/cancelled',
        ]);

        $this->assertSame('https://example.org/cancelled', $response->getTargetUrl());
    }

    private function createDonation(string $gatewayId, DonationStatus $status): Donation
    {
        return Donation::factory()->create(['gatewayId' => $gatewayId, 'status' => $status]);
    }

    private function freshStatus(Donation $donation): DonationStatus
    {
        return Donation::find($donation->id)->status;
    }

    private function cancelUrl(Donation $donation, string $returnUrl = 'https://example.org/cancelled'): string
    {
        return give(PayPalStandard::class)->generateSecureGatewayRouteUrl(
            'handleCancelledPaymentReturn',
            $donation->id,
            [
                'donation-id' => $donation->id,
                'givewp-return-url' => $returnUrl,
            ]
        );
    }

    /**
     * Sends the request the way PayPal sends the donor back.
     */
    private function followCancelUrl(string $url): string
    {
        parse_str(parse_url($url, PHP_URL_QUERY), $_GET);

        return $this->captureRedirect(static function () {
            (new GatewayRoute())();
        });
    }
}
