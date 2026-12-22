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
    public function testShouldFailAnUnpaidDonationOnce()
    {
        $donation = Donation::factory()->create(['status' => DonationStatus::PROCESSING()]);
        $handler = new PaymentFailedHandler(PaymentFailed::make('transaction-id')->setPaymentNotes('Payment failed.'));

        $handler->handle($donation);
        $handler->handle($donation);

        $donation = Donation::find($donation->id);
        $this->assertTrue($donation->status->isFailed());
        $this->assertSame('transaction-id', $donation->gatewayTransactionId);
        $this->assertCount(1, array_filter($donation->notes, static function ($note) {
            return $note->content === 'Payment failed.';
        }));
    }

    /**
     * The donation was paid after the caller read it.
     *
     * @since TBD
     */
    public function testShouldNotFailADonationThatWasPaidInTheMeantime()
    {
        $donation = Donation::factory()->create(['status' => DonationStatus::PROCESSING()]);
        $paid = Donation::find($donation->id);
        $paid->status = DonationStatus::COMPLETE();
        $paid->save();

        (new PaymentFailedHandler(new PaymentFailed('transaction-id')))->handle($donation);

        $this->assertTrue(Donation::find($donation->id)->status->isComplete());
    }
}
