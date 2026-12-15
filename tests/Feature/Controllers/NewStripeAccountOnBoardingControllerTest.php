<?php

namespace Give\Tests\Feature\Controllers;

use Give\DonationForms\Models\DonationForm;
use Give\Donations\Models\Donation;
use Give\PaymentGateways\Stripe\Admin\AccountManagerSettingField;
use Give\PaymentGateways\Stripe\Controllers\NewStripeAccountOnBoardingController;
use Give\PaymentGateways\Stripe\Repositories\Settings;
use Give\PaymentGateways\Stripe\StripeConnectState;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\InterruptsRedirects;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\PaymentGateways\Stripe\Webhooks\Support\UsesFakeStripeApi;
use Give_Cache_Setting;
use Give_Notices;

class NewStripeAccountOnBoardingControllerTest extends TestCase
{
    use RefreshDatabase;
    use InterruptsRedirects;
    use UsesFakeStripeApi;

    /**
     * @var string|null
     */
    private $requestUri;

    private const SETTINGS_PAGE = 'edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=stripe-settings';

    /**
     * @var NewStripeAccountOnBoardingController
     */
    private $newStripeAccountOnBoardingController;

    /**
     * @throws \ReflectionException
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->newStripeAccountOnBoardingController = give(NewStripeAccountOnBoardingController::class);
        $this->canProcessRequestOnCurrentPageMethod = (new \ReflectionObject(
            $this->newStripeAccountOnBoardingController
        ))->getMethod('canProcessRequestOnCurrentPage');
        $this->canProcessRequestOnCurrentPageMethod->setAccessible(true);

        $this->removeStripeAccounts();

        $this->registeredNotices()->setValue(null, []);
        $this->requestUri = $_SERVER['REQUEST_URI'] ?? null;
        $this->actingAsSettingsManager();
    }

    /**
     * @since 4.21.0.2
     */
    public function tearDown(): void
    {
        $_GET = [];
        $_SERVER['REQUEST_URI'] = $this->requestUri;

        parent::tearDown();
    }

    public function testShouldReturnTrueForV2DonationFomEditPage(): void
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();
        $url = "wp-admin/post.php?post=$form->id&action=edit&give_tab=stripe_form_account_options";
        $result = $this->canProcessRequestOnCurrentPageMethod->invokeArgs(
            $this->newStripeAccountOnBoardingController,
            [$url]
        );
        $this->assertTrue($result);
    }

    public function testShouldReturnTrueGlobalStripeSettingPage(): void
    {
        $url = 'wp-admin/edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=stripe-settings';
        $result = $this->canProcessRequestOnCurrentPageMethod->invokeArgs(
            $this->newStripeAccountOnBoardingController,
            [$url]
        );
        $this->assertTrue($result);
    }

    public function testShouldReturnFalseOtherPage(): void
    {
        $url = 'wp-admin/edit.php?post_type=give_forms&page=give-settings&tab=gateways&section=paypal-settings';
        $result = $this->canProcessRequestOnCurrentPageMethod->invokeArgs(
            $this->newStripeAccountOnBoardingController,
            [$url]
        );
        $this->assertFalse($result);

        /** @var Donation $donation */
        $donation = Donation::factory()->create();
        $url = "wp-admin/post.php?post=$donation->id&action=edit&give_tab=stripe_form_account_options";
        $result = $this->canProcessRequestOnCurrentPageMethod->invokeArgs(
            $this->newStripeAccountOnBoardingController,
            [$url]
        );
        $this->assertFalse($result);
    }

    /**
     * @since 4.21.0.2
     */
    public function testConnectsTheAccountWhenTheStateMatches(): void
    {
        $state = StripeConnectState::get();
        $this->assertSame($state, StripeConnectState::get());

        $this->stripe->queue(200, $this->accountBody());

        $location = $this->captureRedirect(function () use ($state) {
            $this->returnFromStripe(self::SETTINGS_PAGE, $state);
        });

        $this->assertStringContainsString('stripe_account=connected', $location);
        $this->assertArrayHasKey('acct_returned', give_stripe_get_all_accounts());
        $this->assertSame('acct_returned', give_get_option('_give_stripe_default_account'));
        $this->assertNotSame($state, StripeConnectState::get());
    }

    /**
     * @since 4.21.0.2
     */
    public function testRejectsAReturnWithoutAState(): void
    {
        StripeConnectState::get();

        $this->returnFromStripe(self::SETTINGS_PAGE, null);

        $this->assertNothingConnected();
    }

    /**
     * @since 4.21.0.2
     */
    public function testRejectsAReturnWithTheWrongState(): void
    {
        StripeConnectState::get();

        $this->returnFromStripe(self::SETTINGS_PAGE, 'not-the-state');

        $this->assertNothingConnected();
    }

    /**
     * @since 4.21.0.2
     */
    public function testRejectsTheStateOfAnotherUser(): void
    {
        $otherUsersState = StripeConnectState::get();

        $this->actingAsSettingsManager();
        StripeConnectState::get();

        $this->returnFromStripe(self::SETTINGS_PAGE, $otherUsersState);

        $this->assertNothingConnected();
    }

    /**
     * @since 4.21.0.2
     */
    public function testRejectsAStateThatWasAlreadyUsed(): void
    {
        $state = StripeConnectState::get();
        $this->stripe->queue(200, $this->accountBody());

        $this->captureRedirect(function () use ($state) {
            $this->returnFromStripe(self::SETTINGS_PAGE, $state);
        });

        $this->removeStripeAccounts();
        $this->stripe->requests = [];

        $this->returnFromStripe(self::SETTINGS_PAGE, $state);

        $this->assertNothingConnected();
    }

    /**
     * @since 4.21.0.2
     */
    public function testUsesTheStateOnceEvenWhenTheConnectionFails(): void
    {
        $state = StripeConnectState::get();
        $this->stripe->queue(404, $this->errorBody('invalid_request_error', 'No such account'));

        $this->returnFromStripe(self::SETTINGS_PAGE, $state);

        $this->assertSame([], give_stripe_get_all_accounts());
        $this->assertFalse(StripeConnectState::consume($state));
    }

    /**
     * @since 4.21.0.2
     */
    public function testAsksTheAdminToConnectAgainWhenAStripeReturnFailsTheCheck(): void
    {
        StripeConnectState::get();

        $this->returnFromStripe(self::SETTINGS_PAGE, 'not-the-state');

        $this->assertArrayHasKey('give-stripe-connect-state-error', $this->registeredNotices()->getValue());
    }

    /**
     * @since 4.21.0.2
     */
    public function testShowsNoNoticeOnAnOrdinaryPageLoad(): void
    {
        $_GET = [];
        $_SERVER['REQUEST_URI'] = '/wp-admin/' . self::SETTINGS_PAGE;

        give(NewStripeAccountOnBoardingController::class)();

        $this->assertArrayNotHasKey('give-stripe-connect-state-error', $this->registeredNotices()->getValue());
    }

    /**
     * @since 4.21.0.2
     */
    public function testConnectsTheAccountToTheFormWhenTheStateMatches(): void
    {
        $form = DonationForm::factory()->create();
        $state = StripeConnectState::get();
        $this->stripe->queue(200, $this->accountBody());

        $location = $this->captureRedirect(function () use ($form, $state) {
            $this->returnFromStripe($this->formPage($form->id), $state, $form->id);
        });

        $this->assertStringContainsString("post=$form->id", $location);
        $this->assertSame('acct_returned', Settings::getDefaultStripeAccountSlugForDonationForm($form->id));
        $this->assertSame('enabled', give()->form_meta->get_meta($form->id, 'give_stripe_per_form_accounts', true));
    }

    /**
     * @since 4.21.0.2
     */
    public function testRejectsAFormReturnWithTheWrongState(): void
    {
        $form = DonationForm::factory()->create();
        StripeConnectState::get();

        $this->returnFromStripe($this->formPage($form->id), 'not-the-state', $form->id);

        $this->assertNothingConnected();
        $this->assertEmpty(Settings::getDefaultStripeAccountSlugForDonationForm($form->id));
        $this->assertEmpty(give()->form_meta->get_meta($form->id, 'give_stripe_per_form_accounts', true));
    }

    /**
     * @since 4.21.0.2
     */
    public function testConnectButtonSendsTheStateInTheReturnUrl(): void
    {
        $markup = give(AccountManagerSettingField::class)->getStripeConnectButtonMarkup();

        preg_match('/href="([^"]+)"/', $markup, $href);
        parse_str((string)wp_parse_url(html_entity_decode($href[1]), PHP_URL_QUERY), $connectArgs);
        parse_str((string)wp_parse_url($connectArgs['return_url'], PHP_URL_QUERY), $returnArgs);

        $this->assertSame(StripeConnectState::get(), $returnArgs[StripeConnectState::QUERY_ARG]);
    }

    /**
     * @since 4.21.0.2
     */
    private function actingAsSettingsManager(): void
    {
        $user = self::factory()->user->create_and_get(['role' => 'administrator']);
        $user->add_cap('manage_give_settings');
        wp_set_current_user($user->ID);
    }

    /**
     * Clears the accounts. The settings cache is reloaded first because it can still hold accounts that an
     * earlier test saved and the database rollback removed.
     *
     * @since 4.21.0.2
     */
    private function removeStripeAccounts(): void
    {
        Give_Cache_Setting::get_instance()->reload_plugin_settings('give_settings');

        give_delete_option('_give_stripe_get_all_accounts');
        give_delete_option('_give_stripe_default_account');
    }

    /**
     * The admin notices registered during the request.
     *
     * @since 4.21.0.2
     */
    private function registeredNotices(): \ReflectionProperty
    {
        $notices = new \ReflectionProperty(Give_Notices::class, 'notices');
        $notices->setAccessible(true);

        return $notices;
    }

    /**
     * @since 4.21.0.2
     */
    private function formPage(int $formId): string
    {
        return "post.php?post=$formId&action=edit&give_tab=stripe_form_account_options";
    }

    /**
     * Runs the controller as if Stripe had sent the admin back to the page with an account's keys.
     *
     * @since 4.21.0.2
     */
    private function returnFromStripe(string $page, ?string $state, int $formId = 0): void
    {
        $_GET = [
            'stripe_publishable_key' => 'pk_live_returned',
            'stripe_publishable_key_test' => 'pk_test_returned',
            'stripe_user_id' => 'acct_returned',
            'stripe_access_token' => 'sk_live_returned',
            'stripe_access_token_test' => 'sk_test_returned',
            'connected' => '1',
        ];

        if ($formId) {
            $_GET['post'] = (string)$formId;
        }

        if (null !== $state) {
            $_GET[StripeConnectState::QUERY_ARG] = $state;
        }

        $_SERVER['REQUEST_URI'] = '/wp-admin/' . $page . '&' . http_build_query($_GET);

        give(NewStripeAccountOnBoardingController::class)();
    }

    /**
     * @since 4.21.0.2
     */
    private function assertNothingConnected(): void
    {
        $this->assertSame([], give_stripe_get_all_accounts());
        $this->assertEmpty(give_get_option('_give_stripe_default_account'));
        $this->assertSame([], $this->stripe->requests);
    }

    /**
     * An account as the Stripe API returns it.
     *
     * @since 4.21.0.2
     */
    private function accountBody(): array
    {
        return [
            'id' => 'acct_returned',
            'object' => 'account',
            'email' => 'returned@example.com',
            'country' => 'US',
            'business_profile' => ['name' => 'Returned account'],
            'settings' => [
                'dashboard' => ['display_name' => 'Returned account'],
                'payments' => ['statement_descriptor' => 'RETURNED'],
            ],
        ];
    }
}
