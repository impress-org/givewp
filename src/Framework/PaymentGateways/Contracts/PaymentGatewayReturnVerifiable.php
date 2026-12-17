<?php

namespace Give\Framework\PaymentGateways\Contracts;

use Exception;
use Give\Donations\Models\Donation;

/**
 * For gateways that send the donor to the same URL whether the payment worked or not.
 *
 * @internal Only the core Stripe gateways use it. Make it public once add-ons need it.
 *
 * @since TBD
 */
interface PaymentGatewayReturnVerifiable
{
    /**
     * Cheap check that runs on front-end requests: return null unless the query clearly is a
     * return from this gateway that may have failed.
     *
     * @since TBD
     */
    public function findReturnedDonation(array $queryParams): ?Donation;

    /**
     * Ask the payment provider; never trust the query string.
     *
     * @since TBD
     *
     * @throws Exception
     */
    public function hasPaymentAttemptFailed(Donation $donation): bool;
}
