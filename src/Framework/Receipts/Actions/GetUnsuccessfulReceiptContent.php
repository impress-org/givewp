<?php

namespace Give\Framework\Receipts\Actions;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\VerifiedFailedReturns;

/**
 * @since TBD
 */
class GetUnsuccessfulReceiptContent
{
    /**
     * Pending and processing donations have no content here: offline and bank debit donations stay
     * in those statuses while nothing is wrong.
     *
     * @since TBD
     *
     * @return array{outcome: string, badge: string, heading: string, description: string}|null
     */
    public function __invoke(Donation $donation): ?array
    {
        $status = $this->getShownStatus($donation);

        if ($status->isFailed()) {
            return [
                'outcome' => 'failed',
                'badge' => __('Failed', 'give'),
                'heading' => __('Donation Failed', 'give'),
                'description' => __('We\'re sorry, your donation failed to process. Please try again or contact site support.', 'give'),
            ];
        }

        if ($status->isCancelled() || $status->isAbandoned()) {
            return [
                'outcome' => 'cancelled',
                'badge' => __('Cancelled', 'give'),
                'heading' => __('Donation Cancelled', 'give'),
                'description' => __('Your donation was not completed. Please try again or contact site support.', 'give'),
            ];
        }

        return null;
    }

    /**
     * @since TBD
     */
    private function getShownStatus(Donation $donation): DonationStatus
    {
        $status = $donation->status;
        $isUnpaid = $status->isPending() || $status->isProcessing();

        return $isUnpaid && give(VerifiedFailedReturns::class)->has($donation->id) ? DonationStatus::FAILED() : $status;
    }
}
