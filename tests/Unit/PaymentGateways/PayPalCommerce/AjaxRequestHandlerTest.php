<?php

namespace Give\Tests\Unit\PaymentGateways\PayPalCommerce;

use Give\DonationForms\Models\DonationForm;
use Give\Donations\ValueObjects\DonationType;
use Give\PaymentGateways\Gateways\TestGateway\TestGateway;
use Give\PaymentGateways\PayPalCommerce\AjaxRequestHandler;
use Give\PaymentGateways\PayPalCommerce\Models\MerchantDetail;
use Give\PaymentGateways\PayPalCommerce\Models\WebhookConfig;
use Give\PaymentGateways\PayPalCommerce\RefreshToken;
use Give\PaymentGateways\PayPalCommerce\Repositories\MerchantDetails;
use Give\PaymentGateways\PayPalCommerce\Repositories\PayPalAuth;
use Give\PaymentGateways\PayPalCommerce\Repositories\Settings;
use Give\PaymentGateways\PayPalCommerce\Repositories\Webhooks;
use Give\PaymentGateways\PayPalCommerce\Repositories\PayPalOrder;
use Give\PaymentGateways\PayPalCommerce\Repositories\PreviousWebhooks;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give_Helper_Form;
use PHPUnit\Framework\MockObject\MockObject;
use WPDieException;

/**
 * The frontend ajax endpoints are registered on wp_ajax_nopriv behind a page-rendered nonce, so
 * anything they refuse must be refused before PayPal is called. PayPalOrder is mocked; a call that
 * reaches it on a rejected request is the failure these tests exist to catch.
 *
 * @since 4.16.7.1
 *
 * @covers \Give\PaymentGateways\PayPalCommerce\AjaxRequestHandler
 */
class AjaxRequestHandlerTest extends TestCase
{
    use ConnectsPayPalAccount;
    use RefreshDatabase;

    /**
     * @var PayPalOrder|MockObject
     */
    private $payPalOrder;

    /**
     * @since 4.16.7.1
     */
    public function setUp(): void
    {
        parent::setUp();

        // wp_send_json_* calls wp_die() only when wp_doing_ajax() is true.
        add_filter('wp_doing_ajax', '__return_true');

        // Priority 11 so give_die()'s priority-10 handlers are overridden and wp_die() stays catchable.
        add_filter('wp_die_ajax_handler', [$this, 'get_wp_die_handler'], 11);
        add_filter('wp_die_json_handler', [$this, 'get_wp_die_handler'], 11);
        add_filter('wp_die_handler', [$this, 'get_wp_die_handler'], 11);

        add_filter('give_get_option_gateways', static function ($gateways) {
            return array_merge($gateways, [TestGateway::id() => true]);
        });

        add_filter('give_default_gateway', static function () {
            return TestGateway::id();
        });

        $this->payPalOrder = $this->createMock(PayPalOrder::class);
        give()->instance(PayPalOrder::class, $this->payPalOrder);

        give_clear_errors();
    }

    /**
     * @since 4.16.7.1
     */
    public function tearDown(): void
    {
        give()->forgetInstance(PayPalOrder::class);

        $_POST = [];
        $_GET = [];

        give_clear_errors();

        parent::tearDown();
    }

    /**
     * @since TBD
     */
    public function testDisconnectKeepingEventsRemembersTheWebhook(): void
    {
        $previous = $this->createMock(PreviousWebhooks::class);
        $previous->expects($this->once())->method('add')->with('WH-1', 'merchant@example.org');
        $previous->expects($this->never())->method('remove');
        $webhooks = $this->webhooksWithStoredConfig($previous);
        $webhooks->expects($this->never())->method('deleteWebhook');

        $this->assertDisconnected($this->disconnect($webhooks, 'true'));
    }

    /**
     * @since TBD
     */
    public function testDisconnectWithoutEventsDropsOnlyThisWebhook(): void
    {
        $previous = $this->createMock(PreviousWebhooks::class);
        $previous->expects($this->once())->method('remove')->with('WH-1');
        $previous->expects($this->never())->method('add');
        $webhooks = $this->webhooksWithStoredConfig($previous);
        $webhooks->expects($this->once())->method('deleteWebhook');

        $this->assertDisconnected($this->disconnect($webhooks, 'false'));
    }

    /**
     * @since TBD
     */
    public function testTheWebhookIsDroppedEvenWhenPayPalRefusesTheDelete(): void
    {
        $previous = $this->createMock(PreviousWebhooks::class);
        $previous->expects($this->once())->method('remove')->with('WH-1');
        $webhooks = $this->webhooksWithStoredConfig($previous);
        $webhooks->method('deleteWebhook')->willThrowException(new \Exception('already deleted'));

        $response = $this->disconnect($webhooks, 'false');

        $this->assertFalse($response['success']);
        $this->assertSame('already deleted', $response['data']['error']);
        $this->assertNotFalse(get_option('give_paypal_commerce_sandbox_account'));
    }

    /**
     * @since TBD
     *
     * @return Webhooks|MockObject
     */
    private function webhooksWithStoredConfig(PreviousWebhooks $previous)
    {
        $webhooks = $this->createMock(Webhooks::class);
        $webhooks->method('getWebhookConfig')->willReturn(new WebhookConfig('WH-1', 'https://example.org', []));
        $webhooks->method('previous')->willReturn($previous);

        return $webhooks;
    }

    /**
     * Built directly, because the container already holds a shared AjaxRequestHandler.
     *
     * @since TBD
     */
    private function disconnect(Webhooks $webhooks, string $keepWebhooks): array
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $this->connectPayPalAccount();
        $_POST = ['mode' => 'sandbox', 'keep-webhooks' => $keepWebhooks];
        $_REQUEST['_ajax_nonce'] = wp_create_nonce('give_paypal_commerce_disconnect_account');

        $handler = new AjaxRequestHandler(
            $webhooks,
            give(MerchantDetail::class),
            clone give(MerchantDetails::class),
            clone give(RefreshToken::class),
            clone give(Settings::class),
            give(PayPalAuth::class)
        );

        try {
            return $this->invokeAndCatchWpDie(static function () use ($handler) {
                $handler->removePayPalAccount();
            });
        } finally {
            unset($_REQUEST['_ajax_nonce']);
        }
    }

    /**
     * @since TBD
     */
    private function assertDisconnected(array $response): void
    {
        $this->assertTrue($response['success']);
        $this->assertFalse(get_option('give_paypal_commerce_sandbox_account'));
    }

    /**
     * @since 4.16.7.1
     */
    public function testCreateOrderCreatesPayPalOrderForValidV3Request(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(25);
        $_POST = $this->v3Request($form);

        $orderData = null;
        $this->payPalOrder->expects($this->once())
            ->method('createOrder')
            ->willReturnCallback(static function (array $data) use (&$orderData) {
                $orderData = $data;

                return 'ORDER123';
            });

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertTrue($response['success']);
        $this->assertSame('ORDER123', $response['data']['id']);
        $this->assertSame($form->id, $orderData['formId']);
        $this->assertSame('25', $orderData['donationAmount']);
    }

    /**
     * @since 4.19.0
     */
    public function testCreateOrderDescribesV3OrderWithSelectedLevel(): void
    {
        $levels = $this->describedLevels();
        $levelId = array_key_last($levels);
        $amount = (string)$levels[$levelId]['value'];
        $form = $this->createV3FormWithDescribedLevels($levels);

        $_POST = $this->v3Request($form, [
            'levelId' => (string)$levelId,
            'amount' => $amount,
            'give-amount' => $amount,
        ]);

        $orderData = $this->createOrderAndCaptureData();

        $this->assertSame("{$form->title} - {$levels[$levelId]['label']}", $orderData['formTitle']);
    }

    /**
     * @since 4.19.0
     */
    public function testCreateOrderDescribesV3CustomAmountOrderWithFormTitleOnly(): void
    {
        $levels = $this->describedLevels();
        $customAmount = (string)(max(array_column($levels, 'value')) + 1);
        $form = $this->createV3FormWithDescribedLevels($levels);

        $_POST = $this->v3Request($form, [
            'levelId' => 'custom',
            'amount' => $customAmount,
            'give-amount' => $customAmount,
        ]);

        $orderData = $this->createOrderAndCaptureData();

        $this->assertSame($form->title, $orderData['formTitle']);
    }

    /**
     * @since 4.16.7.1
     */
    public function testCreateOrderRejectsV3AmountBelowFormMinimumBeforeCallingPayPal(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(25);
        $_POST = $this->v3Request($form, ['amount' => '0.5', 'give-amount' => '0.5']);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertFalse($response['success']);
        $this->assertStringContainsString('25', $response['data']['error']);
    }

    /**
     * The total PayPal charges ("give-amount", fee recovery included) can never be less than the
     * amount the form validated.
     *
     * @since 4.16.7.1
     */
    public function testCreateOrderRejectsV3TotalBelowValidatedAmount(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(1);
        $_POST = $this->v3Request($form, ['amount' => '25', 'give-amount' => '0.5']);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertFalse($response['success']);
        $this->assertSame('Invalid donation amount.', $response['data']['error']);
    }

    /**
     * The form layer only validates fields present in the request, so the handler itself has to
     * insist the validated amount is there at all.
     *
     * @since 4.16.7.1
     */
    public function testCreateOrderRejectsV3RequestWithoutValidatedAmount(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(25);
        $_POST = $this->v3Request($form);
        unset($_POST['amount']);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertFalse($response['success']);
        $this->assertSame('Invalid donation amount.', $response['data']['error']);
    }

    /**
     * Posting the complete form values means the honeypot rule runs on this endpoint too.
     *
     * @since 4.16.7.1
     */
    public function testCreateOrderRejectsV3RequestWithFilledHoneypot(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(1);
        $_POST = $this->v3Request($form, ['donationBirthday' => '1970-01-01']);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertFalse($response['success']);
    }

    /**
     * @since 4.16.7.1
     */
    public function testCreateOrderRejectsV2AmountBelowFormMinimumBeforeCallingPayPal(): void
    {
        $formId = $this->createV2FormWithCustomAmountMinimum(25);
        $_POST = $this->v2Request($formId, ['give-amount' => '0.5']);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertFalse($response['success']);
        $this->assertStringContainsString('minimum donation amount', $response['data']['error']);
    }

    /**
     * The v2 form posts its PayPal-hosted card inputs (empty on the smart-buttons path); the legacy
     * validator must not require them on this endpoint.
     *
     * @since 4.16.7.1
     */
    public function testCreateOrderDoesNotRequireLocalCardFieldsForV2Forms(): void
    {
        $formId = $this->createV2FormWithCustomAmountMinimum(1);
        $_POST = $this->v2Request($formId, ['card_name' => '']);

        $this->payPalOrder->expects($this->once())->method('createOrder')->willReturn('ORDER123');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertTrue($response['success']);

        $requiredFields = apply_filters(
            'give_donation_form_required_fields',
            ['give_email' => [], 'card_name' => [], 'card_number' => [], 'card_cvc' => [], 'card_expiry' => []],
            $formId
        );

        $this->assertSame(['give_email'], array_keys($requiredFields));
    }

    /**
     * The form's maximum applies to the donation amount, as on the donate route; a fee recovery
     * total above it still reaches PayPal.
     *
     * @since 4.19.2
     */
    public function testCreateOrderAcceptsV2FeeTotalAboveFormMaximum(): void
    {
        $maximum = 100;
        $fee = 5;
        $formId = $this->createV2FormWithCustomAmountMaximum($maximum);
        $_POST = $this->v2Request($formId, ['give-amount' => (string)$maximum]);

        add_filter('give_donation_total', static function ($amount) use ($fee) {
            return $amount + $fee;
        });

        $orderData = null;
        $this->payPalOrder->expects($this->once())
            ->method('createOrder')
            ->willReturnCallback(static function (array $data) use (&$orderData) {
                $orderData = $data;

                return 'ORDER123';
            });

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertTrue($response['success']);
        $this->assertEquals($maximum + $fee, $orderData['donationAmount']);
    }

    /**
     * The handler no longer checks the maximum itself; the form layer holds the posted amount to it.
     *
     * @since 4.19.2
     */
    public function testCreateOrderRejectsV2AmountAboveFormMaximumBeforeCallingPayPal(): void
    {
        $maximum = 100;
        $formId = $this->createV2FormWithCustomAmountMaximum($maximum);
        $_POST = $this->v2Request($formId, ['give-amount' => (string)($maximum + 1)]);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        $this->assertFalse($response['success']);
        $this->assertStringContainsString('maximum donation amount', $response['data']['error']);
    }

    /**
     * @since 4.20.0
     */
    public function testCreateOrderFlagsCardFieldsPayments(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(25);
        $_POST = $this->v3Request($form, ['give-paypal-commerce-card-fields' => '1']);

        $orderData = $this->createOrderAndCaptureData();

        $this->assertTrue($orderData['cardFields']);
    }

    /**
     * @since 4.20.0
     */
    public function testCreateOrderDoesNotFlagSmartButtonsPayments(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(25);
        $_POST = $this->v3Request($form);

        $orderData = $this->createOrderAndCaptureData();

        $this->assertFalse($orderData['cardFields']);
    }

    /**
     * @since 4.16.7.1
     */
    public function testCreateOrderRejectsRequestWithInvalidNonce(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(1);
        $_POST = $this->v3Request($form, ['give-form-hash' => 'not-a-nonce']);

        $this->payPalOrder->expects($this->never())->method('createOrder');

        $this->expectException(WPDieException::class);

        give(AjaxRequestHandler::class)->createOrder();
    }

    /**
     * v3 forms never call this endpoint; their capture happens in PayPalCommerce::createPayment().
     *
     * @since 4.16.7.1
     */
    public function testApproveOrderRefusesV3FormsWithoutCapturing(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(1);
        $_POST = $this->v3Request($form);
        $_GET = ['order' => 'ORDER123', 'update_amount' => '0'];

        $this->payPalOrder->expects($this->never())->method('approveOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->approveOrder();
        });

        $this->assertFalse($response['success']);
    }

    /**
     * @since 4.16.7.1
     */
    public function testUpdateOrderAmountRefusesV3Forms(): void
    {
        $form = $this->createV3FormWithCustomAmountMinimum(1);
        $_POST = $this->v3Request($form);
        $_GET = ['order' => 'ORDER123'];

        $this->payPalOrder->expects($this->never())->method('updateOrderAmount');
        $this->payPalOrder->expects($this->never())->method('getApprovedOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->updateOrderAmount();
        });

        $this->assertFalse($response['success']);
    }

    /**
     * The order amount is reconciled against the donation while it is being processed, so no form
     * version asks this endpoint to change an order any more.
     *
     * @since 4.16.9
     */
    public function testUpdateOrderAmountRefusesV2Requests(): void
    {
        $formId = $this->createV2FormWithCustomAmountMinimum(1);
        $_POST = $this->v2Request($formId);
        $_GET = ['order' => 'ORDER123', 'give-amount' => '999999.99'];

        $this->payPalOrder->expects($this->never())->method('updateOrderAmount');
        $this->payPalOrder->expects($this->never())->method('getApprovedOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->updateOrderAmount();
        });

        $this->assertFalse($response['success']);
    }

    /**
     * Neither form version captures from the browser any more, so the endpoint answers with an
     * error whatever it is sent.
     *
     * @since 4.16.9
     */
    public function testApproveOrderRefusesV2Requests(): void
    {
        $formId = $this->createV2FormWithCustomAmountMinimum(1);
        $_POST = $this->v2Request($formId);
        $_GET = ['order' => 'ORDER123', 'update_amount' => '0'];

        $this->payPalOrder->expects($this->never())->method('approveOrder');

        $response = $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->approveOrder();
        });

        $this->assertFalse($response['success']);
    }

    /**
     * @since 4.16.7.1
     */
    private function createV3FormWithCustomAmountMinimum(int $minimum): DonationForm
    {
        /** @var DonationForm $form */
        $form = DonationForm::factory()->create();

        $form->blocks->findByName('givewp/donation-amount')
            ->setAttribute('customAmount', true)
            ->setAttribute('customAmountMin', $minimum);

        $form->save();

        return $form;
    }

    /**
     * @since 4.19.0
     *
     * @param array<int, array{value: int, label: string, checked: bool}> $levels Amount levels with descriptions.
     */
    private function createV3FormWithDescribedLevels(array $levels): DonationForm
    {
        $form = $this->createV3FormWithCustomAmountMinimum(min(array_column($levels, 'value')));

        $form->blocks->findByName('givewp/donation-amount')
            ->setAttribute('descriptionsEnabled', true)
            ->setAttribute('levels', $levels);

        $form->save();

        return $form;
    }

    /**
     * @since 4.19.0
     *
     * @return array<int, array{value: int, label: string, checked: bool}> Amount levels, each with its own description.
     */
    private function describedLevels(): array
    {
        return [
            ['value' => 10, 'label' => 'General Donation', 'checked' => true],
            ['value' => 25, 'label' => 'Building Donation', 'checked' => false],
        ];
    }

    /**
     * @since 4.19.0
     *
     * @return array{
     *     formId: int,
     *     formTitle: string,
     *     donationAmount: string,
     *     payer: array{firstName: string, lastName: string, email: string, address: array<string, string>}
     * } The data the handler passed to PayPalOrder::createOrder().
     */
    private function createOrderAndCaptureData(): array
    {
        $orderData = [];

        $this->payPalOrder->expects($this->once())
            ->method('createOrder')
            ->willReturnCallback(static function (array $data) use (&$orderData): string {
                $orderData = $data;

                return 'ORDER123';
            });

        $this->invokeAndCatchWpDie(function () {
            give(AjaxRequestHandler::class)->createOrder();
        });

        return $orderData;
    }

    /**
     * @since 4.16.7.1
     */
    private function createV2FormWithCustomAmountMinimum(int $minimum): int
    {
        return Give_Helper_Form::create_simple_form([
            'meta' => [
                '_give_custom_amount' => 'enabled',
                '_give_custom_amount_range_minimum' => (string)$minimum,
            ],
        ])->get_ID();
    }

    /**
     * @since 4.19.2
     */
    private function createV2FormWithCustomAmountMaximum(int $maximum): int
    {
        return Give_Helper_Form::create_simple_form([
            'meta' => [
                '_give_custom_amount' => 'enabled',
                '_give_custom_amount_range_minimum' => '1',
                '_give_custom_amount_range_maximum' => (string)$maximum,
            ],
        ])->get_ID();
    }

    /**
     * What the v3 gateway client posts: its own keys plus the complete form values.
     *
     * @since 4.19.0 Drop "give-form-title", which the v3 gateway client never posts.
     * @since 4.16.7.1
     */
    private function v3Request(DonationForm $form, array $overrides = []): array
    {
        return array_merge([
            'give-form-id' => $form->id,
            'give-form-hash' => wp_create_nonce("give_donation_form_nonce_{$form->id}"),
            'give-amount' => '25',
            'give_first' => 'Bill',
            'give_last' => 'Murray',
            'give_email' => 'billmurray@givewp.com',
            'formId' => $form->id,
            'gatewayId' => TestGateway::id(),
            'amount' => '25',
            'currency' => 'USD',
            'firstName' => 'Bill',
            'lastName' => 'Murray',
            'email' => 'billmurray@givewp.com',
            'donationType' => DonationType::SINGLE()->getValue(),
            'donationBirthday' => '',
        ], $overrides);
    }

    /**
     * What the v2 gateway client posts: the whole legacy form.
     *
     * @since 4.16.7.1
     */
    private function v2Request(int $formId, array $overrides = []): array
    {
        return array_merge([
            'give-form-id' => $formId,
            'give-form-hash' => wp_create_nonce("give_donation_form_nonce_{$formId}"),
            'give-form-title' => 'Test Donation Form',
            'give-gateway' => TestGateway::id(),
            'give-amount' => '25',
            'give_first' => 'Bill',
            'give_last' => 'Murray',
            'give_email' => 'billmurray@givewp.com',
            // Rendered by the v2 PayPal card form and posted empty on the smart-buttons path.
            'card_name' => '',
        ], $overrides);
    }

    /**
     * Runs an ajax handler and returns its decoded JSON response. wp_send_json_* ends in wp_die(),
     * which the test die handler turns into a WPDieException.
     *
     * @since 4.16.7.1
     */
    private function invokeAndCatchWpDie(callable $callable): array
    {
        ob_start();

        try {
            $callable();
            $output = ob_get_clean();
            $this->fail("Expected WPDieException was not thrown. Output: {$output}");
        } catch (WPDieException $exception) {
            $output = ob_get_clean();

            if (empty($output)) {
                $output = $exception->getMessage();
            }

            /*
             * Keep only the first JSON payload. The handlers' catch-all blocks catch the
             * WPDieException raised by a successful wp_send_json_success() and emit a second,
             * error payload before the exception escapes; in production wp_die() has already
             * exited by then.
             */
            $start = strpos($output, '{"success"');
            $output = false === $start ? $output : substr($output, $start);

            $next = strpos($output, '{"success"', 1);
            if (false !== $next) {
                $output = substr($output, 0, $next);
            }

            $jsonEnd = strpos($output, "\nwp_die()");
            if (false !== $jsonEnd) {
                $output = substr($output, 0, $jsonEnd);
            }

            $response = json_decode(trim($output), true);

            if (!is_array($response)) {
                $this->fail("Handler output is not valid JSON: \"{$output}\"");
            }

            return $response;
        }
    }
}
