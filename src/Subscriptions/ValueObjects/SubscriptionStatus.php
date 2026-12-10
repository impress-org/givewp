<?php

namespace Give\Subscriptions\ValueObjects;

use Give\Framework\ListTable\StatusVocabulary;
use Give\Framework\Support\ValueObjects\Enum;

/**
 * @since 4.21.0 Add vocabulary().
 * @since 4.19.1 Keep @deprecated off the @method lines: IDEs read it as deprecating the whole class.
 * @since 4.8.0 Added a new "trashed" status
 * @since 3.17.0 Added a new "paused" status
 * @since 2.19.6
 *
 * @method static SubscriptionStatus PENDING()
 * @method static SubscriptionStatus ACTIVE()
 * @method static SubscriptionStatus EXPIRED()
 * @method static SubscriptionStatus COMPLETED()
 * @method static SubscriptionStatus REFUNDED() Deprecated. Use CANCELLED() or SUSPENDED() instead.
 * @method static SubscriptionStatus ABANDONED() Deprecated. Use CANCELLED() instead.
 * @method static SubscriptionStatus FAILING()
 * @method static SubscriptionStatus CANCELLED()
 * @method static SubscriptionStatus SUSPENDED()
 * @method static SubscriptionStatus PAUSED()
 * @method bool isPending()
 * @method bool isActive()
 * @method bool isExpired()
 * @method bool isCompleted()
 * @method bool isRefunded() Deprecated. Check for CANCELLED or SUSPENDED instead.
 * @method bool isAbandoned() Deprecated. Check for CANCELLED instead.
 * @method bool isFailing()
 * @method bool isCancelled()
 * @method bool isSuspended()
 * @method bool isPaused()
 * @method bool isTrashed()
 */
class SubscriptionStatus extends Enum {
    const PENDING = 'pending';
    const ACTIVE = 'active';
    const EXPIRED = 'expired';
    const COMPLETED = 'completed';
    const FAILING = 'failing';
    const CANCELLED = 'cancelled';
    const SUSPENDED = 'suspended';
    const PAUSED = 'paused';
    const TRASHED = 'trashed';

    /**
     * @deprecated Do not use this. Use SubscriptionStatus::CANCELLED or SubscriptionStatus::SUSPENDED instead.
     */
    const REFUNDED = 'refunded';

    /**
     * @deprecated Do not use this. Use SubscriptionStatus::CANCELLED instead.
     */
    const ABANDONED = 'abandoned';

    /**
     * @since 3.17.0 Added a new "paused" status
     * @since 2.24.0
     *
     * @return array
     */
    public static function labels(): array
    {
        return [
            self::ACTIVE => __( 'Active', 'give' ),
            self::PENDING => __( 'Pending', 'give' ),
            self::CANCELLED => __( 'Cancelled', 'give' ),
            self::COMPLETED => __( 'Completed', 'give' ),
            self::PAUSED => __('Paused', 'give'),
            self::FAILING => __( 'Failed', 'give' ),
            self::ABANDONED => __( 'Abandoned', 'give' ),
            self::SUSPENDED => __( 'Suspended', 'give' ),
            self::EXPIRED => __( 'Expired', 'give' ),
            self::REFUNDED => __( 'Refunded', 'give' ),
            self::TRASHED => __('Trashed', 'give'),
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
     * @since 4.21.0
     */
    public static function vocabulary(): StatusVocabulary
    {
        return new StatusVocabulary(self::labels(), array_keys(self::labels()));
    }
}
