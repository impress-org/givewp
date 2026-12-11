<?php

namespace Give\Framework\PaymentGateways\Actions;

use Exception;
use Give\Donations\Models\Donation;
use Give\Framework\Database\DB;
use Give\Framework\Database\Exceptions\DatabaseQueryException;
use Give\Log\Log;

/**
 * @since TBD
 */
class ChangeDonationExclusively
{
    private const LOCK_TIMEOUT_IN_SECONDS = 5;

    /**
     * Webhooks and the donor's return often arrive together; without this, both send the
     * "Failed Donation" email.
     *
     * @since TBD
     *
     * @throws Exception
     */
    public function __invoke(int $donationId, callable $change): void
    {
        $lockName = $this->getLockName($donationId);
        $this->acquire($lockName);

        try {
            // Read inside the lock: the other request may have saved while this one waited.
            $donation = Donation::find($donationId);

            if ($donation) {
                $change($donation);
            }
        } finally {
            $this->runLockQuery(DB::prepare('SELECT RELEASE_LOCK(%s)', $lockName));
        }
    }

    /**
     * Lock names are shared by the whole database server and limited to 64 characters.
     *
     * @since TBD
     */
    private function getLockName(int $donationId): string
    {
        return 'give_donation_' . md5(DB_NAME . DB::prefix('') . $donationId);
    }

    /**
     * A change is never skipped for lack of a lock: the fresh read prevents nearly every double
     * change, and an unfailed donation would be worse.
     *
     * @since TBD
     */
    private function acquire(string $lockName): void
    {
        $result = $this->runLockQuery(DB::prepare('SELECT GET_LOCK(%s, %d)', $lockName, self::LOCK_TIMEOUT_IN_SECONDS));

        if ($result !== '1') {
            Log::warning('Donation lock not acquired', ['lock' => $lockName]);
        }
    }

    /**
     * @since TBD
     */
    private function runLockQuery(string $query): ?string
    {
        try {
            return DB::get_var($query);
        } catch (DatabaseQueryException $exception) {
            Log::warning('Donation lock query failed', ['exception' => $exception->getMessage()]);

            return null;
        }
    }
}
