<?php

namespace Give\PaymentGateways\Stripe\SecretKeys;

use Give\Log\Log;
use Throwable;

/**
 * Runs hook callbacks so that an error falls back to a safe value instead of stopping the request.
 * These callbacks run while donations and renewals are processed.
 *
 * @since 4.21.0.1
 */
trait FailsSafe
{
    /**
     * Returns what the callback returns, or the fallback when it throws.
     *
     * @since 4.21.0.1
     *
     * @param mixed $fallback
     *
     * @return mixed
     */
    private static function failSafe(callable $callback, $fallback)
    {
        try {
            return $callback();
        } catch (Throwable $exception) {
            self::logFailure($exception);

            return $fallback;
        }
    }

    /**
     * Logs the first failure of the request. The context holds the error message and location only,
     * never a key.
     *
     * @since 4.21.0.1
     */
    private static function logFailure(Throwable $exception): void
    {
        static $logged = false;

        if ($logged) {
            return;
        }

        $logged = true;

        try {
            Log::error(
                'Stripe secret key storage failed',
                [
                    'error' => get_class($exception) . ': ' . $exception->getMessage(),
                    'location' => $exception->getFile() . ':' . $exception->getLine(),
                ]
            );
        } catch (Throwable $logException) {
            return;
        }
    }
}
