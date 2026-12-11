<?php

namespace Give\PaymentGateways\Stripe;

/**
 * A single-use value, stored per user, that the Stripe Connect return URL must carry back before the
 * returned account is saved.
 *
 * @since TBD
 */
class StripeConnectState
{
    /**
     * @since TBD
     */
    public const QUERY_ARG = 'give_stripe_connect_state';

    /**
     * Adds the current user's state to a Stripe Connect return URL.
     *
     * @since TBD
     */
    public static function addToUrl(string $url): string
    {
        return add_query_arg(self::QUERY_ARG, self::get(), $url);
    }

    /**
     * Returns the current user's state, creating it when none is stored. Every call restarts its lifetime,
     * so a connect button rendered on a page left open still works later that day.
     *
     * @since TBD
     */
    public static function get(): string
    {
        $transientName = self::transientName(get_current_user_id());
        $state = get_transient($transientName);

        if (! is_string($state) || '' === $state) {
            $state = wp_generate_password(32, false);
        }

        set_transient($transientName, $state, DAY_IN_SECONDS);

        return $state;
    }

    /**
     * Returns whether the value matches the current user's state, and deletes the state when it does so it
     * cannot be used again.
     *
     * @since TBD
     */
    public static function consume(string $state): bool
    {
        $userId = get_current_user_id();

        if (! $userId || '' === $state) {
            return false;
        }

        $transientName = self::transientName($userId);
        $storedState = get_transient($transientName);

        if (! is_string($storedState) || '' === $storedState || ! hash_equals($storedState, $state)) {
            return false;
        }

        delete_transient($transientName);

        return true;
    }

    /**
     * @since TBD
     */
    private static function transientName(int $userId): string
    {
        return "give_stripe_connect_state_$userId";
    }
}
