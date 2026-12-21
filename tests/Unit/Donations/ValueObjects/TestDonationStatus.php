<?php

namespace Give\Tests\Unit\Donations\ValueObjects;

use Give\Donations\ValueObjects\DonationStatus;
use Give\Tests\TestCase;

/**
 * @since TBD
 */
class TestDonationStatus extends TestCase
{
    /**
     * @since TBD
     */
    public function testShouldCallPendingAndProcessingDonationsUnpaid()
    {
        $this->assertTrue(DonationStatus::PENDING()->isUnpaid());
        $this->assertTrue(DonationStatus::PROCESSING()->isUnpaid());
    }

    /**
     * @since TBD
     */
    public function testShouldNotCallAnyOtherStatusUnpaid()
    {
        $others = array_diff(array_keys(DonationStatus::labels()), DonationStatus::unpaid());

        foreach ($others as $status) {
            $this->assertFalse((new DonationStatus($status))->isUnpaid(), $status);
        }
    }
}
