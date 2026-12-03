<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Returns;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Actions\FindFailedGatewayReturn;
use Give\Framework\PaymentGateways\Actions\GetPublishedFailurePageUrl;
use Give\Framework\PaymentGateways\Actions\HandleUnsuccessfulReturn;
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

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        give()->gateways->registerGateway(FakeReturnVerifiableGateway::class);

        FakeReturnVerifiableGateway::$providerAnswer = true;
        FakeReturnVerifiableGateway::$providerCalls = 0;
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
}
