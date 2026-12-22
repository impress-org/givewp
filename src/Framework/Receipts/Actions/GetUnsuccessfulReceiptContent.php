<?php

namespace Give\Framework\Receipts\Actions;

use Give\Donations\Models\Donation;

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
        if ($donation->status->isFailed()) {
            return [
                'outcome' => 'failed',
                'badge' => __('Failed', 'give'),
                'heading' => __('Donation Failed', 'give'),
                'description' => __('We\'re sorry, your donation failed to process. Please try again or contact site support.', 'give'),
            ];
        }

        if ($donation->status->isCancelled() || $donation->status->isAbandoned()) {
            return [
                'outcome' => 'cancelled',
                'badge' => __('Cancelled', 'give'),
                'heading' => __('Donation Cancelled', 'give'),
                'description' => __('Your donation was not completed. Please try again or contact site support.', 'give'),
            ];
        }

        return null;
    }
}
