<?php

namespace Give\Framework\PaymentGateways\Actions;

/**
 * @since TBD
 */
class GetPublishedFailurePageUrl
{
    /**
     * A filter may move the page to a host WordPress does not allow; such a URL is not used.
     *
     * @since TBD
     */
    public function __invoke(): ?string
    {
        $failurePageId = absint(give_get_option('failure_page'));

        if (!$failurePageId || get_post_status($failurePageId) !== 'publish') {
            return null;
        }

        return wp_validate_redirect(give_get_failed_transaction_uri(), '') ?: null;
    }
}
