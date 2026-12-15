<?php

namespace Give\Donations\Counters;

use Give\Framework\Database\DB;

/**
 * Marks that one job is running, so a second one does not start. The donation counters recount
 * uses it. The donation totals do not: every request that misses computes the total itself.
 *
 * The lock is an options row. INSERT IGNORE adds it only when no request holds it, which
 * add_option() cannot promise. A lock older than EXPIRES_AFTER seconds belongs to a request that
 * died and is taken over; a caller that runs longer can pass its own expiry. The row holds the time
 * and a token of its holder, and release() removes only a row that still holds that token, so a
 * request that outlived its lock cannot remove the lock of the request that took it over.
 *
 * @since 4.21.0
 */
class DonationTotalsLock
{
    /**
     * @since 4.21.0
     */
    public const EXPIRES_AFTER = 300;

    /**
     * @var string
     */
    private $name;

    /**
     * @var int
     */
    private $expiresAfter;

    /**
     * The value of the row this instance wrote when it took the lock, null when it holds none.
     *
     * @var string|null
     */
    private $token = null;

    /**
     * @since 4.21.0
     *
     * @param int $expiresAfter seconds after which a held lock counts as abandoned
     */
    public function __construct(string $name, int $expiresAfter = self::EXPIRES_AFTER)
    {
        $this->name = $name;
        $this->expiresAfter = $expiresAfter;
    }

    /**
     * Takes the lock. False when another request holds it.
     *
     * @since 4.21.0
     */
    public function acquire(): bool
    {
        $token = $this->take();

        if ($token === null) {
            return false;
        }

        // A write that stalled past the lease leaves a lock another request may take over at once: give
        // it up instead of reporting a lock this request may not have.
        $this->token = $token;

        if ((int)$token <= time() - $this->expiresAfter) {
            $this->release();

            return false;
        }

        return true;
    }

    /**
     * A new token: the time of the write it is made for, and a random part that tells holders apart.
     * Made again for every write attempt, so a read that stalls cannot leave an old time in the lease.
     *
     * @since 4.21.0
     */
    private function newToken(): string
    {
        return time() . ':' . wp_generate_uuid4();
    }

    /**
     * The token written when the lock was taken, null when another request holds it.
     *
     * @since 4.21.0
     */
    private function take(): ?string
    {
        global $wpdb;

        $token = $this->newToken();
        $inserted = DB::query(DB::prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            $this->name,
            $token
        ));

        if ($inserted) {
            return $token;
        }

        $lockedAt = DB::get_var(DB::prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $this->name
        ));

        if ($lockedAt === null) {
            // Released between the INSERT IGNORE and this read: insert again, there is no row to update.
            $token = $this->newToken();

            return DB::query(DB::prepare(
                "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
                $this->name,
                $token
            )) ? $token : null;
        }

        if ((int)$lockedAt > time() - $this->expiresAfter) {
            return null;
        }

        // Only one request can change the row from the expired value it read.
        $token = $this->newToken();

        return (int)DB::query(DB::prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $token,
            $this->name,
            (string)$lockedAt
        )) === 1 ? $token : null;
    }

    /**
     * Whether a live request holds the lock.
     *
     * @since 4.21.0
     */
    public function isHeld(): bool
    {
        global $wpdb;

        $lockedAt = (int)DB::get_var(DB::prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $this->name
        ));

        return $lockedAt > time() - $this->expiresAfter;
    }

    /**
     * Gives the lock up. Removes the row only when it still holds this instance's token, and does
     * nothing when the instance does not hold the lock.
     *
     * @since 4.21.0
     */
    public function release(): void
    {
        global $wpdb;

        if ($this->token === null) {
            return;
        }

        DB::query(DB::prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
            $this->name,
            $this->token
        ));

        $this->token = null;
    }
}
