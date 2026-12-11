<?php

namespace Give\PaymentGateways\Stripe\SecretKeys;

use Give\Framework\Support\Encryption;
use Give_Cache_Setting;

/**
 * Stores the Stripe secret keys in the GiveWP settings encrypted and returns them decrypted.
 *
 * Each account in the "_give_stripe_get_all_accounts" setting holds a live and a test secret key.
 * For Stripe Connect accounts these are the OAuth access tokens. Sites that never ran the 2.7.0
 * update also keep a pair at the top level of the settings.
 *
 * A stored key that cannot be decrypted is kept as stored. Accounts are always saved as a whole
 * array, so returning it blank would save the blank over the stored key.
 *
 * @since 4.21.0.1
 */
class SecretKeyStorage
{
    use FailsSafe;

    /**
     * @since 4.21.0.1
     */
    public const ACCOUNTS_SETTING = '_give_stripe_get_all_accounts';

    /**
     * Names of the secret keys, in each account and at the top level of the settings.
     *
     * @since 4.21.0.1
     */
    public const FIELDS = ['live_secret_key', 'test_secret_key'];

    /**
     * Source of the primary key, from Encryption::primaryKeySource(), when encryptStoredKeys() last
     * prepared every stored key.
     *
     * @since 4.21.0.1
     */
    public const KEY_SOURCE_OPTION = 'givewp_stripe_secret_keys_key_source';

    /**
     * Start of the masked key that the account details request returns in place of a secret key.
     *
     * @since 4.21.0.1
     */
    public const MASK = '********';

    /**
     * Settings that the settings import never takes from the imported file.
     *
     * @since 4.21.0.1
     */
    private const HOST_SETTINGS = [
        self::ACCOUNTS_SETTING,
        '_give_stripe_default_account',
        'live_secret_key',
        'test_secret_key',
    ];

    /**
     * Returns the GiveWP settings with every secret key prepared for storage. Filters
     * "pre_update_option_give_settings", which update_option() also runs before it adds the option.
     *
     * @since 4.21.0.1
     *
     * @param mixed $settings       Settings about to be saved.
     * @param mixed $storedSettings Settings in the database.
     *
     * @return mixed
     */
    public function encryptSettings($settings, $storedSettings)
    {
        /*
         * Masked keys are restored first and without encryption, so the settings saved when encryption
         * fails never hold a mask in place of a key.
         */
        $settings = self::failSafe(
            function () use ($settings, $storedSettings) {
                return $this->mapKeys($settings, $storedSettings, [$this, 'unmaskKey']);
            },
            $settings
        );

        return self::failSafe(
            function () use ($settings, $storedSettings) {
                return $this->mapKeys($settings, $storedSettings, [$this, 'prepareKey']);
            },
            $settings
        );
    }

    /**
     * Returns the decrypted Stripe accounts. Filters "give_get_option__give_stripe_get_all_accounts".
     * A key that cannot be decrypted is returned as stored.
     *
     * @since 4.21.0.1
     *
     * @param mixed $accounts
     *
     * @return mixed
     */
    public function decryptAccounts($accounts)
    {
        return self::failSafe(
            function () use ($accounts) {
                if (!is_array($accounts)) {
                    return $accounts;
                }

                foreach ($accounts as $slug => $account) {
                    if (!is_array($account)) {
                        continue;
                    }

                    foreach (self::FIELDS as $field) {
                        if (isset($account[$field])) {
                            $accounts[$slug][$field] = $this->decryptKey($account[$field], $field);
                        }
                    }
                }

                return $accounts;
            },
            $accounts
        );
    }

    /**
     * Returns a secret key decrypted, or as stored when it is not encrypted or cannot be decrypted.
     * Also filters "give_get_option_live_secret_key" and "give_get_option_test_secret_key".
     *
     * @since 4.21.0.1
     *
     * @param mixed  $value
     * @param string $field "live_secret_key" or "test_secret_key".
     *
     * @return mixed
     */
    public function decryptKey($value, string $field)
    {
        return self::failSafe(
            static function () use ($value, $field) {
                if (!Encryption::isEncrypted($value)) {
                    return $value;
                }

                $plaintext = Encryption::decrypt($value, $field);

                return null === $plaintext ? $value : $plaintext;
            },
            $value
        );
    }

    /**
     * Returns the settings with the callback applied to every secret key, at the top level and in each
     * account. The callback receives the key, the stored key in the same place, and the field name.
     *
     * @since 4.21.0.1
     *
     * @param mixed $settings
     * @param mixed $storedSettings
     *
     * @return mixed
     */
    private function mapKeys($settings, $storedSettings, callable $callback)
    {
        if (!is_array($settings)) {
            return $settings;
        }

        $stored = is_array($storedSettings) ? $storedSettings : [];

        foreach (self::FIELDS as $field) {
            if (isset($settings[$field])) {
                $settings[$field] = $callback($settings[$field], $stored[$field] ?? null, $field);
            }
        }

        if (!isset($settings[self::ACCOUNTS_SETTING]) || !is_array($settings[self::ACCOUNTS_SETTING])) {
            return $settings;
        }

        $storedAccounts = isset($stored[self::ACCOUNTS_SETTING]) && is_array($stored[self::ACCOUNTS_SETTING])
            ? $stored[self::ACCOUNTS_SETTING]
            : [];

        foreach ($settings[self::ACCOUNTS_SETTING] as $slug => $account) {
            if (!is_array($account)) {
                continue;
            }

            $storedAccount = isset($storedAccounts[$slug]) && is_array($storedAccounts[$slug])
                ? $storedAccounts[$slug]
                : [];

            foreach (self::FIELDS as $field) {
                if (isset($account[$field])) {
                    $settings[self::ACCOUNTS_SETTING][$slug][$field] = $callback(
                        $account[$field],
                        $storedAccount[$field] ?? null,
                        $field
                    );
                }
            }
        }

        return $settings;
    }

    /**
     * Saves the GiveWP settings again when a secret key is stored in a form other than the one
     * encryptSettings() returns: without encryption, encrypted with a key that is no longer the
     * primary one, or encrypted while encryption is turned off. Runs on "admin_init" for users who
     * manage GiveWP settings, and on "give_daily_scheduled_events".
     *
     * @since 4.21.0.1
     */
    public function encryptStoredKeys(): void
    {
        if (!wp_doing_cron() && !current_user_can('manage_give_settings')) {
            return;
        }

        self::failSafe(
            function () {
                $settings = Give_Cache_Setting::get_option('give_settings', []);

                if (!is_array($settings) || !$settings || !$this->needsPreparing($settings)) {
                    return;
                }

                $prepared = $this->mapKeys($settings, $settings, [$this, 'prepareKey']);

                /* The marker is saved only once the stored keys match it, so a failed write is retried. */
                if ($prepared !== $settings && !update_option('give_settings', $prepared, false)) {
                    return;
                }

                if (Encryption::isEnabled()) {
                    update_option(self::KEY_SOURCE_OPTION, Encryption::primaryKeySource());
                }
            },
            null
        );
    }

    /**
     * Whether encryptStoredKeys() has work to do, decided from the prefixes of the stored keys and the
     * name of the key source alone, so the common case derives no key and decrypts nothing.
     *
     * @since 4.21.0.1
     */
    private function needsPreparing(array $settings): bool
    {
        $hasPlaintext = false;
        $hasEncrypted = false;

        foreach ($this->storedKeys($settings) as $value) {
            if (Encryption::isEncrypted($value)) {
                $hasEncrypted = true;
            } else {
                $hasPlaintext = true;
            }
        }

        if (!Encryption::isEnabled()) {
            return $hasEncrypted;
        }

        /*
         * Stored keys that all carry the prefix need encrypting again only when the primary key
         * source changed since the last pass, such as after GIVE_ENCRYPTION_KEY was defined.
         */
        return $hasPlaintext
            || ($hasEncrypted && get_option(self::KEY_SOURCE_OPTION) !== Encryption::primaryKeySource());
    }

    /**
     * Returns every non-empty secret key in the settings, at the top level and in each account.
     *
     * @since 4.21.0.1
     *
     * @return string[]
     */
    private function storedKeys(array $settings): array
    {
        $accounts = isset($settings[self::ACCOUNTS_SETTING]) && is_array($settings[self::ACCOUNTS_SETTING])
            ? $settings[self::ACCOUNTS_SETTING]
            : [];
        $keys = [];

        foreach (array_merge([$settings], $accounts) as $values) {
            foreach (self::FIELDS as $field) {
                if (is_array($values) && isset($values[$field]) && is_string($values[$field]) && '' !== $values[$field]) {
                    $keys[] = $values[$field];
                }
            }
        }

        return $keys;
    }

    /**
     * Returns the settings without the Stripe secret keys, for the settings export.
     *
     * @since 4.21.0.1
     */
    public function removeKeys(array $settings): array
    {
        unset($settings[self::ACCOUNTS_SETTING]);

        foreach (self::FIELDS as $field) {
            unset($settings[$field]);
        }

        return $settings;
    }

    /**
     * Returns the imported settings with the Stripe accounts of this site in place of the imported
     * ones. Filters "give_import_core_settings_data".
     *
     * @since 4.21.0.1
     *
     * @param mixed $settings     Settings about to be imported.
     * @param mixed $type         Import type, "merge" or "replace".
     * @param mixed $hostSettings Settings of this site before the import.
     *
     * @return mixed
     */
    public function keepHostKeys($settings, $type, $hostSettings)
    {
        if (!is_array($settings)) {
            return $settings;
        }

        foreach (self::HOST_SETTINGS as $name) {
            if (is_array($hostSettings) && array_key_exists($name, $hostSettings)) {
                $settings[$name] = $hostSettings[$name];
            } else {
                unset($settings[$name]);
            }
        }

        return $settings;
    }

    /**
     * Returns a secret key with all but its last four characters hidden. A key that cannot be
     * decrypted is hidden entirely.
     *
     * @since 4.21.0.1
     *
     * @param mixed $key
     */
    public static function mask($key): string
    {
        if (!is_string($key) || '' === $key) {
            return '';
        }

        return Encryption::isEncrypted($key) ? self::MASK : self::MASK . substr($key, -4);
    }

    /**
     * Returns a secret key in the form it is stored in.
     *
     * @since 4.21.0.1
     *
     * @param mixed  $value  Key about to be saved.
     * @param mixed  $stored Key in the database.
     * @param string $field  "live_secret_key" or "test_secret_key".
     *
     * @return mixed
     */
    private function prepareKey($value, $stored, string $field)
    {
        if (!is_string($value) || '' === $value) {
            return $value;
        }

        /* An encrypted value that cannot be decrypted never replaces a stored key that can be read. */
        if (
            Encryption::isEncrypted($value)
            && null === Encryption::decrypt($value, $field)
            && $this->isReadable($stored, $field)
        ) {
            $value = $stored;
        }

        if (!Encryption::isEnabled()) {
            return $this->decryptKey($value, $field);
        }

        if (Encryption::isEncrypted($value)) {
            return Encryption::reencrypt($value, $field) ?? $value;
        }

        /* Reusing the stored value when the key did not change keeps an unchanged save from writing. */
        if (Encryption::isEncrypted($stored) && Encryption::decrypt($stored, $field) === $value) {
            return Encryption::reencrypt($stored, $field) ?? $stored;
        }

        return Encryption::encrypt($value, $field) ?? $value;
    }

    /**
     * Returns the stored key in place of the masked key that the account details request returns.
     *
     * @since 4.21.0.1
     *
     * @param mixed $value  Key about to be saved.
     * @param mixed $stored Key in the database.
     *
     * @return mixed
     */
    private function unmaskKey($value, $stored)
    {
        if (!is_string($value) || 0 !== strpos($value, self::MASK)) {
            return $value;
        }

        return is_string($stored) ? $stored : '';
    }

    /**
     * Whether a stored key is set and either not encrypted or decrypts.
     *
     * @since 4.21.0.1
     *
     * @param mixed $value
     */
    private function isReadable($value, string $field): bool
    {
        return is_string($value)
            && '' !== $value
            && (!Encryption::isEncrypted($value) || null !== Encryption::decrypt($value, $field));
    }
}
