<?php

namespace Give\Framework\PaymentGateways\Actions;

use Give\Donations\Models\Donation;
use Give\Log\Log;
use Throwable;

/**
 * @since TBD
 */
class HandleUnsuccessfulReturn
{
    /**
     * @since TBD
     */
    public function __invoke(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- gateway return; the status changes only when the payment provider reports the failure.
        $queryParams = give_clean($_GET);

        // A gateway route answers for itself; taking over here would skip the route's own work.
        if (!$queryParams || isset($queryParams['give-listener'])) {
            return;
        }

        $donation = (new FindFailedGatewayReturn())($queryParams);

        if (!$donation) {
            return;
        }

        $isSaved = $this->failDonation($donation);

        // Inside an external embed, stay on the receipt, but only if it can say the donation failed.
        if (empty($queryParams['givewp-external-embed']) || !$isSaved) {
            (new RedirectDonorToFailurePage())();
        }
    }

    /**
     * @since TBD
     */
    private function failDonation(Donation $donation): bool
    {
        try {
            // Also runs for a failed donation, so a still active subscription is moved to pending.
            (new FailPaymentAttempt())($donation->id);

            return true;
        } catch (Throwable $exception) {
            // The payment did fail, so the donor still goes to the Failure Page.
            Log::error('Gateway return: could not mark the donation as failed', [
                'donation' => $donation->id,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
