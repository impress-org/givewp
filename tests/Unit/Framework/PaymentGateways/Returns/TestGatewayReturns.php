<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Returns;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Http\Response\Types\RedirectResponse;
use Give\Framework\PaymentGateways\Actions\FindFailedGatewayReturn;
use Give\Framework\PaymentGateways\Actions\GetPublishedFailurePageUrl;
use Give\Framework\PaymentGateways\Actions\HandleUnsuccessfulReturn;
use Give\Framework\PaymentGateways\Actions\RedirectUnsuccessfulRouteReturn;
use Give\Framework\PaymentGateways\DataTransferObjects\GatewayRouteData;
use Give\Framework\PaymentGateways\SubscriptionModule;
use Give\Framework\Receipts\Actions\GetUnsuccessfulReceiptContent;
use Give\PaymentGateways\Gateways\PayPalStandard\PayPalStandard;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\Framework\PaymentGateways\Returns\Fixtures\FakeReturnVerifiableGateway;

/**
 * @since TBD
 */
class TestGatewayReturns extends TestCase
{
    use HasReturnedDonations;
    use RefreshDatabase;

    private const GATEWAY_URL = 'https://example.org/donation-form';

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        give()->gateways->registerGateway(FakeReturnVerifiableGateway::class);

        FakeReturnVerifiableGateway::$providerAnswer = true;
        FakeReturnVerifiableGateway::$providerCalls = 0;
        FakeReturnVerifiableGateway::$duringProviderCall = null;
    }

    /**
     * @since TBD
     */
    public function tearDown(): void
    {
        give()->gateways->unregisterGateway(FakeReturnVerifiableGateway::id());

        parent::tearDown();
    }

    /**
     * @since TBD
     */
    public function testShouldFindAReturnTheProviderReportsAsFailed()
    {
        $donation = $this->createReturnedDonation(DonationStatus::PROCESSING());

        $this->assertSame($donation->id, $this->findFailedReturn($donation)->id);
    }

    /**
     * @since TBD
     */
    public function testShouldIgnoreAReturnTheProviderDoesNotReportAsFailed()
    {
        FakeReturnVerifiableGateway::$providerAnswer = false;

        $this->assertNull($this->findFailedReturn($this->createReturnedDonation(DonationStatus::PROCESSING())));
    }

    /**
     * @since TBD
     */
    public function testShouldIgnoreAReturnWhenTheProviderCannotBeReached()
    {
        FakeReturnVerifiableGateway::$providerAnswer = new Exception('unreachable');

        $this->assertNull($this->findFailedReturn($this->createReturnedDonation(DonationStatus::PROCESSING())));
    }

    /**
     * @since TBD
     */
    public function testShouldAskTheProviderBeforeTrustingAStoredFailure()
    {
        FakeReturnVerifiableGateway::$providerAnswer = false;

        $this->assertNull($this->findFailedReturn($this->createReturnedDonation(DonationStatus::FAILED())));
    }

    /**
     * @since TBD
     */
    public function testShouldNotAskTheProviderAboutAPaidDonation()
    {
        $this->assertNull($this->findFailedReturn($this->createReturnedDonation(DonationStatus::COMPLETE())));
        $this->assertSame(0, FakeReturnVerifiableGateway::$providerCalls);
    }

    /**
     * @since TBD
     */
    public function testShouldIgnoreADonationOfAnotherGateway()
    {
        $donation = $this->createDonation(DonationStatus::FAILED(), ['gatewayId' => PayPalStandard::id()]);

        $this->assertNull($this->findFailedReturn($donation));
    }

    /**
     * @since TBD
     */
    public function testShouldFailTheDonationOfAFailedReturn()
    {
        $donation = $this->createReturnedDonation(DonationStatus::PROCESSING());
        $_GET = ['fake-donation' => $donation->id, 'givewp-external-embed' => '1'];

        (new HandleUnsuccessfulReturn())();

        $this->assertTrue(Donation::find($donation->id)->status->isFailed());
    }

    /**
     * The embed stays on the receipt, which would still read as a success if the failure could not be saved.
     *
     * @since TBD
     */
    public function testShouldShowTheFailureInAnEmbedEvenWhenItCannotBeSaved()
    {
        $donation = $this->createReturnedDonation(DonationStatus::PROCESSING());
        $_GET = ['fake-donation' => $donation->id, 'givewp-external-embed' => '1'];
        add_action('givewp_donation_updating', static function () {
            throw new Exception('The database is down.');
        });

        (new HandleUnsuccessfulReturn())();

        $content = (new GetUnsuccessfulReceiptContent())(Donation::find($donation->id));
        $this->assertSame('failed', $content['outcome']);
    }

    /**
     * The page the donor returns to holds the form, which now shows the failure.
     *
     * @since TBD
     */
    public function testShouldNotRedirectAReturnToAFormOnThePage()
    {
        $this->publishFailurePage();
        $donation = $this->createReturnedDonation(DonationStatus::PROCESSING());
        $_GET = ['fake-donation' => $donation->id, 'givewp-embed-id' => 'givewp-embed-1'];
        add_filter('wp_redirect', static function (string $url) {
            throw new Exception("Redirected to $url");
        });

        (new HandleUnsuccessfulReturn())();

        $this->assertTrue(Donation::find($donation->id)->status->isFailed());
    }

    /**
     * The donor who already paid must not be told to pay again.
     *
     * @since TBD
     */
    public function testShouldNotRedirectWhenThePaymentArrivesMeanwhile()
    {
        $this->publishFailurePage();
        $donation = $this->createReturnedDonation(DonationStatus::PROCESSING());
        $_GET = ['fake-donation' => $donation->id];
        FakeReturnVerifiableGateway::$duringProviderCall = static function (Donation $donation) {
            $donation->status = DonationStatus::COMPLETE();
            $donation->save();
        };
        // Stops before the redirect ends the test run.
        add_filter('wp_redirect', static function (string $url) {
            throw new Exception("Redirected to $url");
        });

        (new HandleUnsuccessfulReturn())();

        $this->assertTrue(Donation::find($donation->id)->status->isComplete());
    }

    /**
     * @since TBD
     */
    public function testShouldLeaveGatewayRouteRequestsAlone()
    {
        $donation = $this->createReturnedDonation(DonationStatus::PROCESSING());
        $_GET = ['fake-donation' => $donation->id, 'give-listener' => 'give-gateway'];

        (new HandleUnsuccessfulReturn())();

        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
    }

    /**
     * @since TBD
     */
    public function testShouldHaveNoFailurePageUrlWithoutAPublishedPage()
    {
        give_update_option('failure_page', self::factory()->post->create(['post_type' => 'page', 'post_status' => 'draft']));

        $this->assertNull((new GetPublishedFailurePageUrl())());
    }

    /**
     * @since TBD
     */
    public function testShouldReturnThePublishedFailurePageUrl()
    {
        $failurePageUrl = $this->publishFailurePage();

        $this->assertSame($failurePageUrl, (new GetPublishedFailurePageUrl())());
    }

    /**
     * @since TBD
     */
    public function testShouldSendAnUnsuccessfulSignedReturnToTheFailurePage()
    {
        $failurePageUrl = $this->publishFailurePage();

        foreach ([DonationStatus::FAILED(), DonationStatus::CANCELLED(), DonationStatus::ABANDONED()] as $status) {
            $this->assertSame($failurePageUrl, $this->redirectTargetFor($status));
        }
    }

    /**
     * @since TBD
     */
    public function testShouldKeepTheGatewayRedirectForOtherDonations()
    {
        $this->publishFailurePage();

        $this->assertSame(self::GATEWAY_URL, $this->redirectTargetFor(DonationStatus::PENDING()));
        $this->assertSame(self::GATEWAY_URL, $this->redirectTargetFor(DonationStatus::COMPLETE()));
    }

    /**
     * @since TBD
     */
    public function testShouldSendASignedSubscriptionReturnToTheFailurePage()
    {
        $failurePageUrl = $this->publishFailurePage();
        $subscriptionModule = $this->createMock(SubscriptionModule::class);
        $subscriptionModule->routeMethods = [];
        $subscriptionModule->secureRouteMethods = ['handleCanceledSubscriptionReturn'];
        $routeData = new GatewayRouteData();
        $routeData->gatewayMethod = 'handleCanceledSubscriptionReturn';
        $routeData->routeSignatureId = $this->createDonation(
            DonationStatus::CANCELLED(),
            ['gatewayId' => PayPalStandard::id()]
        )->id;

        $response = (new RedirectUnsuccessfulRouteReturn())(
            new RedirectResponse(self::GATEWAY_URL),
            new PayPalStandard($subscriptionModule),
            $routeData
        );

        $this->assertSame($failurePageUrl, $response->getTargetUrl());
    }

    /**
     * @since TBD
     */
    public function testShouldKeepTheGatewayRedirectOfAnUnsignedRoute()
    {
        $this->publishFailurePage();

        $this->assertSame(self::GATEWAY_URL, $this->redirectTargetFor(DonationStatus::FAILED(), 'handleIpnNotification'));
    }

    /**
     * @since TBD
     */
    public function testShouldKeepTheGatewayRedirectForADonationOfAnotherGateway()
    {
        $this->publishFailurePage();

        $this->assertSame(
            self::GATEWAY_URL,
            $this->redirectTargetFor(DonationStatus::FAILED(), 'handleCancelledPaymentReturn', 'offline')
        );
    }

    /**
     * @since TBD
     */
    public function testShouldLetTheRedirectBeFiltered()
    {
        $this->publishFailurePage();
        add_filter('givewp_unsuccessful_donation_redirect_url', static function ($failurePageUrl, $donation, $gatewayUrl) {
            return $gatewayUrl;
        }, 10, 3);

        $this->assertSame(self::GATEWAY_URL, $this->redirectTargetFor(DonationStatus::FAILED()));
    }

    /**
     * @since TBD
     */
    public function testShouldKeepTheGatewayRedirectWhenTheFilterReturnsNoUrl()
    {
        $this->publishFailurePage();
        add_filter('givewp_unsuccessful_donation_redirect_url', '__return_false');

        $this->assertSame(self::GATEWAY_URL, $this->redirectTargetFor(DonationStatus::FAILED()));
    }

    /**
     * @since TBD
     */
    private function createReturnedDonation(DonationStatus $status): Donation
    {
        return $this->createDonation($status, ['gatewayId' => FakeReturnVerifiableGateway::id()]);
    }

    /**
     * @since TBD
     */
    private function findFailedReturn(Donation $donation): ?Donation
    {
        return (new FindFailedGatewayReturn())(['fake-donation' => $donation->id]);
    }

    /**
     * @since TBD
     */
    private function redirectTargetFor(
        DonationStatus $status,
        string $gatewayMethod = 'handleCancelledPaymentReturn',
        string $donationGatewayId = 'paypal'
    ): string {
        $routeData = new GatewayRouteData();
        $routeData->gatewayMethod = $gatewayMethod;
        $routeData->routeSignatureId = (string)$this->createDonation($status, ['gatewayId' => $donationGatewayId])->id;

        $response = (new RedirectUnsuccessfulRouteReturn())(
            new RedirectResponse(self::GATEWAY_URL),
            give(PayPalStandard::class),
            $routeData
        );

        return $response->getTargetUrl();
    }
}
