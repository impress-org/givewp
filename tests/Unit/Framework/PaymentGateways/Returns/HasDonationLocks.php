<?php

namespace Give\Tests\Unit\Framework\PaymentGateways\Returns;

use Give\Framework\Database\DB;
use wpdb;

/**
 * @since TBD
 */
trait HasDonationLocks
{
    /**
     * @var wpdb[]
     */
    private $otherRequests = [];

    /**
     * A lock belongs to its database connection, so another request needs its own.
     *
     * @since TBD
     */
    private function lockDonationFromAnotherRequest(int $donationId): void
    {
        $otherRequest = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
        $lockName = 'give_donation_' . md5(DB_NAME . ':' . DB::prefix('') . ':' . $donationId);

        $this->assertSame('1', $otherRequest->get_var($otherRequest->prepare('SELECT GET_LOCK(%s, 0)', $lockName)));
        $this->otherRequests[] = $otherRequest;
    }

    /**
     * Closing the connection releases its locks.
     *
     * @since TBD
     *
     * @after
     */
    protected function closeOtherRequests(): void
    {
        foreach ($this->otherRequests as $otherRequest) {
            $otherRequest->close();
        }

        $this->otherRequests = [];
    }
}
