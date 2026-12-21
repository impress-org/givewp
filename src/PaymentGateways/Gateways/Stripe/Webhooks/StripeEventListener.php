<?php

namespace Give\PaymentGateways\Gateways\Stripe\Webhooks;

use Give\Donations\Models\Donation;
use Give\Donations\Repositories\DonationRepository;
use Give\Framework\Exceptions\Primitives\Exception;
use Give\PaymentGateways\Gateways\Stripe\Traits\CanSetupStripeApp;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Contracts\EventListener;
use Give\PaymentGateways\Gateways\Stripe\Webhooks\Exceptions\RetryableEventFetchException;
use Give\PaymentGateways\Stripe\SecretKeys\UnreadableSecretKeys;
use Stripe\Event;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\RateLimitException;
use Stripe\Exception\UnexpectedValueException;

/**
 * @since 2.21.0
 */
abstract class StripeEventListener implements EventListener
{
    use CanSetupStripeApp;

    /**
     * @since TBD Process the event only when its type matches the one in Stripe.
     * 4.14.1 Pass connected account ID to Event::retrieve for Stripe Connect support
     * @since 2.21.0
     * @throws Exception
     */
    public function __invoke(Event $event)
    {
        if ($formId = $this->getFormId($event)) {
            $this->setupStripeApp($formId);
            $this->logEventReceiveTime();

            $stripeEvent = $this->getEventFromStripe($event->id, $formId);

            if ($stripeEvent->type !== $event->type) {
                return;
            }

            $this->processEvent($stripeEvent);
        }
    }

    /**
     * Retrieves the full event from Stripe.
     *
     * For Stripe Connect accounts, we need to pass the connected account ID to retrieve the event from the correct account, not the platform account.
     *
     * @since 4.21.0.1 Retry while the form's Stripe secret key cannot be decrypted.
     * @since 4.21.0 Distinguish retryable event fetch failures.
     * @since 4.19.1 Escape exception message.
     * 4.14.1 Added $formId parameter and stripe_account option for Stripe Connect support
     * @since 2.21.0
     *
     * @param string $eventId
     * @param int|null $formId Form ID to determine the connected account
     *
     * @return Event
     * @throws Exception
     */
    protected function getEventFromStripe($eventId, $formId = null)
    {
        /* Asking Stripe to resend the event keeps it until Stripe is connected again with a readable key. */
        if (UnreadableSecretKeys::isUnreadable((int)$formId)) {
            throw new RetryableEventFetchException('The Stripe secret key cannot be read.');
        }

        $options = $this->getStripeConnectOptions($formId);

        try {
            return Event::retrieve($eventId, $options);
        } catch (\Exception $e) {
            if ($this->isRetryableFetchFailure($e)) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- $e is the previous exception, not output.
                throw new RetryableEventFetchException('Unable to retrieve the Stripe webhook event.', 0, $e);
            }

            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The webhook controller escapes the response body.
            throw new Exception($e->getMessage(), 0, $e);
        }
    }

    /**
     * @since TBD Make it available to child classes.
     * @since 4.21.0
     */
    protected function isRetryableFetchFailure(\Exception $exception): bool
    {
        if ($exception instanceof ApiConnectionException || $exception instanceof RateLimitException) {
            return true;
        }

        if ($exception instanceof ApiErrorException) {
            $status = $exception->getHttpStatus();
        } elseif ($exception instanceof UnexpectedValueException) {
            $status = $exception->getCode();

            // The SDK can lose the HTTP status when the response has no Stripe error object.
            if ($status === 0 || ($status >= 200 && $status < 300)) {
                return true;
            }
        } else {
            return false;
        }

        return $status === 429 || ($status >= 500 && $status < 600);
    }

    /**
     * Get Stripe Connect options for API calls.
     *
     * Returns an array with the stripe_account option if a connected account is configured for the given form. This is required for Stripe Connect to make API calls to the correct connected account instead of the platform account.
     *
     * 4.14.1
     *
     * @param int|null $formId Form ID to determine the connected account
     *
     * @return array Options array for Stripe API calls
     */
    protected function getStripeConnectOptions($formId = null): array
    {
        if ($formId) {
            $connectedAccountId = give_stripe_get_connected_account_id($formId);
            if (!empty($connectedAccountId)) {
                return ['stripe_account' => $connectedAccountId];
            }
        }

        return [];
    }

    /**
     * @since 2.21.0
     * @return void
     */
    private function logEventReceiveTime()
    {
        // Update time of webhook received whenever the event is retrieved.
        give_update_option('give_stripe_last_webhook_received_timestamp', time());
    }

    /**
     * @since 2.21.0
     *
     * @return int|null
     */
    protected function getFormId(Event $event)
    {
        if ($donation = $this->getDonation($event)) {
            return $donation->formId;
        }

        return null;
    }

    /**
     * @since 2.21.0
     *
     * @return Donation
     */
    protected function getDonation(Event $event)
    {
        return give(DonationRepository::class)->getByGatewayTransactionId($event->data->object->id);
    }
}
