<?php

namespace Give\Framework\PaymentGateways\CommandHandlers;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Commands\PaymentFailed;

/**
 * @since TBD
 */
class PaymentFailedHandler extends PaymentHandler
{
    /**
     * @since TBD
     */
    public function __construct(PaymentFailed $paymentCommand)
    {
        parent::__construct($paymentCommand);
    }

    /**
     * Fails a donation that is still waiting for its payment.
     *
     * The donor's return and the webhook can report the same failure in any order, so the stored
     * donation decides, not the model the caller read earlier.
     *
     * @since TBD
     */
    public function handle(Donation $donation)
    {
        $storedDonation = Donation::find($donation->id);

        if (!$storedDonation || !$storedDonation->status->isOneOf(DonationStatus::PENDING(), DonationStatus::PROCESSING())) {
            return;
        }

        parent::handle($storedDonation);
    }

    /**
     * @since TBD
     */
    protected function getPaymentStatus(): DonationStatus
    {
        return DonationStatus::FAILED();
    }
}
