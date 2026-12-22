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

    private const NOTE = 'Payment failed.';

    /**
     * @since TBD
     *
     * @dataProvider statusProvider
     */
    public function testShouldFailOnlyDonationsWaitingForTheirPayment(
        string $status,
        string $expectedStatus,
        int $expectedNotes
    ) {
        $donation = Donation::factory()->create(['status' => new DonationStatus($status)]);

        $this->failPayment($donation);

        $this->assertSame($expectedStatus, Donation::find($donation->id)->status->getValue());
        $this->assertSame($expectedNotes, $this->countFailureNotes($donation));
    }

    /**
     * @since TBD
     */
    public function statusProvider(): array
    {
        return [
            'pending' => [DonationStatus::PENDING, DonationStatus::FAILED, 1],
            'processing' => [DonationStatus::PROCESSING, DonationStatus::FAILED, 1],
            'complete' => [DonationStatus::COMPLETE, DonationStatus::COMPLETE, 0],
            'refunded' => [DonationStatus::REFUNDED, DonationStatus::REFUNDED, 0],
            'failed' => [DonationStatus::FAILED, DonationStatus::FAILED, 0],
            'cancelled' => [DonationStatus::CANCELLED, DonationStatus::CANCELLED, 0],
        ];
    }

    /**
     * @since TBD
     */
    public function testShouldAddOneNoteWhenTheSameFailureIsReportedTwice()
    {
        $donation = Donation::factory()->create(['status' => DonationStatus::PROCESSING()]);

        $this->failPayment($donation);
        $this->failPayment($donation);

        $this->assertSame('transaction-id', Donation::find($donation->id)->gatewayTransactionId);
        $this->assertSame(1, $this->countFailureNotes($donation));
    }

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
        $command = PaymentFailed::make('transaction-id')->setPaymentNotes(self::NOTE);

        (new PaymentFailedHandler($command))->handle($donation);
    }

    /**
     * @since TBD
     */
    private function countFailureNotes(Donation $donation): int
    {
        $notes = Donation::find($donation->id)->notes()->getAll() ?? [];

        return count(array_filter($notes, static function ($note) {
            return $note->content === self::NOTE;
        }));
    }
}
