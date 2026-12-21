<?php

namespace Give\Framework\PaymentGateways\Actions;

use Exception;
use Give\Donations\Models\Donation;
use Give\Framework\Database\DB;
use Give\Framework\Database\Exceptions\DatabaseQueryException;
use Give\Framework\PaymentGateways\Exceptions\DonationBusy;
use Give\Log\Log;

/**
 * @since TBD
 */
class ChangeDonationExclusively
{
    private const LOCK_HELD_ELSEWHERE = '0';

    /**
     * @var int
     */
    private $timeoutInSeconds;

    /**
     * @since TBD
     */
    public function __construct(int $timeoutInSeconds = 5)
    {
        $this->timeoutInSeconds = $timeoutInSeconds;
    }

    /**
     * For a failure: whichever request holds the donation is already saving its outcome.
     *
     * Webhooks and the donor's return often arrive together; without this, both send the
     * "Failed Donation" email. The caller still hears about it, since the request that holds the
     * donation may stop before it saves.
     *
     * @since TBD
     *
     * @throws DonationBusy
     * @throws Exception
     */
    public function unlessBusy(int $donationId, callable $change): void
    {
        $lockName = $this->getLockName($donationId);

        if ($this->acquire($lockName) === self::LOCK_HELD_ELSEWHERE) {
            throw new DonationBusy('Another request is changing the donation.');
        }

        $this->changeAndRelease($donationId, $lockName, $change);
    }

    /**
     * For a success: it must never be lost, so it is saved even if the wait for the donation times out.
     *
     * @since TBD
     *
     * @throws Exception
     */
    public function evenIfBusy(int $donationId, callable $change): void
    {
        $lockName = $this->getLockName($donationId);
        $this->acquire($lockName);
        $this->changeAndRelease($donationId, $lockName, $change);
    }

    /**
     * @since TBD
     *
     * @throws Exception
     */
    private function changeAndRelease(int $donationId, string $lockName, callable $change): void
    {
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
        return 'give_donation_' . md5(DB_NAME . ':' . DB::prefix('') . ':' . $donationId);
    }

    /**
     * A failing lock query returns null, so a database without locks still gets every change.
     *
     * @since TBD
     */
    private function acquire(string $lockName): ?string
    {
        $result = $this->runLockQuery(DB::prepare('SELECT GET_LOCK(%s, %d)', $lockName, $this->timeoutInSeconds));

        if ($result !== '1') {
            Log::warning('Donation lock not acquired', ['lock' => $lockName]);
        }

        return $result;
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
