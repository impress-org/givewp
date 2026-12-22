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
     * Fails only a donation that still waits for its payment. A processor can report the same failure
     * more than once, or late, and must not add a second note or undo a completed or refunded donation.
     *
     * @since TBD
     *
     * @inheritDoc
     */
    public function handle(Donation $donation)
    {
        $stored = Donation::find($donation->id);

        if (!$stored || !($stored->status->isPending() || $stored->status->isProcessing())) {
            return;
        }

        parent::handle($donation);
    }

    /**
     * @since TBD
     */
    protected function getPaymentStatus(): DonationStatus
    {
        return DonationStatus::FAILED();
    }
}
