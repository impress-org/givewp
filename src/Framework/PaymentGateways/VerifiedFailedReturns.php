<?php

namespace Give\Framework\PaymentGateways;

/**
 * The donations whose payment the provider reported as failed during this request. A receipt
 * reads them, so it says failed even when that could not be saved.
 *
 * @since TBD
 */
class VerifiedFailedReturns
{
    /**
     * @var bool[]
     */
    private $donationIds = [];

    /**
     * @since TBD
     */
    public function add(int $donationId): void
    {
        $this->donationIds[$donationId] = true;
    }

    /**
     * @since TBD
     */
    public function has(int $donationId): bool
    {
        return isset($this->donationIds[$donationId]);
    }
}
