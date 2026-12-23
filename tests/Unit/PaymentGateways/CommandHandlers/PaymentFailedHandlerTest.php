<?php

namespace Give\Tests\Unit\PaymentGateways\CommandHandlers;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\CommandHandlers\PaymentFailedHandler;
use Give\Framework\PaymentGateways\Commands\PaymentFailed;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;

/**
 * @since TBD
 */
class PaymentFailedHandlerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testShouldNotFailADonationThatWasPaidAfterTheCallerReadIt()
    {
        $donation = Donation::factory()->create(['status' => DonationStatus::PROCESSING()]);
        $paidDonation = Donation::find($donation->id);
        $paidDonation->status = DonationStatus::COMPLETE();
        $paidDonation->save();

        $this->failPayment($donation);

        $this->assertTrue(Donation::find($donation->id)->status->isComplete());
    }

    /**
     * @since TBD
     */
    private function failPayment(Donation $donation): void
    {
        $command = PaymentFailed::make('transaction-id')->setPaymentNotes('Payment failed.');

        (new PaymentFailedHandler($command))->handle($donation);
    }

}
