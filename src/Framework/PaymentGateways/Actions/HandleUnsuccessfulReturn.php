<?php

namespace Give\Framework\PaymentGateways\Actions;

use Give\Donations\Models\Donation;
use Give\Framework\PaymentGateways\VerifiedFailedReturns;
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

        $this->failDonation($donation);

        // A payment can arrive between the provider's answer and now; that donor must not pay again.
        $status = Donation::find($donation->id)->status;

        if (!$status->isFailed() && !$status->isPending() && !$status->isProcessing()) {
            return;
        }

        if (!$status->isFailed()) {
            (new VerifiedFailedReturns())->add($donation->id);
        }

        if (!$this->failureShowsInThePage($queryParams)) {
            (new RedirectDonorToFailurePage())();
        }
    }

    /**
     * A form embedded in the page shows the failure itself, and so does an external embed's receipt.
     *
     * @since TBD
     */
    private function failureShowsInThePage(array $queryParams): bool
    {
        return !empty($queryParams['givewp-external-embed']) || !empty($queryParams['givewp-embed-id']);
    }

    /**
     * @since TBD
     */
    private function failDonation(Donation $donation): void
    {
        try {
            // Also runs for a failed donation, so a still active subscription is moved to pending.
            (new FailPaymentAttempt())($donation->id);
        } catch (Throwable $exception) {
            // The payment did fail, so the donor still goes to the Failure Page.
            Log::error('Gateway return: could not mark the donation as failed', [
                'donation' => $donation->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
