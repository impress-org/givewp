<?php

namespace Give\Framework\PaymentGateways\Actions;

use Exception;
use Give\Donations\Models\Donation;
use Give\Donations\ValueObjects\DonationStatus;
use Give\Framework\Database\DB;
use Give\Framework\PaymentGateways\Exceptions\DonationNoLongerUnpaid;

/**
 * Saves a change to an unpaid donation only if the stored donation is still unpaid. The stored row
 * stays locked until the save commits, so a payment arriving now is written after it and wins.
 *
 * @since TBD
 */
class SaveWhileStillUnpaid
{
    private const HOOK = 'givewp_donation_updating_in_transaction';

    /**
     * @since TBD
     *
     * @param callable $save Saves the donation.
     *
     * @return bool False when the donation was no longer unpaid, so nothing was saved.
     *
     * @throws Exception
     */
    public function __invoke(Donation $donation, callable $save): bool
    {
        $stopUnlessUnpaid = function (Donation $updating) use ($donation, &$stopUnlessUnpaid) {
            if ($updating->id !== $donation->id) {
                return;
            }

            // Only this save: a later one, from a listener of it, finds the donation already failed.
            remove_action(self::HOOK, $stopUnlessUnpaid);
            $this->lockUnpaidDonation($donation->id);
        };

        add_action(self::HOOK, $stopUnlessUnpaid);

        try {
            $save();

            return true;
        } catch (Exception $exception) {
            // The repository wraps whatever stopped its transaction.
            if ($exception->getPrevious() instanceof DonationNoLongerUnpaid) {
                return false;
            }

            throw $exception;
        } finally {
            remove_action(self::HOOK, $stopUnlessUnpaid);
        }
    }

    /**
     * @since TBD
     *
     * @throws DonationNoLongerUnpaid
     */
    private function lockUnpaidDonation(int $donationId): void
    {
        $status = DB::get_var(
            DB::prepare(
                'SELECT post_status FROM ' . DB::prefix('posts') . ' WHERE ID = %d FOR UPDATE',
                $donationId
            )
        );

        if (!in_array($status, [DonationStatus::PENDING, DonationStatus::PROCESSING], true)) {
            throw new DonationNoLongerUnpaid();
        }
    }
}
