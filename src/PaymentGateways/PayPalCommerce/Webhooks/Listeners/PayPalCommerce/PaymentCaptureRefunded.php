<?php

namespace Give\PaymentGateways\PayPalCommerce\Webhooks\Listeners\PayPalCommerce;

use Give\Framework\Exceptions\Primitives\Exception;
use Give\PaymentGateways\PayPalCommerce\Utils;

/**
 * Class PaymentCaptureRefunded
 * @package Give\PaymentGateways\PayPalCommerce\Webhooks\Listeners\PayPalCommerce
 *
 * @since 2.9.0
 */
class PaymentCaptureRefunded extends PaymentEventListener
{
    /**
     * @inheritDoc
     *
     * @since TBD Ignore a refund that does not link to a capture on PayPal.
     */
    public function processEvent($event)
    {
        $paymentId = $this->getPaymentFromRefund($event->resource);

        if ($paymentId === null) {
            return;
        }

        $donation = $this->paymentsRepository->getDonationByPayment($paymentId);

        // If there's no matching donation then it's not tracked by GiveWP
        if ( ! $donation) {
            return;
        }

        // Exit if donation status already set to refunded.
        if ( ! give_update_payment_status($donation->ID, 'refunded')) {
            return;
        }

        give_insert_payment_note($donation->ID, __('Charge refunded in PayPal', 'give'));

        /**
         * Fires when a charge has been refunded via webhook
         *
         * @since 2.9.0
         */
        do_action('give_paypal_commerce_webhook_charge_refunded', $event, $donation);
    }

    /**
     * The ID of the refunded capture, or null when there is none this account can read on PayPal.
     *
     * @since TBD Only send the access token to PayPal, and fail the event when the capture cannot be read.
     * @since 2.9.0
     *
     * @throws Exception So that PayPal sends the event again.
     */
    private function getPaymentFromRefund($refund): ?string
    {
        $link = current(
            array_filter(
                $refund->links,
                static function ($link) {
                    return $link->rel === 'up';
                }
            )
        );

        if (! $link || ! Utils::isPayPalUrl($link->href)) {
            return null;
        }

        $accountDetails = $this->merchantDetails->getDetails();

        $response = wp_remote_request(
            $link->href,
            [
                'method' => $link->method,
                // A redirect would carry the token elsewhere.
                'redirection' => 0,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Authorization' => "Bearer $accountDetails->accessToken",
                ],
            ]
        );

        $status = wp_remote_retrieve_response_code($response);

        // A capture of an earlier PayPal account: sending the event again would not change the answer.
        if (in_array($status, [403, 404], true)) {
            return null;
        }

        $capture = json_decode(wp_remote_retrieve_body($response), false);

        if (200 !== $status || empty($capture->id)) {
            throw new Exception('Unable to read the refunded capture from PayPal');
        }

        return $capture->id;
    }
}
