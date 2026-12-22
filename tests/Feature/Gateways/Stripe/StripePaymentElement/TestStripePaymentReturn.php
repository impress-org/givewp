<?php

namespace Give\Tests\Feature\Gateways\Stripe\StripePaymentElement;

use Give\DonationForms\Models\DonationForm;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Database\DB;
use Give\Framework\PaymentGateways\Commands\SubscriptionComplete;
use Give\Framework\PaymentGateways\PaymentGatewayRegister;
use Give\Framework\PaymentGateways\SubscriptionModule;
use Give\Framework\PaymentGateways\Routes\GatewayRoute;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\Subscriptions\Models\Subscription;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\InterruptsRedirects;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\PaymentGateways\Stripe\Webhooks\Support\UsesFakeStripeApi;
use Stripe\Exception\ApiConnectionException;
use WPDieException;

/**
 * A donor coming back from Stripe through the signed route.
 *
 * @since TBD
 */
class TestStripePaymentReturn extends TestCase
{
    use InterruptsRedirects;
    use RefreshDatabase;
    use UsesFakeStripeApi;

    /* A page with a non-Latin address and a space in its query: both must survive the signed route. */
    private const SUCCESS_URL = 'https://example.org/%E5%AF%84%E4%BB%98/?utm_campaign=a%20b&receipt-id=1';
    private const FAILED_URL = 'https://example.org/%E5%AF%84%E4%BB%98/?utm_campaign=a%20b&givewp-event=donation-failed';

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        // wp_die() picks one of these handlers when an earlier test defined DOING_AJAX.
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler']);
        add_filter('wp_die_json_handler', [$this, 'get_wp_die_handler']);

        $this->addStripeAccount();

        $registrar = give(PaymentGatewayRegister::class);

        if (!$registrar->hasPaymentGateway(StripePaymentElementGateway::id())) {
            $registrar->registerGateway(StripePaymentElementGateway::class);
        }

        // The signed route only leads to pages of this site.
        add_filter('allowed_redirect_hosts', static function (array $hosts): array {
            $hosts[] = 'example.org';

            return $hosts;
        });
    }

    /**
     * @since TBD
     */
    private function addStripeAccount(): void
    {
        give_update_option('_give_stripe_get_all_accounts', ['account_1' => $this->makeAccount()->toArray()]);
        give_update_option('_give_stripe_default_account', 'account_1');
    }

    /**
     * @since TBD
     */
    public function tearDown(): void
    {
        $_GET = [];

        parent::tearDown();
    }

    /**
     * @since TBD
     *
     * @dataProvider intentStatusProvider
     */
    public function testShouldFollowThePaymentStatusInStripe(string $intentStatus, string $expectedUrl, string $expectedStatus)
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = $this->startPayment($donation);
        $this->stripe->queue(200, $this->intentBody($intentStatus));

        $this->assertSame($expectedUrl, $this->returnFromStripe($returnUrl));
        $this->assertSame($expectedStatus, Donation::find($donation->id)->status->getValue());
        $this->assertStringEndsWith('/v1/payment_intents/pi_returned', end($this->stripe->requests)['absUrl']);
    }

    /**
     * @since TBD
     */
    public function intentStatusProvider(): array
    {
        return [
            'failed' => ['requires_payment_method', self::FAILED_URL, DonationStatus::FAILED],
            'canceled' => ['canceled', self::FAILED_URL, DonationStatus::FAILED],
            'succeeded, the webhook completes it' => ['succeeded', self::SUCCESS_URL, DonationStatus::PROCESSING],
            'bank debit still processing' => ['processing', self::SUCCESS_URL, DonationStatus::PROCESSING],
            'voucher waiting for the donor' => ['requires_action', self::SUCCESS_URL, DonationStatus::PROCESSING],
        ];
    }

    /**
     * Stripe does not wait for the donor, so a settled donation costs no request.
     *
     * @since TBD
     *
     * @dataProvider settledStatusProvider
     */
    public function testShouldNotAskStripeAboutASettledDonation(string $status, string $expectedUrl)
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = $this->startPayment($donation);
        $this->settleWithoutHooks($donation, $status);
        $requestCount = count($this->stripe->requests);

        $this->assertSame($expectedUrl, $this->returnFromStripe($returnUrl));
        $this->assertCount($requestCount, $this->stripe->requests);
        $this->assertSame($status, Donation::find($donation->id)->status->getValue());
    }

    /**
     * @since TBD
     */
    public function settledStatusProvider(): array
    {
        return [
            'complete' => [DonationStatus::COMPLETE, self::SUCCESS_URL],
            'refunded' => [DonationStatus::REFUNDED, self::SUCCESS_URL],
            'failed by the webhook first' => [DonationStatus::FAILED, self::FAILED_URL],
        ];
    }

    /**
     * An unpaid intent costs one request, however often the link is opened.
     *
     * @since TBD
     */
    public function testShouldAskStripeOnceWhenAFailedReturnIsOpenedAgain()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = $this->startPayment($donation);
        $requestCount = count($this->stripe->requests);
        $this->stripe->queue(200, $this->intentBody('requires_payment_method'));

        $this->returnFromStripe($returnUrl);
        $this->assertSame(self::FAILED_URL, $this->returnFromStripe($returnUrl));

        $this->assertCount($requestCount + 1, $this->stripe->requests);
    }

    /**
     * @since TBD
     */
    public function testShouldLeaveTheDonationToTheWebhookWhenStripeCannotBeReached()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = $this->startPayment($donation);
        $this->stripe->queueException(new ApiConnectionException('Could not connect to Stripe'));

        $this->assertSame(self::SUCCESS_URL, $this->returnFromStripe($returnUrl));
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
        $this->assertSame(
            1,
            DB::table('give_log')->whereLike('data', '%Could not read the Stripe payment%')->count()
        );
    }

    /**
     * The SDK throws its own UnexpectedValueException when Stripe answers with something that is not JSON.
     *
     * @since TBD
     */
    public function testShouldSendTheDonorToTheReceiptWhenStripeAnswersWithABrokenResponse()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = $this->startPayment($donation);
        $this->stripe->queue(502, ['message' => 'Bad gateway']);

        $this->assertSame(self::SUCCESS_URL, $this->returnFromStripe($returnUrl));
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
    }

    /**
     * @since TBD
     */
    public function testShouldNotFailADonationOfAnotherGateway()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = $this->startPayment($donation);
        $donation->gatewayId = 'manual';
        $donation->save();

        $this->assertSame(self::SUCCESS_URL, $this->returnFromStripe($returnUrl));
        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
    }

    /**
     * @since TBD
     */
    public function testShouldGiveStripeThePlainSuccessUrlForAFormOnAnotherSite()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());

        $returnUrl = $this->startPayment($donation, 'https://another-site.example/donate/');

        $this->assertSame(self::SUCCESS_URL, $returnUrl);
    }

    /**
     * @since TBD
     *
     * @dataProvider signedArgProvider
     */
    public function testShouldRefuseAChangedReturnUrl(string $arg, string $value)
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $returnUrl = add_query_arg($arg, $value, $this->startPayment($donation));

        try {
            $this->returnFromStripe($returnUrl);
            $this->fail("The route accepted a changed $arg.");
        } catch (WPDieException $exception) {
            $this->assertStringContainsString('Forbidden', $exception->getMessage());
        }

        $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
    }

    /**
     * @since TBD
     */
    public function signedArgProvider(): array
    {
        return [
            'another donation' => ['donation-id', '999999'],
            'another success URL' => ['givewp-success-url', 'https%3A%2F%2Fevil.example'],
            'another failed URL' => ['givewp-failed-url', 'https%3A%2F%2Fevil.example'],
        ];
    }

    /**
     * @since TBD
     */
    public function testShouldOnlySupportSubscriptionsWhenAModuleIsAttached()
    {
        $this->assertFalse((new StripePaymentElementGateway())->supportsSubscriptions());
        $this->assertTrue((new StripePaymentElementGateway($this->fakeSubscriptionModule()))->supportsSubscriptions());
    }

    /**
     * The module hands Stripe whatever success URL it receives, so it must receive the signed route.
     *
     * @since TBD
     */
    public function testShouldGiveTheSubscriptionModuleTheSignedReturnUrl()
    {
        $module = $this->fakeSubscriptionModule();
        $gateway = new StripePaymentElementGateway($module);
        $donation = $this->createDonation(DonationStatus::PROCESSING());

        $gateway->createSubscription($donation, Subscription::factory()->createWithDonation(), [
            'stripeConnectedAccountId' => '',
            'stripePaymentMethod' => 'card',
            'stripePaymentMethodIsCreditCard' => true,
            'successUrl' => rawurlencode(self::SUCCESS_URL),
            'failedUrl' => rawurlencode(self::FAILED_URL),
        ]);

        $this->assertStringContainsString('give-gateway-method=handlePaymentReturn', $module->successUrl);
        $this->assertStringContainsString('give-route-signature=', $module->successUrl);
    }

    /**
     * @since TBD
     */
    private function fakeSubscriptionModule(): SubscriptionModule
    {
        return new class extends SubscriptionModule {
            public $successUrl;

            public function createSubscription($donation, $subscription, $gatewayData)
            {
                $this->successUrl = rawurldecode($gatewayData['successUrl']);

                return new SubscriptionComplete('txn', 'sub');
            }

            public function cancelSubscription($subscription)
            {
            }
        };
    }

    /**
     * Runs the gateway's createPayment() and returns the URL it gives to Stripe.
     *
     * @since TBD
     */
    private function startPayment(Donation $donation, string $failedUrl = self::FAILED_URL): string
    {
        $this->stripe->queue(200, ['id' => 'cus_1', 'object' => 'customer']);
        $this->stripe->queue(200, $this->intentBody('requires_payment_method'));

        $command = give(StripePaymentElementGateway::class)->createPayment($donation, [
            'stripeConnectedAccountId' => '',
            'stripePaymentMethod' => 'ideal',
            'stripePaymentMethodIsCreditCard' => false,
            'successUrl' => rawurlencode(self::SUCCESS_URL),
            'failedUrl' => rawurlencode($failedUrl),
        ]);

        return $command->data['returnUrl'];
    }

    /**
     * Opens the return URL with the args Stripe adds, and returns where the donor ends up.
     *
     * @since TBD
     */
    private function returnFromStripe(string $returnUrl): string
    {
        $returnUrl .= '&payment_intent=pi_returned&payment_intent_client_secret=secret&redirect_status=succeeded';
        parse_str(parse_url($returnUrl, PHP_URL_QUERY), $_GET);

        $location = $this->captureRedirect(static function () {
            (new GatewayRoute())();
        });

        // wp_redirect() does this after the filter that captureRedirect() uses.
        return wp_sanitize_redirect($location);
    }

    /**
     * Completing a Stripe donation runs hooks that call the real Stripe API, so the status is written
     * as the webhook leaves it.
     *
     * @since TBD
     */
    private function settleWithoutHooks(Donation $donation, string $status): void
    {
        global $wpdb;

        $wpdb->update($wpdb->posts, ['post_status' => $status], ['ID' => $donation->id]);
        clean_post_cache($donation->id);
    }

    /**
     * @since TBD
     */
    private function createDonation(DonationStatus $status): Donation
    {
        return Donation::factory()->create([
            'formId' => DonationForm::factory()->create()->id,
            'gatewayId' => StripePaymentElementGateway::id(),
            'gatewayTransactionId' => 'pi_returned',
            'status' => $status,
        ]);
    }

    /**
     * @since TBD
     */
    private function intentBody(string $status): array
    {
        return [
            'id' => 'pi_returned',
            'object' => 'payment_intent',
            'client_secret' => 'pi_returned_secret',
            'status' => $status,
        ];
    }
}
