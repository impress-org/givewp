<?php

namespace Give\Framework\Receipts\Actions;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;

/**
 * The receipt texts of a donation that did not go through. The heading and description of the form
 * thank the donor, so they cannot be used for one.
 *
 * @since TBD
 */
class GetUnsuccessfulReceiptSettings
{
    /**
     * Pending and processing donations get nothing: offline and bank debit donations wait in those
     * statuses while nothing is wrong.
     *
     * @since TBD
     */
    public function __invoke(Donation $donation): array
    {
        if ($donation->status->isFailed()) {
            return $this->settings(
                ['variant' => 'failed', 'label' => __('Failed', 'give')],
                __('Donation Failed', 'give'),
                __("We're sorry, your donation failed to process. Please try again or contact site support.", 'give')
            );
        }

        if ($donation->status->isOneOf(DonationStatus::CANCELLED(), DonationStatus::ABANDONED())) {
            return $this->settings(
                ['variant' => 'cancelled', 'label' => __('Cancelled', 'give')],
                __('Donation Cancelled', 'give'),
                __('Your donation was not completed. Please try again or contact site support.', 'give')
            );
        }

        return [];
    }

    /**
     * @since TBD
     */
    private function settings(array $badge, string $heading, string $description): array
    {
        return [
            'badge' => $badge,
            'heading' => $heading,
            'description' => $description,
            'pdfReceiptLink' => '',
        ];
    }
}
