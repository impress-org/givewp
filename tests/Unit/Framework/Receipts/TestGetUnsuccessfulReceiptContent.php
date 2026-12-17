<?php

namespace Give\Framework\Receipts;

use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Receipts\Actions\GetUnsuccessfulReceiptContent;
use Give\Tests\TestCase;

/**
 * @since TBD
 */
class TestGetUnsuccessfulReceiptContent extends TestCase
{
    /**
     * @since TBD
     *
     * @dataProvider unsuccessfulStatusProvider
     */
    public function testShouldDescribeAnUnsuccessfulDonation(DonationStatus $status, string $outcome, string $heading)
    {
        $content = (new GetUnsuccessfulReceiptContent())($status);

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
        $this->assertNull((new GetUnsuccessfulReceiptContent())($status));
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
}
