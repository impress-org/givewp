<?php

namespace Give\ServiceProviders;

use Give\Controller\PayPalWebhooks;
use Give\Framework\Migrations\MigrationsRegister;
use Give\Helpers\Hooks;
use Give\PaymentGateways\Gateways\PayPalStandard\Migrations\RemovePayPalIPNVerificationSetting;
use Give\PaymentGateways\Gateways\PayPalStandard\Migrations\SetPayPalStandardGatewayId;
use Give\PaymentGateways\PayPalCommerce\AccountAdminNotices;
use Give\PaymentGateways\PayPalCommerce\AdvancedCardFields;
use Give\PaymentGateways\PayPalCommerce\AjaxRequestHandler;
use Give\PaymentGateways\PayPalCommerce\DonationDetailsPage;
use Give\PaymentGateways\PayPalCommerce\DonationFormPaymentMethod;
use Give\PaymentGateways\PayPalCommerce\Models\MerchantDetail;
use Give\PaymentGateways\PayPalCommerce\onBoardingRedirectHandler;
use Give\PaymentGateways\PayPalCommerce\PayPalClient;
use Give\PaymentGateways\PayPalCommerce\RefreshToken;
use Give\PaymentGateways\PayPalCommerce\RefundPaymentHandler;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Repositories\PayPalAuth;
use Give\PaymentGateways\PayPalCommerce\Repositories\Settings;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\PaymentGateways\PayPalCommerce\ScriptLoader;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookChecker;
use Give\PaymentGateways\PayPalCommerce\Webhooks\WebhookRegister;
use Give\PaymentGateways\PaypalSettingPage;
use Give\PaymentGateways\Stripe\Admin\AccountManagerSettingField;
use Give\PaymentGateways\Stripe\Admin\CreditCardSettingField;
use Give\PaymentGateways\Stripe\Admin\WebhookSettingsFields;
use Give\PaymentGateways\Stripe\ApplicationFee;
use Give\PaymentGateways\Stripe\Controllers\DisconnectStripeAccountController;
use Give\PaymentGateways\Stripe\Controllers\GetStripeAccountDetailsController;
use Give\PaymentGateways\Stripe\Controllers\NewStripeAccountOnBoardingController;
use Give\PaymentGateways\Stripe\Controllers\SetDefaultStripeAccountController;
use Give\PaymentGateways\Stripe\DonationFormElements;
use Give\PaymentGateways\Stripe\DonationFormSettingPage;
use Give\PaymentGateways\Stripe\Repositories\AccountDetail as AccountDetailRepository;
use Give\PaymentGateways\Stripe\SecretKeys\SecretKeyStorage;
use Give\PaymentGateways\Stripe\SecretKeys\UnreadableSecretKeys;
use Give\PaymentGateways\Stripe\Webhooks\Controllers\EnsureWebhookEndpointsController;
use Give\PaymentGateways\Stripe\Webhooks\Controllers\ManageWebhookEndpointsController;
use Give\PaymentGateways\Stripe\Webhooks\WebhookHealthMonitor;

/**
 * Class PaymentGateways
 *
 * The Service Provider for loading the Payment Gateways
 *
 * @since 2.8.0
 */
class PaymentGateways implements ServiceProvider
{
    /**
     * Array of SettingPage classes to be bootstrapped
     *
     * @var string[]
     */
    private $gatewaySettingsPages = [
        PaypalSettingPage::class,
    ];

    /**
     * @since 4.1.0 changed BN code to GiveWP_SP_PPCPV2
     * @inheritDoc
     */
    public function register()
    {
        give()->bind(
            'PAYPAL_COMMERCE_ATTRIBUTION_ID',
            static function () {
                return 'GiveWP_SP_PPCPV2';
            }
        ); // storage

        give()->singleton(PayPalWebhooks::class);
        give()->singleton(Webhooks::class);
        give()->singleton(DonationFormElements::class);
        give()->singleton(
            ApplicationFee::class,
            function () {
                return new ApplicationFee(
                    give(AccountDetailRepository::class)->getAccountDetail(
                        give_stripe_get_connected_account_options()['stripe_account']
                    )
                );
            }
        );

        $this->registerPayPalCommerceClasses();
    }

    /**
     * @since 4.21.0.1 Register the Stripe secret key hooks.
     * @since 4.20.0 Register the Stripe webhook setup hooks.
     *
     * @inheritDoc
     */
    public function boot()
    {
        add_action('admin_init', [$this, 'handleSellerOnBoardingRedirect']);
        add_action('give-settings_start', [$this, 'registerPayPalSettingPage']);
        Hooks::addFilter('give_form_html_tags', DonationFormElements::class, 'addFormHtmlTags', 99);
        Hooks::addAction('wp_ajax_give_stripe_set_account_default', SetDefaultStripeAccountController::class);
        Hooks::addAction('wp_ajax_disconnect_stripe_account', DisconnectStripeAccountController::class);
        Hooks::addAction('wp_ajax_give_stripe_account_get_details', GetStripeAccountDetailsController::class);
        Hooks::addAction('admin_init', NewStripeAccountOnBoardingController::class);
        Hooks::addFilter('give_metabox_form_data_settings', DonationFormSettingPage::class, '__invoke', 10, 2);

        $this->registerMigrations();
        $this->registerStripeCustomFields();
        $this->registerStripeWebhookHooks();
        $this->registerStripeSecretKeyHooks();
        $this->registerPayPalCommerceHooks();
    }

    /**
     * Handle seller on boarding redirect.
     *
     * @since 2.8.0
     */
    public function handleSellerOnBoardingRedirect()
    {
        if( current_user_can('manage_give_settings') ) {
            give(onBoardingRedirectHandler::class)->boot();
        }
    }

    /**
     * Register all payment gateways setting pages with GiveWP.
     *
     * @since 2.8.0
     */
    public function registerPayPalSettingPage()
    {
        foreach ($this->gatewaySettingsPages as $page) {
            give()->make($page)->boot();
        }
    }

    /**
     * Registers the classes for the PayPal Commerce gateway
     *
     * @since 2.8.0
     */
    private function registerPayPalCommerceClasses()
    {
        give()->singleton(AdvancedCardFields::class);
        give()->singleton(PayPalClient::class);
        give()->singleton(RefreshToken::class);
        give()->singleton(AjaxRequestHandler::class);
        give()->singleton(ScriptLoader::class);
        give()->singleton(WebhookRegister::class);
        give()->singleton(Webhooks::class);
        give()->singleton(PayPalClient::class);
        give()->singleton(MerchantDetails::class);
        give()->singleton(PayPalAuth::class);
        give()->singleton(Settings::class);

        give()->singleton(
            MerchantDetail::class,
            static function () {
                /** @var MerchantDetails $repository */
                $repository = give(MerchantDetails::class);

                return $repository->getDetails();
            }
        );

        give()->resolving(
            MerchantDetails::class,
            static function (MerchantDetails $details) {
                $details->setMode(give_is_test_mode() ? 'sandbox' : 'live');
            }
        );

        give()->resolving(
            Webhooks::class,
            static function (Webhooks $repository) {
                $repository->setMode(give_is_test_mode() ? 'sandbox' : 'live');
            }
        );

        give()->resolving(
            Settings::class,
            static function (Settings $repository) {
                $repository->setMode(give_is_test_mode() ? 'sandbox' : 'live');
            }
        );

        give()->resolving(
            PayPalClient::class,
            static function (PayPalClient $object) {
                $object->setMode(give_is_test_mode() ? 'sandbox' : 'live');
            }
        );
    }

    /**
     * Register migrations
     *
     * @since 2.9.1
     */
    private function registerMigrations()
    {
        /* @var MigrationsRegister $migrationRegisterer */
        $migrationRegisterer = give(MigrationsRegister::class);

        $migrationRegisterer->addMigration(SetPayPalStandardGatewayId::class);
        $migrationRegisterer->addMigration(RemovePayPalIPNVerificationSetting::class);
    }

    /**
     * @since 2.13.0
     */
    private function registerStripeCustomFields()
    {
        Hooks::addAction('give_admin_field_stripe_account_manager', AccountManagerSettingField::class, 'handle');
        Hooks::addAction('give_admin_field_stripe_credit_card_format', CreditCardSettingField::class, 'handle', 10, 2);
    }

    /**
     * Register the hooks that set up Stripe webhook endpoints and check their health.
     *
     * @since 4.20.0
     */
    private function registerStripeWebhookHooks()
    {
        Hooks::addAction(
            'wp_ajax_' . EnsureWebhookEndpointsController::ACTION,
            EnsureWebhookEndpointsController::class
        );
        Hooks::addAction(
            'wp_ajax_' . ManageWebhookEndpointsController::ACTION,
            ManageWebhookEndpointsController::class
        );
        /* 11 runs after Give_Stripe_Admin_Settings::register_settings() creates the webhooks group at 10. */
        Hooks::addFilter('give_get_settings_gateways', WebhookSettingsFields::class, 'addFields', 11);
        Hooks::addAction(
            'give_admin_field_' . WebhookSettingsFields::SETUP_FIELD_TYPE,
            WebhookSettingsFields::class,
            'renderSetupField'
        );
        Hooks::addAction('give_daily_scheduled_events', WebhookHealthMonitor::class);
    }

    /**
     * Register the hooks that store the Stripe secret keys encrypted and handle keys that cannot be decrypted.
     *
     * @since 4.21.0.1
     */
    private function registerStripeSecretKeyHooks()
    {
        Hooks::addFilter('pre_update_option_give_settings', SecretKeyStorage::class, 'encryptSettings', 10, 2);
        Hooks::addFilter(
            'give_get_option_' . SecretKeyStorage::ACCOUNTS_SETTING,
            SecretKeyStorage::class,
            'decryptAccounts'
        );

        foreach (SecretKeyStorage::FIELDS as $field) {
            Hooks::addFilter("give_get_option_{$field}", SecretKeyStorage::class, 'decryptKey', 10, 2);
        }

        Hooks::addAction('admin_init', SecretKeyStorage::class, 'encryptStoredKeys');
        Hooks::addAction('give_daily_scheduled_events', SecretKeyStorage::class, 'encryptStoredKeys');
        /* 1001 runs after give_import_core_settings_merge_data() at 1000. */
        Hooks::addFilter('give_import_core_settings_data', SecretKeyStorage::class, 'keepHostKeys', 1001, 3);

        Hooks::addFilter('give_enabled_payment_gateways', UnreadableSecretKeys::class, 'removeStripeGateways', 99, 2);
        Hooks::addFilter(
            'givewp_donation_form_enabled_gateways',
            UnreadableSecretKeys::class,
            'removeStripeGateways',
            99,
            2
        );
        Hooks::addAction('admin_init', UnreadableSecretKeys::class, 'notify');
        Hooks::addAction('give_daily_scheduled_events', UnreadableSecretKeys::class, 'notify');
    }

    /**
     * Register action/filter hooks for paypal commerce.
     *
     * @since 2.19.0
     */
    private function registerPayPalCommerceHooks()
    {
        Hooks::addAction(
            'wp_ajax_give_paypal_commerce_user_on_boarded',
            AjaxRequestHandler::class,
            'onBoardedUserAjaxRequestHandler'
        );
        Hooks::addAction(
            'wp_ajax_give_paypal_commerce_get_partner_url',
            AjaxRequestHandler::class,
            'onGetPartnerUrlAjaxRequestHandler'
        );
        Hooks::addAction(
            'wp_ajax_give_paypal_commerce_disconnect_account',
            AjaxRequestHandler::class,
            'removePayPalAccount'
        );
        Hooks::addAction(
            'wp_ajax_give_paypal_commerce_forget_webhook',
            AjaxRequestHandler::class,
            'forgetPreviousWebhook'
        );
        Hooks::addAction('wp_ajax_give_paypal_commerce_create_order', AjaxRequestHandler::class, 'createOrder');
        Hooks::addAction(
            'wp_ajax_give_paypal_commerce_onboarding_trouble_notice',
            AjaxRequestHandler::class,
            'onBoardingTroubleNotice'
        );
        Hooks::addAction('wp_ajax_nopriv_give_paypal_commerce_create_order', AjaxRequestHandler::class, 'createOrder');
        Hooks::addAction('wp_ajax_give_paypal_commerce_approve_order', AjaxRequestHandler::class, 'approveOrder');
        Hooks::addAction(
            'wp_ajax_nopriv_give_paypal_commerce_approve_order',
            AjaxRequestHandler::class,
            'approveOrder'
        );

        Hooks::addAction('wp_ajax_give_paypal_commerce_update_order_amount', AjaxRequestHandler::class,
            'updateOrderAmount');
        Hooks::addAction(
            'wp_ajax_nopriv_give_paypal_commerce_update_order_amount',
            AjaxRequestHandler::class,
            'updateOrderAmount'
        );

        Hooks::addAction('admin_enqueue_scripts', ScriptLoader::class, 'loadAdminScripts');
        Hooks::addAction('wp_enqueue_scripts', ScriptLoader::class, 'loadPublicAssets');
        Hooks::addAction('give_pre_form_output', DonationFormPaymentMethod::class, 'handle');

        Hooks::addAction('give_paypal_commerce_refresh_sandbox_token', RefreshToken::class, 'cronJobRefreshToken');
        Hooks::addAction('give_paypal_commerce_refresh_live_token', RefreshToken::class, 'cronJobRefreshToken');

        Hooks::addAction('admin_init', AccountAdminNotices::class, 'displayNotices');
        Hooks::addFilter(
            'give_payment_details_transaction_id-paypal-commerce',
            DonationDetailsPage::class,
            'getPayPalPaymentUrl'
        );

        Hooks::addAction('give_update_edited_donation', RefundPaymentHandler::class, 'refundPayment');
        Hooks::addAction('admin_notices', RefundPaymentHandler::class, 'showPaymentRefundFailureNotice');
        Hooks::addAction(
            'give_view_donation_details_totals_after',
            RefundPaymentHandler::class,
            'optInForRefundFormField'
        );

        Hooks::addAction('admin_init', WebhookChecker::class, 'checkWebhookCriteria');
    }
}
