<?php

namespace Give\Tests\Unit\PaymentGateways\Stripe\SecretKeys;

use Give\DonationForms\Models\DonationForm;
use Give\Framework\Support\Encryption;
use Give\Helpers\Gateways\Stripe;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\PaymentGateways\Gateways\TestGateway\TestGateway;
use Give\PaymentGateways\Stripe\Controllers\GetStripeAccountDetailsController;
use Give\PaymentGateways\Stripe\Models\AccountDetail;
use Give\PaymentGateways\Stripe\Repositories\Settings;
use Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage;
use Give\PaymentGateways\Stripe\SecretKeys\UnreadableSecretKeys;
use Give\Tests\TestCase;
use WPDieException;

/**
 * @since 4.21.0.1
 *
 * @covers \Give\PaymentGateways\Stripe\SecretKeys\UnreadableSecretKeys
 */
final class UnreadableSecretKeysTest extends TestCase
{
    use StoresStripeAccounts;

    /**
     * @since 4.21.0.1
     */
    public function setUp(): void
    {
        parent::setUp();

        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        give_update_option('_give_stripe_default_account', 'account_1');
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, ['account_1' => $this->account()]);
        reset_phpmailer_instance();
    }

    /**
     * @since 4.21.0.1
     */
    public function tearDown(): void
    {
        remove_all_filters('salt');
        delete_option(UnreadableSecretKeys::EMAIL_SENT_OPTION);
        unset($_POST['account_slug']);

        parent::tearDown();
    }

    /**
     * @since 4.21.0.1
     */
    public function testReadableKeyKeepsStripeConfiguredAndOnTheForms(): void
    {
        $gateways = ['stripe' => [], StripePaymentElementGateway::id() => [], 'offline' => []];

        $this->assertFalse(UnreadableSecretKeys::isUnreadable());
        $this->assertTrue(Stripe::isAccountConfigured());
        $this->assertSame('rk_test_secret5678', give_stripe_get_secret_key());
        $this->assertSame($gateways, apply_filters('give_enabled_payment_gateways', $gateways, 0, 2));
    }

    /**
     * @since 4.21.0.1
     */
    public function testUnreadableKeyTurnsStripeOffOnTheForms(): void
    {
        $this->changeSalt();

        $gateways = ['stripe' => [], 'stripe_checkout' => [], StripePaymentElementGateway::id() => [], 'offline' => []];

        $this->assertTrue(UnreadableSecretKeys::isUnreadable());
        $this->assertFalse(Stripe::isAccountConfigured());
        $this->assertSame('', give_stripe_get_secret_key());
        $this->assertSame(['offline' => []], apply_filters('give_enabled_payment_gateways', $gateways, 0, 2));
        $this->assertSame(['offline' => []], give(UnreadableSecretKeys::class)->removeStripeGateways($gateways, 0));
        $this->assertTrue(has_filter('givewp_donation_form_enabled_gateways'));
    }

    /**
     * @since 4.21.0.1
     */
    public function testFormWithItsOwnUnreadableAccountLosesStripeWhileOtherFormsKeepIt(): void
    {
        $this->changeSalt();
        $unreadable = Encryption::encrypt('sk_test_formaccount', 'test_secret_key');
        remove_all_filters('salt');

        $accounts = give_stripe_get_all_accounts();
        $accounts['account_2'] = $this->account(['account_slug' => 'account_2', 'test_secret_key' => $unreadable]);
        give_update_option(SecretKeyStorage::ACCOUNTS_SETTING, $accounts);

        $form = DonationForm::factory()->create();
        $otherForm = DonationForm::factory()->create();
        give_update_meta($form->id, 'give_stripe_per_form_accounts', 'enabled');
        give_update_meta($form->id, '_give_stripe_default_account', 'account_2');
        $gateways = [
            StripePaymentElementGateway::id() => give(StripePaymentElementGateway::class),
            TestGateway::id() => give(TestGateway::class),
        ];

        $this->assertFalse(UnreadableSecretKeys::isUnreadable());
        $this->assertTrue(UnreadableSecretKeys::isUnreadable($form->id));
        $this->assertSame(
            [TestGateway::id()],
            array_keys(apply_filters('givewp_donation_form_enabled_gateways', $gateways, $form->id))
        );
        $this->assertSame(
            [StripePaymentElementGateway::id(), TestGateway::id()],
            array_keys(apply_filters('givewp_donation_form_enabled_gateways', $gateways, $otherForm->id))
        );
    }

    /**
     * @since 4.21.0.1
     */
    public function testUnreadableKeySendsOneEmailUntilItIsReadableAgain(): void
    {
        $this->changeSalt();

        give(UnreadableSecretKeys::class)->notify();
        give(UnreadableSecretKeys::class)->notify();

        $mailer = tests_retrieve_phpmailer_instance();
        $this->assertStringContainsString('Account 1', $mailer->get_sent(0)->body);
        $this->assertFalse($mailer->get_sent(1));
        $this->assertNotFalse(get_option(UnreadableSecretKeys::EMAIL_SENT_OPTION));

        remove_all_filters('salt');
        give(UnreadableSecretKeys::class)->notify();

        $this->assertFalse(get_option(UnreadableSecretKeys::EMAIL_SENT_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testNoEmailWithoutTheCapabilityOutsideCron(): void
    {
        $this->changeSalt();
        wp_set_current_user(self::factory()->user->create(['role' => 'subscriber']));

        give(UnreadableSecretKeys::class)->notify();

        $this->assertFalse(tests_retrieve_phpmailer_instance()->get_sent(0));
        $this->assertFalse(get_option(UnreadableSecretKeys::EMAIL_SENT_OPTION));
    }

    /**
     * @since 4.21.0.1
     */
    public function testReadableKeysSendNoEmail(): void
    {
        give(UnreadableSecretKeys::class)->notify();

        $this->assertFalse(tests_retrieve_phpmailer_instance()->get_sent(0));
    }

    /**
     * @since 4.21.0.1
     */
    public function testConnectingAnAccountAgainReplacesItsUnreadableKeys(): void
    {
        $this->changeSalt();

        give(Settings::class)->addNewStripeAccount(
            AccountDetail::fromArray(
                $this->account(['live_secret_key' => 'sk_live_reconnected', 'test_secret_key' => 'sk_test_reconnected'])
            )
        );

        $account = give_stripe_get_all_accounts()['account_1'];

        $this->assertSame('sk_live_reconnected', $account['live_secret_key']);
        $this->assertSame('sk_test_reconnected', $account['test_secret_key']);
        $this->assertFalse(UnreadableSecretKeys::isUnreadable());
    }

    /**
     * @since 4.21.0.1
     */
    public function testAccountDetailsResponseMasksTheSecretKeys(): void
    {
        $response = $this->requestAccountDetails();

        $this->assertTrue($response['success']);
        $this->assertSame('********1234', $response['data']['live_secret_key']);
        $this->assertSame('********5678', $response['data']['test_secret_key']);
        $this->assertSame('pk_live_publishable', $response['data']['live_publishable_key']);
        $this->assertSame('Account 1', $response['data']['account_name']);
    }

    /**
     * @since 4.21.0.1
     */
    public function testAccountDetailsResponseHidesAnUnreadableKey(): void
    {
        $this->changeSalt();

        $response = $this->requestAccountDetails();

        $this->assertSame('********', $response['data']['live_secret_key']);
    }

    /**
     * @since 4.21.0.1
     */
    private function requestAccountDetails(): array
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $_POST['account_slug'] = 'account_1';
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);

        ob_start();

        try {
            give(GetStripeAccountDetailsController::class)();
        } catch (WPDieException $exception) {
            // wp_send_json_success() ends the request.
        } finally {
            $output = ob_get_clean();
        }

        return json_decode($output, true);
    }
}
