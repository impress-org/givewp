<?php

namespace Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\Actions;

use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Email\Notifications\DonationProcessingReceipt;
use Give\Framework\Database\DB;
use Give\PaymentGateways\Gateways\Stripe\StripePaymentElementGateway\StripePaymentElementGateway;

/**
 * Keeps the "Donation Processing Receipt" from being sent while Stripe has not accepted the payment.
 * The donation is set to Processing before the donor confirms the payment, so the status alone does
 * not tell.
 *
 * @since TBD
 */
class HoldProcessingReceipt
{
    private const META_KEY = '_give_stripe_processing_receipt_held';

    /**
     * Runs for one-time and first subscription donations, before the gateway sets the status.
     *
     * @since TBD
     *
     * @param mixed $formData Not used.
     */
    public function __invoke($formData, Donation $donation): void
    {
        if ($donation->gatewayId === StripePaymentElementGateway::id()) {
            give_update_meta($donation->id, self::META_KEY, '1');
        }
    }

    /**
     * The hold ends when the donation leaves Processing. A completed donation still gets the receipt,
     * so a success webhook that beats the donor's return does not swallow it.
     *
     * The parameters have no types: Give lets a URL trigger this hook.
     *
     * @since TBD
     */
    public function onStatusChange($donationId, $newStatus = '', $oldStatus = ''): void
    {
        if ($oldStatus !== DonationStatus::PROCESSING || !$this->release((int)$donationId)) {
            return;
        }

        if ($newStatus === DonationStatus::COMPLETE) {
            DonationProcessingReceipt::get_instance()->sendHeldReceipt((int)$donationId);
        }
    }

    /**
     * @since TBD
     */
    public function isHeld(int $donationId): bool
    {
        return (bool)give_get_meta($donationId, self::META_KEY, true);
    }

    /**
     * The webhook and the donor's return often arrive together. Deleting the row is atomic, so only
     * one of them is told to send the email.
     *
     * @since TBD
     *
     * @return bool Whether this call removed the hold.
     */
    public function release(int $donationId): bool
    {
        $deleted = DB::delete(
            DB::prefix('give_donationmeta'),
            ['donation_id' => $donationId, 'meta_key' => self::META_KEY], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Column name in a delete on the donation meta table, not a query filter.
            ['%d', '%s']
        );

        wp_cache_delete($donationId, 'donation_meta');

        return (bool)$deleted;
    }
}
