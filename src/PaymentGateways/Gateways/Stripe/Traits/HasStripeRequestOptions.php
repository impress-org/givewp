<?php

namespace Give\PaymentGateways\Gateways\Stripe\Traits;

/**
 * @since TBD
 */
trait HasStripeRequestOptions
{
    /**
     * Build the options for a Stripe API request made with the account the form uses.
     *
     * @since TBD Moved to its own trait.
     * @since 4.20.0
     *
     * @param int|null $formId Form ID to determine the connected account
     *
     * @return array{stripe_account?: string, api_key?: string} The form's connected account and secret key, if set
     */
    protected function getStripeRequestOptions(?int $formId = null): array
    {
        if (!$formId) {
            return [];
        }

        $options = [];
        $connectedAccountId = give_stripe_get_connected_account_id($formId);

        if ($connectedAccountId) {
            $options['stripe_account'] = $connectedAccountId;
        }

        $secretKey = give_stripe_get_secret_key($formId);

        if ($secretKey) {
            $options['api_key'] = $secretKey;
        }

        return $options;
    }
}
