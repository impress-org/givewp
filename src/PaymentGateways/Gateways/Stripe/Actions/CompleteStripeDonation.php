<?php

namespace Give\PaymentGateways\Gateways\Stripe\Actions;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Actions\ChangeDonationExclusively;

/**
 * @since TBD
 */
class CompleteStripeDonation
{
    /**
     * @var ChangeDonationExclusively
     */
    private $changeDonationExclusively;

    /**
     * @since TBD
     */
    public function __construct(?ChangeDonationExclusively $changeDonationExclusively = null)
    {
        $this->changeDonationExclusively = $changeDonationExclusively ?? new ChangeDonationExclusively();
    }

    /**
     * Takes turns with a failure being written for the same donation, so the success is never
     * overwritten.
     *
     * @since TBD
     *
     * @return bool Whether this call completed the donation, so the caller can add its note.
     *
     * @throws Exception
     */
    public function __invoke(int $donationId, ?string $gatewayTransactionId = null): bool
    {
        $isCompletedNow = false;

        $this->changeDonationExclusively->evenIfBusy(
            $donationId,
            static function (Donation $donation) use ($gatewayTransactionId, &$isCompletedNow) {
                if ($donation->status->isComplete()) {
                    return;
                }

                $donation->status = DonationStatus::COMPLETE();

                if ($gatewayTransactionId) {
                    $donation->gatewayTransactionId = $gatewayTransactionId;
                }

                $donation->save();
                $isCompletedNow = true;
            }
        );

        return $isCompletedNow;
    }
}
