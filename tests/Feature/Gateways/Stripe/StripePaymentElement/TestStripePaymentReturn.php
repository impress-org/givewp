<?php

namespace Give\Tests\Feature\Gateways\Stripe\StripePaymentElement;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\DataTransferObjects\GatewayRouteData;
use Give\Framework\PaymentGateways\Routes\RouteSignature;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\DataTransferObjects\StripeGatewayData;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\PaymentGateways\Stripe\Webhooks\Support\UsesFakeStripeApi;
use Stripe\Exception\ApiConnectionException;

/**
 * A donor coming back from Stripe through the signed route.
 *
 * @since TBD
 */
class TestStripePaymentReturn extends TestCase
{
    use HasMockStripeAccounts;
    use RefreshDatabase;
    use UsesFakeStripeApi;

    /* Encoded characters: a page with an address in a non-Latin script, and a space in its query string. */
    private const SUCCESS_URL = 'https://example.org/%e5%af%84%e4%bb%98/?utm_campaign=a%20b&givewp-receipt-id=1';
    private const FAILED_URL = 'https://example.org/%e5%af%84%e4%bb%98/?utm_campaign=a%20b&givewp-event=donation-failed';

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->addMockStripeAccounts();
    }

    /**
     * @since TBD
     *
     * @dataProvider intentProvider
     */
    public function testShouldSendTheDonorOnByThePaymentStatusInStripe(string $intentStatus, string $url, string $status)
    {
        $donation = $this->createStripeDonation(DonationStatus::PROCESSING());
        $this->stripe->queue(200, $this->intentBody($intentStatus));

        $this->assertSame($url, $this->returnFromStripe($donation));

        $donation = Donation::find($donation->id);
        $this->assertSame($status, $donation->status->getValue());
        $this->assertSame('pi_returned', $donation->gatewayTransactionId);
        $this->assertStringEndsWith('/v1/payment_intents/pi_returned', $this->stripe->requests[0]['absUrl']);
    }

    /**
     * @since TBD
     */
    public function intentProvider(): array
    {
        return [
            'failed' => ['requires_payment_method', self::FAILED_URL, DonationStatus::FAILED],
            'canceled' => ['canceled', self::FAILED_URL, DonationStatus::FAILED],
            'succeeded, webhook completes it' => ['succeeded', self::SUCCESS_URL, DonationStatus::PROCESSING],
            'bank debit still processing' => ['processing', self::SUCCESS_URL, DonationStatus::PROCESSING],
        ];
    }

    /**
     * @since TBD
     *
     * @dataProvider settledProvider
     */
    public function testShouldNotAskStripeWhenTheWebhookWasFaster(DonationStatus $status, string $url)
    {
        $donation = $this->createStripeDonation($status);

        $this->assertSame($url, $this->returnFromStripe($donation));
        $this->assertSame([], $this->stripe->requests);
        $this->assertTrue(Donation::find($donation->id)->status->equals($status));
    }

    /**
     * @since TBD
     */
    public function settledProvider(): array
    {
        return [
            'failed' => [DonationStatus::FAILED(), self::FAILED_URL],
            'complete' => [DonationStatus::COMPLETE(), self::SUCCESS_URL],
            'refunded' => [DonationStatus::REFUNDED(), self::SUCCESS_URL],
        ];
    }

    /**
     * @since TBD
     */
    public function testShouldLeaveTheDonationToTheWebhookWhenStripeCannotBeReached()
    {
        $donation = $this->createStripeDonation(DonationStatus::PROCESSING());
        $this->stripe->queueException(new ApiConnectionException('Could not connect to Stripe'));

        $this->assertSame(self::SUCCESS_URL, $this->returnFromStripe($donation));
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
    }

    /**
     * Drives the URL given to Stripe back through the route, the way GatewayRoute does.
     *
     * @since TBD
     *
     * @return string Where the donor ends up.
     */
    private function returnFromStripe(Donation $donation): string
    {
        $gateway = give(StripePaymentElementGateway::class);
        $url = $gateway->getPaymentReturnUrl($donation, StripeGatewayData::fromRequest([
            'stripeConnectedAccountId' => '',
            'stripePaymentMethod' => 'ideal',
            'stripePaymentMethodIsCreditCard' => false,
            'successUrl' => rawurlencode(self::SUCCESS_URL),
            'failedUrl' => rawurlencode(self::FAILED_URL),
        ]));

        parse_str(parse_url($url . '&payment_intent=pi_returned&redirect_status=failed', PHP_URL_QUERY), $request);
        $data = GatewayRouteData::fromRequest(RouteSignature::cleanArgs(wp_slash($request)));

        $this->assertTrue($gateway->isSecureRouteMethod($data->gatewayMethod));
        $this->assertTrue($gateway->supportsMethodRoute($data->gatewayMethod));
        $this->assertTrue(RouteSignature::fromRouteData($data)->isValid($data->routeSignature));

        return $gateway->callRouteMethod($data->gatewayMethod, $data->queryParams)->getTargetUrl();
    }

    /**
     * @since TBD
     */
    private function createStripeDonation(DonationStatus $status): Donation
    {
        return Donation::factory()->create([
            'gatewayId' => StripePaymentElementGateway::id(),
            'gatewayTransactionId' => 'pi_returned',
            'status' => $status,
        ]);
    }

    /**
     * @since TBD
     */
    private function intentBody(string $status): array
    {
        return ['id' => 'pi_returned', 'object' => 'payment_intent', 'status' => $status];
    }
}
