<?php

namespace Give\Tests\Unit\PaymentGateways\Stripe\SecretKeys;

use Closure;
use Give\Framework\Support\Encryption;
use Give\PaymentGateways\Gateways\Stripe\Migrations\DeleteSettingsImportBackup;
use Give\PaymentGateways\Stripe\Models\AccountDetail;
use Give\PaymentGateways\Stripe\Repositories\Settings;
use Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage;
use Give\PaymentGateways\Stripe\SecretKeys\UnreadableSecretKeys;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\OverridesEncryptionConstants;
use Give_Core_Settings_Export;
use ReflectionFunction;
use ReflectionProperty;

/**
 * @since 4.21.0.1
 *
 * @covers \Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage
 */
final class SecretKeyStorageTest extends TestCase
{
    use OverridesEncryptionConstants;
    use StoresStripeAccounts;

    /**
     * @since 4.21.0.1
     */
    public function tearDown(): void
    {
        $this->restoreEncryptionConstants();
        remove_all_filters('salt');
        remove_filter('wp_doing_cron', '__return_true');
        delete_option(SecretKeyStorage::KEY_SOURCE_OPTION);
        unset($_POST['settings_export_excludes']);

        parent::tearDown();
    }

    /**
     * @since 4.21.0.1
     */
    public function testSavedKeysAreStoredEncryptedAndReadDecrypted(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);

        $stored = $this->storedAccounts()['account_1'];

        $this->assertStringStartsWith(Encryption::PREFIX, $stored['live_secret_key']);
        $this->assertStringStartsWith(Encryption::PREFIX, $stored['test_secret_key']);
        $this->assertSame('pk_live_publishable', $stored['live_publishable_key']);

        $account = give_stripe_get_all_accounts()['account_1'];

        $this->assertSame('sk_live_secret1234', $account['live_secret_key']);
        $this->assertSame('rk_test_secret5678', $account['test_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testUnchangedSaveKeepsTheStoredCiphertext(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        $before = $this->storedAccounts();

        $accounts = give_stripe_get_all_accounts();
        $this->assertFalse(give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts));

        $accounts['account_1']['account_name'] = 'Renamed';
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);
        $after = $this->storedAccounts();

        $this->assertSame('Renamed', $after['account_1']['account_name']);
        $this->assertSame($before['account_1']['live_secret_key'], $after['account_1']['live_secret_key']);
        $this->assertSame($before['account_1']['test_secret_key'], $after['account_1']['test_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testChangedKeyIsStoredEncrypted(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);

        $accounts = give_stripe_get_all_accounts();
        $accounts['account_1']['live_secret_key'] = 'rk_live_newkey9999';
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_1']['live_secret_key']);
        $this->assertSame('rk_live_newkey9999', give_stripe_get_all_accounts()['account_1']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testSavingTheMaskedKeyKeepsTheStoredKey(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);

        $accounts = give_stripe_get_all_accounts();
        $accounts['account_1']['live_secret_key'] = SecretKeyStorage::mask('sk_live_secret1234');
        $accounts['account_1']['test_secret_key'] = 'a value that is not masked';
        $accounts['account_1']['account_name'] = 'Renamed';
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $account = give_stripe_get_all_accounts()['account_1'];

        $this->assertSame('Renamed', $account['account_name']);
        $this->assertSame('sk_live_secret1234', $account['live_secret_key']);
        $this->assertSame('a value that is not masked', $account['test_secret_key']);
        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_1']['test_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testAnErrorWhileEncryptingFallsBackWithoutStoppingTheRequest(): void
    {
        give_update_option('_give_stripe_default_account', 'account_1');
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        $stored = $this->storedAccounts()['account_1']['live_secret_key'];
        $this->throwFromSalt();

        $accounts = give_stripe_get_all_accounts();
        $gateways = ['stripe' => [], 'offline' => []];

        $this->assertSame($stored, $accounts['account_1']['live_secret_key']);
        $this->assertSame('', give_stripe_get_secret_key());
        $this->assertSame(['offline' => []], give(UnreadableSecretKeys::class)->removeStripeGateways($gateways, 0));

        $accounts['account_2'] = $this->account(['account_slug' => 'account_2']);
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $this->assertSame($stored, $this->storedAccounts()['account_1']['live_secret_key']);
        $this->assertSame('sk_live_secret1234', $this->storedAccounts()['account_2']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testMaskedKeyIsNotSavedWhenEncryptionFails(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        $stored = $this->storedAccounts()['account_1']['live_secret_key'];
        $accounts = give_stripe_get_all_accounts();

        /* A constant name that is not a string makes key lookup throw inside the write filter. */
        $this->encryptionProperty('keyConstant')->setValue(null, []);

        $accounts['account_1']['live_secret_key'] = SecretKeyStorage::mask('sk_live_secret1234');
        $accounts['account_1']['account_name'] = 'Renamed';
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $this->assertSame('Renamed', $this->storedAccounts()['account_1']['account_name']);
        $this->assertSame($stored, $this->storedAccounts()['account_1']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testUnreadableValueNeverReplacesAReadableKey(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        $stored = $this->storedAccounts()['account_1']['live_secret_key'];

        $this->changeSalt();
        $unreadable = Encryption::encrypt('sk_live_othersite', 'live_secret_key');
        remove_all_filters('salt');

        $accounts = give_stripe_get_all_accounts();
        $accounts['account_1']['live_secret_key'] = $unreadable;
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $this->assertSame($stored, $this->storedAccounts()['account_1']['live_secret_key']);
        $this->assertSame('sk_live_secret1234', give_stripe_get_all_accounts()['account_1']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testEmptyKeyRemovesTheStoredKey(): void
    {
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);

        $accounts = give_stripe_get_all_accounts();
        $accounts['account_1']['test_secret_key'] = '';
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $this->assertSame('', give_stripe_get_all_accounts()['account_1']['test_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testUnreadableKeyIsReadAndSavedAsStored(): void
    {
        give_update_option('_give_stripe_default_account', 'account_1');
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        $stored = $this->storedAccounts()['account_1']['live_secret_key'];

        $this->changeSalt();

        $account = give_stripe_get_all_accounts()['account_1'];
        $this->assertSame($stored, $account['live_secret_key']);

        $model = AccountDetail::fromArray($account);
        $this->assertSame('', $model->secretKey('live'));
        $this->assertTrue($model->hasUnreadableSecretKey());

        $account['statement_descriptor'] = 'New descriptor';
        give(Settings::class)->updateStripeAccount(AccountDetail::fromArray($account));

        $this->assertSame($stored, $this->storedAccounts()['account_1']['live_secret_key']);
        $this->assertSame('New descriptor', $this->storedAccounts()['account_1']['statement_descriptor']);

        remove_all_filters('salt');

        $this->assertSame('sk_live_secret1234', give_stripe_get_all_accounts()['account_1']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testStoredPlaintextKeysAreEncryptedOnce(): void
    {
        $this->actAsAdmin();
        $this->storeLegacyPlaintextSettings();

        give(SecretKeyStorage::class)->encryptStoredKeys();

        $settings = get_option('give_settings');

        $this->assertStringStartsWith(Encryption::PREFIX, $settings[SecretKeyStorage::ACCOUNTS_SETTING]['account_1']['live_secret_key']);
        $this->assertStringStartsWith(Encryption::PREFIX, $settings['live_secret_key']);
        $this->assertStringStartsWith(Encryption::PREFIX, $settings['test_secret_key']);
        $this->assertSame('kept', $settings['other_setting']);
        $this->assertSame('sk_live_legacy1111', give_get_option('live_secret_key'));
        $this->assertSame('sk_test_legacy2222', give_get_option('test_secret_key'));
        $this->assertSame('sk_live_secret1234', give_stripe_get_all_accounts()['account_1']['live_secret_key']);
        $this->assertSame('salt', get_option(SecretKeyStorage::KEY_SOURCE_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testStoredKeysAreLeftAloneWithoutTheCapabilityOutsideCron(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));
        $this->storeLegacyPlaintextSettings();

        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertSame('sk_live_secret1234', $this->storedAccounts()['account_1']['live_secret_key']);

        wp_set_current_user(0);
        add_filter('wp_doing_cron', '__return_true');
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_1']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testEncryptedKeysNeedNoWriteAndNoKeyDerivation(): void
    {
        $this->actAsAdmin();
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        give(SecretKeyStorage::class)->encryptStoredKeys();
        $settings = get_option('give_settings');

        $derivedKeys = new ReflectionProperty(Encryption::class, 'derivedKeys');
        $derivedKeys->setAccessible(true);
        $derivedKeys->setValue(null, []);
        $writes = did_action('updated_option');

        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertSame([], $derivedKeys->getValue());
        $this->assertSame($writes, did_action('updated_option'));
        $this->assertSame($settings, get_option('give_settings'));
    }

    /**
     * @since 4.21.0.1
     */
    public function testStoredKeysAreEncryptedAgainWithTheKeyConstant(): void
    {
        $this->actAsAdmin();
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        give(SecretKeyStorage::class)->encryptStoredKeys();
        $withSalt = $this->storedAccounts()['account_1']['live_secret_key'];

        $this->defineEncryptionConstant('keyConstant', 'a-key-from-wp-config');
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->changeSalt();
        $stored = $this->storedAccounts()['account_1']['live_secret_key'];

        $this->assertNotSame($withSalt, $stored);
        $this->assertSame('sk_live_secret1234', Encryption::decrypt($stored, 'live_secret_key'));
        $this->assertSame('constant', get_option(SecretKeyStorage::KEY_SOURCE_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testDisableConstantRestoresPlaintextKeysUntilItIsRemoved(): void
    {
        $this->actAsAdmin();
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->defineEncryptionConstant('disableConstant', true);
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertSame('sk_live_secret1234', $this->storedAccounts()['account_1']['live_secret_key']);

        $accounts = give_stripe_get_all_accounts();
        $accounts['account_2'] = $this->account(['account_slug' => 'account_2']);
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $this->assertSame('sk_live_secret1234', $this->storedAccounts()['account_2']['live_secret_key']);

        $this->restoreEncryptionConstants();
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_1']['live_secret_key']);
        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_2']['live_secret_key']);
        $this->assertSame('sk_live_secret1234', give_stripe_get_all_accounts()['account_2']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testChangingTheKeyConstantKeepsTheUnreadableKeysAsStored(): void
    {
        $this->actAsAdmin();
        give_update_option('_give_stripe_default_account', 'account_1');
        $this->defineEncryptionConstant('keyConstant', 'the-first-key');
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        give(SecretKeyStorage::class)->encryptStoredKeys();
        $settings = get_option('give_settings');

        $this->defineEncryptionConstant('keyConstant', 'a-different-key');
        $this->changeSalt();
        $writes = did_action('update_option_give_settings');
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertSame($writes, did_action('update_option_give_settings'));
        $this->assertSame($settings, get_option('give_settings'));
        $this->assertTrue(UnreadableSecretKeys::isUnreadable());
        $this->assertSame('constant', get_option(SecretKeyStorage::KEY_SOURCE_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testRemovingTheKeyConstantKeepsTheUnreadableKeysAndUpdatesTheMarker(): void
    {
        $this->actAsAdmin();
        give_update_option('_give_stripe_default_account', 'account_1');
        $this->defineEncryptionConstant('keyConstant', 'the-first-key');
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        give(SecretKeyStorage::class)->encryptStoredKeys();
        $settings = get_option('give_settings');

        $this->restoreEncryptionConstants();
        $writes = did_action('update_option_give_settings');
        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertSame($writes, did_action('update_option_give_settings'));
        $this->assertSame($settings, get_option('give_settings'));
        $this->assertTrue(UnreadableSecretKeys::isUnreadable());
        $this->assertSame('salt', get_option(SecretKeyStorage::KEY_SOURCE_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testEncryptedKeysWithoutAMarkerGetOneWithoutAWrite(): void
    {
        $this->actAsAdmin();
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        delete_option(SecretKeyStorage::KEY_SOURCE_OPTION);
        $settings = get_option('give_settings');
        $writes = did_action('update_option_give_settings');

        give(SecretKeyStorage::class)->encryptStoredKeys();

        $this->assertSame($writes, did_action('update_option_give_settings'));
        $this->assertSame($settings, get_option('give_settings'));
        $this->assertSame('salt', get_option(SecretKeyStorage::KEY_SOURCE_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testStoredKeysAreEncryptedByTheDailyEventAndAdminPageLoads(): void
    {
        $this->storeLegacyPlaintextSettings();
        add_filter('wp_doing_cron', '__return_true');
        $this->runStorageCallbacks('give_daily_scheduled_events');
        remove_filter('wp_doing_cron', '__return_true');

        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_1']['live_secret_key']);

        $this->storeLegacyPlaintextSettings();
        wp_set_current_user(0);
        $this->runStorageCallbacks('admin_init');

        $this->assertSame('sk_live_secret1234', $this->storedAccounts()['account_1']['live_secret_key']);

        $this->actAsAdmin();
        $this->runStorageCallbacks('admin_init');

        $this->assertStringStartsWith(Encryption::PREFIX, $this->storedAccounts()['account_1']['live_secret_key']);
    }

    /**
     * Runs the callbacks that Hooks registered on the hook for SecretKeyStorage, and no others, since
     * firing every admin_init callback more than once is not possible in one test process.
     *
     * @since 4.21.0.1
     */
    private function runStorageCallbacks(string $hook): void
    {
        $ran = 0;

        foreach ($GLOBALS['wp_filter'][$hook]->callbacks as $callbacks) {
            foreach ($callbacks as $callback) {
                if (!$callback['function'] instanceof Closure) {
                    continue;
                }

                $variables = (new ReflectionFunction($callback['function']))->getStaticVariables();

                if (SecretKeyStorage::class === ($variables['class'] ?? null)) {
                    ($callback['function'])();
                    $ran++;
                }
            }
        }

        $this->assertSame(1, $ran, "SecretKeyStorage is hooked once on $hook");
    }

    /**
     * @since 4.21.0.1
     */
    private function throwFromSalt(): void
    {
        add_filter(
            'salt',
            static function () {
                throw new \RuntimeException('The salt cannot be read.');
            }
        );
    }

    /**
     * @since 4.21.0.1
     */
    private function actAsAdmin(): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    /**
     * @since 4.21.0.1
     */
    private function storeLegacyPlaintextSettings(): void
    {
        $this->storeRawSettings(
            array_merge(
                (array)get_option('give_settings', []),
                [
                    SecretKeyStorage::ACCOUNTS_SETTING => ['account_1' => $this->account()],
                    'live_secret_key' => 'sk_live_legacy1111',
                    'test_secret_key' => 'sk_test_legacy2222',
                    'other_setting' => 'kept',
                ]
            )
        );
    }

    /**
     * @since 4.21.0.1
     */
    public function testExportLeavesOutTheStripeKeys(): void
    {
        require_once GIVE_PLUGIN_DIR . 'includes/admin/tools/export/class-export.php';
        require_once GIVE_PLUGIN_DIR . 'includes/admin/tools/export/class-core-settings-export.php';

        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        give_update_option('_give_stripe_default_account', 'account_1');
        $this->storeRawSettings(
            array_merge(get_option('give_settings'), ['live_secret_key' => 'sk_live_legacy1111'])
        );

        ob_start();
        (new Give_Core_Settings_Export())->json_core_settings_export();
        $export = json_decode(ob_get_clean(), true);

        $this->assertIsArray($export);
        $this->assertArrayNotHasKey(SecretKeyStorage::ACCOUNTS_SETTING, $export);
        $this->assertArrayNotHasKey('live_secret_key', $export);
        $this->assertSame('account_1', $export['_give_stripe_default_account']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testImportKeepsTheStripeAccountsOfThisSite(): void
    {
        $host = [
            SecretKeyStorage::ACCOUNTS_SETTING => ['account_1' => $this->account()],
            '_give_stripe_default_account' => 'account_1',
            'currency' => 'USD',
        ];
        $imported = [
            SecretKeyStorage::ACCOUNTS_SETTING => ['other' => $this->account(['account_slug' => 'other'])],
            '_give_stripe_default_account' => 'other',
            'test_secret_key' => 'sk_test_fromtheotherside',
            'currency' => 'EUR',
        ];

        foreach (['merge', 'replace'] as $type) {
            $result = apply_filters('give_import_core_settings_data', $imported, $type, $host, []);

            $this->assertSame($host[SecretKeyStorage::ACCOUNTS_SETTING], $result[SecretKeyStorage::ACCOUNTS_SETTING]);
            $this->assertSame('account_1', $result['_give_stripe_default_account']);
            $this->assertArrayNotHasKey('test_secret_key', $result);
            $this->assertSame('EUR', $result['currency']);
        }
    }

    /**
     * @since 4.21.0.1
     */
    public function testMigrationDeletesTheSettingsImportBackup(): void
    {
        update_option('give_settings_old', ['live_secret_key' => 'sk_live_legacy1111'], false);

        (new DeleteSettingsImportBackup())->run();

        $this->assertFalse(get_option('give_settings_old'));
    }

    /**
     * @since 4.21.0.1
     */
    public function testMaskShowsOnlyTheLastFourCharacters(): void
    {
        $this->assertSame('********1234', SecretKeyStorage::mask('sk_live_secret1234'));
        $this->assertSame('********', SecretKeyStorage::mask(Encryption::PREFIX . 'abcd'));
        $this->assertSame('', SecretKeyStorage::mask(''));
    }
}
