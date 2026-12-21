<?php

namespace Give\Framework\PaymentGateways;

/**
 * The donations whose payment the provider reported as failed, but which could not be saved as
 * failed. Their receipt reads this, so it says failed on this and on later page loads.
 *
 * @since TBD
 */
class VerifiedFailedReturns
{
    private const META_KEY = '_give_verified_failed_payment';

    /**
     * @since TBD
     */
    public function add(int $donationId): void
    {
        give()->payment_meta->update_meta($donationId, self::META_KEY, '1');
    }

    /**
     * @since TBD
     */
    public function has(int $donationId): bool
    {
        return (bool)give()->payment_meta->get_meta($donationId, self::META_KEY, true);
    }
}
