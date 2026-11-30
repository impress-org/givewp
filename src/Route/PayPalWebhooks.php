<?php

namespace Give\Route;

use Exception;
use Give\Controller\PayPalWebhooks as Controller;
use Give\Log\Log;

class PayPalWebhooks implements Route
{
    /**
     * @inheritDoc
     */
    public function init()
    {
        add_action('wp', [$this, 'callController']);
    }

    /**
     * Calls the corresponding controller for the route in the appropriate context
     *
     * @since TBD Respond with an error status instead of leaving exceptions uncaught.
     * @since 2.8.0
     */
    public function callController()
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- PayPal webhook route; the controller verifies the webhook signature with PayPal, and PayPal cannot send a WordPress nonce.
        if (isset($_GET['give-listener']) && $_GET['give-listener'] === 'paypal-commerce') {
            $status = $this->handleEvent((string)file_get_contents('php://input'), getallheaders());

            // Not http_response_code(): it does not replace the "200 OK" status line WordPress already set.
            status_header($status);
            die();
        }
    }

    /**
     * PayPal sends an event again unless the response is a success, so a failure must not be one.
     *
     * @since TBD
     *
     * @param string $body    The request body, for the log
     * @param array  $headers The request headers, for the log
     *
     * @return int The HTTP status to respond with
     */
    public function handleEvent(string $body, array $headers): int
    {
        try {
            give(Controller::class)->handle();
        } catch (Exception $exception) {
            $this->logRejectedEvent($exception, $body, $headers);

            return 500;
        }

        return 200;
    }

    /**
     * Returns the route URL
     *
     * @since 2.8.0
     *
     * @return string
     */
    public function getRouteUrl()
    {
        return get_site_url(null, 'index.php?give-listener=paypal-commerce', 'https');
    }

    /**
     * Written even without debug logging. It names the event and the subscription, never the donor.
     *
     * @since TBD
     */
    private function logRejectedEvent(Exception $exception, string $body, array $headers): void
    {
        $event = json_decode($body, true);
        $eventType = $event['event_type'] ?? null;
        $resourceId = $event['resource']['id'] ?? null;
        $isSubscriptionEvent = is_string($eventType) && strpos($eventType, 'BILLING.SUBSCRIPTION.') === 0;

        $transmissionId = null;
        foreach ($headers as $name => $value) {
            if (str_replace('_', '-', strtolower($name)) === 'paypal-transmission-id') {
                $transmissionId = $value;
            }
        }

        Log::error('PayPal webhook event was not processed', [
            'category' => 'PayPal Commerce Webhook',
            'reason' => $exception->getMessage(),
            'event type' => $eventType,
            'event id' => $event['id'] ?? null,
            'resource id' => $resourceId,
            'subscription id' => $isSubscriptionEvent ? $resourceId : ($event['resource']['billing_agreement_id'] ?? null),
            'transmission id' => $transmissionId,
            'file' => basename($exception->getFile()),
            'line' => $exception->getLine(),
        ]);
    }
}
