<?php

namespace Give\Route;

use Give\Controller\PayPalWebhooks as Controller;
use Throwable;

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
            // Not http_response_code(): it does not replace the "200 OK" status line WordPress already set.
            status_header($this->getResponseStatus());
            die();
        }
    }

    /**
     * PayPal sends an event again unless the response is a success, so a failure must not be one.
     * The controller has already logged whatever it throws.
     *
     * @since TBD
     */
    public function getResponseStatus(): int
    {
        $controller = give(Controller::class);

        try {
            $controller->handle();
        } catch (Throwable $throwable) {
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
}
