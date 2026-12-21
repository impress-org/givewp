<?php

namespace Give\PaymentGateways\Gateways\Stripe\Actions;

use Give\Donations\Models\Donation;
use Give\Framework\Support\Encryption;

/**
 * The options to read a payment with the account and mode it was made with, whatever the site
 * and the form use now.
 *
 * @since TBD
 */
class GetDonationStripeRequestOptions
{
    /**
     * @since TBD
     *
     * @return array{stripe_account?: string, api_key?: string}
     */
    public function __invoke(Donation $donation): array
    {
        $account = $this->getAccount($donation);
        $secretKey = trim($account[$donation->mode->isLive() ? 'live_secret_key' : 'test_secret_key'] ?? '');

        return array_filter([
            'stripe_account' => trim($account['account_id'] ?? ''),
            // An encrypted value here could not be decrypted, so it is no key.
            'api_key' => Encryption::isEncrypted($secretKey) ? '' : $secretKey,
        ]);
    }

    /**
     * Falls back to the form's account when the donation's account is not saved or no longer connected.
     *
     * @since TBD
     */
    private function getAccount(Donation $donation): array
    {
        $accountSlug = give_get_meta($donation->id, '_give_stripe_account_slug', true);

        return give_stripe_get_all_accounts()[$accountSlug] ?? give_stripe_get_default_account($donation->formId);
    }
}
