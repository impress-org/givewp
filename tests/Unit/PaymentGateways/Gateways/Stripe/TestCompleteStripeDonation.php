<?php

namespace Give\Tests\Unit\PaymentGateways\Gateways\Stripe;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Actions\ChangeDonationExclusively;
use Give\Log\LogRepository;
use Give\Log\ValueObjects\LogType;
use Give\PaymentGateways\Gateways\Stripe\Actions\CompleteStripeDonation;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\Framework\PaymentGateways\Returns\HasDonationLocks;

/**
 * @since TBD
 */
class TestCompleteStripeDonation extends TestCase
{
    use HasDonationLocks;
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testShouldCompleteAnUnpaidDonationOnce()
    {
        $donation = Donation::factory()->create(['status' => DonationStatus::PROCESSING()]);

        $this->assertTrue((new CompleteStripeDonation())($donation->id, 'pi_paid'));
        $this->assertFalse((new CompleteStripeDonation())($donation->id));

        $donation = Donation::find($donation->id);
        $this->assertTrue($donation->status->isComplete());
        $this->assertSame('pi_paid', $donation->gatewayTransactionId);
    }

    /**
     * It asks for the donation lock, so a failure being written cannot overwrite it.
     *
     * @since TBD
     */
    public function testShouldStillCompleteADonationAnotherRequestHolds()
    {
        $donation = Donation::factory()->create(['status' => DonationStatus::PROCESSING()]);
        $this->lockDonationFromAnotherRequest($donation->id);

        (new CompleteStripeDonation(new ChangeDonationExclusively(0)))($donation->id);

        $this->assertTrue(Donation::find($donation->id)->status->isComplete());
        $this->assertNotEmpty(give(LogRepository::class)->getLogsByType(LogType::WARNING));
    }
}
