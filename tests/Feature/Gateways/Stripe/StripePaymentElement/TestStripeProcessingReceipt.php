<?php

namespace Give\Tests\Feature\Gateways\Stripe\StripePaymentElement;

use DateTime;
use Give\DonationForms\DataTransferObjects\DonateControllerData;
use Give\DonationForms\Models\DonationForm;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Support\ValueObjects\Money;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions\HoldProcessingReceipt;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions\SendHeldProcessingReceipt;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Exceptions\RetryableEventFetchException;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\PaymentIntentInProgress;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Listeners\PaymentIntentRequiresAction;
use Give\Tests\Feature\Gateways\Stripe\TestTraits\HasMockStripeAccounts;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Stripe\Event;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\UnexpectedValueException;
use Stripe\PaymentIntent;

/**
 * @since TBD
 */
class TestStripeProcessingReceipt extends TestCase
{
    use RefreshDatabase;
    use HasMockStripeAccounts;

    private $subjects = [];

    /** @var array<class-string, object> */
    private $containerInstances = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->addMockStripeAccounts();

        $this->subjects = [];
        foreach ([SendHeldProcessingReceipt::class, HoldProcessingReceipt::class, PaymentIntentInProgress::class, PaymentIntentRequiresAction::class] as $class) {
            $this->containerInstances[$class] = give($class);
        }
        add_filter('pre_wp_mail', [$this, 'captureEmail'], 10, 2);
    }

    public function tearDown(): void
    {
        remove_filter('pre_wp_mail', [$this, 'captureEmail']);

        foreach ($this->containerInstances as $class => $instance) {
            give()->instance($class, $instance);
        }

        parent::tearDown();
    }

    public function captureEmail($return, array $atts): bool
    {
        $this->subjects[] = $atts['subject'];

        return true;
    }

    /**
     * @test
     */
    public function settingAHeldDonationToProcessingSendsNoReceipt(): void
    {
        $this->createProcessingDonation();

        self::assertSame(0, $this->countProcessingReceipts());
    }

    /**
     * @test
     */
    public function otherGatewaysStillSendTheReceiptOnTheStatusChange(): void
    {
        $this->createProcessingDonation('manual');

        self::assertSame(1, $this->countProcessingReceipts());
    }

    /**
     * @test
     * @dataProvider acceptedPaymentIntents
     */
    public function anAcceptedPaymentSendsTheReceiptOnce(array $intent): void
    {
        $donation = $this->createProcessingDonation();
        $action = $this->getAction($intent);

        $action($donation);
        $action(Donation::find($donation->id));

        self::assertSame(1, $this->countProcessingReceipts());
    }

    public function acceptedPaymentIntents(): array
    {
        return [
            'processing' => [['status' => 'processing']],
            'succeeded' => [['status' => 'succeeded']],
            'microdeposits' => [['status' => 'requires_action', 'next_action' => ['type' => 'verify_with_microdeposits']]],
        ];
    }

    /**
     * @test
     * @dataProvider notAcceptedPaymentIntents
     */
    public function aPaymentStripeHasNotAcceptedSendsNoReceipt(array $intent): void
    {
        $donation = $this->createProcessingDonation();

        $this->getAction($intent)($donation);

        self::assertSame(0, $this->countProcessingReceipts());
    }

    public function notAcceptedPaymentIntents(): array
    {
        return [
            'declined' => [['status' => 'requires_payment_method']],
            'redirect' => [['status' => 'requires_action', 'next_action' => ['type' => 'redirect_to_url']]],
            'canceled' => [['status' => 'canceled']],
        ];
    }

    /**
     * @test
     * @dataProvider differentAmounts
     */
    public function aPaymentIntentWithAnotherAmountOrCurrencyKeepsTheReceiptHeld(array $intent): void
    {
        $donation = $this->createProcessingDonation();

        $this->getAction(array_merge(['status' => 'succeeded'], $intent))($donation);

        self::assertSame(0, $this->countProcessingReceipts());
        self::assertTrue(give(HoldProcessingReceipt::class)->isHeld($donation->id));
    }

    public function differentAmounts(): array
    {
        return [
            'another amount' => [['amount' => 500]],
            'another currency' => [['currency' => 'eur']],
        ];
    }

    /**
     * @test
     */
    public function anAmountChangedDuringTheStripeRequestKeepsTheReceiptHeld(): void
    {
        $donation = $this->createProcessingDonation();

        $action = $this->getMockBuilder(SendHeldProcessingReceipt::class)
            ->onlyMethods(['retrievePaymentIntent'])
            ->getMock();
        $action->method('retrievePaymentIntent')->willReturnCallback(function () use ($donation) {
            $changed = Donation::find($donation->id);
            $changed->amount = new Money(500, 'USD');
            $changed->save();

            return PaymentIntent::constructFrom(
                ['id' => 'pi_test', 'status' => 'succeeded', 'amount' => 1000, 'currency' => 'usd']
            );
        });

        $action($donation);

        self::assertSame(0, $this->countProcessingReceipts());
        self::assertTrue(give(HoldProcessingReceipt::class)->isHeld($donation->id));
    }

    /**
     * @test
     *
     * @dataProvider statusesSavedJustBeforeTheRelease
     */
    public function aStatusSavedJustBeforeTheReleaseDecidesTheReceipt(string $status, int $receipts): void
    {
        $donation = $this->createProcessingDonation();
        $hold = new HoldProcessingReceipt();
        $mock = $this->createMock(HoldProcessingReceipt::class);
        $mock->method('isHeld')->willReturnCallback([$hold, 'isHeld']);
        $failed = false;
        $mock->method('release')->willReturnCallback(function (int $id) use ($hold, $donation, $status, &$failed) {
            if ($failed) {
                return false;
            }

            $failed = true;
            $failedDonation = Donation::find($donation->id);
            $failedDonation->status = new DonationStatus($status);
            $failedDonation->save();

            return $hold->release($id);
        });
        give()->instance(HoldProcessingReceipt::class, $mock);

        $this->getAction(['status' => 'succeeded'])(Donation::find($donation->id));

        self::assertSame($receipts, $this->countProcessingReceipts());
    }

    public function statusesSavedJustBeforeTheRelease(): array
    {
        return [
            'failed sends nothing' => [DonationStatus::FAILED, 0],
            'complete still sends one' => [DonationStatus::COMPLETE, 1],
        ];
    }

    /**
     * @test
     */
    public function aDonationCompletedBeforeTheReturnStillGetsOneProcessingReceipt(): void
    {
        $donation = $this->createProcessingDonation();
        $donation->status = DonationStatus::COMPLETE();
        $donation->save();

        $this->getAction(['status' => 'succeeded'])(Donation::find($donation->id));

        self::assertSame(1, $this->countProcessingReceipts());
    }

    /**
     * @test
     */
    public function leavingProcessingEndsTheHold(): void
    {
        $donation = $this->createProcessingDonation();
        $donation->status = DonationStatus::FAILED();
        $donation->save();

        self::assertSame(0, $this->countProcessingReceipts());
        self::assertFalse((new HoldProcessingReceipt())->isHeld($donation->id));

        $donation = Donation::find($donation->id);
        $donation->status = DonationStatus::PROCESSING();
        $donation->save();

        self::assertSame(1, $this->countProcessingReceipts());
    }

    /**
     * @test
     */
    public function theDonateFlowHoldsTheReceiptOfPaymentElementDonations(): void
    {
        $form = DonationForm::factory()->create();
        $donation = Donation::factory()->create([
            'formId' => $form->id,
            'gatewayId' => StripePaymentElementGateway::id(),
        ]);
        $formData = new DonateControllerData();
        $formData->formId = $form->id;
        $formData->originUrl = home_url();
        $formData->embedId = 'form-1';
        $formData->isEmbed = false;

        do_action('givewp_donate_controller_donation_created', $formData, $donation, null);

        self::assertTrue((new HoldProcessingReceipt())->isHeld($donation->id));
    }

    /**
     * @test
     */
    public function theReceiptPageAndWebhookHooksAreRegistered(): void
    {
        $donation = $this->createProcessingDonation();

        $send = $this->createMock(SendHeldProcessingReceipt::class);
        $send->expects(self::once())->method('onDonorReturn');
        $listener = $this->createMock(PaymentIntentInProgress::class);
        $listener->expects(self::exactly(2))->method('__invoke');
        give()->instance(SendHeldProcessingReceipt::class, $send);
        give()->instance(PaymentIntentInProgress::class, $listener);
        // The other listener on requires_action needs real event data.
        give()->instance(PaymentIntentRequiresAction::class, $this->createMock(PaymentIntentRequiresAction::class));

        do_action('givewp_donation_confirmation_receipt_showing', $donation);
        do_action('give_stripe_event_payment_intent.processing', new Event());
        do_action('give_stripe_event_payment_intent.requires_action', new Event());
    }

    /**
     * @test
     */
    public function aUrlTriggeredStatusHookDoesNothing(): void
    {
        $donation = $this->createProcessingDonation();

        (new SendHeldProcessingReceipt())->onStatusChange(['id' => $donation->id]);

        self::assertTrue((new HoldProcessingReceipt())->isHeld($donation->id));
    }

    /**
     * @test
     */
    public function anOldReceiptPageDoesNotAskStripe(): void
    {
        $donation = $this->createProcessingDonation();
        $donation->createdAt = new DateTime('-8 days');

        $action = $this->getMockBuilder(SendHeldProcessingReceipt::class)
            ->onlyMethods(['retrievePaymentIntent'])
            ->getMock();
        $action->expects($this->never())->method('retrievePaymentIntent');

        $action->onDonorReturn($donation);
    }

    /**
     * @test
     */
    public function aStripeErrorDoesNotBreakTheReceiptPage(): void
    {
        $donation = $this->createProcessingDonation();

        $this->getFailingAction()->onDonorReturn($donation);

        self::assertSame(0, $this->countProcessingReceipts());
        self::assertTrue((new HoldProcessingReceipt())->isHeld($donation->id));
    }

    /**
     * @test
     */
    public function aTemporaryStripeErrorMakesTheWebhookBeSentAgain(): void
    {
        $donation = $this->createProcessingDonation();
        give()->instance(SendHeldProcessingReceipt::class, $this->getFailingAction());

        $this->expectException(RetryableEventFetchException::class);

        (new PaymentIntentInProgress())->processEvent(
            Event::constructFrom(['data' => ['object' => ['id' => $donation->gatewayTransactionId]]])
        );
    }

    /**
     * @test
     */
    public function anHtmlErrorPageFromStripeMakesTheWebhookBeSentAgain(): void
    {
        $donation = $this->createProcessingDonation();
        $error = new UnexpectedValueException('Invalid response body from API', 502);
        give()->instance(SendHeldProcessingReceipt::class, $this->getFailingAction($error));

        $this->expectException(RetryableEventFetchException::class);

        (new PaymentIntentInProgress())->processEvent(
            Event::constructFrom(['data' => ['object' => ['id' => $donation->gatewayTransactionId]]])
        );
    }

    private function createProcessingDonation(?string $gatewayId = null): Donation
    {
        $donation = Donation::factory()->create([
            'gatewayId' => $gatewayId ?? StripePaymentElementGateway::id(),
            'status' => DonationStatus::PENDING(),
            'gatewayTransactionId' => 'pi_test',
            'amount' => new Money(1000, 'USD'),
        ]);

        (new HoldProcessingReceipt())(null, $donation);

        $donation->status = DonationStatus::PROCESSING();
        $donation->save();

        // Reload, as a later request does: the next status change must start from Processing.
        return Donation::find($donation->id);
    }

    private function countProcessingReceipts(): int
    {
        return count(array_keys($this->subjects, 'Donation Processing Receipt', true));
    }

    private function getAction(array $intent): SendHeldProcessingReceipt
    {
        $action = $this->getMockBuilder(SendHeldProcessingReceipt::class)
            ->onlyMethods(['retrievePaymentIntent'])
            ->getMock();
        $action->method('retrievePaymentIntent')
            ->willReturn(PaymentIntent::constructFrom(array_merge(
                ['id' => 'pi_test', 'amount' => 1000, 'currency' => 'usd'],
                $intent
            )));

        return $action;
    }

    private function getFailingAction(?\Exception $exception = null): SendHeldProcessingReceipt
    {
        $action = $this->getMockBuilder(SendHeldProcessingReceipt::class)
            ->onlyMethods(['retrievePaymentIntent'])
            ->getMock();
        $action->method('retrievePaymentIntent')->willThrowException($exception ?? new ApiConnectionException('timeout'));

        return $action;
    }
}
