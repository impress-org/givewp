<?php

namespace Give\Tests\Unit\PaymentGateways\Gateways\Stripe;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationMode;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\PaymentGateways\Actions\FindFailedGatewayReturn;
use Give\PaymentGateways\Gateways\Stripe\Actions\FindStripeAuthenticationReturnedDonation;
use Give\PaymentGateways\Gateways\Stripe\Actions\HasPaymentIntentFailed;
use Give\PaymentGateways\Gateways\Stripe\CheckoutGateway;
use Give\PaymentGateways\Gateways\Stripe\CreditCardGateway;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions\FindPaymentElementReturnedDonation;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give\Tests\Unit\PaymentGateways\Stripe\Webhooks\Support\UsesFakeStripeApi;
use Stripe\PaymentIntent;

/**
 * @since TBD
 */
class TestStripeReturns extends TestCase
{
    use HasMockStripeAccounts;
    use RefreshDatabase;
    use UsesFakeStripeApi;

    private const INTENT_ID = 'pi_returned';

    /**
     * Donations of Stripe gateways read the Stripe account when they are inserted.
     *
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->addMockStripeAccounts();
    }

    /**
     * @since TBD
     */
    public function testShouldFindAPaymentElementReturn()
    {
        $donation = $this->createStripeDonation(StripePaymentElementGateway::id());

        foreach (['receipt-id', 'givewp-receipt-id'] as $receiptParam) {
            $found = (new FindPaymentElementReturnedDonation())([
                'payment_intent' => self::INTENT_ID,
                $receiptParam => $donation->purchaseKey,
                'redirect_status' => 'failed',
            ]);

            $this->assertSame($donation->id, $found->id);
        }
    }

    /**
     * @since TBD
     *
     * @dataProvider ignoredPaymentElementReturnProvider
     */
    public function testShouldIgnoreOtherPaymentElementReturns(array $overrides)
    {
        $donation = $this->createStripeDonation(StripePaymentElementGateway::id());
        $queryParams = array_merge(
            ['payment_intent' => self::INTENT_ID, 'receipt-id' => $donation->purchaseKey],
            $overrides
        );

        $this->assertNull((new FindPaymentElementReturnedDonation())($queryParams));
    }

    /**
     * @since TBD
     */
    public function ignoredPaymentElementReturnProvider(): array
    {
        return [
            'succeeded' => [['redirect_status' => 'succeeded']],
            'wrong payment intent' => [['payment_intent' => 'pi_other']],
            'wrong receipt' => [['receipt-id' => 'unknown']],
            'array payment intent' => [['payment_intent' => [self::INTENT_ID]]],
            'array receipt' => [['receipt-id' => ['unknown']]],
            'no payment intent' => [['payment_intent' => '']],
        ];
    }

    /**
     * @since TBD
     */
    public function testShouldFindACardAuthenticationReturn()
    {
        $donation = $this->createStripeDonation(CreditCardGateway::id());

        $found = (new FindStripeAuthenticationReturnedDonation())([
            'payment_intent' => self::INTENT_ID,
            'source_type' => 'card',
        ]);

        $this->assertSame($donation->id, $found->id);
    }

    /**
     * Stripe documents only the PaymentIntent parameters for this return.
     *
     * @since TBD
     */
    public function testShouldFindACardAuthenticationReturnWithoutASourceType()
    {
        $donation = $this->createStripeDonation(CreditCardGateway::id());

        $found = (new FindStripeAuthenticationReturnedDonation())(['payment_intent' => self::INTENT_ID]);

        $this->assertSame($donation->id, $found->id);
    }

    /**
     * @since TBD
     */
    public function testShouldIgnoreACardAuthenticationReturnWithoutAPaymentIntent()
    {
        $action = new FindStripeAuthenticationReturnedDonation();

        $this->assertNull($action([]));
        $this->assertNull($action(['payment_intent' => '']));
        $this->assertNull($action(['payment_intent' => [self::INTENT_ID]]));
    }

    /**
     * @since TBD
     */
    public function testShouldIgnoreACardAuthenticationReturnThatSucceeded()
    {
        $this->createStripeDonation(CreditCardGateway::id());

        $this->assertNull((new FindStripeAuthenticationReturnedDonation())([
            'payment_intent' => self::INTENT_ID,
            'redirect_status' => 'succeeded',
        ]));
    }

    /**
     * Popup Checkout pays with the card code but the donation keeps the Checkout gateway id.
     *
     * @since TBD
     */
    public function testShouldFindACheckoutPopupReturn()
    {
        $donation = $this->createStripeDonation(CheckoutGateway::id(), DonationStatus::FAILED());
        $this->stripe->queue(200, ['id' => self::INTENT_ID, 'object' => 'payment_intent', 'status' => 'canceled']);

        $found = (new FindFailedGatewayReturn())(['payment_intent' => self::INTENT_ID, 'source_type' => 'card']);

        $this->assertSame($donation->id, $found->id);
    }

    /**
     * The site can change its mode or a form its account while the donor is away.
     *
     * @since TBD
     */
    public function testShouldCheckThePaymentWithTheAccountAndModeOfTheDonation()
    {
        $accounts = give_get_option('_give_stripe_get_all_accounts');
        $accounts['account_1']['account_id'] = 'acct_of_the_donation';
        $accounts['account_1']['live_secret_key'] = 'sk_live_of_the_donation';
        give_update_option('_give_stripe_get_all_accounts', $accounts);
        $donation = $this->createStripeDonation(CreditCardGateway::id());
        $donation->mode = DonationMode::LIVE();
        $donation->save();
        give_update_meta($donation->id, '_give_stripe_account_slug', 'account_1');
        $this->stripe->queue(200, ['id' => self::INTENT_ID, 'object' => 'payment_intent', 'status' => 'canceled']);

        (new HasPaymentIntentFailed())(Donation::find($donation->id));

        $this->assertSame('Bearer sk_live_of_the_donation', $this->stripe->header(0, 'Authorization'));
        $this->assertSame('acct_of_the_donation', $this->stripe->header(0, 'Stripe-Account'));
    }

    /**
     * @since TBD
     *
     * @dataProvider paymentIntentProvider
     */
    public function testShouldTellWhetherAPaymentAttemptFailed(string $status, bool $hasError, bool $expected)
    {
        $paymentIntent = PaymentIntent::constructFrom([
            'id' => self::INTENT_ID,
            'status' => $status,
            'last_payment_error' => $hasError ? ['code' => 'payment_intent_authentication_failure'] : null,
        ]);

        $action = new class($paymentIntent) extends HasPaymentIntentFailed {
            private $paymentIntent;

            public function __construct(PaymentIntent $paymentIntent)
            {
                $this->paymentIntent = $paymentIntent;
            }

            protected function retrievePaymentIntent(Donation $donation): PaymentIntent
            {
                return $this->paymentIntent;
            }
        };

        $this->assertSame($expected, $action($this->createStripeDonation(CreditCardGateway::id())));
    }

    /**
     * @since TBD
     */
    public function paymentIntentProvider(): array
    {
        return [
            'canceled' => ['canceled', false, true],
            'failed attempt' => ['requires_payment_method', true, true],
            'not attempted yet' => ['requires_payment_method', false, false],
            'succeeded' => ['succeeded', false, false],
            'processing' => ['processing', false, false],
            'requires action' => ['requires_action', true, false],
        ];
    }

    /**
     * @since TBD
     */
    private function createStripeDonation(string $gatewayId, ?DonationStatus $status = null): Donation
    {
        return Donation::factory()->create([
            'gatewayId' => $gatewayId,
            'gatewayTransactionId' => self::INTENT_ID,
            'status' => $status ?? DonationStatus::PROCESSING(),
        ]);
    }
}
