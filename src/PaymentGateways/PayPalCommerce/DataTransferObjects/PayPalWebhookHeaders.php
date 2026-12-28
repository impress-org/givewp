<?php

namespace Give\PaymentGateways\PayPalCommerce\DataTransferObjects;

use Give\Framework\Exceptions\Primitives\HttpHeaderException;
use Give\Framework\PaymentGateways\Log\PaymentGatewayLog;

class PayPalWebhookHeaders
{
    /**
     * @since 2.9.0
     * @var string
     */
    public $transmissionId;

    /**
     * @since 2.9.0
     * @var string
     */
    public $transmissionTime;

    /**
     * @since 2.9.0
     * @var string
     */
    public $transmissionSig;

    /**
     * @since 2.9.0
     * @var string
     */
    public $certUrl;

    /**
     * @since 2.9.0
     * @var string
     */
    public $authAlgo;

    /**
     * This grabs the headers from the webhook request to be used in the signature verification
     *
     * A strange thing here is that the headers are inconsistent between live and sandbox mode, so this also checks for
     * both forms of the headers (studly case and all caps).
     *
     * @since TBD Share the header key normalization with getTransmissionId().
     * @since 4.19.1 Escape exception message.
     * @since 4.3.2 Normalize header keys to lowercase and replace underscores with hyphens.
     * @since 2.9.0
     *
     * @param array $headers
     *
     * @return self
     * @throws HttpHeaderException
     */
    public static function fromHeaders(array $headers)
    {
        $normalizedHeaders = self::normalizeKeys($headers);

        $headerKeys = [
            'transmissionId' => 'paypal-transmission-id',
            'transmissionTime' => 'paypal-transmission-time',
            'transmissionSig' => 'paypal-transmission-sig',
            'certUrl' => 'paypal-cert-url',
            'authAlgo' => 'paypal-auth-algo',
        ];

        $payPalHeaders = new self();
        $missingKeys = [];

        foreach ($headerKeys as $property => $expectedKey) {
            if (isset($normalizedHeaders[$expectedKey])) {
                $payPalHeaders->$property = $normalizedHeaders[$expectedKey];
            } else {
                $missingKeys[] = $expectedKey;
            }
        }

        if ( ! empty($missingKeys)) {
            PaymentGatewayLog::error(
                'Missing PayPal webhook header',
                [
                    'missingKeys' => $missingKeys,
                    'headers' => $headers,
                ]
            );

            throw new HttpHeaderException('Missing PayPal headers: ' . esc_html(implode(', ', $missingKeys)));
        }

        return $payPalHeaders;
    }

    /**
     * For logging a request whose other headers may be missing.
     *
     * @since TBD
     */
    public static function getTransmissionId(array $headers): ?string
    {
        return self::normalizeKeys($headers)['paypal-transmission-id'] ?? null;
    }

    /**
     * @since TBD
     */
    private static function normalizeKeys(array $headers): array
    {
        $normalizedHeaders = [];
        foreach ($headers as $key => $value) {
            $normalizedHeaders[str_replace('_', '-', strtolower($key))] = $value;
        }

        return $normalizedHeaders;
    }
}
