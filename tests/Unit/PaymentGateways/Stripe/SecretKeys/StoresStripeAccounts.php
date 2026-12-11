<?php

namespace Give\Tests\Unit\PaymentGateways\Stripe\SecretKeys;

use Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage;
use Give_Cache_Setting;

/**
 * @since 4.21.0.1
 */
trait StoresStripeAccounts
{
    /**
     * @since 4.21.0.1
     */
    private function account(array $overrides = []): array
    {
        return array_merge(
            [
                'type' => 'manual',
                'account_name' => 'Account 1',
                'account_slug' => 'account_1',
                'account_email' => '',
                'account_country' => '',
                'account_id' => 'acct_1',
                'live_secret_key' => 'sk_live_secret1234',
                'test_secret_key' => 'rk_test_secret5678',
                'live_publishable_key' => 'pk_live_publishable',
                'test_publishable_key' => 'pk_test_publishable',
                'statement_descriptor' => 'Test site',
            ],
            $overrides
        );
    }

    /**
     * The accounts as stored in the database.
     *
     * @since 4.21.0.1
     */
    private function storedAccounts(): array
    {
        return get_option('give_settings')[SecretKeyStorage::ACCOUNTS_SETTING];
    }

    /**
     * Stores the settings without running the option filters, like a site that saved them before
     * the keys were encrypted.
     *
     * @since 4.21.0.1
     */
    private function storeRawSettings(array $settings): void
    {
        global $wpdb;

        $wpdb->update($wpdb->options, ['option_value' => maybe_serialize($settings)], ['option_name' => 'give_settings']);
        wp_cache_delete('give_settings', 'options');
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('notoptions', 'options');
        Give_Cache_Setting::get_instance()->reload_plugin_settings('give_settings');
    }

    /**
     * @since 4.21.0.1
     */
    private function changeSalt(): void
    {
        add_filter(
            'salt',
            static function () {
                return 'a-different-salt';
            }
        );
    }
}
