<?php

namespace Give\Framework\PaymentGateways\Actions;

/**
 * @since TBD
 */
class RedirectDonorToFailurePage
{
    /**
     * Does nothing without a usable Failure Page: the donor stays on the receipt.
     *
     * @since TBD
     */
    public function __invoke(): void
    {
        $failurePageUrl = (new GetPublishedFailurePageUrl())();

        if (!$failurePageUrl) {
            return;
        }

        nocache_headers();
        wp_safe_redirect($failurePageUrl);
        exit;
    }
}
