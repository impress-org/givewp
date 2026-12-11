<?php

namespace Give\PaymentGateways\Stripe\SecretKeys;

use Give\Framework\Support\Encryption;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;

/**
 * Handles Stripe secret keys that are stored encrypted but cannot be decrypted, for example after the
 * salts in wp-config.php changed on a site without GIVE_ENCRYPTION_KEY. Stripe is taken off the
 * donation forms that use such a key, and the admin is told to connect Stripe again.
 *
 * @since 4.21.0.1
 */
class UnreadableSecretKeys
{
    use FailsSafe;

    /**
     * Set once the email about unreadable keys is sent, and removed once every key is readable.
     *
     * @since 4.21.0.1
     */
    public const EMAIL_SENT_OPTION = 'givewp_stripe_unreadable_keys_email_sent';

    /**
     * Whether the secret key the form uses in the current mode is stored but cannot be decrypted.
     *
     * @since 4.21.0.1
     *
     * @param int $formId 0 for the global default account.
     */
    public static function isUnreadable($formId = 0): bool
    {
        return self::failSafe(
            static function () use ($formId) {
                $account = give_stripe_get_default_account((int)$formId);
                $field = give_is_test_mode() ? 'test_secret_key' : 'live_secret_key';

                return is_array($account) && Encryption::isEncrypted($account[$field] ?? null);
            },
            false
        );
    }

    /**
     * Removes the Stripe gateways from a form whose Stripe secret key cannot be decrypted. Filters
     * "give_enabled_payment_gateways" and "givewp_donation_form_enabled_gateways".
     *
     * @since 4.21.0.1
     *
     * @param mixed $gateways Gateways keyed by id.
     * @param mixed $formId
     *
     * @return mixed
     */
    public function removeStripeGateways($gateways, $formId = 0)
    {
        return self::failSafe(
            static function () use ($gateways, $formId) {
                if (!is_array($gateways) || !self::isUnreadable((int)$formId)) {
                    return $gateways;
                }

                $stripeGatewayIds = array_merge(
                    give_stripe_supported_payment_methods(),
                    [StripePaymentElementGateway::id()]
                );

                return array_diff_key($gateways, array_flip($stripeGatewayIds));
            },
            $gateways
        );
    }

    /**
     * Shows an admin notice and sends one email while any Stripe account has a secret key that
     * cannot be decrypted. Runs on "admin_init" for users who manage GiveWP settings, and on
     * "give_daily_scheduled_events".
     *
     * @since 4.21.0.1
     */
    public function notify(): void
    {
        if (!wp_doing_cron() && !current_user_can('manage_give_settings')) {
            return;
        }

        self::failSafe(
            function () {
                $accountNames = $this->unreadableAccountNames();

                if (!$accountNames) {
                    if (get_option(self::EMAIL_SENT_OPTION)) {
                        delete_option(self::EMAIL_SENT_OPTION);
                    }

                    return;
                }

                if (is_admin() && !wp_doing_cron()) {
                    give()->notices->register_notice(
                        [
                            'id' => 'givewp-stripe-unreadable-secret-keys',
                            'type' => 'error',
                            'dismissible' => false,
                            'description' => sprintf(
                                '%1$s <a href="%2$s">%3$s</a>',
                                esc_html($this->message($accountNames)),
                                esc_url(give_stripe_get_admin_settings_page_url()),
                                esc_html__('Go to the Stripe settings', 'give')
                            ),
                        ]
                    );
                }

                if (get_option(self::EMAIL_SENT_OPTION)) {
                    return;
                }

                update_option(self::EMAIL_SENT_OPTION, time(), false);

                wp_mail(
                    $this->recipient(),
                    sprintf(
                        /* translators: %s: Site name. */
                        __('[%s] GiveWP cannot read your Stripe connection', 'give'),
                        wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)
                    ),
                    $this->message($accountNames) . "\n\n" . give_stripe_get_admin_settings_page_url()
                );
            },
            null
        );
    }

    /**
     * @since 4.21.0.1
     *
     * @return string[]
     */
    private function unreadableAccountNames(): array
    {
        $names = [];

        foreach ((array)give_stripe_get_all_accounts() as $slug => $account) {
            if (!is_array($account)) {
                continue;
            }

            foreach (SecretKeyStorage::FIELDS as $field) {
                if (Encryption::isEncrypted($account[$field] ?? null)) {
                    $names[] = !empty($account['account_name']) ? (string)$account['account_name'] : (string)$slug;
                    break;
                }
            }
        }

        return $names;
    }

    /**
     * @since 4.21.0.1
     *
     * @param string[] $accountNames
     */
    private function message(array $accountNames): string
    {
        return sprintf(
            /* translators: %s: Comma-separated list of Stripe account names. */
            __(
                'GiveWP cannot read the saved connection of these Stripe accounts: %s. This happens when the security keys and salts in wp-config.php change, for example after copying the database from another site, or when the GIVE_ENCRYPTION_KEY setting in wp-config.php is changed or removed. Stripe is turned off on the donation forms that use them until you connect Stripe again, or enter the API keys again for accounts added with API keys.',
                'give'
            ),
            implode(', ', $accountNames)
        );
    }

    /**
     * The address WordPress sends fatal error emails to.
     *
     * @since 4.21.0.1
     */
    private function recipient(): string
    {
        if (defined('RECOVERY_MODE_EMAIL') && is_email(RECOVERY_MODE_EMAIL)) {
            return RECOVERY_MODE_EMAIL;
        }

        return (string)get_option('admin_email');
    }
}
