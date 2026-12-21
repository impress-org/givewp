<?php

namespace Give\Donations\ValueObjects;

use Give\Framework\ListTable\StatusVocabulary;
use Give\Framework\Support\ValueObjects\Enum;

/**
 * @since 4.21.0 Add vocabulary().
 * @since 4.19.1 Keep @deprecated off the @method lines: IDEs read it as deprecating the whole class.
 * @since 4.6.0 add trash status
 * @since 2.19.6
 *
 * @method static DonationStatus PENDING()
 * @method static DonationStatus COMPLETE()
 * @method static DonationStatus REFUNDED()
 * @method static DonationStatus FAILED()
 * @method static DonationStatus CANCELLED()
 * @method static DonationStatus ABANDONED()
 * @method static DonationStatus PREAPPROVAL()
 * @method static DonationStatus PROCESSING()
 * @method static DonationStatus REVOKED()
 * @method static DonationStatus TRASH()
 * @method static DonationStatus RENEWAL() Deprecated since 2.23.0. Set the donation type to "renewal" and use COMPLETE.
 * @method bool isPending()
 * @method bool isComplete()
 * @method bool isRefunded()
 * @method bool isFailed()
 * @method bool isCancelled()
 * @method bool isAbandoned()
 * @method bool isPreapproval()
 * @method bool isProcessing()
 * @method bool isRevoked()
 * @method bool isTrash()
 * @method bool isRenewal() Deprecated since 2.23.0. Check the donation type instead.
 */
class DonationStatus extends Enum
{
    const PENDING = 'pending';
    const PROCESSING = 'processing';
    const COMPLETE = 'publish';
    const REFUNDED = 'refunded';
    const FAILED = 'failed';
    const CANCELLED = 'cancelled';
    const ABANDONED = 'abandoned';
    const PREAPPROVAL = 'preapproval';
    const REVOKED = 'revoked';
    const TRASH = 'trash';


    /**
     * @deprecated 2.23.0 Use DonationStatus::COMPLETE
     */
    const RENEWAL = 'give_subscription';

    /**
     * @since 2.24.0
     *
     * @return array
     */
    public static function labels(): array
    {
        return [
            self::COMPLETE => __('Completed', 'give'),
            self::PENDING => __('Pending', 'give'),
            self::FAILED => __('Failed', 'give'),
            self::PROCESSING => __('Processing', 'give'),
            self::CANCELLED => __('Cancelled', 'give'),
            self::REFUNDED => __('Refunded', 'give'),
            self::ABANDONED => __('Abandoned', 'give'),
            self::REVOKED => __('Revoked', 'give'),
            self::RENEWAL => __('Renewal', 'give'),
            self::PREAPPROVAL => __('Preapproval', 'give'),
            self::TRASH => __('Trash', 'give'),
        ];
    }

    /**
     * @since 2.24.0
     *
     * @return string
     */
    public function label(): string
    {
        return self::labels()[ $this->getValue() ];
    }

    /**
     * The statuses of a donation that still waits for its payment: nothing has been paid or failed yet.
     *
     * @since TBD
     *
     * @return string[]
     */
    public static function unpaid(): array
    {
        return [self::PENDING, self::PROCESSING];
    }

    /**
     * @since TBD
     */
    public function isUnpaid(): bool
    {
        return in_array($this->getValue(), self::unpaid(), true);
    }

    /**
     * @since 4.21.0
     */
    public static function vocabulary(): StatusVocabulary
    {
        return new StatusVocabulary(self::labels(), array_keys(self::labels()));
    }
}
