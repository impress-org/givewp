<?php

/**
 * @since 4.20.0
 */

namespace Give\PaymentGateways\Stripe\Webhooks\Traits;

use Give\PaymentGateways\Stripe\Models\AccountDetail;
use Give\PaymentGateways\Stripe\Webhooks\Exceptions\WebhookEndpointException;

/**
 * Shared checks for the webhook endpoint actions.
 *
 * @since 4.20.0
 */
trait PreparesWebhookEndpointRequests
{
    /**
     * Returns the Stripe request options that authenticate as the connected account.
     *
     * For accounts connected through GiveWP Connect the stored "secret key" is the OAuth access token,
     * so endpoints created with it belong to the connected account itself.
     *
     * @since 4.21.0.1 Skip a key that cannot be decrypted.
     * @since 4.20.0
     *
     * @param string $mode "live" or "test"
     *
     * @throws WebhookEndpointException
     */
    private function requestOptions(AccountDetail $account, string $mode): array
    {
        if (!in_array($mode, ['live', 'test'], true)) {
            throw WebhookEndpointException::invalidMode($mode); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The factory escapes the message.
        }

        $token = $account->secretKey($mode);
        $otherModeMarker = 'live' === $mode ? '_test_' : '_live_';

        if (!$token || false !== strpos($token, $otherModeMarker)) {
            throw WebhookEndpointException::missingAccessToken($mode); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The factory escapes the message.
        }

        return ['api_key' => $token];
    }

    /**
     * @since 4.20.0
     *
     * @throws WebhookEndpointException
     */
    private function assertEndpointId(string $endpointId): void
    {
        if (!preg_match('/^we_[A-Za-z0-9]+$/', $endpointId)) {
            throw WebhookEndpointException::invalidEndpointId($endpointId); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The factory escapes the message.
        }
    }
}
