<?php

namespace Give\Framework\Receipts;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\VerifiedFailedReturns;
use Give\Framework\Receipts\Actions\GetUnsuccessfulReceiptContent;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @since TBD
 */
class TestGetUnsuccessfulReceiptContent extends TestCase
{
    use RefreshDatabase;

    /**
     * Verified failures live as long as a request; donation ids come back after a rollback.
     *
     * @since TBD
     */
    public function tearDown(): void
    {
        give()->singleton(VerifiedFailedReturns::class);

        parent::tearDown();
    }

    /**
     * @since TBD
     *
     * @dataProvider unsuccessfulStatusProvider
     */
    public function testShouldDescribeAnUnsuccessfulDonation(DonationStatus $status, string $outcome, string $heading)
    {
        $content = (new GetUnsuccessfulReceiptContent())($this->createDonation($status));

        $this->assertSame($outcome, $content['outcome']);
        $this->assertSame($heading, $content['heading']);
        $this->assertNotEmpty($content['badge']);
        $this->assertNotEmpty($content['description']);
    }

    /**
     * @since TBD
     */
    public function unsuccessfulStatusProvider(): array
    {
        return [
            'failed' => [DonationStatus::FAILED(), 'failed', 'Donation Failed'],
            'cancelled' => [DonationStatus::CANCELLED(), 'cancelled', 'Donation Cancelled'],
            'abandoned' => [DonationStatus::ABANDONED(), 'cancelled', 'Donation Cancelled'],
        ];
    }

    /**
     * @since TBD
     *
     * @dataProvider otherStatusProvider
     */
    public function testShouldReturnNothingForOtherDonations(DonationStatus $status)
    {
        $this->assertNull((new GetUnsuccessfulReceiptContent())($this->createDonation($status)));
    }

    /**
     * @since TBD
     */
    public function otherStatusProvider(): array
    {
        return [
            'pending' => [DonationStatus::PENDING()],
            'processing' => [DonationStatus::PROCESSING()],
            'complete' => [DonationStatus::COMPLETE()],
            'refunded' => [DonationStatus::REFUNDED()],
        ];
    }

    /**
     * A failure the provider confirmed cannot turn a paid donation into a failed receipt.
     *
     * @since TBD
     */
    public function testShouldShowAVerifiedFailureOnlyWhileTheDonationIsUnpaid()
    {
        foreach ([[DonationStatus::PROCESSING(), 'failed'], [DonationStatus::COMPLETE(), null]] as [$status, $outcome]) {
            $donation = $this->createDonation($status);
            give(VerifiedFailedReturns::class)->add($donation->id);

            $content = (new GetUnsuccessfulReceiptContent())($donation);

            $this->assertSame($outcome, $content['outcome'] ?? null);
        }
    }

    /**
     * @since TBD
     */
    private function createDonation(DonationStatus $status): Donation
    {
        return Donation::factory()->create(['status' => $status]);
    }
}
