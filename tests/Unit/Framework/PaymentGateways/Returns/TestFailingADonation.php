<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Returns;

use Error;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Database\DB;
use Give\Framework\PaymentGateways\Actions\ChangeDonationExclusively;
use Give\Framework\PaymentGateways\Actions\FailPaymentAttempt;
use Give\Framework\PaymentGateways\Actions\FailUnpaidDonation;
use Give\Framework\PaymentGateways\Actions\HoldSubscriptionOfFailedFirstPayment;
use Give\Framework\PaymentGateways\Exceptions\DonationBusy;
use Give\Subscriptions\Models\Subscription;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use wpdb;

/**
 * @since TBD
 */
class TestFailingADonation extends TestCase
{
    use HasDonationLocks;
    use HasReturnedDonations;
    use RefreshDatabase;

    /**
     * @since TBD
     */
    public function testShouldFailAnUnpaidDonation()
    {
        foreach ([DonationStatus::PENDING(), DonationStatus::PROCESSING()] as $status) {
            $donation = $this->createDonation($status);

            (new FailUnpaidDonation())($donation);

            $this->assertTrue(Donation::find($donation->id)->status->isFailed());
        }
    }

    /**
     * @since TBD
     */
    public function testShouldLeaveOtherDonationsAlone()
    {
        foreach ([DonationStatus::COMPLETE(), DonationStatus::REFUNDED(), DonationStatus::FAILED()] as $status) {
            $donation = $this->createDonation($status);
            $noteCount = $donation->notes()->count();

            (new FailUnpaidDonation())($donation);

            $this->assertSame($status->getValue(), Donation::find($donation->id)->status->getValue());
            $this->assertSame($noteCount, $donation->notes()->count());
        }
    }

    /**
     * @since TBD
     */
    public function testShouldHandTheStoredDonationToTheChange()
    {
        $staleDonation = $this->createDonation(DonationStatus::PROCESSING());
        $storedDonation = Donation::find($staleDonation->id);
        $storedDonation->status = DonationStatus::COMPLETE();
        $storedDonation->save();

        (new ChangeDonationExclusively())->unlessBusy($staleDonation->id, new FailUnpaidDonation());

        $this->assertTrue(Donation::find($staleDonation->id)->status->isComplete());
    }

    /**
     * @since TBD
     */
    public function testShouldNotRunTheChangeForAMissingDonation()
    {
        $wasRun = false;

        (new ChangeDonationExclusively())->unlessBusy(999999, static function () use (&$wasRun) {
            $wasRun = true;
        });

        $this->assertFalse($wasRun);
    }

    /**
     * @since TBD
     */
    public function testShouldFailTheFirstPaymentAndMoveItsSubscriptionToPending()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::ACTIVE(), DonationStatus::PROCESSING());

        (new FailPaymentAttempt())($subscription->initialDonation()->id);

        $subscription = Subscription::find($subscription->id);
        $this->assertTrue($subscription->initialDonation()->status->isFailed());
        $this->assertTrue($subscription->status->isPending());
    }

    /**
     * @since TBD
     */
    public function testShouldHoldTheSubscriptionWhenItsGatewayIsNotRegistered()
    {
        $subscription = Subscription::factory()->createWithDonation(
            ['status' => SubscriptionStatus::ACTIVE(), 'gatewayId' => 'removed-gateway'],
            ['status' => DonationStatus::PROCESSING(), 'gatewayId' => 'removed-gateway']
        );
        $noteCount = $subscription->notes()->count();

        (new FailPaymentAttempt())($subscription->initialDonation()->id);

        $subscription = Subscription::find($subscription->id);
        $this->assertTrue($subscription->status->isPending());
        $this->assertSame($noteCount + 1, $subscription->notes()->count());
    }

    /**
     * @since TBD
     */
    public function testShouldKeepTheSubscriptionOfAPaidDonation()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::ACTIVE(), DonationStatus::COMPLETE());

        (new HoldSubscriptionOfFailedFirstPayment())($subscription->initialDonation());

        $this->assertTrue(Subscription::find($subscription->id)->status->isActive());
    }

    /**
     * @since TBD
     */
    public function testShouldTellTheCallerWhenAnotherRequestHoldsTheDonation()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $this->lockDonationFromAnotherRequest($donation->id);
        $this->expectException(DonationBusy::class);

        try {
            (new ChangeDonationExclusively(0))->unlessBusy($donation->id, new FailUnpaidDonation());
        } finally {
            $this->assertTrue(Donation::find($donation->id)->status->isProcessing());
        }
    }

    /**
     * @since TBD
     */
    public function testShouldStillRunAChangeThatMustNotBeLost()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $this->lockDonationFromAnotherRequest($donation->id);
        $wasRun = false;

        (new ChangeDonationExclusively(0))->evenIfBusy($donation->id, static function () use (&$wasRun) {
            $wasRun = true;
        });

        $this->assertTrue($wasRun);
    }

    /**
     * The lock can time out, so the save itself has to notice a payment that arrived meanwhile.
     *
     * @since TBD
     */
    public function testShouldNotSaveAFailureOverAStatusThatChangedSinceItWasRead()
    {
        $subscription = $this->createSubscription(SubscriptionStatus::ACTIVE(), DonationStatus::PROCESSING());
        $donation = $subscription->initialDonation();
        $noteCount = $donation->notes()->count();
        add_action('givewp_donation_updating', static function () use ($donation) {
            DB::table('posts')->where('ID', $donation->id)->update(['post_status' => DonationStatus::COMPLETE]);
        });

        (new FailPaymentAttempt())($donation->id);

        $this->assertTrue(Donation::find($donation->id)->status->isComplete());
        $this->assertSame($noteCount, $donation->notes()->count());
        $this->assertTrue(Subscription::find($subscription->id)->status->isActive());
    }

    /**
     * @since TBD
     */
    public function testShouldHoldTheStoredDonationWhileTheFailureIsSaved()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        $paymentWasWritten = null;
        add_action('givewp_donation_updating_in_transaction', function () use ($donation, &$paymentWasWritten) {
            $paymentWasWritten = $this->completeFromAnotherRequest($donation->id);
        }, 20);

        (new FailUnpaidDonation())($donation);

        $this->assertFalse($paymentWasWritten);
        $this->assertTrue(Donation::find($donation->id)->status->isFailed());
    }

    /**
     * @since TBD
     */
    public function testShouldOnlyGuardTheSaveOfTheFailure()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        add_action('givewp_donation_updated', static function (Donation $updated) {
            if ($updated->company !== 'Saved again') {
                $updated->company = 'Saved again';
                $updated->save();
            }
        });

        (new FailUnpaidDonation())($donation);

        $this->assertTrue($donation->status->isFailed());
        $this->assertSame('Saved again', Donation::find($donation->id)->company);
    }

    /**
     * @since TBD
     */
    public function testShouldRollBackWhenAListenerThrowsAnError()
    {
        $donation = $this->createDonation(DonationStatus::PROCESSING());
        add_action('givewp_donation_updating_in_transaction', static function () {
            throw new Error('Broken listener.');
        });
        $this->expectExceptionMessage('Failed updating a donation');

        (new FailUnpaidDonation())($donation);
    }

    /**
     * @since TBD
     *
     * @return bool Whether the write got through; a locked row makes it time out.
     */
    private function completeFromAnotherRequest(int $donationId): bool
    {
        $otherRequest = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $otherRequest->suppress_errors(true);
        $otherRequest->query('SET SESSION innodb_lock_wait_timeout = 1');
        $written = $otherRequest->update(
            DB::prefix('posts'),
            ['post_status' => DonationStatus::COMPLETE],
            ['ID' => $donationId]
        );
        $otherRequest->close();

        return $written === 1;
    }

    /**
     * @since TBD
     */
    private function createSubscription(SubscriptionStatus $status, DonationStatus $donationStatus): Subscription
    {
        return Subscription::factory()->createWithDonation(['status' => $status], ['status' => $donationStatus]);
    }
}
