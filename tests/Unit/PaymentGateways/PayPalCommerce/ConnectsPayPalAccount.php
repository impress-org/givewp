<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce;

/**
 * @since TBD
 */
trait ConnectsPayPalAccount
{
    /**
     * Stores a connected sandbox account, as onboarding would.
     *
     * @since TBD
     */
    private function connectPayPalAccount(): void
    {
        update_option('give_paypal_commerce_sandbox_account', [
            'merchantId' => 'merchant@example.org',
            'merchantIdInPayPal' => 'MERCHANT123',
            'clientId' => 'client-id',
            'clientSecret' => 'client-secret',
            'token' => ['accessToken' => 'access-token'],
            'accountIsReady' => true,
            'supportsCustomPayments' => false,
            'accountCountry' => 'US',
        ]);
    }
}
